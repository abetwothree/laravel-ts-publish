<?php

declare(strict_types=1);

namespace AbeTwoThree\LaravelTsPublish\Ast\Arrays\Read;

use AbeTwoThree\LaravelTsPublish\Ast\Analysis\MethodAnalysis;
use AbeTwoThree\LaravelTsPublish\Ast\Analysis\SealLedger;
use AbeTwoThree\LaravelTsPublish\Ast\Arrays\Shape\HeldMerges;
use AbeTwoThree\LaravelTsPublish\Ast\Arrays\Shape\KeyMark;
use AbeTwoThree\LaravelTsPublish\Ast\Arrays\Shape\KeyPresence;
use AbeTwoThree\LaravelTsPublish\Ast\Contracts\ExpressionHandler;
use AbeTwoThree\LaravelTsPublish\Support\TsTypeShape;
use AbeTwoThree\LaravelTsPublish\Support\TypeStrings\IndexSignatureKey;
use AbeTwoThree\LaravelTsPublish\Support\TypeStrings\PrintedKey;
use AbeTwoThree\LaravelTsPublish\Support\TypeStrings\VisibleGaps;
use WeakMap;

/**
 * Stamps, reads, interns and joins the marks that say whether every key a value or an analysis may hold was read. A
 * mark is bound to its text: a value's to its type, an analysis's to a hash of its rows, so any change voids it.
 *
 * An owe says a read may be empty. Each stamp decides afresh whether it is paid, and only a paid owe is delivered.
 * Only the joins, copied() and the re-mints here, onValueAs(), and LiteralMark's spreads and merges, carry owes on; any
 * other mark made drops them, so their unit falls back.
 *
 * A mark's may-lift bit says whether the read may hold a merge() item a resource's filter() lifts; a mark made with no
 * word on it, and a read with no valid mark, may.
 *
 * @phpstan-import-type ValueExpressionResult from ExpressionHandler
 *
 * @phpstan-type SealIds = list<int>
 *
 * @internal
 */
final class KeyMarks
{
    /** A class or enum token as the engine prints one, which names a type whose keys its own definition reads. */
    private const string TOKEN = '/^[A-Z][A-Za-z0-9_]*(\.[A-Z][A-Za-z0-9_]*)*$/D';

    /** @var array<string, KeyMark> each mark made, by what it says */
    private static array $interned = [];

    /** @var array<string, bool> closedByText() of each text asked */
    private static array $closed = [];

    /** @var WeakMap<MethodAnalysis, KeyMark>|null each stamped analysis's mark */
    private static ?WeakMap $analyses = null;

    /**
     * The one mark that says this.
     *
     * @param  SealIds  $seals
     * @param  list<string>  $openTo
     * @param  SealIds  $plain  the seals under a key the value spells itself; any not among $seals are dropped
     * @param  SealIds  $owes
     * @param  bool  $paid  whether the read is never empty; false where it holds no owe
     * @param  bool  $mayLift  whether the read may hold a merge() item a resource's filter() lifts
     * @param  bool  $unsure  whether a key its rows call sure may still be missing, as where the read may be `null`
     * @param  HeldMerges  $merges  what the merge() items it is known to hold do to a key written after them
     */
    public static function mark(
        string $of,
        bool $complete,
        array $seals = [],
        array $openTo = [],
        array $plain = [],
        array $owes = [],
        bool $paid = false,
        bool $mayLift = true,
        bool $unsure = true,
        HeldMerges $merges = new HeldMerges,
    ): KeyMark {
        $seals = array_values(array_unique($seals));
        $openTo = array_values(array_unique($openTo));
        $plain = array_values(array_intersect($seals, $plain));
        sort($seals);
        sort($openTo);
        sort($plain);
        $key = $of."\0".($complete ? '1' : '0')."\0".implode(',', $seals)."\0".implode("\0", $openTo);
        $key .= "\1".implode(',', $plain);

        if ($owes === []) {
            $paid = false;
        } else {
            $owes = array_values(array_unique($owes));
            sort($owes);
            $key .= "\2".implode(',', $owes).($paid ? "\2" : '');
        }

        $key .= ($mayLift ? '' : "\3").($unsure ? '' : "\4").$merges->fingerprint();

        return self::$interned[$key] ??= new KeyMark(
            $of,
            $complete,
            $seals,
            $openTo,
            $plain,
            $owes,
            $paid,
            $mayLift,
            $unsure,
            $merges,
        );
    }

