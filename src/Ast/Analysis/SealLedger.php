<?php

declare(strict_types=1);

namespace AbeTwoThree\LaravelTsPublish\Ast\Analysis;

use AbeTwoThree\LaravelTsPublish\Support\AnalysisWarnings;
use Closure;
use LogicException;
use Throwable;

/**
 * The ledger of seals: run-unique ids of claims the unsealed read never makes. A unit publishes only where every id its
 * reads registered arrives on its result, as a claim a reader lost may no longer hold; else it reads again with joins
 * refused, then at its floor (atFloor()), then unsealed. See docs/components/ast-engine.md § Seal units.
 *
 * @phpstan-type SealIds = list<int>
 * @phpstan-type SealStats = array{minted: int, registered: int, delivered: int, retired: int,
 *     fallbacks: array<string, int>, joinless: array<string, int>, floored: array<string, int>,
 *     passes: array<string, int>, recomputed: array<string, int>, capped: int, orphans: int}
 * @phpstan-type UnitFrame = array{kind: string, registered: array<int, true>, refusesJoins: bool, floor: bool,
 *     within: bool}
 * @phpstan-type RootState = array{frames: list<UnitFrame>, root: int, inRoot: array<int, true>,
 *     recomputes: array<string, int>, cap: int, memo: AnalysisMemo|null, bound: array<int, true>,
 *     refused: array<int, true>}
 *
 * @internal
 */
final class SealLedger
{
    /**
     * Sealing computations of one memo key in one root, a unit's re-reads included, before hits read suspended; a page
     * of an action is a root that may make as many for each of its render calls (rooted()).
     */
    public const int RECOMPUTE_CAP = 16;

    /** The unit kinds that read a part of the body the unit around them reads, so they are within what it is. */
    private const array PARTS = ['plus' => true, 'part' => true, self::UNCLAIMED => true];

    /** The unit kind of a read whose claims reach no result (unclaimed()). */
    private const string UNCLAIMED = 'unclaimed';

    /** The unit kinds that read a value, whose arms' union is closer than a join of them, or that keep no claim. */
    private const array REFUSES_JOINS = ['value' => true, 'method-value' => true, 'closure' => true, self::UNCLAIMED => true];

    /** @var SealStats the counts a run starts from */
    private const array NO_STATS = [
        'minted' => 0,
        'registered' => 0,
        'delivered' => 0,
        'retired' => 0,
        'fallbacks' => [],
        'joinless' => [],
        'floored' => [],
        'passes' => [],
        'recomputed' => [],
        'capped' => 0,
        'orphans' => 0,
    ];

    /** How many publishing() reads are under way. */
    private static int $publishing = 0;

    /** The publish root under way, numbered from 1; 0 outside every one. */
    private static int $root = 0;

    /** How many publish roots this run has opened. */
    private static int $roots = 0;

    /** @var list<UnitFrame> the units under way in the root, innermost last, each with the ids it must deliver */
    private static array $frames = [];

    /** How many unsealed() reads are under way. */
    private static int $unsealed = 0;

    /** How many suspended() reads are under way. */
    private static int $suspended = 0;

    /** The last id seal() gave out. */
    private static int $lastSeal = 0;

    /** @var SealIds each id registered this run, in order, which mark() marks a place in */
    private static array $log = [];

    /** @var array<int, true> each id registered and not retired since */
    private static array $standing = [];

    /** @var array<int, true> each id registered in the publish root under way */
    private static array $inRoot = [];

    /** @var array<int, true> each id a binding of the root under way retired, which no unit's result may hold */
    private static array $bound = [];

    /** @var array<int, true> each claim a merge() may void (unproven()) */
    private static array $unproven = [];

    /** @var array<int, true> each refusal standing, which only its unit's fallback or a reset clears */
    private static array $refused = [];

    /** @var array<string, int> each memo key's sealing computations in the root under way */
    private static array $recomputes = [];

    /** How many sealing computations of one memo key the root under way may make. */
    private static int $cap = self::RECOMPUTE_CAP;

