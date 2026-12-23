<?php

declare(strict_types=1);

namespace AbeTwoThree\LaravelTsPublish\Ast\Arrays\Read;

use AbeTwoThree\LaravelTsPublish\Ast\Analysis\MethodAnalysis;
use AbeTwoThree\LaravelTsPublish\Ast\Analysis\SealLedger;
use AbeTwoThree\LaravelTsPublish\Ast\Arrays\Shape\KeyPresence;
use AbeTwoThree\LaravelTsPublish\Ast\Arrays\Shape\MergeHold;
use AbeTwoThree\LaravelTsPublish\Ast\Arrays\Shape\SpreadClaims;
use AbeTwoThree\LaravelTsPublish\Ast\Contracts\ExpressionHandler;
use AbeTwoThree\LaravelTsPublish\Support\TsTypeShape;
use AbeTwoThree\LaravelTsPublish\Support\TypeStrings\PrintedKey;

/**
 * The mark an array literal's items give it, item by item in order, since a later item writes over an earlier one's
 * key, while a resource's filter() lifts a merge() over the keys after it. So an item's claims stand only where no
 * other may win over its keys. See docs/components/ast-engine.md § Key marks (May lift) and § Seal units (Owes).
 *
 * @phpstan-import-type ValueExpressionResult from ExpressionHandler
 * @phpstan-import-type SealIds from KeyMarks
 *
 * @internal
 */
final class LiteralMark
{
    /** Stands for every key a never-empty spread whose keys were not all read may hold. */
    private const string ANY_KEY = "\0*";

    /** Whether every key so far is spelled and every item complete. */
    private bool $complete = true;

    /** Whether a merge whose keys were not all read came before, which may win over any key after it. */
    private bool $mergedUnread = false;

    /** Whether an item before may hold any value under a key no name spells, so may win over a later merge's keys. */
    private bool $mergeBeats = false;

    /** @var list<string> what the merges before may hold under a key no name spells, only typed stores opening them */
    private array $mergeOpenTo = [];

    /** @var list<string>|null what the merges before may append under int keys, null for an append of no known type */
    private ?array $mergeAppends = [];

    /** @var SealIds the seals of each item under a spelled key */
    private array $keyed = [];

    /** @var SealIds the seals of each spread or merge since the last item that may write a key no name spells */
    private array $spread = [];

    /** @var SealIds the merges' share of the spread seals, which a later merge sending only typed values keeps */
    private array $mergeSeals = [];

    /** @var SealIds every seal an item laid under a key the literal or a spread in it spells, never a merge() item */
    private array $plain = [];

    /** @var SealIds each spread's or merge's owes, whatever later items write: only the stamp's own keys pay them */
    private array $owes = [];

    /** @var array<array-key, true> the keys the items so far spell */
    private array $names = [];

    /** Whether an item so far may write a key no name spells. */
    private bool $unnamed = false;

    /** What the items so far may hold of merge() items at an int key, which a filter() around a spread of it lifts. */
    private MergeHold $merges = MergeHold::None;

    /** @var array<array-key, true> the keys of each spread that holds a named merge(), each one it may lay */
    private array $mergedNames = [];

    /** Whether the items so far are complete only as something in one reads as whole (KeyMarks::rests()). */
    private bool $rests = false;

    /** Whether a spread or merge that rests came before, past which no fill a merge() may void stands. */
    private bool $restedOn = false;

    /** Whether an item before is or holds a merge() that may be empty (spreadClaims()). */
    private bool $renumbers = false;

    /** What the literal's plan says the item under way may claim (reaches()). */
    private SpreadClaims $planned = SpreadClaims::All;

    /** @var array<string, true>|null the keys of the never-empty spreads so far, null once an item may unsend one */
    private ?array $nonEmpty = null;

    /**
     * Start a literal's mark, where $liftsMerges says a resource's filter() lifts the merge() items its array holds.
     */
    public function __construct(private readonly bool $liftsMerges) {}

