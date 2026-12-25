<?php

declare(strict_types=1);

namespace AbeTwoThree\LaravelTsPublish\Ast\Arrays\Build;

use AbeTwoThree\LaravelTsPublish\Ast\Arrays\Ops\ShapeWrites;
use AbeTwoThree\LaravelTsPublish\Ast\Arrays\Shape\ArrayShape;
use AbeTwoThree\LaravelTsPublish\Ast\Arrays\Shape\KeyPresence;
use AbeTwoThree\LaravelTsPublish\Ast\Arrays\Shape\KeyValue;
use AbeTwoThree\LaravelTsPublish\Ast\Arrays\Shape\MergeHold;
use AbeTwoThree\LaravelTsPublish\Ast\Arrays\Shape\ShapeKey;
use AbeTwoThree\LaravelTsPublish\Ast\Arrays\Shape\ShapeSignature;
use AbeTwoThree\LaravelTsPublish\Facades\TsTypeString;
use PhpParser\Node;

/**
 * What one path holds where it leaves the statements the walk goes on reading: at a `break`, a `continue` or an early
 * `return`, or past a write that may not run. What the walk claims further on must still say what that path sends.
 *
 * @phpstan-import-type Entry from ShapeWrites
 *
 * @internal
 */
final readonly class WalkExit
{
    /**
     * Hold where the path leaves, how many loops and `switch`es it leaves, and its keys beside what it could not read.
     *
     * @param  int  $levels  PHP_INT_MAX, less those already left, for a `return`
     * @param  array<string, WalkKeyState>  $paths  what the walk knows of each key's value that its type does not say
     */
    public function __construct(
        public Node $site,
        public int $levels,
        public ArrayShape $held,
        public array $paths,
        public WalkProvenance $provenance = new WalkProvenance,
    ) {}

    /**
     * The exits that go on past the loop or `switch` the walk has read, each with one fewer to leave.
     *
     * @param  list<self>  $exits
     * @return list<self>
     */
    public static function outward(array $exits): array
    {
        $further = array_filter($exits, static fn (self $exit): bool => $exit->levels > 1);

        return array_map(
            static fn (self $exit): self => $exit->leaving($exit->levels - 1, $exit->provenance),
            array_values($further),
        );
    }

    /**
     * The same path with another record, leaving as many loops and `switch`es as given.
     */
    public function leaving(int $levels, WalkProvenance $provenance): self
    {
        return new self($this->site, $levels, $this->held, $this->paths, $provenance);
    }

    /**
     * The path's record where the walk claims $claimed: what the path could not read, and a doubt on each key it holds
     * otherwise than claimed. The walk dropped that value, or that absence, for a write the path never ran. What the
     * path holds may lift a merge() where it is not merge-free.
     *
     * @param  array<string, WalkKeyState>  $paths  what the walk knows of each key there
     */
    public function within(ArrayShape $claimed, array $paths): WalkProvenance
    {
        // What the path holds is sent, whatever the walk holds where it goes on.
        $record = WalkProvenance::mergeFreeShape($this->held) ? $this->provenance : $this->provenance->merging(MergeHold::Any);

        if ($claimed === $this->held) {
            return $record;
        }

        $claims = self::byName($claimed);
        $held = self::byName($this->held);
        $doubts = [];

        foreach ($held as $entry) {
            $name = $entry->writtenName();
            $claim = $claims[$name] ?? null;

            if ($claim === null || ! self::admits($claim->value, $entry->value)
                || ! WalkKeyState::in($paths, $name, $claim->value->type())->admits(
                    WalkKeyState::in($this->paths, $name, $entry->value->type()),
                )) {
                $doubts[] = $entry instanceof ShapeSignature
                    ? new WalkDoubt($this->site, DoubtEffect::Whole)
                    : new WalkDoubt(
                        $this->site,
                        $claim === null ? DoubtEffect::Adds : DoubtEffect::Retypes,
                        $entry->name,
                        stored: $entry->value->type(),
                    );
            }
        }

        foreach ($claims as $name => $claim) {
            $presence = isset($held[$name]) ? ShapeWrites::presenceOf($held[$name]) : KeyPresence::missing();

            if ($claim instanceof ShapeKey && ! $claim->presence->admits($presence)) {
                $doubts[] = new WalkDoubt($this->site, DoubtEffect::Removes, $claim->name);
            }
        }

        return WalkProvenance::joined($record, new WalkProvenance($doubts));
    }

    /**
     * A shape's entries by the name each is written under, the last of a name winning.
     *
     * @return array<array-key, Entry>
     */
    private static function byName(ArrayShape $shape): array
    {
        $entries = [];

        foreach ($shape->entries as $entry) {
            $entries[$entry->writtenName()] = $entry;
        }

        return $entries;
    }

    /**
     * Whether a claimed type says each type a path holds, of the same classes where a name spells one.
     */
    private static function admits(KeyValue $claimed, KeyValue $held): bool
    {
        $arms = TsTypeString::splitTopLevelUnion($claimed->type());

        return ($claimed->type() === $held->type() || in_array('unknown', $arms, true)
            || array_diff(TsTypeString::splitTopLevelUnion($held->type()), $arms) === [])
            && ! KeyValue::spellAlike([$claimed, $held]);
    }
}