    /** How often a read noted that it would have sealed, or minted a seal (noteSealable()). */
    private static int $sealables = 0;

    /** How often a read met a base it may join (noteJoinable()). */
    private static int $joinables = 0;

    /** Whether a misuse throws, as in tests, rather than doing nothing, as in a publish. */
    private static bool $throwsOnMisuse = false;

    /** @var SealStats */
    private static array $stats = self::NO_STATS;

    /** The memo a failed unit of the root under way evicts from, taken once a root: a container lookup a unit costs. */
    private static ?AnalysisMemo $memo = null;

    /**
     * Run one publish root's read: units inside it check their seals, and a memo entry it seals is its own.
     *
     * @template T
     *
     * @param  Closure(): T  $publish
     * @param  int  $parts  how many parts of the read may each make RECOMPUTE_CAP sealing computations of a memo key
     * @return T
     */
    public static function publishing(Closure $publish, int $parts = 1): mixed
    {
        $outer = [
            'frames' => self::$frames,
            'root' => self::$root,
            'inRoot' => self::$inRoot,
            'recomputes' => self::$recomputes,
            'cap' => self::$cap,
            'memo' => self::$memo,
            'bound' => self::$bound,
            'refused' => self::$refused,
        ];
        self::$memo = resolve(AnalysisMemo::class);
        self::$frames = [];
        self::$root = ++self::$roots;
        self::$inRoot = [];
        self::$recomputes = [];
        self::$cap = self::RECOMPUTE_CAP * max(1, $parts);
        self::$bound = [];
        self::$refused = [];
        self::$publishing++;

        try {
            return $publish();
        } finally {
            self::$publishing--;
            self::restore($outer);
        }
    }

    /**
     * Whether a read may mint a new claim here: inside publishing(), with a unit open, outside unsealed() and
     * suspended().
     */
    public static function sealing(): bool
    {
        return self::$publishing > 0 && self::$frames !== [] && self::$unsealed === 0 && self::$suspended === 0;
    }

    /**
     * Whether a read may join a branched or merged base's arms here: while sealing(), in no unit that refuses joins.
     */
    public static function joining(): bool
    {
        return self::sealing() && ! self::joinsRefused();
    }

    /**
     * Whether the innermost unit refuses joins: it reads a value, or a unit around it does.
     */
    public static function joinsRefused(): bool
    {
        $innermost = array_key_last(self::$frames);

        return $innermost !== null && self::$frames[$innermost]['refusesJoins'];
    }

    /**
     * Whether a unit reads at its floor here: while sealing(), where a read that rests says nothing was read whole
     * (KeyMarks::rests()), so no claim is made that a read of what it rests on as unread would not make.
     */
    public static function atFloor(): bool
    {
        $innermost = array_key_last(self::$frames);

        return $innermost !== null && self::$frames[$innermost]['floor'] && self::sealing();
    }

    /**
     * Whether the read under way is inside a unit that a unit at its floor reads, a helper's body as a rule. A claim
     * that leaves one may be dropped outside, which costs the unit around it all of its own, so a read here makes none
     * it need not.
     */
    public static function withinFloor(): bool
    {
        $innermost = array_key_last(self::$frames);

        return $innermost !== null && self::$frames[$innermost]['within'];
    }

    /**
     * Which of a unit's reads is under way (unit()), for a key that keeps an answer one gives apart from the others'.
     */
    public static function step(): string
    {
        return match (true) {
            self::joining() => '+',
            self::withinFloor() => '.',
            self::atFloor() => '_',
            default => '-',
        };
    }

    /**
     * A fresh id for a claim; a misuse outside a unit.
     */
    public static function seal(): int
    {
        if (self::$frames === []) {
            self::misuse('A seal was minted with no unit open.');
        }

        self::$stats['minted']++;
        self::$sealables++;

        return ++self::$lastSeal;
    }