    /**
     * A value's mark while its type is still the text it was stamped for; null otherwise.
     *
     * @param  ValueExpressionResult  $value
     */
    public static function ofValue(array $value): ?KeyMark
    {
        $mark = $value['keyMark'] ?? null;

        return $mark !== null && $mark->of === $value['type'] ? $mark : null;
    }

    /**
     * The value stamped with a mark bound to its type, its owes paid where every arm of the type prints a key without
     * its `?`, or where $armsPaid says every arm of the join it is was never empty, and never where it is unsure.
     *
     * @param  ValueExpressionResult  $value
     * @param  SealIds  $seals
     * @param  list<string>  $openTo
     * @param  SealIds  $plain
     * @param  SealIds  $owes
     * @param  bool  $armsPaid  whether every arm of the join the value is was paid or held a key it always sends
     * @return ValueExpressionResult
     */
    public static function onValue(
        array $value,
        bool $complete,
        array $seals,
        array $openTo = [],
        array $plain = [],
        array $owes = [],
        bool $armsPaid = false,
        bool $mayLift = true,
        bool $unsure = true,
        HeldMerges $merges = new HeldMerges,
    ): array {
        $paid = $owes !== [] && ! $unsure && ($armsPaid || self::holdsRequiredKey($value));
        $mark = self::mark($value['type'], $complete, $seals, $openTo, $plain, $owes, $paid, $mayLift, $unsure, $merges);

        return [...$value, 'keyMark' => $mark];
    }

    /**
     * The value stamped with the claims of the read it was made from: that read's completeness, seals, plain seals,
     * owes, may-lift and unsure bits, paid as the caller decided from that read's own rows, never from the printed `?`,
     * and never where that read is unsure. With no read to take, an incomplete mark that holds no id.
     *
     * @param  ValueExpressionResult  $value
     * @return ValueExpressionResult
     */
    public static function onValueAs(array $value, ?KeyMark $from, bool $paid): array
    {
        $mark = $from === null
            ? self::mark($value['type'], false)
            : self::mark(
                $value['type'],
                $from->complete,
                $from->seals,
                [],
                $from->plain,
                $from->owes,
                $paid && ! $from->unsure,
                $from->mayLift,
                $from->unsure,
                $from->merges,
            );

        return [...$value, 'keyMark' => $mark];
    }

    /**
     * An analysis's mark while its rows and flags are still those it was stamped for; null otherwise.
     */
    public static function ofAnalysis(MethodAnalysis $analysis): ?KeyMark
    {
        if (self::$analyses === null || ! isset(self::$analyses[$analysis])) {
            return null;
        }

        $mark = self::$analyses[$analysis];

        return $mark->of === self::textOf($analysis) ? $mark : null;
    }

    /**
     * Stamp an analysis with a mark bound to its rows and flags as they stand, its owes paid where a row is a key it
     * always sends, or where $armsPaid says every arm of the join it is was never empty, and never where it is unsure.
     *
     * @param  SealIds  $seals
     * @param  list<string>  $openTo
     * @param  SealIds  $plain
     * @param  SealIds  $owes
     * @param  bool  $armsPaid  whether every arm of the join the analysis is was paid or held a key it always sends
     */
    public static function onAnalysis(
        MethodAnalysis $analysis,
        bool $complete,
        array $seals,
        array $openTo = [],
        array $plain = [],
        array $owes = [],
        bool $armsPaid = false,
        bool $mayLift = true,
        bool $unsure = true,
        HeldMerges $merges = new HeldMerges,
    ): void {
        $paid = $owes !== [] && ! $unsure && ($armsPaid || self::holdsRequiredKey($analysis));
        self::$analyses ??= new WeakMap;
        self::$analyses[$analysis] = self::mark(
            self::textOf($analysis),
            $complete,
            $seals,
            $openTo,
            $plain,
            $owes,
            $paid,
            $mayLift,
            $unsure,
            $merges,
        );
    }

