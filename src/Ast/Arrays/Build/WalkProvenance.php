<?php

declare(strict_types=1);

namespace AbeTwoThree\LaravelTsPublish\Ast\Arrays\Build;

use AbeTwoThree\LaravelTsPublish\Ast\Arrays\Shape\ArrayShape;
use AbeTwoThree\LaravelTsPublish\Ast\Arrays\Shape\ShapeKey;
use AbeTwoThree\LaravelTsPublish\Ast\Arrays\Shape\ShapeSignature;
use PhpParser\Node;

/**
 * What the walk could not read, the claims it made because nothing unread could touch a key, the keys whose held
 * value may itself hold a key no read named, and whether a write it kept may lay a merge() at an int key.
 *
 * Unlike a KeyMark's, the may-lift bit starts clear: the walk sees each write it keeps, so each that may lay an int key
 * sets it, as does a start no read names.
 *
 * @phpstan-type DoubtList = list<WalkDoubt>
 * @phpstan-type ClaimKeys = array<int, list<string>>
 * @phpstan-type OpenKeys = array<array-key, true>
 *
 * @internal
 */
final readonly class WalkProvenance
{
    /**
     * Hold a walk's doubts, the seals and owes it minted or took from a value it consumed, its open keys, the seals
     * plain in a value it consumed, and whether it may lift a merge.
     *
     * @param  DoubtList  $doubts
     * @param  ClaimKeys  $claims  each held id, a seal or an owe => the keys it stands on, `['*']` for the whole value
     * @param  list<int>  $minted  every id this walk minted, held or dropped
     * @param  list<int>  $inherited  every id that entered from a value the walk consumed, held or dropped
     * @param  list<int>  $carried  dropped ids a dropping statement may have read on, as it names the variable
     * @param  OpenKeys  $open  each key some path wrote a value to whose keys were not all read (KeyMarks::complete())
     * @param  list<int>  $owes  the inherited ids that say a value may be empty, held or dropped
     * @param  list<int>  $inheritedPlain  the inherited seals the value that brought them spells under a key of its own
     * @param  bool  $mayLift  whether a start or a write it kept may hold a merge() item at an int key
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
        public bool $mayLift = false,
    ) {}

    /**
     * A start no read can name: a Whole doubt sparing nothing, which may hold a merge() item at an int key.
     */
    public static function unknownStart(Node $site): self
    {
        return new self([new WalkDoubt($site, DoubtEffect::Whole)], mayLift: true);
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
     * The record with one more doubt.
     */
    public function doubted(WalkDoubt $doubt): self
    {
        return $this->with(new self([$doubt]));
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
     * An unconditional replacement: only sticky doubts outlive it, and no key stays open; every claim is dropped,
     * carried where $readsVar, and it may lift a merge only where $readsVar says the new value may keep one held.
     */
    public function replaced(bool $readsVar): self
    {
        $sticky = array_filter($this->doubts, static fn (WalkDoubt $doubt): bool => $doubt->sticky);

        return $this->dropping(array_values($sticky), [], $readsVar, [], $readsVar && $this->mayLift);
    }

    /**
     * The record that may lift a merge where it already may or $mayLift says a write or a value it took in may.
     */
    public function lifting(bool $mayLift): self
    {
        if (! $mayLift || $this->mayLift) {
            return $this;
        }

        return new self(
            $this->doubts, $this->claims, $this->minted, $this->inherited, $this->carried, $this->open, $this->owes,
            $this->inheritedPlain, true,
        );
    }

    /**
     * The record with a key some path wrote a value to whose keys were not all read.
     */
    public function opened(string $key): self
    {
        if (isset($this->open[$key])) {
            return $this;
        }

        $open = $this->open;
        $open[$key] = true;

        return new self(
            $this->doubts, $this->claims, $this->minted, $this->inherited, $this->carried, $open, $this->owes,
            $this->inheritedPlain, $this->mayLift,
        );
    }

    /**
     * One more seal, minted or inherited, tied to $key.
     */
    public function sealed(int $seal, string $key, bool $inherited): self
    {
        return $this->with(new self([], [$seal => [$key]], $inherited ? [] : [$seal], $inherited ? [$seal] : []));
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
            [],
            $keys === [] ? [] : array_fill_keys($ids, $keys),
            [],
            $ids,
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

        return new self(
            $doubts, $this->claims, $this->minted, $this->inherited, $this->carried, $this->open, $this->owes,
            $this->inheritedPlain, $this->mayLift,
        );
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
     * Whether a key a shape holds is open: some path wrote it a value whose keys were not all read.
     */
    public function opensAny(ArrayShape $held): bool
    {
        return $this->open !== [] && array_any(
            $held->entries,
            fn (ShapeKey|ShapeSignature $entry): bool => isset($this->open[$entry->writtenName()]),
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
     * the may-lift bit $mayLift gives, its own where none is given.
     *
     * @param  DoubtList  $doubts
     * @param  ClaimKeys  $claims
     * @param  OpenKeys  $open
     */
    private function dropping(array $doubts, array $claims, bool $readsVar, array $open, ?bool $mayLift = null): self
    {
        $dropped = $readsVar ? array_keys(array_diff_key($this->claims, $claims)) : [];
        $carried = [...$this->carried, ...$dropped];

        return new self(
            $doubts, $claims, $this->minted, $this->inherited, $carried, $open, $this->owes, $this->inheritedPlain,
            $mayLift ?? $this->mayLift,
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
            $doubts,
            $claims,
            array_values(array_unique([...$this->minted, ...$other->minted])),
            array_values(array_unique([...$this->inherited, ...$other->inherited])),
            array_values(array_unique([...$this->carried, ...$other->carried])),
            $this->open + $other->open,
            array_values(array_unique([...$this->owes, ...$other->owes])),
            array_values(array_unique([...$this->inheritedPlain, ...$other->inheritedPlain])),
            $this->mayLift || $other->mayLift,
        );
    }
}