    /**
     * A fresh id for an existing claim read again (a template's re-mint), registered in the innermost unit; null and
     * an orphan where none is open.
     */
    public static function remint(): ?int
    {
        if (self::$frames === []) {
            self::$stats['orphans']++;
            self::misuse('A template holding a seal was read with no unit open.');

            return null;
        }

        $seal = self::seal();
        self::register([$seal]);

        return $seal;
    }

    /**
     * As many fresh ids as asked, as remint() gives each; null where no unit is open.
     *
     * @return SealIds|null
     */
    public static function remintMany(int $count): ?array
    {
        $ids = [];

        for ($at = 0; $at < $count; $at++) {
            $id = self::remint();

            if ($id === null) {
                return null;
            }

            $ids[] = $id;
        }

        return $ids;
    }

    /**
     * One fresh id for a group of ids read again as one, unproven where one of them is; none for an empty group, and
     * null where no unit is open.
     *
     * @param  array<int, int>  $group
     * @return SealIds|null
     */
    public static function remintAs(array $group): ?array
    {
        $ids = self::remintMany($group === [] ? 0 : 1);

        if ($ids !== null && self::holdsUnproven($group)) {
            self::unproven($ids);
        }

        return $ids;
    }

    /**
     * Record that a merge() may renumber or overrule the key each id fills. Such a fill stands only where a value is
     * read once, with no join or guard beside it, so what it reads is never less than a read with neither.
     *
     * @param  array<int, int>  $seals
     */
    public static function unproven(array $seals): void
    {
        self::$unproven += array_fill_keys($seals, true);
    }

    /**
     * Whether any of these ids is unproven().
     *
     * @param  array<int, int>  $seals
     */
    public static function holdsUnproven(array $seals): bool
    {
        return self::$unproven !== [] && array_any($seals, static fn (int $seal): bool => isset(self::$unproven[$seal]));
    }

    /**
     * The ids given that are not unproven().
     *
     * @param  SealIds  $seals
     * @return SealIds
     */
    public static function proven(array $seals): array
    {
        return self::$unproven === []
            ? $seals
            : array_values(array_filter($seals, static fn (int $seal): bool => ! isset(self::$unproven[$seal])));
    }

    /**
     * Register an id no carrier holds in the innermost unit, so it falls back: a join whose arm was not read whole.
     * No discard site retires it (retire()); only that unit's fallback, or a reset, clears it.
     */
    public static function refuse(): void
    {
        $refusal = self::seal();
        self::register([$refusal]);
        self::$refused[$refusal] = true;
    }

    /**
     * Register ids the innermost unit must deliver on its result; orphans where none is open.
     *
     * @param  SealIds  $seals
     */
    public static function register(array $seals): void
    {
        if ($seals === []) {
            return;
        }

        $innermost = array_key_last(self::$frames);

        if ($innermost === null) {
            self::$stats['orphans'] += count($seals);
            self::misuse('A seal was registered with no unit open.');

            return;
        }

        foreach ($seals as $seal) {
            self::$frames[$innermost]['registered'][$seal] = true;
            self::$log[] = $seal;
            self::$standing[$seal] = true;
            self::$inRoot[$seal] = true;
            self::$stats['registered']++;
        }
    }

    /**
     * Retire ids no unit need deliver any longer, as a discarded read or a binding that takes the claim over does; a
     * refusal stands, so a caller that keeps a join's gate never publishes past the reader that refused it.
     *
     * @param  SealIds  $seals
     * @param  bool  $bound  retired at a binding, so seeing one on a unit result is a logic error
     */
    public static function retire(array $seals, bool $bound = false): void
    {
        foreach ($seals as $seal) {
            if (isset(self::$refused[$seal])) {
                continue;
            }

            if ($bound) {
                self::$bound[$seal] = true;
            }

            if (! isset(self::$standing[$seal])) {
                continue;
            }

            unset(self::$standing[$seal]);
            self::$stats['retired']++;

            foreach (array_keys(self::$frames) as $at) {
                unset(self::$frames[$at]['registered'][$seal]);
            }
        }
    }