    /**
     * Give a copy of an analysis the mark its original holds, which stays valid while the copy's rows are the same: its
     * owes and their paid bit with its seals, and its may-lift bit, as the copy carries them in place of the original.
     */
    public static function copied(MethodAnalysis $from, MethodAnalysis $to): void
    {
        if (self::$analyses !== null && isset(self::$analyses[$from])) {
            self::$analyses[$to] = self::$analyses[$from];
        }
    }

    /**
     * Give a copy of an analysis its original's mark as a read again carries it: the ids its read registered, each
     * group that travels together as one fresh id (its plain seals, its other seals, its owes, and those it does not
     * carry), registered in the innermost unit; the ids it carries from before, and every flag, stay. False, and no
     * mark, where an id is due and no unit is open.
     *
     * @param  SealIds  $registered  the ids the original's read registered
     */
    public static function rereadInto(MethodAnalysis $from, MethodAnalysis $to, array $registered): bool
    {
        $mark = self::ofAnalysis($from);
        $seals = $mark->seals ?? [];
        $plain = $mark->plain ?? [];
        $owes = $mark->owes ?? [];
        $plainIds = self::freshFor(array_intersect($plain, $registered));
        $sealIds = self::freshFor(array_intersect(array_diff($seals, $plain), $registered));
        $oweIds = self::freshFor(array_intersect($owes, $registered));
        $uncarried = self::freshFor(array_diff($registered, $seals, $owes));

        if ($plainIds === null || $sealIds === null || $oweIds === null || $uncarried === null) {
            return false;
        }

        if ($mark !== null) {
            self::$analyses ??= new WeakMap;
            self::$analyses[$to] = self::mark(
                $mark->of,
                $mark->complete,
                [...array_values(array_diff($seals, $registered)), ...$plainIds, ...$sealIds],
                $mark->openTo,
                [...array_values(array_diff($plain, $registered)), ...$plainIds],
                [...array_values(array_diff($owes, $registered)), ...$oweIds],
                $mark->paid,
                $mark->mayLift,
                $mark->unsure,
                $mark->merges,
            );
        }

        return true;
    }

    /**
     * The value with a template's mark, its seals re-minted as one fresh id and each owe as a fresh unpaid one, all
     * registered in the innermost open unit, as each read of a templated or captured claim is a carrier of its own
     * whatever sealing() says. The template's may-lift and unsure bits stay.
     *
     * @param  ValueExpressionResult  $value
     * @return ValueExpressionResult the value with the template's mark where it holds no seal and no owe; without a
     *                               mark where no unit is open to register the fresh ids in
     */
    public static function reminted(array $value, KeyMark $template): array
    {
        if ($template->seals === [] && $template->owes === []) {
            return [...$value, 'keyMark' => $template];
        }

        $seals = SealLedger::remintMany($template->seals === [] ? 0 : 1);
        $owes = $seals === null ? null : SealLedger::remintMany(count($template->owes));

        return $seals === null || $owes === null
            ? self::withoutMark($value)
            : [...$value, 'keyMark' => self::mark(
                $template->of,
                $template->complete,
                $seals,
                $template->openTo,
                owes: $owes,
                mayLift: $template->mayLift,
                unsure: $template->unsure,
                merges: $template->merges,
            )];
    }

