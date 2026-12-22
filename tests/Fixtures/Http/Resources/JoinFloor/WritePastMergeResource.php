<?php

declare(strict_types=1);

namespace AbeTwoThree\LaravelTsPublish\Tests\Fixtures\Http\Resources\JoinFloor;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Workbench\App\ValueObjects\CreditLine;

/**
 * A test-only resource writing a key past a local's `merge()`, whose value Laravel's `filter()` sends over the write,
 * one form to a key, each a helper spread alone so its unit reads apart (GH-161 PR #192 T4).
 *
 * @property-read CreditLine $resource
 */
class WritePastMergeResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        return [
            'ternary' => [...$this->ternary()],
            'plain' => [...$this->plain()],
            'whole' => [...$this->whole()],
            'before' => [...$this->before()],
            'mergeWhen' => [...$this->whenMerged($request)],
            'twice' => [...$this->twice($request)],
            'nullable' => [...$this->nullable()],
            'unsetFirst' => [...$this->unsetFirst()],
            'oneBranch' => [...$this->oneBranch()],
            'copied' => [...$this->copied()],
            'helper' => [...$this->helper()],
            'passed' => [...$this->passed()],
            'spread' => [...$this->spread()],
            'readBack' => [...$this->readBack()],
            'overIndex' => [...$this->overIndex()],
            'mayBeEmpty' => [...$this->mayBeEmpty()],
        ];
    }

    /** @return array<string, mixed> */
    private function ternary(): array
    {
        $row = ['b' => 's', $this->merge($this->resource->flag ? ['a' => 1] : ['a' => 'x'])];
        $row['a'] = true;

        return ['row' => $row];
    }

    /** @return array<string, mixed> */
    private function plain(): array
    {
        $row = ['b' => 's', $this->merge(['a' => 1])];
        $row['a'] = true;

        return ['row' => $row];
    }

    /** @return array<string, mixed> */
    private function whole(): array
    {
        $row = ['b' => 's', $this->merge($this->resource->flag ? ['a' => 1] : ['a' => 'x'])];
        $row['a'] = true;

        return $row;
    }

    /** @return array<string, mixed> */
    private function before(): array
    {
        $row = ['a' => null, $this->merge($this->resource->flag ? ['a' => 1] : ['a' => 'x'])];
        $row['a'] = true;

        return ['row' => $row];
    }

    /** @return array<string, mixed> */
    private function whenMerged(Request $request): array
    {
        $row = ['b' => 's', $this->mergeWhen($request->has('c'), $this->resource->flag ? ['a' => 1] : ['a' => 'x'])];
        $row['a'] = true;

        return ['row' => $row];
    }

    /** @return array<string, mixed> */
    private function twice(Request $request): array
    {
        $row = ['b' => 's', $this->mergeWhen($request->has('c'), $this->resource->flag ? ['a' => 1] : ['a' => 'x'])];
        $row['a'] = true;
        $row['a'] = null;

        return ['row' => $row];
    }

    /** @return array<string, mixed> */
    private function nullable(): array
    {
        $row = ['b' => 's', $this->merge($this->resource->flag ? ['a' => 1] : ['a' => null])];
        $row['a'] ??= true;

        return ['row' => $row];
    }

    /** @return array<string, mixed> */
    private function unsetFirst(): array
    {
        $row = ['b' => 's', $this->merge($this->resource->flag ? ['a' => 1] : ['a' => 'x'])];
        unset($row['a']);
        $row['a'] = true;

        return ['row' => $row];
    }

    /** @return array<string, mixed> */
    private function oneBranch(): array
    {
        if ($this->resource->pick === 'x') {
            $row = ['b' => 's', $this->merge($this->resource->flag ? ['a' => 1] : ['a' => 'x'])];
        } else {
            $row = ['b' => 't'];
        }

        $row['a'] = true;

        return ['row' => $row];
    }

    /** @return array<string, mixed> */
    private function copied(): array
    {
        $built = ['b' => 's', $this->merge($this->resource->flag ? ['a' => 1] : ['a' => 'x'])];
        $row = $built;
        $row['a'] = true;

        return ['row' => $row];
    }

    /** @return array<string, mixed> */
    private function helper(): array
    {
        $row = $this->withMerge();
        $row['a'] = true;

        return ['row' => $row];
    }

    /** @return array<string, mixed> */
    private function passed(): array
    {
        return $this->overwritten(['b' => 's', $this->merge(['a' => 1])]);
    }

    /** @return array<string, mixed> */
    private function spread(): array
    {
        $row = [...$this->withMerge()];
        $row['a'] = true;

        return ['row' => $row];
    }

    /** @return array<string, mixed> */
    private function readBack(): array
    {
        $row = ['b' => 's', $this->merge($this->resource->flag ? ['a' => 1] : ['a' => 'x'])];
        $row['a'] = true;
        $row['c'] = $row['a'];

        return ['row' => $row];
    }

    /** @return array<string, mixed> */
    private function overIndex(): array
    {
        $row = ['b' => 's', $this->merge($this->resource->flag ? ['a' => 1] : ['a' => 'x'])];
        $row['a'] = true;
        unset($row[0]);

        return ['row' => $row];
    }

    /** @return array<string, mixed> */
    private function mayBeEmpty(): array
    {
        $row = ['b' => 's', $this->merge($this->resource->flag ? ['a' => 1] : [])];
        $row['z'] = 1;

        return ['row' => $row];
    }

    /**
     * An array holding a `merge()`, for a caller to write past.
     *
     * @return array<string, mixed>
     */
    private function withMerge(): array
    {
        $built = ['b' => 's', $this->merge($this->resource->flag ? ['a' => 1] : ['a' => 'x'])];
        $built['k'] = 2;

        return $built;
    }

    /**
     * The row given, with its `a` written over.
     *
     * @param  array<array-key, mixed>  $row
     * @return array<string, mixed>
     */
    private function overwritten(array $row): array
    {
        $row['a'] = true;

        return $row;
    }
}
