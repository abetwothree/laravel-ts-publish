<?php

declare(strict_types=1);

namespace AbeTwoThree\LaravelTsPublish\Tests\Fixtures\Http\Resources\JoinFloor;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Workbench\App\ValueObjects\CreditLine;

/**
 * A test-only resource whose helpers chain 8 links, each one a ternary of the helper before and a merge onto it, so
 * each link reads the one before twice: past a base read's budget at 8 links, within it at 7 (GH-161 PR #192).
 *
 * @property-read CreditLine $resource
 */
class ChainedHelperCallsResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        return [
            'x' => [...$this->link8(), 'z' => 1],
            'y' => [...$this->link7(), 'z' => 1],
        ];
    }

    /**
     * The first link.
     *
     * @return array{k0: int}
     */
    private function link0(): array
    {
        return ['k0' => 0];
    }

    /**
     * Link 1: the link before, or it with one more key.
     *
     * @return array<string, mixed>
     */
    private function link1(): array
    {
        return $this->resource->flag ? $this->link0() : array_merge($this->link0(), ['k1' => $this->resource->title]);
    }

    /**
     * Link 2: the link before, or it with one more key.
     *
     * @return array<string, mixed>
     */
    private function link2(): array
    {
        return $this->resource->flag ? $this->link1() : array_merge($this->link1(), ['k2' => $this->resource->title]);
    }

    /**
     * Link 3: the link before, or it with one more key.
     *
     * @return array<string, mixed>
     */
    private function link3(): array
    {
        return $this->resource->flag ? $this->link2() : array_merge($this->link2(), ['k3' => $this->resource->title]);
    }

    /**
     * Link 4: the link before, or it with one more key.
     *
     * @return array<string, mixed>
     */
    private function link4(): array
    {
        return $this->resource->flag ? $this->link3() : array_merge($this->link3(), ['k4' => $this->resource->title]);
    }

    /**
     * Link 5: the link before, or it with one more key.
     *
     * @return array<string, mixed>
     */
    private function link5(): array
    {
        return $this->resource->flag ? $this->link4() : array_merge($this->link4(), ['k5' => $this->resource->title]);
    }

    /**
     * Link 6: the link before, or it with one more key.
     *
     * @return array<string, mixed>
     */
    private function link6(): array
    {
        return $this->resource->flag ? $this->link5() : array_merge($this->link5(), ['k6' => $this->resource->title]);
    }

    /**
     * Link 7: the link before, or it with one more key.
     *
     * @return array<string, mixed>
     */
    private function link7(): array
    {
        return $this->resource->flag ? $this->link6() : array_merge($this->link6(), ['k7' => $this->resource->title]);
    }

    /**
     * Link 8: the link before, or it with one more key.
     *
     * @return array<string, mixed>
     */
    private function link8(): array
    {
        return $this->resource->flag ? $this->link7() : array_merge($this->link7(), ['k8' => $this->resource->title]);
    }
}