    /**
     * Whether every key a read may hold was read: a valid complete mark says so, or, for a value, a text that names
     * every key it may hold.
     *
     * @param  ValueExpressionResult|MethodAnalysis  $read
     */
    public static function complete(array|MethodAnalysis $read): bool
    {
        if ($read instanceof MethodAnalysis) {
            return self::ofAnalysis($read)->complete ?? false;
        }

        return (self::ofValue($read)->complete ?? false) || self::closedByText($read['type']);
    }

    /**
     * The seals a read's valid mark holds, never its owes.
     *
     * @param  ValueExpressionResult|MethodAnalysis  $read
     * @return SealIds
     */
    public static function seals(array|MethodAnalysis $read): array
    {
        $mark = $read instanceof MethodAnalysis ? self::ofAnalysis($read) : self::ofValue($read);

        return $mark->seals ?? [];
    }

    /**
     * The seals a read's valid mark holds under a key the read spells itself, never under a merge() item it holds.
     *
     * @param  ValueExpressionResult|MethodAnalysis  $read
     * @return SealIds
     */
    public static function plainSeals(array|MethodAnalysis $read): array
    {
        $mark = $read instanceof MethodAnalysis ? self::ofAnalysis($read) : self::ofValue($read);

        return $mark->plain ?? [];
    }

    /**
     * The owes a read's valid mark holds, each an id that says the read may be empty.
     *
     * @param  ValueExpressionResult|MethodAnalysis  $read
     * @return SealIds
     */
    public static function owes(array|MethodAnalysis $read): array
    {
        $mark = $read instanceof MethodAnalysis ? self::ofAnalysis($read) : self::ofValue($read);

        return $mark->owes ?? [];
    }

    /**
     * Whether a read may hold a merge() item a resource's filter() lifts out of it: true where no read was reached or
     * it has no valid mark, as only a stamp that saw every item can say it holds none.
     *
     * @param  ValueExpressionResult|MethodAnalysis|null  $read
     */
    public static function mayLift(array|MethodAnalysis|null $read): bool
    {
        if ($read === null) {
            return true;
        }

        $mark = $read instanceof MethodAnalysis ? self::ofAnalysis($read) : self::ofValue($read);

        return $mark->mayLift ?? true;
    }

    /**
     * What the merge() items a read is known to hold do to a key written after them; none where it has no valid mark.
     *
     * @param  ValueExpressionResult|MethodAnalysis  $read
     */
    public static function merges(array|MethodAnalysis $read): HeldMerges
    {
        $mark = $read instanceof MethodAnalysis ? self::ofAnalysis($read) : self::ofValue($read);

        return $mark->merges ?? new HeldMerges;
    }

    /**
     * Whether a key a read's rows call sure may still be missing: true where it has no valid mark, as only a stamp
     * that knows the read is an array sending each such key can say otherwise.
     *
     * @param  ValueExpressionResult|MethodAnalysis  $read
     */
    public static function unsure(array|MethodAnalysis $read): bool
    {
        $mark = $read instanceof MethodAnalysis ? self::ofAnalysis($read) : self::ofValue($read);

        return $mark->unsure ?? true;
    }

    /**
     * Mark unsure, its owes unpaid, the read of a method that can end without a value: where that read is taken
     * whole, it may be `null` in place of its keys. Its rows stay as they are.
     */
    public static function unsured(MethodAnalysis $analysis): void
    {
        $mark = self::ofAnalysis($analysis);

        if ($mark !== null && ! $mark->unsure) {
            self::$analyses ??= new WeakMap;
            self::$analyses[$analysis] = self::mark(
                $mark->of,
                $mark->complete,
                $mark->seals,
                $mark->openTo,
                $mark->plain,
                $mark->owes,
                false,
                $mark->mayLift,
                merges: $mark->merges,
            );
        }
    }

    /**
     * The ids a read's valid mark delivers where it stands: its seals, and its owes while it is paid.
     *
     * @param  ValueExpressionResult|MethodAnalysis  $read
     * @return SealIds
     */
    public static function delivered(array|MethodAnalysis $read): array
    {
        return self::idsOf($read instanceof MethodAnalysis ? self::ofAnalysis($read) : self::ofValue($read), false);
    }