    /**
     * Note that a read outside sealing would have minted a claim here, which flags every memo answer under way.
     */
    public static function noteSealable(): void
    {
        self::$sealables++;
    }

    /**
     * Note that a read met a base it may join, which one with joins refused reads otherwise.
     */
    public static function noteJoinable(): void
    {
        self::$joinables++;
    }

    /**
     * How often a read met a base it may join; a remembered answer compares two readings.
     */
    public static function joinables(): int
    {
        return self::$joinables;
    }

    /**
     * How many refusals stand, so a remembered read can tell it refused.
     */
    public static function refusals(): int
    {
        return count(self::$refused);
    }

    /**
     * How often a read noted it would have sealed, or minted a seal; a memo frame compares two readings.
     */
    public static function sealables(): int
    {
        return self::$sealables;
    }

    /**
     * How many reads this run has made past the cap; a memo frame compares two readings.
     */
    public static function capped(): int
    {
        return self::$stats['capped'];
    }

    /**
     * Whether any seal has been minted this run, so a memo answer may hold one.
     */
    public static function anyMinted(): bool
    {
        return self::$lastSeal > 0;
    }

    /**
     * Whether any id is already registered in the current publish root.
     *
     * @param  SealIds  $seals
     */
    public static function inRoot(array $seals): bool
    {
        return array_any($seals, static fn (int $seal): bool => isset(self::$inRoot[$seal]));
    }

    /**
     * The publish root under way, 0 outside every one.
     */
    public static function root(): int
    {
        return self::$root;
    }

    /**
     * Count one sealing computation of a memo key in this root; false once the key is past the cap.
     */
    public static function recompute(string $key): bool
    {
        $count = self::$recomputes[$key] = (self::$recomputes[$key] ?? 0) + 1;

        if ($count > self::$cap) {
            self::$stats['capped']++;

            return false;
        }

        $kind = self::$frames === [] ? '' : self::$frames[array_key_last(self::$frames)]['kind'];
        self::$stats['recomputed'][$kind] = (self::$stats['recomputed'][$kind] ?? 0) + 1;

        return true;
    }

    /**
     * Where the registration log stands, so since() and retireSince() read only what was registered after it.
     */
    public static function mark(): int
    {
        return count(self::$log);
    }

    /**
     * Retire every id registered since mark() gave $mark, as a read thrown away does.
     */
    public static function retireSince(int $mark): void
    {
        self::retire(array_slice(self::$log, $mark));
    }

    /**
     * Each id registered since mark() gave $mark and not retired since.
     *
     * @return SealIds
     */
    public static function since(int $mark): array
    {
        $since = array_filter(array_slice(self::$log, $mark), static fn (int $seal): bool => isset(self::$standing[$seal]));

        return array_values(array_unique($since));
    }

    /**
     * Run a read unit: it publishes its read only where every id registered in it arrives on the result. Otherwise it
     * reads again with joins refused, then at its floor, then unsealed, each attempt's warnings, drops, counts and memo
     * answers gone. Outside publishing() it is the read; inside unsealed() it is the unsealed read, and opens no frame.
     *
     * @template T
     *
     * @param  Closure(): T  $read
     * @param  Closure(T): SealIds  $sealsOf  the ids a result carries on its marks
     * @param  Closure(): T  $unsealedRead
     * @param  bool  $refusesJoins  whether the unit refuses joins from its first read, as one whose kind does
     * @return T
     */
    public static function unit(
        string $kind,
        Closure $read,
        Closure $sealsOf,
        Closure $unsealedRead,
        bool $refusesJoins = false,
    ): mixed {
        if (self::$publishing === 0) {
            return $read();
        }

        if (self::$unsealed > 0) {
            return $unsealedRead();
        }

        return self::sealedUnit($kind, $read, $sealsOf, $unsealedRead, $refusesJoins);
    }

    /**
     * Run a read unsealed: no claim is minted, and a unit inside it opens no frame.
     *
     * @template T
     *
     * @param  Closure(): T  $read
     * @return T
     */
    public static function unsealed(Closure $read): mixed
    {
        self::$unsealed++;

        try {
            return $read();
        } finally {
            self::$unsealed--;
        }
    }

