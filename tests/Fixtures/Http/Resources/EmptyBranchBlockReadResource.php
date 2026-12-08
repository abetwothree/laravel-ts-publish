<?php

declare(strict_types=1);

namespace AbeTwoThree\LaravelTsPublish\Tests\Fixtures\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Workbench\App\ValueObjects\CreditLine;

/**
 * A test-only resource whose helpers read, inside its block, a local an inner `if` may give keys after `$m = []`, then
 * each write that fills the empty path, one helper per write; and a local each branch of an `if`/`else` gives a key,
 * whose keys a `when()` written after may each remove.
 *
 * @property-read CreditLine $resource
 */
class EmptyBranchBlockReadResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        return [
            'empty_branch' => [...$this->emptyBranch()],
            'then_write' => [...$this->thenWrite()],
            'then_plus' => [...$this->thenPlus()],
            'then_coalesce' => [...$this->thenCoalesce()],
            'then_unset' => [...$this->thenUnset()],
            'nested_branch' => [...$this->nestedBranch()],
            'when_beside_sure' => [...$this->whenBesideSure()],
            'two_branches_one_key' => [...$this->twoBranchesOneKey()],
            'two_branches_two_keys' => [...$this->twoBranchesTwoKeys()],
            'loop_body' => [...$this->loopBody()],
            'loop_break' => [...$this->loopBreak()],
            'loop_continue' => [...$this->loopContinue()],
            'loop_else_unset' => [...$this->loopElseUnset()],
            'do_else_unset' => [...$this->doElseUnset()],
            'branch_then_loop' => [...$this->branchThenLoop()],
            'proof_then_when' => [...$this->proofThenWhen()],
            'proof_then_one_when' => [...$this->proofThenOneWhen()],
            'proof_then_coalesce_when' => [...$this->proofThenCoalesceWhen()],
            'proof_then_new_when' => [...$this->proofThenNewWhen()],
            'top_level' => $this->topLevel(),
        ];
    }

    /**
     * The empty branch alone: `array{}|array{k: 1}`.
     *
     * @return array<string, mixed>
     */
    private function emptyBranch(): array
    {
        if ($this->resource->flag) {
            $m = [];

            if ($this->resource->pick === 'x') {
                $m['k'] = 1;
            }

            return ['row' => $m];
        }

        return ['n' => 1];
    }

    /**
     * The empty branch, then a key write: `array{x?: 1, y: 2}`.
     *
     * @return array<string, mixed>
     */
    private function thenWrite(): array
    {
        if ($this->resource->flag) {
            $m = [];

            if ($this->resource->pick === 'x') {
                $m['x'] = 1;
            }

            $m['y'] = 2;

            return ['row' => $m];
        }

        return ['n' => 1];
    }

    /**
     * The empty branch, then a `+=`.
     *
     * @return array<string, mixed>
     */
    private function thenPlus(): array
    {
        if ($this->resource->flag) {
            $m = [];

            if ($this->resource->pick === 'x') {
                $m['x'] = 1;
            }

            $m += ['y' => 2];

            return ['row' => $m];
        }

        return ['n' => 1];
    }

    /**
     * The empty branch, then a `??=` of its key.
     *
     * @return array<string, mixed>
     */
    private function thenCoalesce(): array
    {
        if ($this->resource->flag) {
            $m = [];

            if ($this->resource->pick === 'x') {
                $m['k'] = 1;
            }

            $m['k'] ??= 'z';

            return ['row' => $m];
        }

        return ['n' => 1];
    }

    /**
     * The empty branch with two keys, then an unset() of one.
     *
     * @return array<string, mixed>
     */
    private function thenUnset(): array
    {
        if ($this->resource->flag) {
            $m = [];

            if ($this->resource->pick === 'x') {
                $m['k'] = 1;
                $m['j'] = 2;
            }

            unset($m['j']);

            return ['row' => $m];
        }

        return ['n' => 1];
    }

    /**
     * An inner branch that may leave one key out beside a key its outer branch always writes.
     *
     * @return array<string, mixed>
     */
    private function nestedBranch(): array
    {
        if ($this->resource->flag) {
            $m = [];

            if ($this->resource->pick === 'x') {
                $m['j'] = 0;

                if ($this->resource->rows !== []) {
                    $m['k'] = 1;
                }
            }

            return ['row' => $m];
        }

        return ['n' => 1];
    }

    /**
     * A `when()` value beside a key the branch always writes.
     *
     * @return array<string, mixed>
     */
    private function whenBesideSure(): array
    {
        if ($this->resource->flag) {
            $m = [];

            if ($this->resource->pick === 'x') {
                $m['k'] = 1;
                $m['w'] = $this->when($this->resource->rows !== [], 2);
            }

            return ['row' => $m];
        }

        return ['n' => 1];
    }

    /**
     * Two branches in turn, each writing the one key.
     *
     * @return array<string, mixed>
     */
    private function twoBranchesOneKey(): array
    {
        if ($this->resource->flag) {
            $m = [];

            if ($this->resource->pick === 'x') {
                $m['k'] = 1;
            }

            if ($this->resource->rows !== []) {
                $m['k'] = 'z';
            }

            return ['row' => $m];
        }

        return ['n' => 1];
    }

    /**
     * Two branches in turn, each writing its own key.
     *
     * @return array<string, mixed>
     */
    private function twoBranchesTwoKeys(): array
    {
        if ($this->resource->flag) {
            $m = [];

            if ($this->resource->pick === 'x') {
                $m['k'] = 1;
            }

            if ($this->resource->rows !== []) {
                $m['j'] = 2;
            }

            return ['row' => $m];
        }

        return ['n' => 1];
    }

    /**
     * A loop that may run no pass.
     *
     * @return array<string, mixed>
     */
    private function loopBody(): array
    {
        if ($this->resource->flag) {
            $m = [];

            foreach ($this->resource->rows as $row) {
                $m['k'] = $row['done'] ? 1 : 2;
            }

            return ['row' => $m];
        }

        return ['n' => 1];
    }

    /**
     * A loop a `break` may leave before its second write.
     *
     * @return array<string, mixed>
     */
    private function loopBreak(): array
    {
        if ($this->resource->flag) {
            $m = [];

            foreach ($this->resource->rows as $row) {
                $m['k'] = 1;

                if ($row['done']) {
                    break;
                }

                $m['j'] = 2;
            }

            return ['row' => $m];
        }

        return ['n' => 1];
    }

    /**
     * A loop a `continue` may end before its second write.
     *
     * @return array<string, mixed>
     */
    private function loopContinue(): array
    {
        if ($this->resource->flag) {
            $m = [];

            foreach ($this->resource->rows as $row) {
                $m['k'] = 1;

                if ($row['done']) {
                    continue;
                }

                $m['j'] = 2;
            }

            return ['row' => $m];
        }

        return ['n' => 1];
    }

    /**
     * A loop whose later pass may take back a key an earlier pass gave, leaving the other.
     *
     * @return array<string, mixed>
     */
    private function loopElseUnset(): array
    {
        if ($this->resource->flag) {
            $m = [];

            foreach ($this->resource->rows as $row) {
                if (! $row['done']) {
                    $m['k'] = 1;
                    $m['j'] = 2;
                } else {
                    unset($m['k']);
                }
            }

            return ['row' => $m];
        }

        return ['n' => 1];
    }

    /**
     * The same in a `do` loop, whose body runs at least once.
     *
     * @return array<string, mixed>
     */
    private function doElseUnset(): array
    {
        if ($this->resource->flag) {
            $m = [];
            $i = 0;

            do {
                if (! ($this->resource->rows[$i]['done'] ?? true)) {
                    $m['k'] = 1;
                    $m['j'] = 2;
                } else {
                    unset($m['k']);
                }

                $i++;
            } while ($i < count($this->resource->rows));

            return ['row' => $m];
        }

        return ['n' => 1];
    }

    /**
     * Each branch of an `if`/`else` gives a key, then a `when()` overwrites each key, so both may go unsent.
     *
     * @return array<string, mixed>
     */
    private function proofThenWhen(): array
    {
        if ($this->resource->flag) {
            $m = [];

            if ($this->resource->pick === 'x') {
                $m['a'] = 1;
            } else {
                $m['b'] = 2;
            }

            $m['a'] = $this->when($this->resource->rows !== [], 1);
            $m['b'] = $this->when($this->resource->rows !== [], 2);

            return ['row' => $m];
        }

        return ['n' => 1];
    }

    /**
     * Both branches give the one key, then a `when()` overwrites it.
     *
     * @return array<string, mixed>
     */
    private function proofThenOneWhen(): array
    {
        if ($this->resource->flag) {
            $m = [];

            if ($this->resource->pick === 'x') {
                $m['a'] = 1;
            } else {
                $m['a'] = 2;
            }

            $m['a'] = $this->when($this->resource->rows !== [], 3);

            return ['row' => $m];
        }

        return ['n' => 1];
    }

    /**
     * Both branches give the one key `null`, then a `??=` fills it with a `when()`.
     *
     * @return array<string, mixed>
     */
    private function proofThenCoalesceWhen(): array
    {
        if ($this->resource->flag) {
            $m = [];

            if ($this->resource->pick === 'x') {
                $m['a'] = null;
            } else {
                $m['a'] = null;
            }

            $m['a'] ??= $this->when($this->resource->rows !== [], 1);

            return ['row' => $m];
        }

        return ['n' => 1];
    }

    /**
     * Each branch gives a key, then a `when()` writes a new one, which leaves the branch's key sent.
     *
     * @return array<string, mixed>
     */
    private function proofThenNewWhen(): array
    {
        if ($this->resource->flag) {
            $m = [];

            if ($this->resource->pick === 'x') {
                $m['a'] = 1;
            } else {
                $m['b'] = 2;
            }

            $m['c'] = $this->when($this->resource->rows !== [], 3);

            return ['row' => $m];
        }

        return ['n' => 1];
    }

    /**
     * The empty branch, then a loop whose body always writes its key.
     *
     * @return array<string, mixed>
     */
    private function branchThenLoop(): array
    {
        if ($this->resource->flag) {
            $m = [];

            if ($this->resource->pick === 'x') {
                $m['k'] = 1;
            }

            foreach ($this->resource->rows as $row) {
                $m['k'] = $row['done'] ? 'y' : 'n';
            }

            return ['row' => $m];
        }

        return ['n' => 1];
    }

    /**
     * The empty branch read where no block holds the read.
     *
     * @return array<string, mixed>
     */
    private function topLevel(): array
    {
        $m = [];

        if ($this->resource->pick === 'x') {
            $m['k'] = 1;
        }

        return $m;
    }
}