    /**
     * Whether a value's valid mark says anything: that it is complete, holds a seal or an owe, or names an unnamed
     * key's value.
     *
     * @param  ValueExpressionResult  $value
     */
    public static function claims(array $value): bool
    {
        $mark = self::ofValue($value);

        return $mark !== null && ($mark->complete || $mark->seals !== [] || $mark->owes !== [] || $mark->openTo !== []);
    }

    /**
     * Every seal and every owe, paid or not, a memo answer's valid marks hold: an analysis's, a value's, or each one's
     * inside an array of them. The memo records them, so a replay registers each where it is read again.
     *
     * @return SealIds
     */
    public static function sealsIn(mixed $answer): array
    {
        return self::idsIn($answer, true);
    }

    /**
     * The ids a unit's result delivers, read as sealsIn() reads them: every seal, and each owe only while its mark is
     * paid, so a result that may be empty fails a unit that owes for it.
     *
     * @return SealIds
     */
    public static function deliveredIn(mixed $answer): array
    {
        return self::idsIn($answer, false);
    }

    /**
     * The ids a spread's or a merge's unit passes on to the literal around it: every seal and every owe, paid or not,
     * as that literal's own stamp decides whether an owe is paid.
     *
     * @return SealIds
     */
    public static function passedIn(mixed $answer): array
    {
        return self::sealsIn($answer);
    }

    /**
     * Whether a type's text alone names every key it may hold: each top-level arm a scalar or literal, `null`, a class
     * or enum token, or a list of such. An object, a Record, `unknown` and a gap leave keys no text names.
     */
    public static function closedByText(string $type): bool
    {
        return self::$closed[$type] ??= self::closes($type);
    }

    /**
     * What a value's mark adds to its text for a memo key: whether it is complete where its text alone is not,
     * whether it holds a seal, whether it holds an owe and that owe is paid, whether it cannot lift a merge, whether
     * it is sure, what an unnamed key may hold, and the merges it holds; never the ids. Empty where it adds nothing.
     *
     * @param  ValueExpressionResult  $value
     */
    public static function fingerprint(array $value): string
    {
        $mark = self::ofValue($value);

        if ($mark === null) {
            return '';
        }

        $complete = $mark->complete && ! self::closedByText($value['type']);
        $owes = $mark->owes === [] ? '' : ($mark->paid ? 'p' : 'o');

        return ($complete ? 'c' : '').($mark->seals === [] ? '' : 's').$owes.($mark->mayLift ? '' : 'n')
            .($mark->unsure ? '' : 'r').($mark->openTo === [] ? '' : '>'.implode('|', $mark->openTo))
            .$mark->merges->fingerprint();
    }

    /**
     * The value without its mark.
     *
     * @param  ValueExpressionResult  $value
     * @return ValueExpressionResult
     */
    public static function withoutMark(array $value): array
    {
        unset($value['keyMark']);

        return $value;
    }

    /**
     * Stamp a join of branches complete, with the seals and the owes each branch holds, only where every own return was
     * read and every branch is complete; clear its mark otherwise, a single branch the join is itself included. Its
     * owes are paid where every branch is paid or holds a key it always sends, as the join's own rows may not, and it
     * may lift a merge, or be unsure, where any branch may.
     *
     * @param  list<MethodAnalysis>  $branches
     */
    public static function joined(array $branches, MethodAnalysis $join, bool $readsEveryReturn): void
    {
        $complete = $readsEveryReturn && $branches !== []
            && array_all($branches, static fn (MethodAnalysis $branch): bool => self::complete($branch));

        if (! $complete) {
            self::cleared($join);

            return;
        }

        $owes = array_merge(...array_map(self::owes(...), $branches));

        self::onAnalysis(
            $join,
            true,
            array_merge(...array_map(self::seals(...), $branches)),
            plain: array_merge(...array_map(self::plainSeals(...), $branches)),
            owes: $owes,
            armsPaid: $owes !== [] && array_all($branches, self::neverEmpty(...)),
            mayLift: array_any($branches, self::mayLift(...)),
            unsure: array_any($branches, self::unsure(...)),
            merges: HeldMerges::joined(...array_map(self::merges(...), $branches)),
        );
    }

