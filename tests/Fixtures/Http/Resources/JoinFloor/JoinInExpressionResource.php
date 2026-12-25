<?php

declare(strict_types=1);

namespace AbeTwoThree\LaravelTsPublish\Tests\Fixtures\Http\Resources\JoinFloor;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Workbench\App\ValueObjects\CreditLine;

/**
 * A test-only resource assigning a local that holds a joined array inside another expression, one form to a key, each a
 * helper spread alone so its unit reads apart (GH-161 PR #192, review round 2 T1).
 *
 * @property-read CreditLine $resource
 */
class JoinInExpressionResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        return [
            'inIf' => [...$this->inIf()],
            'inNegatedIf' => [...$this->inNegatedIf()],
            'inIfPastWrite' => [...$this->inIfPastWrite()],
            'inMatchArm' => [...$this->inMatchArm()],
            'mergedInIf' => [...$this->mergedInIf()],
            'inArgument' => [...$this->inArgument()],
            'inAnd' => [...$this->inAnd()],
            'localInIf' => [...$this->localInIf()],
            'inForeach' => [...$this->inForeach()],
            'inCoalesce' => [...$this->inCoalesce()],
            'addedInIf' => [...$this->addedInIf()],
            'inChain' => [...$this->inChain()],
            'inOwnClosure' => [...$this->inOwnClosure()],
        ];
    }

    /** @return array<string, mixed> */
    private function inIf(): array
    {
        if ($a = $this->resource->flag ? ['a' => 'x'] : []) {
            $a['z'] = 1;
        }

        return ['row' => $a];
    }

    /** @return array<string, mixed> */
    private function inNegatedIf(): array
    {
        if (! $a = $this->resource->flag ? ['a' => 'x'] : []) {
            return ['row' => null];
        }

        $a['z'] = 1;

        return ['row' => $a];
    }

    /** @return array<string, mixed> */
    private function inIfPastWrite(): array
    {
        $a = ['a' => 1];

        if ($a = $this->resource->flag ? ['a' => 'x'] : ['b' => 1]) {
            $a['z'] = 1;
        }

        return ['row' => [...$a]];
    }

    /** @return array<string, mixed> */
    private function inMatchArm(): array
    {
        $a = ['a' => 1];

        match (true) {
            $this->resource->pick === 'x' => $a = $this->resource->flag ? ['a' => 'x'] : ['b' => 1],
            default => null,
        };

        $a['z'] = 1;

        return ['row' => [...$a]];
    }

    /** @return array<string, mixed> */
    private function mergedInIf(): array
    {
        if ($a = array_merge($this->resource->flag ? ['a' => 'x'] : [], ['c' => 1])) {
            $a['z'] = 1;
        }

        return ['row' => $a];
    }

    /** @return array<string, mixed> */
    private function inArgument(): array
    {
        if (count($a = $this->resource->flag ? ['a' => 'x'] : []) > 0) {
            $a['z'] = 1;
        }

        return ['row' => $a];
    }

    /** @return array<string, mixed> */
    private function inAnd(): array
    {
        $a = ['a' => 1];

        if ($this->resource->pick === 'x' && ($a = $this->resource->flag ? ['a' => 'x'] : ['b' => 1])) {
            $a['z'] = 1;
        }

        return ['row' => $a];
    }

    /** @return array<string, mixed> */
    private function localInIf(): array
    {
        if ($this->resource->flag) {
            $b = ['a' => 'x'];
        } else {
            $b = ['b' => 1];
        }

        if ($a = $b) {
            $a['z'] = 1;
        }

        return ['row' => $a];
    }

    /** @return array<string, mixed> */
    private function inForeach(): array
    {
        $a = ['a' => 1];
        $names = [];

        foreach (($a = $this->resource->flag ? ['a' => 'x'] : ['b' => 1]) as $name => $value) {
            $names[] = $name;
        }

        $a['z'] = 1;

        return ['row' => [...$a]];
    }

    /** @return array<string, mixed> */
    private function inCoalesce(): array
    {
        $held = null;
        $kept = $held ?? ($a = $this->resource->flag ? ['a' => 'x'] : ['b' => 1]);
        $a['z'] = 1;

        return ['row' => [...$a]];
    }

    /** @return array<string, mixed> */
    private function addedInIf(): array
    {
        $a = ['p' => 1];

        if ($a += $this->resource->flag ? ['a' => 'x'] : ['b' => 1]) {
            $a['z'] = 1;
        }

        return ['row' => $a];
    }

    /** @return array<string, mixed> */
    private function inChain(): array
    {
        $b = $a = $this->resource->flag ? ['a' => 'x'] : ['b' => 1];
        $a['z'] = 1;

        return ['row' => $a];
    }

    /** @return array<string, mixed> */
    private function inOwnClosure(): array
    {
        $a = $this->resource->flag ? ['a' => 'x'] : ['b' => 1];
        $empty = function (): bool {
            return ($a = $this->resource->flag ? ['a' => 1] : ['c' => 1]) === [];
        };
        $a['z'] = $empty() ? 0 : 1;

        return ['row' => $a];
    }
}