    /**
     * Whether an item came before that may hold any value under a key no name spells, so no claim a later merge makes
     * may stand; a merge open only to typed stores or appends leaves it standing, widened by mergedOpenTo() and
     * mergedAppends().
     */
    public function mayBeatLaterMerge(): bool
    {
        return $this->mergeBeats;
    }

    /**
     * The types the merges before may send under any key a later merge names, typed stores their only openness.
     *
     * @return list<string>
     */
    public function mergedOpenTo(): array
    {
        return $this->mergeOpenTo;
    }

    /**
     * The types the merges before may append under int keys, null where one appends a value of no known type.
     *
     * @return list<string>|null
     */
    public function mergedAppends(): ?array
    {
        return $this->mergeAppends;
    }

    /**
     * Take the next item, with what the literal's plan says it may claim (LiteralArms::claims()). None stands past a
     * spread that may hold a merge(), nor, where filter() may renumber its keys, any a value was bound with.
     */
    public function reaches(SpreadClaims $planned, bool $bound = false): void
    {
        $this->planned = $this->mergedUnread || ($bound && $this->renumbers) ? SpreadClaims::None : $planned;
    }

    /**
     * What a spread laid next may claim: what the plan says, but past an item that is or holds a merge() that may be
     * empty, where filter() may renumber its keys, no more than a read that rests on nothing makes, and nothing past
     * one that rests or was not read whole.
     *
     * @param  bool  $follows  whether the items stand after it, so one that lifts a merge() leaves it its claims
     */
    public function spreadClaims(bool $follows = false): SpreadClaims
    {
        if (! $this->renumbers) {
            return $this->planned;
        }

        $stands = $follows ? $this->complete && ! $this->rests : ! $this->mergedUnread && ! $this->restedOn;

        return SpreadClaims::least($this->planned, $stands ? SpreadClaims::Unrested : SpreadClaims::None);
    }

    /**
     * An item under a key the analysis names, as a literal or a constant it reads: it carries its value's seals, and
     * its owes while that value is paid.
     *
     * @param  ValueExpressionResult|MethodAnalysis  $value
     * @param  bool  $hidden  whether a constant that constant() hides spells the key, so what stands on it rests
     */
    public function keyed(string $name, array|MethodAnalysis $value, bool $hidden = false): void
    {
        if ($hidden && SealLedger::withinFloor()) {
            $this->writesAnyKey();

            return;
        }

        if ($hidden) {
            $this->restsOn(keysToo: true, blocks: false);
        }

        $this->names[$name] = true;

        if (is_numeric($name) || (is_array($value) && $value['optional'] && $this->proves($name))) {
            $this->nonEmpty = null;
        }
        $this->complete = $this->complete && KeyMarks::complete($value);
        $this->rests = $this->rests || KeyMarks::rests($value);
        // filter() sends a merged value over a key after the merge(), which the rows give this item's.
        $this->holds(is_numeric($name) || isset($this->mergedNames[$name]) ? MergeHold::Any : MergeHold::None);

        if (! $this->mergedUnread) {
            $delivered = $this->standing(KeyMarks::delivered($value));
            array_push($this->keyed, ...$delivered);
            array_push($this->plain, ...$delivered);
        }
    }

    /**
     * A spread: its seals stand while every later item is keyed or complete, as one not complete may write any key
     * before it. Where merges are lifted, a merge() item it may hold loses to the keys before it and wins over those
     * after it, so then only its plain seals stand past a key its read shows. Null for one no read reached.
     *
     * @param  ValueExpressionResult|MethodAnalysis|null  $read
     * @param  ValueExpressionResult|null  $classified  the plan's read of the same spread, whose claims it carries too
     */
    public function spread(array|MethodAnalysis|null $read, ?array $classified = null): void
    {
        $this->unpacked($read, $this->liftsMerges, true, $classified);
    }