    /**
     * Keep a lone branch's mark on the join it is, where every own return was read; clear it otherwise. One branch has
     * no sibling whose keys a claim could miss, so it need not be complete.
     */
    public static function keptAlone(MethodAnalysis $join, bool $readsEveryReturn): void
    {
        if (! $readsEveryReturn) {
            self::cleared($join);
        }
    }

    /**
     * Forget an analysis's mark.
     */
    public static function cleared(MethodAnalysis $analysis): void
    {
        if (self::$analyses !== null) {
            unset(self::$analyses[$analysis]);
        }
    }

    /**
     * A union of values marked as joined() marks a join: complete, with each arm's seals and owes, only where every own
     * return was read and every arm is complete, lifting or unsure where any arm may be; unmarked otherwise. A lone
     * return keeps its mark where every one was read.
     *
     * @param  list<ValueExpressionResult>  $arms
     * @param  ValueExpressionResult  $union
     * @return ValueExpressionResult
     */
    public static function joinedValues(array $arms, array $union, bool $readsEveryReturn): array
    {
        // A lone return keeps its own mark, as keptAlone() keeps a lone branch's.
        if (count($arms) === 1) {
            return $readsEveryReturn ? $union : self::withoutMark($union);
        }

        $complete = $readsEveryReturn && $arms !== []
            && array_all($arms, static fn (array $arm): bool => self::complete($arm));

        if (! $complete) {
            return self::withoutMark($union);
        }

        $owes = array_merge(...array_map(self::owes(...), $arms));

        return self::onValue(
            $union,
            true,
            array_merge(...array_map(self::seals(...), $arms)),
            plain: array_merge(...array_map(self::plainSeals(...), $arms)),
            owes: $owes,
            armsPaid: $owes !== [] && array_all($arms, self::neverEmpty(...)),
            mayLift: array_any($arms, self::mayLift(...)),
            unsure: array_any($arms, self::unsure(...)),
            merges: HeldMerges::joined(...array_map(self::merges(...), $arms)),
        );
    }

    /**
     * Forget every mark, as a run starts.
     */
    public static function reset(): void
    {
        self::$interned = [];
        self::$closed = [];
        self::$analyses = null;
    }

    /**
     * Whether a read is never empty, as a join's arm or a literal's spread: its valid mark is sure, and paid or holding
     * a key it always sends.
     *
     * @param  ValueExpressionResult|MethodAnalysis  $arm
     */
    public static function neverEmpty(array|MethodAnalysis $arm): bool
    {
        $mark = $arm instanceof MethodAnalysis ? self::ofAnalysis($arm) : self::ofValue($arm);

        return $mark !== null && ! $mark->unsure && ($mark->paid || self::holdsRequiredKey($arm));
    }

    /**
     * Whether a join of branches read an array that may be empty: not each branch holds a key, and no key is in every
     * one. A key whose value may be removed is still in the array.
     */
    public static function joinMayBeEmpty(MethodAnalysis $read): bool
    {
        return self::seals($read) !== [] && ! self::neverEmpty($read) && array_all(
            $read->writtenProperties(),
            static fn (array $row): bool => KeyPresence::ofRow($row)->mayBeUnset(),
        );
    }

    /**
     * One fresh id, registered in the innermost unit, for a group of ids a reread carries as one; none for an empty
     * group, and null where no unit is open.
     *
     * @param  array<int, int>  $group
     * @return SealIds|null
     */
    private static function freshFor(array $group): ?array
    {
        return SealLedger::remintMany($group === [] ? 0 : 1);
    }

