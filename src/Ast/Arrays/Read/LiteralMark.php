<?php

declare(strict_types=1);

namespace AbeTwoThree\LaravelTsPublish\Ast\Arrays\Read;

use AbeTwoThree\LaravelTsPublish\Ast\Analysis\MethodAnalysis;
use AbeTwoThree\LaravelTsPublish\Ast\Arrays\Shape\HeldMerges;
use AbeTwoThree\LaravelTsPublish\Ast\Arrays\Shape\KeyPresence;
use AbeTwoThree\LaravelTsPublish\Ast\Contracts\ExpressionHandler;
use AbeTwoThree\LaravelTsPublish\Ast\Values\ObjectMembers;
use AbeTwoThree\LaravelTsPublish\Support\TypeStrings\IndexSignatureKey;

/**
 * The mark an array literal's items give it, item by item in order: complete where every key is spelled and every
 * item complete, and carrying each item's seals where no other item may write over the keys it claims.
 *
 * PHP lets a later item write over an earlier one's key; a resource's merge() is laid where it stands but keeps the
 * keys before it and wins over the keys after it, as its filter() unions them. That filter() lifts a merge() item a
 * spread holds too, though the spread's read shows its keys as the spread's own.
 *
 * A spread's or a merge's owes pass on unpaid, as only the literal's own keys, or a never-empty spread no later item
 * may unsend a key of, say whether it may be empty; a keyed value's owes are delivered as seals while that value is
 * paid, and dropped where it is not, so its unit falls back.
 *
 * Only an item at an int key can be a merge() a filter() around a spread of the literal lifts, so the literal's
 * may-lift bit is set by an item that may lay one, never by a value under a name, which lifts a merge inside it only.
 *
 * @phpstan-import-type ValueExpressionResult from ExpressionHandler
 * @phpstan-import-type SealIds from KeyMarks
 * @phpstan-import-type KeysBefore from HeldMerges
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

    /** @var array<string, true> the keys the items so far spell */
    private array $names = [];

    /** Whether an item so far may write a key no name spells. */
    private bool $unnamed = false;

    /** Whether an item so far may be a merge() item at an int key, which a filter() around a spread of it lifts. */
    private bool $mayLift = false;

    /** @var array<string, true>|null the keys of the never-empty spreads so far, null once an item may unsend one */
    private ?array $nonEmpty = null;

    /** @var KeysBefore each key the items so far lay, beside the merges, and whether every path lays it */
    private array $laid = [];

    /** Whether an item so far, no merge, may lay a key no read of it names. */
    private bool $laysAny = false;

    /** What the literal's own merge() items so far do to a key a later statement writes. */
    private HeldMerges $merges;

    /** What those its spreads hold do, by the keys no later item writes, as the literal reads a later item's value. */
    private HeldMerges $spreadMerges;

    /**
     * Start a literal's mark, where $liftsMerges says a resource's filter() lifts the merge() items its array holds.
     */
    public function __construct(private readonly bool $liftsMerges)
    {
        $this->merges = new HeldMerges;
        $this->spreadMerges = new HeldMerges;
    }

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
     * An item under a key the analysis names, as a literal or a constant it reads: it carries its value's seals, and
     * its owes while that value is paid.
     *
     * @param  ValueExpressionResult|MethodAnalysis  $value
     */
    public function keyed(string $name, array|MethodAnalysis $value): void
    {
        $this->names[$name] = true;
        $this->laid[$name] = true;
        $this->spreadMerges = $this->spreadMerges->without($name);

        if (is_numeric($name) || (is_array($value) && $value['optional'] && $this->proves($name))) {
            $this->nonEmpty = null;
        }
        $this->complete = $this->complete && KeyMarks::complete($value);
        $this->mayLift = $this->mayLift || is_numeric($name);

        if (! $this->mergedUnread) {
            $delivered = KeyMarks::delivered($value);
            array_push($this->keyed, ...$delivered);
            array_push($this->plain, ...$delivered);
        }
    }

    /**
     * A spread: its seals stand while every later item is keyed or complete; one not complete may write any key before
     * it. Where merges are lifted, a merge() item a read that may lift holds loses to the keys before it and wins over
     * those after it, so only its plain seals stand past a key its read shows, and no later item's do. Null for one no
     * read reached. $classified, where given, is the plan's read of the same spread, whose claims it carries too.
     *
     * @param  ValueExpressionResult|MethodAnalysis|null  $read
     * @param  ValueExpressionResult|null  $classified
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
     * @param  bool  $mayBeEmpty  whether a join of branches read an array it merges that may be empty
     */
    public function merged(
        array|MethodAnalysis|null $read,
        ?array $openTo = null,
        ?array $appends = [],
        bool $mayBeEmpty = false,
    ): void {
        $this->nonEmpty = null;
        $complete = $read !== null && KeyMarks::complete($read);
        $this->mayLift = true;

        if ($read instanceof MethodAnalysis && $this->liftsMerges) {
            $merges = HeldMerges::laid($read, $mayBeEmpty);
            $this->merges = $this->merges->with($merges->past($this->laid, $this->laysAny));
        }

        if ($read !== null && $openTo !== null && ! $complete) {
            $this->complete = false;
            $this->spread = $this->mergeSeals;
        } elseif (! $complete) {
            $this->dropsSpreads();
        }

        if ($read !== null && ! $this->mergeBeats) {
            $seals = KeyMarks::seals($read);
            array_push($this->spread, ...$seals);
            array_push($this->mergeSeals, ...$seals);
        }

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
        $this->mayLift = true;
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
        $this->laysAny = true;
        $this->mergeBeats = true;
        $this->mayLift = true;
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
            mayLift: $this->mayLift,
            unsure: false,
            merges: $this->merges->with($this->spreadMerges),
        );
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
        $readLifts = KeyMarks::mayLift($read) || ($classified !== null && KeyMarks::mayLift($classified));
        $lifts = $mayMerge && $readLifts;
        $keysRead = $read instanceof MethodAnalysis && KeyMarks::complete($read) ? $read : null;
        // A spread not read whole, one that may lift, or one that may leave a proven key unsent ends the proof.
        $kept = $keysRead === null || $readLifts || array_any(
            $keysRead->properties,
            fn (array $row): bool => $this->proves((string) $row['name']) && ! KeyPresence::ofRow($row)->isSure(),
        ) ? null : $this->nonEmpty;
        $proves = $read !== null && ! $readLifts && KeyMarks::neverEmpty($read);
        $this->mayLift = $this->mayLift || ($holdsMerges && $readLifts);
        // A value's read names no keys here, so any key before it may be one a merge() it holds loses to.
        $shown = $read instanceof MethodAnalysis ? array_column($read->properties, 'name') : null;
        $named = $shown === null ? $this->names !== [] : array_intersect_key(array_flip($shown), $this->names) !== [];
        $beaten = $lifts && ($this->unnamed || $named);

        if ($mayMerge && $read !== null) {
            $merges = KeyMarks::merges($read)->past($this->laid, $this->laysAny);
            $this->spreadMerges = $this->spreadMerges->with($merges);
        }

        $this->lays($read);

        if ($read === null || ! KeyMarks::complete($read)) {
            $this->writesAnyKey();
        } elseif ($shown === null) {
            $this->unnamed = true;
        } else {
            $this->names += array_fill_keys($shown, true);
        }

        $reads = $read === null ? [] : ($classified === null ? [$read] : [$read, $classified]);

        if ($reads !== [] && ! $this->mergedUnread) {
            $seals = array_merge(...array_map(KeyMarks::seals(...), $reads));
            $plain = $lifts ? array_merge(...array_map(KeyMarks::plainSeals(...), $reads)) : $seals;
            array_push($this->spread, ...($beaten ? $plain : $seals));
            array_push($this->plain, ...$plain);
        }

        array_push($this->owes, ...array_merge([], ...array_map(KeyMarks::owes(...), $reads)));

        $this->mergedUnread = $this->mergedUnread || $lifts;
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
     * Note the keys a spread lays, which stand before a later merge()'s.
     *
     * @param  ValueExpressionResult|MethodAnalysis|null  $read
     */
    private function lays(array|MethodAnalysis|null $read): void
    {
        if ($read instanceof MethodAnalysis) {
            foreach ($read->writtenProperties() as $row) {
                $this->laysKey((string) $row['name'], KeyPresence::ofRow($row));
            }

            return;
        }

        $members = $read === null ? null : ObjectMembers::writtenMembers($read);
        $this->laysAny = $this->laysAny || $members === null;

        foreach ($members ?? [] as [$name, $value]) {
            $this->laysKey((string) $name, KeyPresence::fromValue($value));
        }
    }

    /**
     * Note one key a spread lays: a removed value still holds its place, and a signature stands for any key.
     */
    private function laysKey(string $name, KeyPresence $presence): void
    {
        $this->laid[$name] = ($this->laid[$name] ?? false) || ! $presence->mayBeUnset();
        $this->laysAny = $this->laysAny || IndexSignatureKey::is($name);
    }

    /**
     * Whether a never-empty spread before may hold a key under this name.
     */
    private function proves(string $name): bool
    {
        return isset($this->nonEmpty[$name]) || isset($this->nonEmpty[self::ANY_KEY]);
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
