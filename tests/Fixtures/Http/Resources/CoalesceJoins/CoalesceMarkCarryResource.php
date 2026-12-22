<?php

declare(strict_types=1);

namespace AbeTwoThree\LaravelTsPublish\Tests\Fixtures\Http\Resources\CoalesceJoins;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Workbench\App\Models\Tag;

/**
 * A test-only resource whose helpers, each read as a value, fill with `??=` a key their local lacks, then carry the
 * default through a later write, a join, a literal, a union or a copy, or lose it to one.
 *
 * @mixin Tag
 */
class CoalesceMarkCarryResource extends JsonResource
{
    /** @var array{a: int} */
    private array $cfg = ['a' => 2, 'k' => 5];

    /** @var array<string, mixed> */
    private array $over = ['x' => ['a' => 2], 'k' => 5];

    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        return [
            'filled' => $this->filled(),
            'held_key' => $this->heldKey(),
            'past_return' => $this->pastReturn(),
            'untyped_default' => $this->untypedDefault(),
            'chained_key' => $this->chainedKey(),
            'matched_key' => $this->matchedKey(),
            'filled_then_matched' => $this->filledThenMatched(),
            'filled_then_branch_spread' => $this->filledThenBranchSpread(),
            'filled_then_branch_declared' => $this->filledThenBranchDeclared(),
            'held_plus' => $this->heldPlus(),
            'overwrite_reads_key' => $this->overwriteReadsKey(),
            'whole_declared' => $this->wholeDeclared(),
            'plain_overwrite' => $this->plainOverwrite(),
            'keyed_then_spread' => $this->keyedThenSpread(),
            'keyed_then_merge' => $this->keyedThenMerge(),
            'merge_then_keyed' => $this->mergeThenKeyed(),
            'spread_last' => $this->spreadLast(),
            'spread_then_unread' => $this->spreadThenUnread(),
            'spread_then_computed' => $this->spreadThenComputed(),
            'same_text_union' => $this->sameTextUnion(),
            'other_text_union' => $this->otherTextUnion(),
            'copied' => $this->copied(),
            'handed_copy' => $this->handedCopy(),
            'bare_return' => $this->bareReturn(),
            'declare_guard' => $this->declareGuard(),
            'declare_guard_spread' => ['q' => 0, ...$this->declareGuard()],
            'mapped_declare_guard' => collect([1])->map(function (int $i) {
                $d = ['a' => $i];
                $d['k'] ??= 'z';

                declare(ticks=1) {
                    if ($this->id > 5) {
                        return ['a' => 1];
                    }
                }

                return $d;
            })->all(),
        ];
    }

    /**
     * Fill a key the local lacks.
     *
     * @return array<string, mixed>
     */
    private function filled(): array
    {
        $m = ['a' => 1];
        $m['k'] ??= 'z';

        return $m;
    }

    /**
     * Fill a key the local holds.
     *
     * @return array<string, mixed>
     */
    private function heldKey(): array
    {
        $m = ['a' => 1, 'k' => null];
        $m['k'] ??= 'z';

        return $m;
    }

    /**
     * Fill a key past an earlier return of the local, which sent it without the key.
     *
     * @return array<string, mixed>
     */
    private function pastReturn(): array
    {
        $m = ['a' => 1];

        if ($this->id > 5) {
            return $m;
        }

        $m['k'] ??= 'z';

        return $m;
    }

    /**
     * Fill a key with a default the engine cannot type.
     *
     * @return array<string, mixed>
     */
    private function untypedDefault(): array
    {
        $m = ['a' => 1];
        $m['k'] ??= $this->resource->nowhere;

        return $m;
    }

    /**
     * Fill a key a chained write set first.
     *
     * @return array<string, mixed>
     */
    private function chainedKey(): array
    {
        $m = ['a' => 1];
        $x = $m['k'] = 5;
        $m['k'] ??= 'z';

        return $m;
    }

    /**
     * Fill a key preg_match() wrote first.
     *
     * @return array<string, mixed>
     */
    private function matchedKey(): array
    {
        $m = ['a' => 1];
        preg_match('/h/', 'hi', $m['k']);
        $m['k'] ??= 'z';

        return $m;
    }

    /**
     * Fill a key preg_match() then writes.
     *
     * @return array<string, mixed>
     */
    private function filledThenMatched(): array
    {
        $m = ['a' => 1];
        $m['k'] ??= 'z';
        preg_match('/h/', 'hi', $m['k']);

        return $m;
    }

    /**
     * Fill a key, then replace the local on one path by a spread of a declared array that holds more keys.
     *
     * @return array<string, mixed>
     */
    private function filledThenBranchSpread(): array
    {
        $m = ['a' => 1];
        $m['k'] ??= 'z';

        if ($this->id > 5) {
            $m = [...$this->cfg];
        }

        return $m;
    }

    /**
     * Fill a key, then write a declared array over it on one path.
     *
     * @return array<string, mixed>
     */
    private function filledThenBranchDeclared(): array
    {
        $m = ['a' => 1];
        $m['k'] ??= 'z';

        if ($this->id > 5) {
            $m['k'] = $this->cfg;
        }

        return $m;
    }

    /**
     * Fill a key past a compound write of a key the local holds.
     *
     * @return array<string, mixed>
     */
    private function heldPlus(): array
    {
        $m = ['a' => 1, 'n' => 0];
        $m['n'] += 1;
        $m['j'] ??= 'z';

        return $m;
    }

    /**
     * Fill a key, then write over it a value that reads it.
     *
     * @return array<string, mixed>
     */
    private function overwriteReadsKey(): array
    {
        $m = ['a' => 1];
        $m['k'] ??= 'z';
        $m['k'] = $this->boxed($m['k']);

        return $m;
    }

    /**
     * Fill a key, then replace the local by a declared array that holds more keys.
     *
     * @return array<string, mixed>
     */
    private function wholeDeclared(): array
    {
        $m = ['a' => 1];
        $m['k'] ??= 'z';
        $m = $this->cfg;

        return $m;
    }

    /**
     * Fill a key, then write a literal over it.
     *
     * @return array<string, mixed>
     */
    private function plainOverwrite(): array
    {
        $m = ['a' => 1];
        $m['k'] ??= 'z';
        $m['k'] = 'y';

        return $m;
    }

    /**
     * A filled value under a key, then a spread that may hold that key.
     *
     * @return array<string, mixed>
     */
    private function keyedThenSpread(): array
    {
        return ['x' => $this->filled(), ...$this->over];
    }

    /**
     * A filled value under a key, then a merge() that may hold that key, which the key before it wins over.
     *
     * @return array<string, mixed>
     */
    private function keyedThenMerge(): array
    {
        return ['x' => $this->filled(), $this->merge($this->over)];
    }

    /**
     * A merge() that may hold a key, then a filled value under that key, which the merge wins over.
     *
     * @return array<string, mixed>
     */
    private function mergeThenKeyed(): array
    {
        return [$this->merge($this->over), 'x' => $this->filled()];
    }

    /**
     * A spread of a filled value after a key.
     *
     * @return array<string, mixed>
     */
    private function spreadLast(): array
    {
        return ['id' => 0, ...$this->filled()];
    }

    /**
     * A spread of a filled value, then a spread that may hold its key.
     *
     * @return array<string, mixed>
     */
    private function spreadThenUnread(): array
    {
        return [...$this->filled(), ...$this->over];
    }

    /**
     * A spread of a filled value, then a key the engine cannot name.
     *
     * @return array<string, mixed>
     */
    private function spreadThenComputed(): array
    {
        return [...$this->filled(), $this->name => 1];
    }

    /**
     * One of two filled values of one text.
     *
     * @return array<string, mixed>
     */
    private function sameTextUnion(): array
    {
        return $this->id > 5 ? $this->filled() : $this->filledAgain();
    }

    /**
     * A filled value or a literal of another text.
     *
     * @return array<string, mixed>
     */
    private function otherTextUnion(): array
    {
        return $this->id > 5 ? $this->filled() : ['a' => 2, 'k' => 5];
    }

    /**
     * Fill a key of a copy.
     *
     * @return array<string, mixed>
     */
    private function copied(): array
    {
        $x = ['id' => $this->id];
        $d = $x;
        $d['k'] ??= 'z';

        return $d;
    }

    /**
     * Fill a key of a copy of a local a by-reference method set first, through a receiver the engine cannot name.
     *
     * @return array<string, mixed>
     */
    private function handedCopy(): array
    {
        $x = ['id' => $this->id];
        $self = $this;
        $self->setKey($x);
        $d = $x;
        $d['k'] ??= 'z';

        return $d;
    }

    /**
     * Fill a key, past a bare return, in a helper that declares no return type.
     */
    private function bareReturn()
    {
        $m = ['a' => 1];
        $m['k'] ??= 'z';

        if ($this->id > 5) {
            return;
        }

        return $m;
    }

    /**
     * Fill a key beside a guard return inside a declare block.
     *
     * @return array<string, mixed>
     */
    private function declareGuard(): array
    {
        $d = ['a' => 1];
        $d['k'] ??= 'z';

        declare(ticks=1) {
            if ($this->id > 5) {
                return ['a' => 1];
            }
        }

        return $d;
    }

    /**
     * The filled value again, of the same text.
     *
     * @return array<string, mixed>
     */
    private function filledAgain(): array
    {
        $m = ['a' => 2];
        $m['k'] ??= 'y';

        return $m;
    }

    /**
     * The value in a list.
     *
     * @return list<mixed>
     */
    private function boxed(mixed $value): array
    {
        return [$value];
    }

    /**
     * Set the key every helper fills.
     *
     * @param  array<string, mixed>  $d
     */
    private function setKey(array &$d): void
    {
        $d['k'] = 5;
    }
}