    /**
     * Every seal a memo answer's valid marks hold, beside every owe where $everyOwe says so, else each paid one.
     *
     * @return SealIds
     */
    private static function idsIn(mixed $answer, bool $everyOwe): array
    {
        if ($answer instanceof MethodAnalysis) {
            return self::idsOf(self::ofAnalysis($answer), $everyOwe);
        }

        if (! is_array($answer)) {
            return [];
        }

        $mark = $answer['keyMark'] ?? null;

        if ($mark instanceof KeyMark) {
            return self::idsOf($mark->of === ($answer['type'] ?? null) ? $mark : null, $everyOwe);
        }

        $ids = [];

        foreach ($answer as $item) {
            if (is_array($item) || $item instanceof MethodAnalysis) {
                array_push($ids, ...self::idsIn($item, $everyOwe));
            }
        }

        return $ids;
    }

    /**
     * A mark's seals, beside its owes where it is paid or $everyOwe says to take them all.
     *
     * @return SealIds
     */
    private static function idsOf(?KeyMark $mark, bool $everyOwe): array
    {
        if ($mark === null) {
            return [];
        }

        return $mark->owes === [] || ! ($everyOwe || $mark->paid) ? $mark->seals : [...$mark->seals, ...$mark->owes];
    }

    /**
     * Whether a read always sends some key: a named row no path leaves unset or removes, or a key every arm of a
     * value's type prints without its `?`, which keyPresence never records facts for.
     *
     * @param  ValueExpressionResult|MethodAnalysis  $read
     */
    private static function holdsRequiredKey(array|MethodAnalysis $read): bool
    {
        if ($read instanceof MethodAnalysis) {
            return array_any(
                $read->properties,
                static fn (array $row): bool => KeyPresence::ofRow($row)->isSure()
                    && ! IndexSignatureKey::is($row['name']),
            );
        }

        $arms = TsTypeShape::splitTopLevel($read['type'], ['|']);

        return $arms !== [] && array_all($arms, static fn (string $arm): bool => array_any(
            TsTypeShape::members($arm) ?? [],
            static fn (array $member): bool => ! str_ends_with($member[0], '?')
                && PrintedKey::decode($member[0]) !== null,
        ));
    }

    /**
     * The text an analysis's mark is bound to: a hash of each row's name, type and presence, and of the flags that say
     * whether its keys were read. A row's presence decides whether an owe is paid, so a change to it alone voids it.
     */
    private static function textOf(MethodAnalysis $analysis): string
    {
        $text = ($analysis->readsCompletely ? '1' : '0').($analysis->holdsUnreadKeys ? '1' : '0')
            .($analysis->holdsUnnamedKeys ? '1' : '0');

        foreach ($analysis->properties as $property) {
            $text .= "\0".$property['name']."\1".$property['type']."\1".($property['optional'] ? '1' : '0')
                .(($property['absent'] ?? false) ? 'a' : '').(($property['removed'] ?? false) ? 'r' : '');
        }

        return hash('xxh128', $text);
    }

    /**
     * Whether each top-level arm of a type is closed by its text, as closedByText() reads one.
     */
    private static function closes(string $type): bool
    {
        if (VisibleGaps::holdsUntyped($type)) {
            return false;
        }

        $arms = TsTypeShape::splitTopLevel($type, ['|']);

        return $arms !== [] && array_all($arms, self::closedArm(...));
    }

    /**
     * Whether one union arm is closed by its text: a scalar or literal, `null`, a token, or a list of closed elements.
     */
    private static function closedArm(string $arm): bool
    {
        if (TsTypeShape::isWrapped($arm, '(', ')')) {
            return self::closes(trim(substr($arm, 1, -1)));
        }

        if ($arm !== '[]' && str_ends_with($arm, '[]')) {
            $element = TsTypeShape::elementType($arm);

            return $element !== null && self::closes($element);
        }

        return TsTypeShape::isScalar($arm) || preg_match(self::TOKEN, $arm) === 1
            || in_array($arm, ['null', 'never', 'undefined', VisibleGaps::DECLARED_NULL], true);
    }
}
