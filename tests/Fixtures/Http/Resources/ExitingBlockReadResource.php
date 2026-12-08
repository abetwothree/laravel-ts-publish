<?php

declare(strict_types=1);

namespace AbeTwoThree\LaravelTsPublish\Tests\Fixtures\Http\Resources;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use RuntimeException;
use Workbench\App\ValueObjects\CreditLine;

/**
 * A test-only resource whose helpers write a local inside a block that always exits and read it there, and past it.
 *
 * @property-read CreditLine $resource
 */
class ExitingBlockReadResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        return [
            'key_write' => [...$this->keyWrite()],
            'self_read_key_write' => [...$this->selfReadKeyWrite()],
            'key_spread' => [...$this->keySpread()],
            'unset_key' => [...$this->unsetKey()],
            'whole_then_key' => [...$this->wholeThenKey()],
            'nested_whole' => [...$this->nestedWhole()],
            'throw_exit' => [...$this->throwExit()],
            'two_exiting_blocks' => [...$this->twoExitingBlocks()],
            'copy_built' => [...$this->copyBuilt()],
            'read_before_write' => [...$this->readBeforeWrite()],
            'two_blocks_one_statement' => [...$this->twoBlocksOneStatement()],
            'loop_exit' => [...$this->loopExit()],
            'unnamed_key_copy' => [...$this->unnamedKeyCopy()],
            'spread_copy' => [...$this->spreadCopy()],
            'nested_copy' => [...$this->nestedCopy()],
            'filled_copy' => [...$this->filledCopy()],
            'unresolved_filled_copy' => [...$this->unresolvedFilledCopy()],
            'whole_return_copy' => $this->wholeReturnCopy(),
            'other_branch_fill_copy' => [...$this->otherBranchFillCopy()],
            'exiting_branch_fill_copy' => [...$this->exitingBranchFillCopy()],
            'key_read_copy' => [...$this->keyReadCopy()],
            'key_write_value' => [...$this->keyWriteValue()],
            'coalesced_key_read_copy' => [...$this->coalescedKeyReadCopy()],
            'ternary_key_read_copy' => [...$this->ternaryKeyReadCopy()],
            'reference_item_copy' => [...$this->referenceItemCopy()],
            'untyped_overwrite' => [...$this->untypedOverwrite()],
            'untyped_overwrite_beside' => [...$this->untypedOverwriteBeside()],
            'match_key_read_copy' => [...$this->matchKeyReadCopy()],
            'cast_key_read_copy' => [...$this->castKeyReadCopy()],
            'helper_copy' => [...$this->helperCopy()],
            'alias_key_read_copy' => [...$this->aliasKeyReadCopy()],
            'alias_whole_key_read_copy' => [...$this->aliasWholeKeyReadCopy()],
            'alias_key_write_value' => [...$this->aliasKeyWriteValue()],
            'rebound_alias_copy' => [...$this->reboundAliasCopy()],
            'own_alias_key_write' => [...$this->ownAliasKeyWrite()],
            'own_alias_then_copy' => [...$this->ownAliasThenCopy()],
            'nested_key_built' => [...$this->nestedKeyBuilt()],
            'nested_key_built_wrapped' => [...$this->nestedKeyBuiltWrapped()],
            'nested_key_built_copy' => [...$this->nestedKeyBuiltCopy()],
            'arrow_parameter_named_like_local' => [...$this->arrowParameterNamedLikeLocal()],
            'closure_parameter_named_like_local' => [...$this->closureParameterNamedLikeLocal()],
            'arrow_capturing_local' => [...$this->arrowCapturingLocal()],
        ];
    }

    /**
     * A key written in the block that returns the local.
     *
     * @return array<string, mixed>
     */
    private function keyWrite(): array
    {
        $m = ['a' => 1];

        if ($this->resource->flag) {
            $m['b'] = 2;

            return ['early' => $m];
        }

        return ['late' => $m];
    }

    /**
     * A key written in the block from another key of the same local.
     *
     * @return array<string, mixed>
     */
    private function selfReadKeyWrite(): array
    {
        $m = ['a' => 1];

        if ($this->resource->flag) {
            $m['b'] = $m['a'];

            return ['early' => $m];
        }

        return ['late' => $m];
    }

    /**
     * A key written in the block, spread over an earlier key.
     *
     * @return array<string, mixed>
     */
    private function keySpread(): array
    {
        $m = [];

        if ($this->resource->flag) {
            $m['by'] = $this->resource->title;

            return ['by' => 1, ...$m];
        }

        return ['n' => 1];
    }

    /**
     * A key unset in the block.
     *
     * @return array<string, mixed>
     */
    private function unsetKey(): array
    {
        $m = ['a' => 1, 'b' => 2];

        if ($this->resource->flag) {
            unset($m['a']);

            return ['early' => $m];
        }

        return ['late' => $m];
    }

    /**
     * A whole write in the block, then a key.
     *
     * @return array<string, mixed>
     */
    private function wholeThenKey(): array
    {
        $m = ['a' => 1];

        if ($this->resource->flag) {
            $m = ['z' => 2];
            $m['b'] = 3;

            return ['early' => $m];
        }

        return ['late' => $m];
    }

    /**
     * A whole write nested in the block, with no key write anywhere.
     *
     * @return array<string, mixed>
     */
    private function nestedWhole(): array
    {
        $m = ['a' => 1];

        if ($this->resource->flag) {
            if ($this->resource->pick === 'x') {
                $m = ['z' => 1];
            }

            return ['early' => $m];
        }

        return ['late' => $m];
    }

    /**
     * A block that throws, past a nested return of the local.
     *
     * @return array<string, mixed>
     */
    private function throwExit(): array
    {
        $m = ['a' => 1];

        if ($this->resource->flag) {
            $m['b'] = 2;

            if ($this->resource->pick !== 'r') {
                return ['early' => $m];
            }

            throw new RuntimeException('picked r');
        }

        return ['late' => $m];
    }

    /**
     * Two blocks that exit, with a copy between them.
     *
     * @return array<string, mixed>
     */
    private function twoExitingBlocks(): array
    {
        $m = ['a' => 1];

        if ($this->resource->flag) {
            $m['b'] = 2;

            return ['first' => $m];
        }

        $mid = $m;

        if ($this->resource->pick === 'x') {
            $m['c'] = 3;

            return ['second' => $m, 'mid' => $mid];
        }

        return ['late' => $m];
    }

    /**
     * A copy taken in the block past its write, then given a key of its own.
     *
     * @return array<string, mixed>
     */
    private function copyBuilt(): array
    {
        $m = ['a' => 1];

        if ($this->resource->flag) {
            $m['b'] = 2;
            $copy = $m;
            $copy['c'] = 3;

            return ['row' => $copy];
        }

        return ['late' => $m];
    }

    /**
     * A copy taken in the block before its write, of a local a branch replaced.
     *
     * @return array<string, mixed>
     */
    private function readBeforeWrite(): array
    {
        $m = ['a' => 1];

        if ($this->resource->pick === 'x') {
            $m = ['b' => 2];
        }

        if ($this->resource->flag) {
            $before = $m;
            $m['k'] = 1;

            return ['before' => $before, 'after' => $m];
        }

        return ['late' => $m];
    }

    /**
     * Two blocks that exit inside one statement.
     *
     * @return array<string, mixed>
     */
    private function twoBlocksOneStatement(): array
    {
        $m = ['a' => 1];

        if ($this->resource->flag) {
            if ($this->resource->pick === 'x') {
                $m['b'] = 2;

                return ['first' => $m];
            }

            if ($this->resource->rows !== []) {
                $m['c'] = 3;

                return ['second' => $m];
            }

            return ['third' => $m];
        }

        return ['late' => $m];
    }

    /**
     * A block that exits inside a loop, whose path the walk does not read.
     *
     * @return array<string, mixed>
     */
    private function loopExit(): array
    {
        $m = ['a' => 1];

        foreach ($this->resource->rows as $row) {
            if ($row['done']) {
                $m['b'] = 2;

                return ['early' => $m];
            }
        }

        return ['late' => $m];
    }

    /**
     * A copy built in the block past a key the walk cannot name, whose base the walk declines.
     *
     * @return array<string, mixed>
     */
    private function unnamedKeyCopy(): array
    {
        $m = ['a' => 1];

        if ($this->resource->flag) {
            $m[$this->resource->pick] = 2;
            $copy = $m;
            $copy['c'] = 3;

            return ['row' => $copy];
        }

        return ['late' => $m];
    }

    /**
     * The same, the copy spreading the local.
     *
     * @return array<string, mixed>
     */
    private function spreadCopy(): array
    {
        $m = ['a' => 1];

        if ($this->resource->flag) {
            $m[$this->resource->pick] = 2;
            $copy = [...$m];
            $copy['c'] = 3;

            return ['row' => $copy];
        }

        return ['late' => $m];
    }

    /**
     * The same, the copy holding the local under a key.
     *
     * @return array<string, mixed>
     */
    private function nestedCopy(): array
    {
        $m = ['a' => 1];

        if ($this->resource->flag) {
            $m[$this->resource->pick] = 2;
            $copy = ['k' => $m];
            $copy['c'] = 3;

            return ['row' => $copy];
        }

        return ['late' => $m];
    }

    /**
     * A copy built in the block past a by-reference fill of the local.
     *
     * @return array<string, mixed>
     */
    private function filledCopy(): array
    {
        $m = ['a' => 1];

        if ($this->resource->flag) {
            $this->fill($m);
            $copy = $m;
            $copy['c'] = 3;

            return ['row' => $copy];
        }

        return ['late' => $m];
    }

    /**
     * The same, through a callee the engine cannot name.
     *
     * @return array<string, mixed>
     */
    private function unresolvedFilledCopy(): array
    {
        $m = ['a' => 1];

        if ($this->resource->flag) {
            $fill = $this->filler();
            $fill($m);
            $copy = $m;
            $copy['c'] = 3;

            return ['row' => $copy];
        }

        return ['late' => $m];
    }

    /**
     * A copy built in the block past a key the walk cannot name and returned whole, which the whole-body walk reads.
     *
     * @return array<string, mixed>
     */
    private function wholeReturnCopy(): array
    {
        $m = ['a' => 1];

        if ($this->resource->flag) {
            $m[$this->resource->pick] = 2;
            $copy = $m;
            $copy['c'] = 3;

            return $copy;
        }

        return ['late' => 1];
    }

    /**
     * A copy built in one branch of the block, the fill through a callee the engine cannot name in the other.
     *
     * @return array<string, mixed>
     */
    private function otherBranchFillCopy(): array
    {
        $m = ['a' => 1];

        if ($this->resource->flag) {
            if ($this->resource->pick === 'x') {
                $fill = $this->filler();
                $fill($m);
            } else {
                $copy = $m;
                $copy['c'] = 3;

                return ['row' => $copy];
            }

            return ['filled' => 1];
        }

        return ['late' => $m];
    }

    /**
     * A copy built in the block past a fill through a callee the engine cannot name, in a branch that returns first.
     *
     * @return array<string, mixed>
     */
    private function exitingBranchFillCopy(): array
    {
        $m = ['a' => 1];

        if ($this->resource->flag) {
            if ($this->resource->pick === 'x') {
                $fill = $this->filler();
                $fill($m);

                return ['filled' => 1];
            }

            $copy = $m;
            $copy['c'] = 3;

            return ['row' => $copy];
        }

        return ['late' => $m];
    }

    /**
     * A copy built from a key of the local past a key write the walk cannot name, which may replace that key.
     *
     * @return array<string, mixed>
     */
    private function keyReadCopy(): array
    {
        $m = ['a' => 1];

        if ($this->resource->flag) {
            $m[$this->resource->pick] = 'str';
            $copy = ['k' => $m['a']];
            $copy['c'] = 3;

            return ['row' => $copy];
        }

        return ['late' => $m];
    }

    /**
     * The same, the key read written into another local's key.
     *
     * @return array<string, mixed>
     */
    private function keyWriteValue(): array
    {
        $m = ['a' => 1];

        if ($this->resource->flag) {
            $m[$this->resource->pick] = 'str';
            $out = ['z' => 0];
            $out['k'] = $m['a'];

            return ['row' => $out];
        }

        return ['late' => $m];
    }

    /**
     * A copy built from a key of the local behind `??`, past a key write the walk cannot name.
     *
     * @return array<string, mixed>
     */
    private function coalescedKeyReadCopy(): array
    {
        $m = ['a' => 1];

        if ($this->resource->flag) {
            $m[$this->resource->pick] = 'str';
            $copy = ['k' => $m['a'] ?? 0];
            $copy['c'] = 3;

            return ['row' => $copy];
        }

        return ['late' => $m];
    }

    /**
     * The same, the key read in a ternary arm.
     *
     * @return array<string, mixed>
     */
    private function ternaryKeyReadCopy(): array
    {
        $m = ['a' => 1];

        if ($this->resource->flag) {
            $m[$this->resource->pick] = 'str';
            $copy = ['k' => $this->resource->rows === [] ? $m['a'] : 0];
            $copy['c'] = 3;

            return ['row' => $copy];
        }

        return ['late' => $m];
    }

    /**
     * A copy built in the block past a write through an `&` array item holding the local.
     *
     * @return array<string, mixed>
     */
    private function referenceItemCopy(): array
    {
        $m = ['a' => 1];

        if ($this->resource->flag) {
            $refs = [&$m];
            $refs[0]['k'] = 3;
            $copy = $m;
            $copy['c'] = 3;

            return ['row' => $copy];
        }

        return ['late' => $m];
    }

    /**
     * A typed key the block overwrites with an untyped value.
     *
     * @return array<string, mixed>
     */
    private function untypedOverwrite(): array
    {
        $m = ['a' => 1];

        if ($this->resource->flag) {
            $m['a'] = json_decode($this->resource->title);

            return ['early' => $m];
        }

        return ['late' => $m];
    }

    /**
     * The same, beside a key the block keeps.
     *
     * @return array<string, mixed>
     */
    private function untypedOverwriteBeside(): array
    {
        $m = ['a' => 1, 'z' => 'q'];

        if ($this->resource->flag) {
            $m['a'] = json_decode($this->resource->title);

            return ['early' => $m];
        }

        return ['late' => $m];
    }

    /**
     * A copy built from a key of the local in a `match` arm, past a key write the walk cannot name.
     *
     * @return array<string, mixed>
     */
    private function matchKeyReadCopy(): array
    {
        $m = ['a' => 1];

        if ($this->resource->flag) {
            $m[$this->resource->pick] = 'str';
            $copy = ['k' => match ($this->resource->title) {
                'q' => 0,
                default => $m['a'],
            }];
            $copy['c'] = 3;

            return ['row' => $copy];
        }

        return ['late' => $m];
    }

    /**
     * The same, the key read cast to an array.
     *
     * @return array<string, mixed>
     */
    private function castKeyReadCopy(): array
    {
        $m = ['a' => ['q' => 1]];

        if ($this->resource->flag) {
            $m[$this->resource->pick] = ['q' => 'str'];
            $copy = ['k' => (array) $m['a']];
            $copy['c'] = 3;

            return ['row' => $copy];
        }

        return ['late' => $m];
    }

    /**
     * A copy a helper builds from the local, past a key write the walk cannot name.
     *
     * @return array<string, mixed>
     */
    private function helperCopy(): array
    {
        $m = ['a' => 1];

        if ($this->resource->flag) {
            $m[$this->resource->pick] = 'str';
            $copy = $this->keyOf($m);
            $copy['c'] = 3;

            return ['row' => $copy];
        }

        return ['late' => $m];
    }

    /**
     * A copy built from a local holding a key of the local, past a key write the walk cannot name.
     *
     * @return array<string, mixed>
     */
    private function aliasKeyReadCopy(): array
    {
        $m = ['a' => 1];

        if ($this->resource->flag) {
            $m[$this->resource->pick] = 'str';
            $a = $m['a'];
            $copy = ['k' => $a];
            $copy['c'] = 3;

            return ['row' => $copy];
        }

        return ['late' => $m];
    }

    /**
     * The same, the other local holding the whole local.
     *
     * @return array<string, mixed>
     */
    private function aliasWholeKeyReadCopy(): array
    {
        $m = ['a' => 1];

        if ($this->resource->flag) {
            $m[$this->resource->pick] = 'str';
            $all = $m;
            $copy = ['k' => $all['a']];
            $copy['c'] = 3;

            return ['row' => $copy];
        }

        return ['late' => $m];
    }

    /**
     * The same, the other local written into a third local's key.
     *
     * @return array<string, mixed>
     */
    private function aliasKeyWriteValue(): array
    {
        $m = ['a' => 1];

        if ($this->resource->flag) {
            $m[$this->resource->pick] = 'str';
            $a = $m['a'];
            $out = ['z' => 0];
            $out['k'] = $a;

            return ['row' => $out];
        }

        return ['late' => $m];
    }

    /**
     * A copy built from two locals, one holding a key of the local through the other before that other is rebound.
     *
     * @return array<string, mixed>
     */
    private function reboundAliasCopy(): array
    {
        $m = ['a' => 1];

        if ($this->resource->flag) {
            $m[$this->resource->pick] = 'str';
            $a = $m['a'];
            $b = $a;
            $a = 0;
            $copy = ['k' => [$a, $b]];
            $copy['c'] = 3;

            return ['row' => $copy];
        }

        return ['late' => $m];
    }

    /**
     * A key written in the block from another local holding a key of the local, past that key's own write.
     *
     * @return array<string, mixed>
     */
    private function ownAliasKeyWrite(): array
    {
        $m = ['a' => 1];

        if ($this->resource->flag) {
            $m['a'] = 'str';
            $a = $m['a'];
            $m['b'] = $a;

            return ['early' => $m];
        }

        return ['late' => $m];
    }

    /**
     * The same, the local then copied.
     *
     * @return array<string, mixed>
     */
    private function ownAliasThenCopy(): array
    {
        $m = ['a' => 1];

        if ($this->resource->flag) {
            $m['a'] = 'str';
            $a = $m['a'];
            $m['b'] = $a;
            $copy = $m;
            $copy['c'] = 3;

            return ['row' => $copy];
        }

        return ['late' => $m];
    }

    /**
     * A key written in the block from another key-built local, built there from a key of the local past its write.
     *
     * @return array<string, mixed>
     */
    private function nestedKeyBuilt(): array
    {
        $m = ['a' => 1];

        if ($this->resource->flag) {
            $m['a'] = 'str';
            $meta = ['c' => 1];
            $meta['b'] = $m['a'];
            $m['n'] = $meta;

            return ['early' => $m];
        }

        return ['late' => $m];
    }

    /**
     * The same, through a third local wrapping the other.
     *
     * @return array<string, mixed>
     */
    private function nestedKeyBuiltWrapped(): array
    {
        $m = ['a' => 1];

        if ($this->resource->flag) {
            $m['a'] = 'str';
            $meta = ['c' => 1];
            $meta['b'] = $m['a'];
            $wrap = ['n' => $meta];
            $m['o'] = $wrap;

            return ['early' => $m];
        }

        return ['late' => $m];
    }

    /**
     * The same as nestedKeyBuilt(), the local then copied.
     *
     * @return array<string, mixed>
     */
    private function nestedKeyBuiltCopy(): array
    {
        $m = ['a' => 1];

        if ($this->resource->flag) {
            $m['a'] = 'str';
            $meta = ['c' => 1];
            $meta['b'] = $m['a'];
            $m['n'] = $meta;
            $copy = $m;
            $copy['c'] = 3;

            return ['row' => $copy];
        }

        return ['late' => $m];
    }

    /**
     * Another local's key written from a callback whose parameter is named like the walked local, which it never reads.
     *
     * @return array<string, mixed>
     */
    private function arrowParameterNamedLikeLocal(): array
    {
        $m = ['a' => 1];

        if ($this->resource->flag) {
            $m['b'] = 2;
            $row = ['z' => 0];
            $row['n'] = array_map(fn (int $m): int => $m * 2, [1, 2]);

            return ['row' => $row, 'm' => $m];
        }

        return ['late' => $m];
    }

    /**
     * The same, the callback a closure.
     *
     * @return array<string, mixed>
     */
    private function closureParameterNamedLikeLocal(): array
    {
        $m = ['a' => 1];

        if ($this->resource->flag) {
            $m['b'] = 2;
            $row = ['z' => 0];
            $row['n'] = array_map(function (int $m): int {
                return $m * 2;
            }, [1, 2]);

            return ['row' => $row, 'm' => $m];
        }

        return ['late' => $m];
    }

    /**
     * The same, the callback an arrow function that reads the walked local itself.
     *
     * @return array<string, mixed>
     */
    private function arrowCapturingLocal(): array
    {
        $m = ['a' => 1];

        if ($this->resource->flag) {
            $m['b'] = 2;
            $row = ['z' => 0];
            $row['n'] = array_map(fn (int $i): int => $i * count($m), [1, 2]);

            return ['row' => $row, 'm' => $m];
        }

        return ['late' => $m];
    }

    /**
     * A row holding one key of a local.
     *
     * @param  array<string, mixed>  $m
     * @return array<string, mixed>
     */
    private function keyOf(array $m): array
    {
        return ['k' => $m['a']];
    }

    /**
     * Give a local a key through a reference.
     *
     * @param  array<string, mixed>  $m
     */
    private function fill(array &$m): void
    {
        $m['k'] = 3;
    }

    /**
     * A closure that gives a local a key through a reference.
     */
    private function filler(): Closure
    {
        return static function (array &$m): void {
            $m['k'] = 3;
        };
    }
}