    /**
     * Run a read whose claims reach no result: a unit that stands where a later write took each claim over, and reads
     * unsealed where one is left, so none fails the unit under way, save within a unit at its floor (withinFloor()),
     * where they do.
     *
     * @template T
     *
     * @param  Closure(): T  $read
     * @return T
     */
    public static function unclaimed(Closure $read): mixed
    {
        return self::withinFloor() ? $read() : self::unit(self::UNCLAIMED, $read, static fn (): array => [], $read);
    }

    /**
     * Run a read its caller declines where $stands does not take it, for what only a claim may have read: that read
     * alone is made again without it, joins first.
     *
     * @template T
     *
     * @param  Closure(): T  $read
     * @param  Closure(T): bool  $stands
     * @param  'joins'|'claims'  $for  what a declined read is made again for: the joins it may have made, or any claim
     * @return T
     */
    public static function declinable(Closure $read, Closure $stands, string $for = 'joins'): mixed
    {
        if ($for === 'joins' ? ! self::joining() : ! self::sealing()) {
            return $read();
        }

        $mark = self::mark();
        $asked = static function () use ($read, $stands, $for): mixed {
            $began = self::mark();
            $joinables = self::$joinables;
            $value = $read();
            // A gate that may join changes what is read with no id given; any other claim registers one.
            $claimed = (self::joining() && self::$joinables !== $joinables)
                || ($for === 'claims' && self::sealing() && self::mark() !== $began);

            if ($claimed && ! $stands($value)) {
                self::refuse();
            }

            return $value;
        };
        $claims = static fn (): array => array_values(
            array_filter(self::since($mark), static fn (int $seal): bool => ! isset(self::$refused[$seal])),
        );

        return self::unit('part', $asked, $claims, $asked);
    }

    /**
     * Run a read that mints no new claim, as a key-blind consumer's is: the unsealed reading at that position. A unit
     * inside it still opens its frame, which a re-mint registers in.
     *
     * @template T
     *
     * @param  Closure(): T  $read
     * @return T
     */
    public static function suspended(Closure $read): mixed
    {
        self::$suspended++;

        try {
            return $read();
        } finally {
            self::$suspended--;
        }
    }

    /**
     * Run a part of the root under way as a root of its own, as each page of an action is, so no claim it loses, or
     * recompute it spends, costs what is read beside it; outside publishing() it is the read.
     *
     * @template T
     *
     * @param  Closure(): T  $read
     * @param  int  $parts  as publishing() takes it: a page's render calls
     * @return T
     */
    public static function rooted(Closure $read, int $parts = 1): mixed
    {
        return self::$publishing === 0 ? $read() : self::publishing($read, $parts);
    }

    /**
     * Read what a new claim would publish, keeping the read only where $kept takes it: a declined read leaves no drop,
     * warning, count, seal or memo entry behind, as the unsealed read never reads it. Null where declined.
     *
     * @template T
     *
     * @param  Closure(): T  $read
     * @param  Closure(T): bool  $kept
     * @return T|null
     */
    public static function attempt(Closure $read, Closure $kept): mixed
    {
        $warnings = AnalysisWarnings::mark();
        $memo = self::$memo ?? resolve(AnalysisMemo::class);
        $generation = $memo->generation();
        $unread = UnreadSpreads::mark();
        $missed = MissedSelfReads::mark();
        $dropped = DroppedUnionArms::dropped();
        $answer = null;
        $value = DroppedUnionArms::provisional(
            $read,
            static function (mixed $value) use ($kept, $dropped, &$answer): bool {
                return $answer ??= DroppedUnionArms::dropped() === $dropped && $kept($value);
            },
        );

        if ($answer === false) {
            AnalysisWarnings::rollBackTo($warnings);
            $memo->evictSince($generation);
            UnreadSpreads::rollBackTo($unread);
            MissedSelfReads::rollBackTo($missed);

            return null;
        }

        return $value;
    }