    /**
     * A spread of a model's attributes, which holds no merge() item. Null for one no read reached.
     *
     * @param  ValueExpressionResult|MethodAnalysis|null  $read
     */
    public function attributesSpread(array|MethodAnalysis|null $read): void
    {
        $this->unpacked($read, false, false);
    }

    /**
     * A merge() laid where it stands: one not complete blocks the spreads before it, as a spread not read whole
     * does, and may win over any key after it; one open only to typed stores or appends keeps the merges' seals
     * before it, as it may fill only a key they leave out, which the analyzer widens. As a spread's, its own seals
     * stand unless an item before it may hold any value under a key it names. Null for one no read reached.
     *
     * @param  ValueExpressionResult|MethodAnalysis|null  $read
     * @param  list<string>|null  $openTo  the types it may hold under a key it does not name, [] for none;
     *                                     null where it may hold any value
     * @param  list<string>|null  $appends  the types it may append under int keys, null where one is unknown
     * @param  MergeHold  $merge  what the merge() is: Named where every array it may merge holds a key under a name
     */
    public function merged(
        array|MethodAnalysis|null $read,
        ?array $openTo = null,
        ?array $appends = [],
        MergeHold $merge = MergeHold::Any,
    ): void {
        $this->nonEmpty = null;
        $complete = $read !== null && KeyMarks::complete($read);
        $this->renumbers = $this->renumbers || $merge === MergeHold::Any;
        $this->holds($merge);
        // Taken before what the read rests on, which its own fills met where it was read.
        $seals = $read === null || $this->mergeBeats ? [] : $this->standing(KeyMarks::seals($read));

        if ($read !== null && KeyMarks::rests($read)) {
            $this->restsOn(keysToo: false, blocks: true);
        }

        if ($read !== null && $openTo !== null && ! $complete) {
            $this->complete = false;
            $this->spread = $this->mergeSeals;
        } elseif (! $complete) {
            $this->dropsSpreads();
        }

        array_push($this->spread, ...$seals);
        array_push($this->mergeSeals, ...$seals);

        if ($read !== null) {
            array_push($this->owes, ...KeyMarks::owes($read));
        }

        if ($complete) {
            return;
        }

        $this->mergedUnread = true;
        $this->mergeBeats = $this->mergeBeats || $openTo === null;
        $this->mergeOpenTo = array_values(array_unique([...$this->mergeOpenTo, ...($openTo ?? [])]));
        $this->mergeAppends = $this->mergeAppends === null || $appends === null
            ? null
            : array_values(array_unique([...$this->mergeAppends, ...$appends]));
    }

    /**
     * An item with no key: it appends past every key, so it writes over none, but no spread before it carries.
     * Where merges are lifted it may itself be a merge() item, which may win over any key after it.
     */
    public function unread(): void
    {
        $this->nonEmpty = null;
        $this->dropsSpreads();
        $this->holds(MergeHold::Any);
        $this->mergedUnread = $this->mergedUnread || $this->liftsMerges;
        $this->mergeBeats = $this->mergeBeats || $this->liftsMerges;
    }

    /**
     * An item that may write any key: a key the analysis cannot name, a signature key, or a spread not read whole.
     * Laravel sends it over a later merge's key, so it beats that merge.
     */
    public function writesAnyKey(): void
    {
        $this->nonEmpty = null;
        $this->dropsSpreads();
        $this->keyed = [];
        $this->unnamed = true;
        $this->mergeBeats = true;
        $this->holds(MergeHold::Any);
    }

    /**
     * Stamp the literal's analysis, once its rows are final, which decides whether the owes it carries are paid. It is
     * sure: a literal is an array that sends each key its rows call sure.
     */
    public function stamp(MethodAnalysis $analysis): void
    {
        KeyMarks::onAnalysis(
            $analysis,
            $this->complete,
            [...$this->keyed, ...$this->spread],
            plain: $this->plain,
            owes: $this->owes,
            armsPaid: $this->nonEmpty !== null,
            merges: $this->merges,
            unsure: false,
            rests: $this->rests,
        );
    }

