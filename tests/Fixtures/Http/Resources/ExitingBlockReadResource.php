<?php

declare(strict_types=1);

namespace AbeTwoThree\LaravelTsPublish\Tests\Fixtures\Http\Resources;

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
     * A copy built in the block past a key the walk cannot name, so its base is the local as it was before the block.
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
}