    /**
     * What the run minted, registered, delivered and retired, and each unit kind's passes and fallbacks; joinless
     * counts the fallbacks that passed with joins refused and floored those that passed at the floor, the rest read
     * unsealed.
     *
     * @return SealStats
     */
    public static function stats(): array
    {
        return self::$stats;
    }

    /**
     * Let a misuse throw, as tests do, or do nothing, as a publish does.
     */
    public static function throwsOnMisuse(bool $throws): void
    {
        self::$throwsOnMisuse = $throws;
    }

    /**
     * Forget every seal, root and count, as a run starts.
     */
    public static function reset(): void
    {
        self::$publishing = 0;
        self::$root = 0;
        self::$roots = 0;
        self::$frames = [];
        self::$unsealed = 0;
        self::$suspended = 0;
        self::$lastSeal = 0;
        self::$log = [];
        self::$standing = [];
        self::$inRoot = [];
        self::$bound = [];
        self::$unproven = [];
        self::$refused = [];
        self::$recomputes = [];
        self::$cap = self::RECOMPUTE_CAP;
        self::$sealables = 0;
        self::$joinables = 0;
        self::$stats = self::NO_STATS;
        self::$memo = null;
    }

    /**
     * One sealed attempt at a unit. Where it fails, a unit that may join reads again with joins refused, keeping every
     * other claim, one that refuses them already at its floor, and one at its floor, or whose claims reach no result,
     * unsealed. A fill a merge() may void stands at a floor only where the whole unit is read as one within it.
     *
     * @template T
     *
     * @param  Closure(): T  $read
     * @param  Closure(T): SealIds  $sealsOf
     * @param  Closure(): T  $unsealedRead
     * @param  'joinless'|'floored'|null  $step  which re-read this is, whose pass the stat of that name counts
     * @param  bool  $within  whether the unit itself reads as one within a floor (withinFloor())
     * @return T
     */
    private static function sealedUnit(
        string $kind,
        Closure $read,
        Closure $sealsOf,
        Closure $unsealedRead,
        bool $refusesJoins,
        ?string $step = null,
        bool $within = false,
    ): mixed {
        $depth = count(self::$frames);
        $outer = array_key_last(self::$frames);
        self::$frames[] = [
            'kind' => $kind,
            'registered' => [],
            'refusesJoins' => $refusesJoins || isset(self::REFUSES_JOINS[$kind]) || self::joinsRefused(),
            'floor' => $step === 'floored' || ($outer !== null && self::$frames[$outer]['floor']),
            'within' => $within || ($outer !== null && self::$frames[$outer][isset(self::PARTS[$kind]) ? 'within' : 'floor']),
        ];
        $warnings = AnalysisWarnings::mark();
        $memo = self::$memo ?? resolve(AnalysisMemo::class);
        $generation = $memo->generation();
        $mark = self::mark();
        $unread = UnreadSpreads::mark();
        $missed = MissedSelfReads::mark();
        $joinables = self::$joinables;
        /** @var Throwable|null $thrown */
        $thrown = null;
        /** @var bool|null $delivers */
        $delivers = null;
        $unproven = false;

        try {
            $result = DroppedUnionArms::unitRead(
                static function () use ($read, &$thrown): mixed {
                    try {
                        return $read();
                    } catch (Throwable $caught) {
                        $thrown = $caught;

                        return null;
                    }
                },
                // A read that throws keeps its warnings, as it would outside a unit; with no id to find, the result is
                // never read, as reading an analysis's seals hashes its rows.
                static function (mixed $result) use ($sealsOf, $depth, $step, $within, &$thrown, &$delivers, &$unproven): bool {
                    if ($thrown !== null || $delivers !== null) {
                        return $thrown !== null || $delivers;
                    }

                    $registered = self::$frames[$depth]['registered'];
                    /** @var T $result */
                    $carried = $registered === [] && self::$bound === [] ? [] : $sealsOf($result);

                    $unproven = $step === 'floored' && ! $within && self::holdsUnproven(array_keys($registered));

                    return $delivers = self::delivers($registered, $carried) && ! $unproven;
                },
            );
        } finally {
            $frame = self::$frames[$depth];
            self::$frames = array_slice(self::$frames, 0, $depth);
        }

        if ($thrown !== null || $delivers === true) {
            self::handOn($frame);

            if ($thrown !== null) {
                throw $thrown;
            }

            self::$stats['passes'][$kind] = (self::$stats['passes'][$kind] ?? 0) + 1;

            if ($step !== null) {
                self::$stats[$step][$kind] = (self::$stats[$step][$kind] ?? 0) + 1;
            }

            /** @var T $result */
            return $result;
        }

        self::clearRefusalsSince($mark);
        self::retireSince($mark);
        $anchors = AnalysisWarnings::durableAnchors($warnings);
        AnalysisWarnings::rollBackTo($warnings);
        $memo->evictSince($generation);
        // What the failed read met is not what the read that stands meets, and a page or a `parent::` spread compares.
        UnreadSpreads::rollBackTo($unread);
        MissedSelfReads::rollBackTo($missed);

        if ($step === null) {
            self::$stats['fallbacks'][$kind] = (self::$stats['fallbacks'][$kind] ?? 0) + 1;
        }

        // Having met no base to join, a part would fail again with joins refused, on the cap of what is read beside it.
        $refusesJoins = $frame['refusesJoins'] || ($kind === 'part' && self::$joinables === $joinables);
        $reread = match (true) {
            $kind === self::UNCLAIMED => self::unsealed($unsealedRead),
            ! $refusesJoins => self::sealedUnit($kind, $read, $sealsOf, $unsealedRead, true, 'joinless'),
            ! $frame['floor'], $unproven => self::sealedUnit($kind, $read, $sealsOf, $unsealedRead, true, 'floored', $unproven),
            default => self::unsealed($unsealedRead),
        };
        AnalysisWarnings::reorder($warnings, $anchors);

        return $reread;
    }

