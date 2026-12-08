<?php

declare(strict_types=1);

namespace AbeTwoThree\LaravelTsPublish\Tests\Fixtures\DroppedArmsCorpus;

use AbeTwoThree\LaravelTsPublish\Tests\Fixtures\ValueObjects\ConditionableBox;
use Illuminate\Http\Request;
use Workbench\App\Models\Post;
use Workbench\App\Support\Opaque;

/**
 * A resource whose returns, and the helpers and closures it reads, hold a value no rule types beside a typed one, whole
 * or one level down where a typed value covers it: the joins leave each out at `return-join`, `method-return` and
 * `closure-union`, which no workbench key reaches. A value no typed one covers, or covers only by narrowing a typed
 * leaf, a list beside an empty one, a lone `null` or `[]`, and a key the `@return` types, which it fills where the
 * returns leave it vague, stay as they were. So do a covering row that requires a key the other lacks, one that
 * requires a key the other may leave out, a helper's covered row read under a `@var` or a `@return` key, whether the
 * key is written here, spread from a helper or returned by one whole, and a spread no key of which is read; a `when()`
 * on a value object reads the covered row as the join does. A key named like a declared one, nested in a helper's
 * literal, reads under no declaration, and a map that admits a covered row whole keeps it.
 *
 * @mixin Post
 */
final class JoinDropResource extends JoinDropBase
{
    /** @return array{declared: list<int>|string, again: array<string, mixed>} */
    public function toArray(Request $request): array
    {
        $m = ['a' => 1];
        $m['k'] = Opaque::value($this->title);
        /** @var array{k: int} $tagged */
        $tagged = $this->emptyOrUntyped();
        /** @var array{k: int|string} $wide */
        $wide = $this->covered();

        if ($this->id > 1) {
            return [
                ...$m,
                'row' => $m,
                'kept' => $m,
                'lone' => null,
                'helper' => $this->helper(),
                'covered' => $this->covered(),
                'rows' => $this->rows(),
                'declared' => Opaque::value($this->title),
                'leaf' => ['a' => $this->title, 'k' => Opaque::value($this->title)],
                'author' => ['u' => Post::query()->first(), 'k' => Opaque::value($this->title)],
                'listed' => [Opaque::value($this->title)],
                'emptied' => [],
                'tagged' => $tagged,
                'empty' => $this->emptyOrUntyped(),
                'extra' => ['k' => Opaque::value($this->title)],
                'meta' => ['id' => 1, 'meta' => $this->when($this->id > 3, ['by' => $this->title, 'raw' => Opaque::value($this->title)])],
                'wide' => $wide,
                'again' => $this->covered(),
                'relayed' => [...parent::relayed()],
                'box' => new ConditionableBox()->when($this->id > 3, fn () => $this->covered(), fn () => ['k' => 2]),
            ];
        }

        return [
            'k' => 1,
            'row' => ['a' => 2, 'k' => 3],
            'kept' => ['k' => 4],
            'lone' => Opaque::value($this->title),
            'helper' => $this->helper(),
            'covered' => $this->covered(),
            'rows' => $this->rows(),
            'declared' => [1, 2],
            'leaf' => ['a' => 1, 'k' => 2],
            'author' => ['u' => null, 'k' => 3],
            'listed' => [],
            'emptied' => Opaque::value($this->title),
            'tagged' => $tagged,
            'empty' => $this->emptyOrUntyped(),
            'extra' => ['k' => 1, 'z' => 'y'],
            'meta' => ['id' => 2, 'meta' => ['by' => 'x', 'raw' => 1]],
            'wide' => $wide,
            'again' => $this->covered(),
            'relayed' => [...parent::relayed()],
            'box' => new ConditionableBox()->when($this->id > 3, fn () => $this->covered(), fn () => ['k' => 2]),
        ];
    }

    /**
     * A helper's key spread at this level, which the `@return` types with a member that tells little.
     *
     * @return array{s: int, again: array<string, mixed>}
     */
    public function spreadDeclared(): array
    {
        return ['s' => 0, ...$this->againPart()];
    }

    /**
     * A helper's whole return, whose key the `@return` types with a member that tells little.
     *
     * @return array{s: int, again: array<string, mixed>}
     */
    public function wholeDeclared(): array
    {
        return $this->againWhole();
    }

    /**
     * A helper's key holding a key named like one the `@return` declares, which no declaration reaches.
     *
     * @return array{s: int, again: array<string, mixed>}
     */
    public function nestedAgain(): array
    {
        return ['s' => 0, ...$this->nestedPart()];
    }

    /**
     * A helper's row whose `k` no rule types beside a map that admits it whole and a typed row.
     */
    public function keptByMap(): array
    {
        return ['row' => $this->rowOrMap()];
    }

