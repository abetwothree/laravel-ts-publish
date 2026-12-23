<?php

declare(strict_types=1);

namespace AbeTwoThree\LaravelTsPublish\Ast\Arrays\Build;

use AbeTwoThree\LaravelTsPublish\Ast\Analysis\SealLedger;
use AbeTwoThree\LaravelTsPublish\Ast\Arrays\Shape\ArrayShape;
use AbeTwoThree\LaravelTsPublish\Ast\Arrays\Shape\MergeHold;
use AbeTwoThree\LaravelTsPublish\Ast\Arrays\Shape\ShapeKey;
use AbeTwoThree\LaravelTsPublish\Ast\Arrays\Shape\ShapeSignature;
use AbeTwoThree\LaravelTsPublish\Support\TypeStrings\IndexSignatureKey;
use PhpParser\Node;

/**
 * What the walk could not read, the claims it made because nothing unread could touch a key, the keys whose value may
 * hold a key no read named, and what it may hold of merge() items. See docs/components/array-model.md for the record,
 * and docs/components/ast-engine.md § Key marks for what a merge() may be.
 *
 * @phpstan-type DoubtList = list<WalkDoubt>
 * @phpstan-type ClaimKeys = array<int, list<string>>
 * @phpstan-type OpenKeys = array<array-key, bool>
 * @phpstan-type MergedKeys = array<array-key, true>
 *
 * @internal
 */