    /**
     * Whether a result carries every id a unit registered; a misuse, and never, where it carries one a binding retired.
     *
     * @param  array<int, true>  $registered
     * @param  SealIds  $carried
     */
    private static function delivers(array $registered, array $carried): bool
    {
        $carries = array_flip($carried);

        if (self::$bound !== [] && array_intersect_key($carries, self::$bound) !== []) {
            self::misuse('A unit result holds a seal a binding retired.');

            return false;
        }

        return array_diff_key($registered, $carries) === [];
    }

    /**
     * Clear the refusals registered since mark() gave $mark, as a unit that falls back for them does, so they retire.
     */
    private static function clearRefusalsSince(int $mark): void
    {
        if (self::$refused === []) {
            return;
        }

        foreach (array_slice(self::$log, $mark) as $seal) {
            unset(self::$refused[$seal]);
        }
    }

    /**
     * Hand a passing unit's ids to the unit around it, or count them delivered at the root.
     *
     * @param  UnitFrame  $frame
     */
    private static function handOn(array $frame): void
    {
        $outer = array_key_last(self::$frames);

        if ($outer === null) {
            self::$stats['delivered'] += count($frame['registered']);

            return;
        }

        self::$frames[$outer]['registered'] += $frame['registered'];
    }

    /**
     * Put back the root state a nested publishing() set aside.
     *
     * @param  RootState  $state
     */
    private static function restore(array $state): void
    {
        self::$frames = $state['frames'];
        self::$root = $state['root'];
        self::$inRoot = $state['inRoot'];
        self::$recomputes = $state['recomputes'];
        self::$cap = $state['cap'];
        self::$memo = $state['memo'];
        self::$bound = $state['bound'];
        self::$refused = $state['refused'];
    }

    /**
     * Throw where misuse throws; a publish goes on, fail-closed.
     */
    private static function misuse(string $message): void
    {
        if (self::$throwsOnMisuse) {
            throw new LogicException($message);
        }
    }
}