    /**
     * A parent helper's value spread at the top level, which no rule reads whole, so it adds no key.
     */
    public function parentTwoReturns(): array
    {
        return [...parent::twoReturns(), 'b' => 1];
    }

    /**
     * A parent helper's row spread beside the model's attributes at the top level, which adds no key.
     */
    public function parentAttributes(): array
    {
        return [...parent::withAttributes(), 'b' => 1];
    }

    /**
     * A local whose `k` no rule types, spread through a ternary whose other arm is empty, beside a typed return.
     */
    public function placeholderSpread(): array
    {
        if ($this->id > 1) {
            $m = ['a' => 1];
            $m['k'] = Opaque::value($this->title);

            return ['s' => 0, ...($this->id > 2 ? $m : [])];
        }

        return ['s' => 1, 'k' => 1];
    }

    /**
     * A helper's two keys, each holding a value no rule types, spread beside a typed return.
     */
    public function bothKeys(): array
    {
        if ($this->id > 2) {
            return ['s' => 0, ...$this->untypedPair()];
        }

        return ['s' => 1, 'a' => 1, 'b' => 2];
    }

    /**
     * The same two keys under a `@return` that types `a` with a member that tells little.
     *
     * @return array{s: int, a: mixed}
     */
    public function bothKeysOneVague(): array
    {
        if ($this->id > 2) {
            return ['s' => 0, ...$this->untypedPair()];
        }

        return ['s' => 1, 'a' => 1, 'b' => 2];
    }

    /**
     * Values no rule types beside values holding only `null` and empty lists, whole or one level down or deeper.
     */
    public function placeholderLeaves(): array
    {
        if ($this->id > 2) {
            return [
                'row' => ['a' => Opaque::value($this->title)],
                'deep' => ['a' => Opaque::value($this->title)],
                'whole' => Opaque::value($this->title),
                'typed' => ['a' => Opaque::value($this->title)],
                'helper' => $this->nullRow(),
            ];
        }

        return [
            'row' => ['a' => ['k' => null]],
            'deep' => ['a' => ['b' => ['k' => null, 'm' => []]]],
            'whole' => ['k' => null],
            'typed' => ['a' => ['k' => null, 'n' => 1]],
            'helper' => $this->nullRow(),
        ];
    }

    /**
     * A value no rule types, or a typed row.
     */
    private function helper(): array
    {
        if ($this->id > 2) {
            return Opaque::value($this->title);
        }

        return ['k' => 1];
    }

    /**
     * A row whose `k` no rule types, or a typed one.
     */
    private function covered(): array
    {
        if ($this->id > 2) {
            $row = ['k' => Opaque::value($this->title)];

            return $row;
        }

        return ['k' => 1];
    }

    /**
     * Rows whose closure returns one whose `k` no rule types, or a typed one.
     */
    private function rows(): array
    {
        return collect([1, 2])->map(function (int $i) {
            if ($i > 1) {
                return ['row' => ['k' => Opaque::value($i)]];
            }

            return ['row' => ['k' => $i]];
        })->all();
    }

    /**
     * An empty list, or a value no rule types.
     */
    private function emptyOrUntyped(): array
    {
        if ($this->id > 2) {
            return [];
        }

        return Opaque::value($this->title);
    }

    /**
     * A key holding a row whose `k` no rule types, or a typed one.
     */
    private function againPart(): array
    {
        return ['again' => $this->covered()];
    }

    /**
     * The same key beside a typed one.
     */
    private function againWhole(): array
    {
        return ['s' => 0, 'again' => $this->covered()];
    }

    /**
     * A key holding a key named like one the `@return` declares, a value no rule types or a typed row.
     */
    private function nestedPart(): array
    {
        return ['other' => ['again' => $this->helper()]];
    }

    /**
     * A row whose `k` no rule types, a map of any values, or a typed row.
     */
    private function rowOrMap(): array
    {
        if ($this->id > 2) {
            $row = ['k' => Opaque::value($this->title)];

            return $row;
        }

        if ($this->id > 1) {
            return $this->anyMap();
        }

        return ['k' => 1];
    }

    /**
     * Two keys, each holding a value no rule types.
     */
    private function untypedPair(): array
    {
        return ['a' => Opaque::value($this->title), 'b' => Opaque::value($this->id)];
    }

    /**
     * A row whose `a` no rule types, or one whose `a` holds only `null`.
     */
    private function nullRow(): array
    {
        if ($this->id > 4) {
            $row = ['a' => Opaque::value($this->title)];

            return $row;
        }

        return ['a' => ['k' => null]];
    }

    /**
     * A map of any values.
     *
     * @return array<string, mixed>
     */
    private function anyMap(): array
    {
        return Opaque::value($this->title);
    }
}
