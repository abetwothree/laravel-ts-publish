<?php

declare(strict_types=1);

namespace AbeTwoThree\LaravelTsPublish\Tests\Fixtures\Http\Resources;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Throwable;
use Workbench\App\ValueObjects\CreditLine;

/**
 * A test-only resource whose helpers read a local built by key writes inside the block that writes it, one helper per
 * block kind, guard and emptiness case.
 *
 * @property-read CreditLine $resource
 */
class KeyBuiltLocalBlockPathResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        return [
            'in_if' => [...$this->inIf()],
            'in_elseif' => [...$this->inElseIf()],
            'in_else' => [...$this->inElse()],
            'in_try_body' => [...$this->inTryBody()],
            'in_loop_body' => [...$this->inLoopBody()],
            'in_switch_case' => [...$this->inSwitchCase()],
            'in_nested_blocks' => [...$this->inNestedBlocks()],
            'elseif_past_writing_if' => [...$this->elseIfPastWritingIf()],
            'while_head_writes' => [...$this->whileHeadWrites()],
            'case_fall_through' => [...$this->caseFallThrough()],
            'loop_whole_write_sometimes' => [...$this->loopWholeWriteSometimes()],
            'loop_carries_previous_pass' => [...$this->loopCarriesPreviousPass()],
            'maybe_empty' => [...$this->maybeEmpty()],
            'each_branch_holds_a_key' => [...$this->eachBranchHoldsAKey()],
            'nested_whole_write' => [...$this->nestedWholeWrite()],
            'conditional_unset' => [...$this->conditionalUnset()],
            'read_before_holding_write' => [...$this->readBeforeHoldingWrite()],
            'read_after_block' => [...$this->readAfterBlock()],
            'reference_item' => [...$this->referenceItem()],
            'compound_write' => [...$this->compoundWrite()],
            'by_reference_parameter' => [...$this->byReferenceParameter()],
            'spread_untyped_beside_typed' => [...$this->spreadUntypedBesideTyped()],
            'conditional_spread_untyped' => [...$this->conditionalSpreadUntyped()],
            'nested_untyped_spread' => [...$this->nestedUntypedSpread()],
            'whole_return_untyped' => $this->wholeReturnUntyped(),
            'key_named_unknown' => [...$this->keyNamedUnknown()],
            'early_return_then_rebuild' => $this->earlyReturnThenRebuild(),
            'early_return_partly_read' => $this->earlyReturnPartlyRead(),
            'early_return_other_key_untyped' => $this->earlyReturnOtherKeyUntyped(),
            'keyed_beside_typed' => $this->keyedBesideTyped(),
            'off_path_compound_write' => [...$this->offPathCompoundWrite()],
            'declined_read_drops_arm' => $this->declinedReadDropsArm(),
            'early_return_rows' => collect([1])->map(function (): array {
                if ($this->resource->flag) {
                    $m = ['a' => 1];
                    $m['k'] = json_decode('"x"');

                    return $m;
                }

                $m = ['a' => 2];
                $m['k'] = 1;

                return $m;
            })->all(),
        ];
    }

    /**
     * The local an `if` body builds.
     *
     * @return array<string, mixed>
     */
    private function inIf(): array
    {
        if ($this->resource->flag) {
            $m = ['a' => 1];
            $m['b'] = $this->resource->title;

            return ['row' => $m];
        }

        return ['n' => 1];
    }

    /**
     * The local an `elseif` body builds.
     *
     * @return array<string, mixed>
     */
    private function inElseIf(): array
    {
        if ($this->resource->pick === 'r') {
            return ['n' => 1];
        } elseif ($this->resource->flag) {
            $m = ['a' => 1];
            $m['b'] = $this->resource->title;

            return ['row' => $m];
        }

        return ['n' => 2];
    }

    /**
     * The local an `else` body builds.
     *
     * @return array<string, mixed>
     */
    private function inElse(): array
    {
        if (! $this->resource->flag) {
            return ['n' => 1];
        } else {
            $m = ['a' => 1];
            $m['b'] = $this->resource->title;

            return ['row' => $m];
        }
    }

    /**
     * The local a `try` body builds before a call that may throw.
     *
     * @return array<string, mixed>
     */
    private function inTryBody(): array
    {
        try {
            $m = ['a' => 1];
            $m['b'] = $this->resource->title;
            $this->resource->audit();

            return ['row' => $m];
        } catch (Throwable) {
            return ['n' => 1];
        }
    }

    /**
     * The local a loop body writes whole first, so no earlier pass reaches the read.
     *
     * @return array<string, mixed>
     */
    private function inLoopBody(): array
    {
        foreach ($this->resource->rows as $row) {
            $m = ['d' => $row['done']];
            $m['k'] = $this->resource->title;

            return ['row' => $m];
        }

        return ['n' => 1];
    }

    /**
     * The local a `switch` case writes whole first.
     *
     * @return array<string, mixed>
     */
    private function inSwitchCase(): array
    {
        switch ($this->resource->pick) {
            case 'x':
                $m = ['a' => 1];
                $m['b'] = $this->resource->title;

                return ['row' => $m];
            default:
                return ['n' => 1];
        }
    }

    /**
     * The local a loop inside an `if` builds, read one branch deeper.
     *
     * @return array<string, mixed>
     */
    private function inNestedBlocks(): array
    {
        if ($this->resource->flag) {
            foreach ($this->resource->rows as $row) {
                $m = ['d' => $row['done']];

                if ($this->resource->pick === 'x') {
                    $m['k'] = $this->resource->title;

                    return ['row' => $m];
                }
            }
        }

        return ['n' => 1];
    }

    /**
     * An `elseif` read past an `if` condition that rewrites the local.
     *
     * @return array<string, mixed>
     */
    private function elseIfPastWritingIf(): array
    {
        $m = ['a' => 1];

        if (($m = ['b' => 2]) === []) {
            return ['n' => 0];
        } elseif ($this->resource->flag) {
            $m['c'] = 3;

            return ['row' => $m];
        }

        return ['n' => 1];
    }

    /**
     * A loop body read whose head rewrites the local.
     *
     * @return array<string, mixed>
     */
    private function whileHeadWrites(): array
    {
        $m = ['a' => 1];

        while ($m = $this->resource->counts) {
            $m['k'] = 'x';

            return ['row' => $m];
        }

        return ['n' => 1];
    }

    /**
     * A case read that an earlier case's whole write may fall through to.
     *
     * @return array<string, mixed>
     */
    private function caseFallThrough(): array
    {
        $m = ['a' => 1];

        switch ($this->resource->pick) {
            case 'x':
                $m = ['x' => 1];
                // no break
            case 'y':
                $m['y'] = 2;

                return ['row' => $m];
        }

        return ['n' => 1];
    }

    /**
     * A loop body read past a whole write only some passes make.
     *
     * @return array<string, mixed>
     */
    private function loopWholeWriteSometimes(): array
    {
        $m = ['n' => 1];

        foreach ($this->resource->rows as $row) {
            if ($row['done']) {
                $m = ['n' => 2];
            }

            $m['k'] = 'x';

            return ['row' => $m];
        }

        return ['n' => 1];
    }

    /**
     * A loop body read past its only whole write, whose value reads what the previous pass left.
     *
     * @return array<string, mixed>
     */
    private function loopCarriesPreviousPass(): array
    {
        $m = ['k' => 0];

        foreach ($this->resource->rows as $i => $row) {
            $m = ['prev' => $m['k'], 'k' => $this->resource->title];
            $m['i'] = 1;

            if ($i > 0) {
                return ['row' => $m];
            }
        }

        return ['n' => 1];
    }

    /**
     * A local only an inner `if` gives a key, so it may be sent empty.
     *
     * @return array<string, mixed>
     */
    private function maybeEmpty(): array
    {
        if ($this->resource->flag) {
            $m = [];

            if ($this->resource->pick === 'x') {
                $m['by'] = $this->resource->title;
            }

            return ['row' => $m];
        }

        return ['n' => 1];
    }

    /**
     * A local each branch of an inner `if` gives its own key, so it is never sent empty.
     *
     * @return array<string, mixed>
     */
    private function eachBranchHoldsAKey(): array
    {
        if ($this->resource->flag) {
            $m = [];

            if ($this->resource->pick === 'x') {
                $m['a'] = 1;
            } else {
                $m['b'] = 2;
            }

            return ['row' => $m];
        }

        return ['n' => 1];
    }

    /**
     * A local an inner `if` may write whole, read in the block holding it: every path holds a key.
     *
     * @return array<string, mixed>
     */
    private function nestedWholeWrite(): array
    {
        $m = ['a' => 1];
        $m['c'] = 2;

        if ($this->resource->flag) {
            if ($this->resource->pick === 'x') {
                $m = ['z' => 1];
            }

            return ['early' => $m];
        }

        return ['late' => $m];
    }

    /**
     * A literal whose second key an inner `if` unsets.
     *
     * @return array<string, mixed>
     */
    private function conditionalUnset(): array
    {
        if ($this->resource->flag) {
            $m = ['id' => 1, 'secret' => $this->resource->title];

            if ($this->resource->pick === 'x') {
                unset($m['secret']);
            }

            return ['row' => $m];
        }

        return ['n' => 1];
    }

    /**
     * A local read in a block that writes it only after the read, past an `if` that may give it its one key.
     *
     * @return array<string, mixed>
     */
    private function readBeforeHoldingWrite(): array
    {
        $m = [];

        if ($this->resource->pick === 'x') {
            $m['a'] = 1;
        }

        if ($this->resource->flag) {
            $out = ['row' => $m];
            $m['b'] = 2;

            return $out;
        }

        return ['n' => 1];
    }

    /**
     * The same local read after the `if`, in no block that writes it.
     *
     * @return array<string, mixed>
     */
    private function readAfterBlock(): array
    {
        $m = [];

        if ($this->resource->pick === 'x') {
            $m['a'] = 1;
        }

        return ['row' => $m];
    }

    /**
     * A local a reference in an array item writes unseen.
     *
     * @return array<string, mixed>
     */
    private function referenceItem(): array
    {
        if ($this->resource->flag) {
            $m = ['a' => 1];
            $m['b'] = 2;
            $refs = [&$m];
            $refs[0]['k'] = 5;

            return ['row' => $m];
        }

        return ['n' => 1];
    }

    /**
     * A local whose key a compound write retypes, which the walk does not read.
     *
     * @return array<string, mixed>
     */
    private function compoundWrite(): array
    {
        if ($this->resource->flag) {
            $m = ['a' => 1];
            $m['b'] = 2;
            $m['a'] .= 'x';

            return ['row' => $m];
        }

        return ['n' => 1];
    }

    /**
     * A local spread inside its block holding a key no reading types, beside a return that types the key.
     *
     * @return array<string, mixed>
     */
    private function spreadUntypedBesideTyped(): array
    {
        if ($this->resource->flag) {
            $m = ['a' => 1];
            $m['k'] = json_decode('"x"');

            return [...$m];
        }

        return ['k' => 1];
    }

    /**
     * The same local spread through a ternary, which reads it as a value.
     *
     * @return array<string, mixed>
     */
    private function conditionalSpreadUntyped(): array
    {
        if ($this->resource->flag) {
            $m = ['a' => 1];
            $m['k'] = json_decode('"x"');

            return [...($this->resource->pick === 'x' ? $m : [])];
        }

        return ['k' => 1];
    }

    /**
     * A local spread inside its block whose key holds a value no reading types one level down, beside a return that
     * types it.
     *
     * @return array<string, mixed>
     */
    private function nestedUntypedSpread(): array
    {
        if ($this->resource->flag) {
            $m = ['a' => 1];
            $m['k'] = ['q' => json_decode('"x"')];

            return [...$m];
        }

        return ['k' => ['q' => 1]];
    }

    /**
     * A local returned whole inside its block holding a key no reading types, beside a return that types the key.
     *
     * @return array<string, mixed>
     */
    private function wholeReturnUntyped(): array
    {
        if ($this->resource->flag) {
            $m = ['a' => 1];
            $m['k'] = json_decode('"x"');

            return $m;
        }

        return ['k' => 1];
    }

    /**
     * A local returned inside its block holding a key no reading types, then built again and returned typed.
     *
     * @return array<string, mixed>
     */
    private function earlyReturnThenRebuild(): array
    {
        if ($this->resource->flag) {
            $m = ['a' => 1];
            $m['k'] = json_decode('"x"');

            return $m;
        }

        $m = ['a' => 2];
        $m['k'] = 1;

        return $m;
    }

    /**
     * A local returned inside its block holding a key no reading types, then given a key no name spells.
     *
     * @return array<string, mixed>
     */
    private function earlyReturnPartlyRead(): array
    {
        if ($this->resource->flag) {
            $m = ['a' => 1];
            $m['k'] = json_decode('"x"');

            return $m;
        }

        $m[$this->resource->pick] = 1;

        return ['k' => 1];
    }

    /**
     * A local returned early from its block, beside a rebuild that types its key but holds another it cannot type.
     *
     * @return array<string, mixed>
     */
    private function earlyReturnOtherKeyUntyped(): array
    {
        if ($this->resource->flag) {
            $m = ['a' => 1];
            $m['k'] = json_decode('"x"');

            return $m;
        }

        $m = ['a' => 2];
        $m['k'] = 1;
        $m['z'] = json_decode('"y"');

        return $m;
    }

    /**
     * A local returned under a key from its block, beside a return that types that key.
     *
     * @return array<string, mixed>
     */
    private function keyedBesideTyped(): array
    {
        if ($this->resource->flag) {
            $m = ['a' => 1];
            $m['k'] = json_decode('"x"');

            return ['row' => $m];
        }

        return ['row' => ['k' => 1]];
    }

    /**
     * A local read inside its block, beside a compound write of it that no path to the read runs.
     *
     * @return array<string, mixed>
     */
    private function offPathCompoundWrite(): array
    {
        if ($this->resource->flag) {
            $m = ['a' => 0];
            $m['b'] = $this->resource->title;

            return ['row' => $m];
        }

        $m = ['a' => 'x'];
        $m['a'] .= 'y';

        return ['n' => 1, 'm' => $m];
    }

    /**
     * A local returned under a key from its block, beside a return typing that key, whose walk leaves out an arm of
     * one key and cannot type another.
     *
     * @return array<string, mixed>
     */
    private function declinedReadDropsArm(): array
    {
        if ($this->resource->flag) {
            $m = ['a' => 1];

            if ($this->resource->pick === 'x') {
                $m['b'] = json_decode('"dropped"');
            } else {
                $m['b'] = 'z';
            }

            $m['c'] = json_decode('"y"');

            return ['row' => $m];
        }

        return ['row' => ['k' => 1]];
    }

    /**
     * A local spread inside its block whose nested key is named `unknown`, beside a return that types it.
     *
     * @return array<string, mixed>
     */
    private function keyNamedUnknown(): array
    {
        if ($this->resource->flag) {
            $m = ['a' => 1];
            $m['k'] = ['unknown' => 1];

            return [...$m];
        }

        return ['k' => ['unknown' => 2]];
    }

    /**
     * A by-reference parameter a callback holding its caller's reference writes between the walked writes and the read.
     *
     * @return array<string, mixed>
     */
    private function byReferenceParameter(): array
    {
        $held = ['z' => 0];

        return $this->filled($held, function () use (&$held): void {
            $held['k'] = 5;
        });
    }

    /**
     * The local a by-reference parameter holds, read in the block that writes it.
     *
     * @param  array<string, mixed>  $m
     * @return array<string, mixed>
     */
    private function filled(array &$m, Closure $then): array
    {
        $m = ['a' => 1];
        $m['b'] = 2;

        if ($this->resource->flag) {
            $m['c'] = 3;
            $then();

            return ['row' => $m];
        }

        return ['n' => 1];
    }
}