final readonly class WalkProvenance
{
    /**
     * Hold a walk's doubts, the seals and owes it minted or took from a value it consumed, its open keys, the seals
     * plain in a value it consumed, and whether its start or such a value may hold a merge or miss a sure key.
     *
     * @param  DoubtList  $doubts
     * @param  ClaimKeys  $claims  each held id, a seal or an owe => the keys it stands on, `['*']` for the whole value
     * @param  list<int>  $minted  every id this walk minted, held or dropped
     * @param  list<int>  $inherited  every id that entered from a value the walk consumed, held or dropped
     * @param  list<int>  $carried  dropped ids a dropping statement may have read on, as it names the variable
     * @param  OpenKeys  $open  each key some path wrote a value to whose keys were not all read (KeyMarks::complete()),
     *                          false where every such value only rests on a guard or a join (KeyMarks::rests())
     * @param  list<int>  $owes  the inherited ids that say a value may be empty, held or dropped
     * @param  list<int>  $inheritedPlain  the inherited seals the value that brought them spells under a key of its own
     * @param  MergeHold  $valueMerges  what its start, a value it took in whole, or any path it took may hold of
     *                                  merge() items at an int key, as merging() folds each in; None for a record of
     *                                  doubts or claims alone, which merges() reads apart
     * @param  bool  $valueUnsure  whether its start or a value it took in whole may miss a key its rows call sure, as a
     *                             read that may be `null` does (KeyMarks::unsure())
     * @param  MergedKeys  $mergedKeys  the keys a named merge() it holds may lay
     * @param  bool  $rests  whether its start or such a value rests on a guard or a join (KeyMarks::rests())
     */
    public function __construct(
        public array $doubts = [],
        public array $claims = [],
        public array $minted = [],
        public array $inherited = [],
        public array $carried = [],
        public array $open = [],
        public array $owes = [],
        public array $inheritedPlain = [],
        public MergeHold $valueMerges = MergeHold::None,
        public bool $valueUnsure = false,
        public array $mergedKeys = [],
        public bool $rests = false,
    ) {}

    /**
     * A start no read can name: a Whole doubt sparing nothing, which may hold a merge() item at an int key and miss a
     * key it calls sure.
     */
    public static function unknownStart(Node $site): self
    {
        return new self(doubts: [new WalkDoubt($site, DoubtEffect::Whole)], valueMerges: MergeHold::Any, valueUnsure: true);
    }

    /**
     * Whether Laravel's filter() never lifts a merge() from a key: it is not numeric, as filter()'s `is_numeric()`
     * reads it, and not a signature, which may stand for such a key.
     */
    public static function mergeFreeKey(string $key): bool
    {
        return ! is_numeric($key) && ! IndexSignatureKey::is($key);
    }

    /**
     * Whether a write the walk could not read can lay no merge() item where filter() lifts one: it only takes keys
     * away, or it touches one merge-free key. Any other doubt, whatever write made it, may.
     */
    public static function mergeFreeDoubt(WalkDoubt $doubt): bool
    {
        return $doubt->effect === DoubtEffect::Removes || ($doubt->key !== null && self::mergeFreeKey($doubt->key));
    }

    /**
     * Whether what a path holds names every key it may hold, each merge-free: no list part, unnamed key, signature or
     * printed arm, and no numeric name. A merge() under a merge-free key is lifted inside that key's value only.
     */
    public static function mergeFreeShape(ArrayShape $held): bool
    {
        return $held->isSealed() && $held->arms === [] && array_all(
            $held->entries,
            static fn (ShapeKey|ShapeSignature $entry): bool => self::mergeFreeKey($entry->writtenName()),
        );
    }

    /**
     * Joined paths: every doubt of each, sparing what each path that holds it spares, the claims any path holds, and
     * the union of the rest.
     */
    public static function joined(self ...$records): self
    {
        $first = array_shift($records) ?? new self;

        return array_reduce($records, static fn (self $joined, self $record): self => $joined->with($record), $first);
    }

    /**
     * What the record says the walk's result may hold of merge() items at an int key: what its start or a value it took
     * in whole may, or any where a doubt is not merge-free. ArrayWalk::merges() adds what the walk holds.
     */
    public function merges(): MergeHold
    {
        return array_all($this->doubts, self::mergeFreeDoubt(...)) ? $this->valueMerges : MergeHold::Any;
    }

    /**
     * Whether a merge() the walk holds may renumber or overrule a value written to a key: none may, save one that may
     * be empty or a list, or a named one that may lay the key.
     */
    public function mayVoid(string $key): bool
    {
        return $this->valueMerges === MergeHold::Any
            || ($this->valueMerges === MergeHold::Named && isset($this->mergedKeys[$key]));
    }

    /**
     * Whether a shape it describes rests on a guard or a join: its start, a value it took in or one under a key does.
     */
    public function restsIn(ArrayShape $held): bool
    {
        return $this->rests || $this->opensAny($held, unread: false);
    }

    /**
     * Whether it holds a fill a merge() may void beside a value that rests on a guard or a join, where it may not
     * stand (KeyMarks::voids()).
     */
    public function voids(ArrayShape $held): bool
    {
        return $this->restsIn($held) && SealLedger::holdsUnproven(array_keys($this->claims));
    }

    /**
     * The record with one more doubt.
     */
    public function doubted(WalkDoubt $doubt): self
    {
        return $this->with(new self(doubts: [$doubt]));
    }

    /**
     * An unconditional write of $key: each doubt spares it, and it is no longer open; a claim stands on it no more,
     * and one left standing on no key is dropped, carried where $readsVar.
     */
    public function sparing(string $key, bool $readsVar): self
    {
        $open = $this->open;
        unset($open[$key]);
        $claims = [];

        foreach ($this->claims as $claim => $keys) {
            $left = in_array('*', $keys, true) ? $keys : array_values(array_diff($keys, [$key]));

            if ($left !== []) {
                $claims[$claim] = $left;
            }
        }

        return $this->dropping(
            array_map(static fn (WalkDoubt $doubt): WalkDoubt => $doubt->sparing($key), $this->doubts),
            $claims,
            $readsVar,
            $open,
        );
    }

    /**
     * An unconditional replacement: only sticky doubts outlive it, and no key stays open; every claim is dropped. Only
     * where $readsVar are the claims carried and what it says of merge() items, sure keys and what it rests on kept, as
     * the new value may keep them.
     */
    public function replaced(bool $readsVar): self
    {
        $sticky = array_filter($this->doubts, static fn (WalkDoubt $doubt): bool => $doubt->sticky);

        return $this->dropping(
            array_values($sticky),
            [],
            $readsVar,
            [],
            $readsVar ? $this : new self,
        );
    }

    /**
     * The record whose start or values may hold what they already may of merge() items, or what a start, a value or a
     * path it took in may, a named one laying any of $keys.
     *
     * @param  list<array-key>  $keys
     */
    public function merging(MergeHold $merges, array $keys = []): self
    {
        $named = $merges === MergeHold::Named ? array_diff_key(array_fill_keys($keys, true), $this->mergedKeys) : [];

        return $merges->value <= $this->valueMerges->value && $named === [] ? $this : $this->copy(
            valueMerges: MergeHold::most($this->valueMerges, $merges),
            mergedKeys: $this->mergedKeys + $named,
        );
    }

    /**
     * The record whose start or values rest on a guard or a join where they already do or $rests says a value does.
     */
    public function resting(bool $rests): self
    {
        return ! $rests || $this->rests ? $this : $this->copy(rests: true);
    }

    /**
     * The record whose start or values may miss a key their rows call sure where they already may or $unsure says a
     * start or a value it took in may.
     */
    public function unsuring(bool $unsure): self
    {
        return ! $unsure || $this->valueUnsure ? $this : $this->copy(valueUnsure: true);
    }

    /**
     * The record with a key some path wrote a value to whose keys were not all read, or, where not $unread, a value
     * that rests on a guard or a join.
     */
    public function opened(string $key, bool $unread = true): self
    {
        $open = $this->open;
        $open[$key] = $unread || ($open[$key] ?? false);

        return $open === $this->open ? $this : $this->copy(open: $open);
    }

    /**
     * One more seal, minted or inherited, tied to $key.
     */
    public function sealed(int $seal, string $key, bool $inherited): self
    {
        return $this->with(new self(
            claims: [$seal => [$key]],
            minted: $inherited ? [] : [$seal],
            inherited: $inherited ? [$seal] : [],
        ));
    }

    /**
     * The seals and owes of a value the walk consumed, inherited and tied to the keys it lays, `['*']` for the whole
     * value; laying none, they are dropped as they enter, so the walk's export retires them. Its seals among $plain
     * stay plain.
     *
     * @param  list<int>  $seals
     * @param  list<int>  $owes
     * @param  list<string>  $keys
     * @param  list<int>  $plain  the value's seals under a key it spells itself
     */
    public function inheriting(array $seals, array $owes, array $keys, array $plain = []): self
    {
        $ids = [...$seals, ...$owes];

        if ($ids === []) {
            return $this;
        }

        return $this->with(new self(
            claims: $keys === [] ? [] : array_fill_keys($ids, $keys),
            inherited: $ids,
            owes: $owes,
            inheritedPlain: array_values(array_intersect($plain, $seals)),
        ));
    }

    /**
     * The record of a body that may run again: a doubt of $start, what the walk had recorded before the body, stays,
     * and any other spares only the keys each pass starts from, as it may write again past the keys a pass took.
     *
     * @param  list<string>  $certain
     */
    public function repeating(self $start, array $certain): self
    {
        $doubts = array_map(
            static fn (WalkDoubt $doubt): WalkDoubt => array_any($start->doubts, $doubt->repeats(...))
                ? $doubt
                : $doubt->sparingOnly(array_values(array_intersect($doubt->spares, $certain))),
            $this->doubts,
        );

        return $this->copy(doubts: $doubts);
    }

    /**
     * The held ids that are seals, for the walk's export to carry.
     *
     * @return list<int>
     */
    public function heldSeals(): array
    {
        return array_values(array_diff(array_keys($this->claims), $this->owes));
    }

    /**
     * The held ids that are owes, for the walk's export to carry unpaid.
     *
     * @return list<int>
     */
    public function heldOwes(): array
    {
        return array_values(array_intersect(array_keys($this->claims), $this->owes));
    }

    /**
     * Whether it holds a claim, a seal or an owe, that a value it consumed brought, save a fill a merge() may void.
     */
    public function inherits(): bool
    {
        return array_any(
            array_diff(array_keys($this->claims), $this->minted),
            static fn (int $claim): bool => ! SealLedger::holdsUnproven([$claim]),
        );
    }

    /**
     * The held seals the walk minted, each on a key a `??=` filled.
     *
     * @return list<int>
     */
    public function heldFills(): array
    {
        return array_values(array_intersect(array_keys($this->claims), $this->minted));
    }

    /**
     * The held seals under a key the walk's value spells itself: those it minted on a key of its own, and those plain
     * in a value it consumed.
     *
     * @return list<int>
     */
    public function plain(): array
    {
        $onKeys = array_keys(array_filter($this->claims, static fn (array $keys): bool => ! in_array('*', $keys, true)));
        $taken = array_intersect(array_keys($this->claims), $this->inheritedPlain);

        return array_values(array_unique([...array_intersect($onKeys, $this->minted), ...$taken]));
    }

    /**
     * The ids to register where the walk's result leaves it: the minted ones held or carried.
     *
     * @return list<int>
     */
    public function toRegister(): array
    {
        return array_values(array_filter($this->minted, $this->stands(...)));
    }

    /**
     * The inherited ids to retire where the walk's result leaves it: those every path dropped and none carried.
     *
     * @return list<int>
     */
    public function toRetire(): array
    {
        return array_values(array_filter($this->inherited, fn (int $claim): bool => ! $this->stands($claim)));
    }

    /**
     * The doubts that may touch a key.
     *
     * @return DoubtList
     */
    public function doubtsOn(string $key): array
    {
        return array_values(array_filter($this->doubts, static fn (WalkDoubt $doubt): bool => $doubt->covers($key)));
    }

    /**
     * Whether a doubt of one of the effects given may touch a key.
     */
    public function doubts(string $key, DoubtEffect ...$effects): bool
    {
        return array_any($this->doubtsOn($key), static fn (WalkDoubt $doubt): bool => in_array($doubt->effect, $effects, true));
    }

    /**
     * The keys a shape holds on every path that no doubt says a write may have taken.
     *
     * @return list<string>
     */
    public function certainKeys(ArrayShape $held): array
    {
        $certain = [];

        foreach ($held->entries as $entry) {
            if ($entry instanceof ShapeKey && $entry->presence->isSure()
                && ! $this->doubts($entry->name, DoubtEffect::Removes, DoubtEffect::Whole)) {
                $certain[] = $entry->name;
            }
        }

        return $certain;
    }

    /**
     * Whether no doubt remains.
     */
    public function complete(): bool
    {
        return $this->doubts === [];
    }

    /**
     * Whether a key a shape holds is open, as opened() is told: unread, or resting where not $unread.
     */
    public function opensAny(ArrayShape $held, bool $unread = true): bool
    {
        return $this->open !== [] && array_any(
            $held->entries,
            fn (ShapeKey|ShapeSignature $entry): bool => ($this->open[$entry->writtenName()] ?? null) === $unread,
        );
    }

    /**
     * Whether a claim is held, or was dropped by a statement that may have read it on.
     */
    private function stands(int $claim): bool
    {
        return isset($this->claims[$claim]) || in_array($claim, $this->carried, true);
    }

    /**
     * The record with other doubts, fewer claims and other open keys, the dropped claims carried where $readsVar, and
     * what $values says of the values it took in, its own where none is given.
     *
     * @param  DoubtList  $doubts
     * @param  ClaimKeys  $claims
     * @param  OpenKeys  $open
     */
    private function dropping(
        array $doubts,
        array $claims,
        bool $readsVar,
        array $open,
        ?self $values = null,
    ): self {
        $dropped = $readsVar ? array_keys(array_diff_key($this->claims, $claims)) : [];

        return $this->copy(
            doubts: $doubts,
            claims: $claims,
            carried: [...$this->carried, ...$dropped],
            open: $open,
            valueMerges: $values?->merges(),
            valueUnsure: $values?->valueUnsure,
            mergedKeys: $values?->mergedKeys,
            rests: $values?->rests,
        );
    }

    /**
     * This record with the fields given, every other kept as it is.
     *
     * @param  DoubtList|null  $doubts
     * @param  ClaimKeys|null  $claims
     * @param  list<int>|null  $carried
     * @param  OpenKeys|null  $open
     * @param  MergedKeys|null  $mergedKeys
     */
    private function copy(
        ?array $doubts = null,
        ?array $claims = null,
        ?array $carried = null,
        ?array $open = null,
        ?MergeHold $valueMerges = null,
        ?bool $valueUnsure = null,
        ?array $mergedKeys = null,
        ?bool $rests = null,
    ): self {
        return new self(
            doubts: $doubts ?? $this->doubts,
            claims: $claims ?? $this->claims,
            minted: $this->minted,
            inherited: $this->inherited,
            carried: $carried ?? $this->carried,
            open: $open ?? $this->open,
            owes: $this->owes,
            inheritedPlain: $this->inheritedPlain,
            valueMerges: $valueMerges ?? $this->valueMerges,
            valueUnsure: $valueUnsure ?? $this->valueUnsure,
            mergedKeys: $mergedKeys ?? $this->mergedKeys,
            rests: $rests ?? $this->rests,
        );
    }

    /**
     * This record joined with another path's.
     */
    private function with(self $other): self
    {
        if ($other === $this) {
            return $this;
        }

        $doubts = $this->doubts;

        foreach ($other->doubts as $doubt) {
            $at = array_find_key($doubts, $doubt->repeats(...));

            if ($at === null) {
                $doubts[] = $doubt;
            } else {
                $doubts[$at] = $doubt->sparingOnly(array_values(array_intersect($doubts[$at]->spares, $doubt->spares)));
            }
        }

        $claims = $this->claims;

        // A claim held on two paths stands on each key either path ties it to, and on the whole value where one does.
        foreach ($other->claims as $claim => $keys) {
            $both = array_values(array_unique([...$claims[$claim] ?? [], ...$keys]));
            $claims[$claim] = in_array('*', $both, true) ? ['*'] : $both;
        }

        return new self(
            doubts: $doubts,
            claims: $claims,
            minted: array_values(array_unique([...$this->minted, ...$other->minted])),
            inherited: array_values(array_unique([...$this->inherited, ...$other->inherited])),
            carried: array_values(array_unique([...$this->carried, ...$other->carried])),
            open: array_filter($other->open) + $this->open + $other->open,
            owes: array_values(array_unique([...$this->owes, ...$other->owes])),
            inheritedPlain: array_values(array_unique([...$this->inheritedPlain, ...$other->inheritedPlain])),
            valueMerges: MergeHold::most($this->valueMerges, $other->valueMerges),
            valueUnsure: $this->valueUnsure || $other->valueUnsure,
            mergedKeys: $this->mergedKeys + $other->mergedKeys,
            rests: $this->rests || $other->rests,
        );
    }
}