    /**
     * The keys a read shows, null where its text does not list them.
     *
     * @param  ValueExpressionResult|MethodAnalysis  $read
     * @return array<array-key, true>|null
     */
    private static function shownBy(array|MethodAnalysis $read): ?array
    {
        if ($read instanceof MethodAnalysis) {
            return array_fill_keys(array_column($read->properties, 'name'), true);
        }

        $members = TsTypeShape::members($read['type']);
        $names = array_filter(array_map(
            static fn (array $member): ?string => PrintedKey::decode($member[0]),
            $members ?? [],
        ), is_string(...));

        return $members === null || count($names) !== count($members) ? null : array_fill_keys($names, true);
    }

    /**
     * A spread, whose merge() items this literal lifts where $mayMerge says so and its reads say it may hold one, and
     * which may bring one to a literal around this one where $holdsMerges says so.
     *
     * @param  ValueExpressionResult|MethodAnalysis|null  $read
     * @param  ValueExpressionResult|null  $classified
     */
    private function unpacked(
        array|MethodAnalysis|null $read,
        bool $mayMerge,
        bool $holdsMerges,
        ?array $classified = null,
    ): void {
        $within = SealLedger::withinFloor();
        // Within a floor the second read of a spread claims nothing, and any spread may lift a merge(), whatever its
        // read says, so no item after it passes a claim.
        $classified = $within ? null : $classified;
        $merges = MergeHold::most(KeyMarks::merges($read), $classified === null ? MergeHold::None : KeyMarks::merges($classified));
        $readLifts = $merges !== MergeHold::None;
        $lifts = $mayMerge && ($readLifts || $within);
        $keysRead = $read instanceof MethodAnalysis && KeyMarks::complete($read) ? $read : null;
        // A spread not read whole, one that may lift, or one that may leave a proven key unsent ends the proof.
        $kept = $keysRead === null || $readLifts || array_any(
            $keysRead->properties,
            fn (array $row): bool => $this->proves((string) $row['name']) && ! KeyPresence::ofRow($row)->isSure(),
        ) ? null : $this->nonEmpty;
        $proves = $read !== null && ! $readLifts && KeyMarks::neverEmpty($read);
        $this->holdsSpread($holdsMerges ? $merges : MergeHold::None, $read);

        // Where the read's text does not list its keys, any key before it may be one a merge() it holds loses to.
        // Within a floor no value's text is taken to list them.
        $shown = $read === null || ($within && is_array($read)) ? null : self::shownBy($read);
        $past = $this->unnamed || $this->names !== [];
        $named = $shown === null ? $past : array_intersect_key($shown, $this->names) !== [];
        $beaten = $lifts && ($this->unnamed || $named);
        $valuePast = $lifts && $past && is_array($read);

        if ($read === null || ! KeyMarks::complete($read)) {
            $this->writesAnyKey();
        } elseif ($shown === null) {
            $this->unnamed = true;
        } else {
            $this->names += $shown;
        }

        // A fill a merge() may void stands for one read of the value, never for a second beside it.
        $twice = $classified !== null && ! SealLedger::holdsUnproven(KeyMarks::seals($classified));
        $reads = $read === null ? [] : ($twice ? [$read, $classified] : [$read]);
        $reads = $this->spreadClaims() === SpreadClaims::None ? [] : $reads;
        // Taken before what the read rests on, which its own fills met where it was read.
        $seals = $this->standing(array_merge([], ...array_map(KeyMarks::seals(...), $reads)));
        $plain = $lifts ? $this->standing(array_merge([], ...array_map(KeyMarks::plainSeals(...), $reads))) : $seals;

        if ($read !== null && KeyMarks::rests($read)) {
            $this->restsOn(keysToo: true, blocks: $mayMerge);
        }

        // At a unit's floor nothing rests, yet a fill a merge() may void stands past no spread.
        $this->restedOn = $this->restedOn || ($mayMerge && SealLedger::atFloor());

        if (! $this->mergedUnread) {
            array_push($this->spread, ...match (true) {
                $beaten => $plain,
                // A fill a merge() may void can name a key never sent, so a value passes no merged one past a key.
                $valuePast => [...$plain, ...SealLedger::proven($seals)],
                default => $seals,
            });
            array_push($this->plain, ...$plain);
        }

        array_push($this->owes, ...array_merge([], ...array_map(KeyMarks::owes(...), $reads)));

        $this->mergedUnread = $this->mergedUnread || $lifts;
        $this->renumbers = $this->renumbers || ($lifts && $merges === MergeHold::Any);
        $this->nonEmpty = $proves ? [
            ...($kept ?? []),
            ...($keysRead === null
                ? [self::ANY_KEY => true]
                : array_fill_keys(array_map(strval(...), array_column($keysRead->properties, 'name')), true)),
        ] : $kept;
        // Not narrowed by the bit: that could change how a later merge() publishes.
        $this->mergeBeats = $this->mergeBeats || $mayMerge;
    }

