<?php

declare(strict_types=1);

namespace AbeTwoThree\LaravelTsPublish\Tests\Fixtures\Http\Resources\JoinFloor;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Workbench\App\ValueObjects\CreditLine;

/**
 * A test-only resource writing keys of a local that holds a `merge()` read through a join, one form to a key, each a
 * helper spread alone so its unit reads apart (GH-161 PR #192 T4).
 *
 * @property-read CreditLine $resource
 */
class WritePastMergeResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        return [
            'overwritten' => [...$this->overwritten()],
            'guarded' => [...$this->guarded()],
            'heldLate' => [...$this->heldLate()],
            'unsetFirst' => [...$this->unsetFirst()],
            'heldAfter' => [...$this->heldAfter()],
            'defaulted' => [...$this->defaulted()],
            'added' => [...$this->added()],
            'appended' => [...$this->appended()],
            'unsetOnly' => [...$this->unsetOnly()],
            'helper' => [...$this->helper()],
            'parameter' => [...$this->parameter($this->merged())],
            'copied' => [...$this->copied()],
            'spread' => [...$this->spread()],
            'coalesced' => [...$this->coalesced()],
            'guardFilled' => [...$this->guardFilled()],
            'guardReadTwice' => [...$this->guardReadTwice()],
            'wholeFilled' => [...$this->wholeFilled()],
            'claimWritten' => [...$this->claimWritten()],
            'claimAdded' => [...$this->claimAdded()],
            'claimCoalesced' => [...$this->claimCoalesced()],
            'claimCopied' => [...$this->claimCopied()],
            'claimReadFirst' => [...$this->claimReadFirst()],
            'claimKept' => [...$this->claimKept()],
        ];
    }

    /** @return array<string, mixed> */
    private function overwritten(): array
    {
        $row = ['b' => 's', $this->merge($this->resource->flag ? ['a' => 1] : ['a' => 'x'])];
        $row['a'] = true;

        return ['row' => $row];
    }

    /** @return array<string, mixed> */
    private function guarded(): array
    {
        $row = ['id' => 1, $this->merge(function () {
            if ($this->resource->pick === 'x') {
                return [];
            }

            return $this->resource->flag ? ['a' => 1] : ['a' => 'x'];
        })];
        $row['q'] = 2;

        return ['row' => $row];
    }

    /** @return array<string, mixed> */
    private function heldLate(): array
    {
        $row = $this->merged();

        if ($this->resource->pick === 'x') {
            $row['q'] = 5;
        }

        $row['q'] ??= 'z';

        return ['row' => $row];
    }

    /** @return array<string, mixed> */
    private function unsetFirst(): array
    {
        $row = ['b' => 's', 'q' => 5, $this->merge($this->resource->flag ? ['a' => 1] : [])];

        if ($this->resource->pick === 'x') {
            unset($row['q']);
        }

        $row['q'] = 'z';

        return ['row' => $row];
    }

    /** @return array<string, mixed> */
    private function heldAfter(): array
    {
        $row = ['b' => 's', $this->merge($this->resource->flag ? ['a' => 1] : []), 'w' => 1];
        $row['w'] = 'z';

        return ['row' => $row];
    }

    /** @return array<string, mixed> */
    private function defaulted(): array
    {
        $arm = $this->resource->pick === 'x' ? ['a' => 1] : ['a' => 'x'];
        $row = ['b' => 's', $this->mergeWhen($this->resource->flag, $arm, [])];
        $row['q'] = 'z';

        return ['row' => $row];
    }

    /** @return array<string, mixed> */
    private function added(): array
    {
        $row = ['b' => 's', $this->merge($this->resource->flag ? ['a' => 1] : [])];
        $row += ['q' => 'z'];

        return ['row' => $row];
    }

    /** @return array<string, mixed> */
    private function appended(): array
    {
        $row = ['b' => 's', $this->merge($this->resource->flag ? ['a' => 1] : [])];
        $row[] = 5;

        return ['row' => $row];
    }

    /** @return array<string, mixed> */
    private function unsetOnly(): array
    {
        $row = ['b' => 's', $this->merge($this->resource->flag ? ['a' => 1] : ['a' => 'x'])];
        unset($row['a']);

        return ['row' => $row];
    }

    /** @return array<string, mixed> */
    private function helper(): array
    {
        $row = $this->merged();
        $row['q'] = 'z';

        return ['row' => $row];
    }

    /**
     * @param  array<array-key, mixed>  $row
     * @return array<array-key, mixed>
     */
    private function parameter(array $row): array
    {
        $row['q'] = 'z';

        return $row;
    }

    /** @return array<string, mixed> */
    private function copied(): array
    {
        $first = ['b' => 's', $this->merge($this->resource->flag ? ['a' => 1] : [])];
        $row = $first;
        $row['q'] = 'z';

        return ['row' => $row];
    }

    /** @return array<string, mixed> */
    private function spread(): array
    {
        $row = ['b' => 's', $this->merge($this->resource->flag ? ['a' => 1] : ['a' => 'x'])];

        return ['row' => [...$row, 'c' => 1]];
    }

    /** @return array<string, mixed> */
    private function coalesced(): array
    {
        $row = ['b' => 's', $this->merge($this->resource->flag ? ['a' => 1] : [])];
        $row['a'] ??= true;

        return ['row' => $row];
    }

    /** @return array<string, mixed> */
    private function guardFilled(): array
    {
        $row = ['b' => 's', $this->merge($this->extras())];
        $row['q'] ??= 2;

        return ['row' => $row];
    }

    /** @return array<string, mixed> */
    private function guardReadTwice(): array
    {
        $extras = (new GuardedJoinResource($this->resource))->guardedKey();
        $row = ['b' => 's', $this->merge([...(new GuardedJoinResource($this->resource))->guardedKey()])];
        $row['q'] ??= 2;

        return ['extras' => $extras, 'row' => $row];
    }

    /** @return array<string, mixed> */
    private function wholeFilled(): array
    {
        $row = ['b' => 's', $this->merge(['w' => 1])];
        $row['q'] ??= 2;

        return ['row' => $row];
    }

    /** @return array<string, mixed> */
    private function claimWritten(): array
    {
        $row = ['b' => 's', $this->merge($this->guardedFill())];
        $row['q'] = 2;

        return ['row' => $row];
    }

    /** @return array<string, mixed> */
    private function claimAdded(): array
    {
        $row = ['b' => 's', $this->merge($this->guardedFill())];
        $row += ['q' => 2];

        return ['row' => $row];
    }

    /** @return array<string, mixed> */
    private function claimCoalesced(): array
    {
        $row = ['b' => 's', $this->merge($this->guardedFill())];
        $row['a'] ??= 2;

        return ['row' => $row];
    }

    /** @return array<string, mixed> */
    private function claimCopied(): array
    {
        $first = ['b' => 's', $this->merge($this->guardedFill())];
        $row = $first;
        $row['q'] = 2;

        return ['row' => $row];
    }

    /** @return array<string, mixed> */
    private function claimReadFirst(): array
    {
        $extras = $this->guardedFill();
        $row = ['b' => 's', $this->merge([...$extras])];
        $row['a'] ??= 2;

        return ['row' => $row];
    }

    /** @return array<string, mixed> */
    private function claimKept(): array
    {
        $row = ['b' => 's', $this->merge($this->guardedFill())];

        return ['row' => $row];
    }

    /** @return array<string, mixed> */
    private function extras(): array
    {
        if ($this->resource->flag) {
            return ['a' => 1];
        }

        return [];
    }

    /** @return array<string, mixed> */
    private function guardedFill(): array
    {
        if ($this->resource->pick === 'x') {
            return [];
        }

        $extras = ['a' => 1];
        $extras['c'] ??= 2;

        return $extras;
    }

    /** @return array<array-key, mixed> */
    private function merged(): array
    {
        return ['b' => 's', $this->merge($this->resource->flag ? ['a' => 1] : [])];
    }
}