    /**
     * Take in what an item may hold of merge() items at an int key.
     */
    private function holds(MergeHold $merges): void
    {
        $this->merges = MergeHold::most($this->merges, $merges);
    }

    /**
     * Take in what a spread may hold of merge() items: Any where a key a named one may lay stands in another item too,
     * as filter() keeps the value that comes first and the rows give the last.
     *
     * @param  ValueExpressionResult|MethodAnalysis|null  $read
     */
    private function holdsSpread(MergeHold $merges, array|MethodAnalysis|null $read): void
    {
        $this->holds($merges);

        if ($this->merges !== MergeHold::Named || ($merges === MergeHold::None && $this->mergedNames === [])) {
            return;
        }

        $names = $read === null ? null : self::shownBy($read);
        $beside = $merges === MergeHold::None ? $this->mergedNames : $this->names;

        if ($names === null || $this->unnamed || array_intersect_key($names, $beside) !== []) {
            $this->holds(MergeHold::Any);
        } elseif ($merges === MergeHold::Named) {
            $this->mergedNames += $names;
        }
    }

    /**
     * Whether a never-empty spread before may hold a key under this name.
     */
    private function proves(string $name): bool
    {
        return isset($this->nonEmpty[$name]) || isset($this->nonEmpty[self::ANY_KEY]);
    }

    /**
     * Take in an item that rests (KeyMarks::rests()): a read that rests on nothing leaves it unread, and so drops each
     * seal it may write over, so a fill a merge() may void is dropped here as well.
     *
     * @param  bool  $keysToo  whether it may write over a spelled key, as a merge() may not
     * @param  bool  $blocks  whether it may win over a later item's keys
     */
    private function restsOn(bool $keysToo, bool $blocks): void
    {
        $this->rests = true;
        $this->keyed = $keysToo ? SealLedger::proven($this->keyed) : $this->keyed;
        $this->spread = SealLedger::proven($this->spread);
        $this->mergeSeals = SealLedger::proven($this->mergeSeals);
        $this->restedOn = $this->restedOn || $blocks;
    }

    /**
     * The seals of an item that stand where it is, none a merge() may void past one that rests.
     *
     * @param  SealIds  $seals
     * @return SealIds
     */
    private function standing(array $seals): array
    {
        return $this->restedOn ? SealLedger::proven($seals) : $seals;
    }

    /**
     * Forget whether every key was read and the spreads' seals.
     */
    private function dropsSpreads(): void
    {
        $this->complete = false;
        $this->spread = [];
        $this->mergeSeals = [];
    }
}
