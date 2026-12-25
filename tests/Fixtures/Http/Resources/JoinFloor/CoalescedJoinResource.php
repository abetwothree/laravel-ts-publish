<?php

declare(strict_types=1);

namespace AbeTwoThree\LaravelTsPublish\Tests\Fixtures\Http\Resources\JoinFloor;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Workbench\App\ValueObjects\CreditLine;

/**
 * A test-only resource filling by `??=` a key one path holds through `when()` and another leaves unset, one form to a
 * key, each a helper spread alone so its unit reads apart (GH-161 PR #192 T3).
 *
 * @property-read CreditLine $resource
 */
class CoalescedJoinResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        return [
            'ternary' => [...$this->ternary($request)],
            'nullDefault' => [...$this->nullDefault($request)],
            'ifElse' => [...$this->ifElse($request)],
            'merged' => [...$this->merged($request)],
            'matched' => [...$this->matched($request)],
            'helper' => [...$this->helper($request)],
            'everyArm' => [...$this->everyArm($request)],
            'plain' => [...$this->plain()],
            'plus' => [...$this->plus($request)],
        ];
    }

    /** @return array<string, mixed> */
    private function ternary(Request $request): array
    {
        $row = $this->resource->flag ? ['id' => 1, 'by' => $this->when($request->has('c'), 7)] : ['id' => 2];
        $row['by'] ??= 'z';

        return $row;
    }

    /** @return array<string, mixed> */
    private function nullDefault(Request $request): array
    {
        $row = $this->resource->flag ? ['id' => 1, 'by' => $this->when($request->has('c'), 7)] : ['id' => 2];
        $row['by'] ??= null;

        return $row;
    }

    /** @return array<string, mixed> */
    private function ifElse(Request $request): array
    {
        if ($this->resource->flag) {
            $picked = ['id' => 1, 'by' => $this->when($request->has('c'), 7)];
        } else {
            $picked = ['id' => 2];
        }

        $row = $picked;
        $row['by'] ??= 'z';

        return $row;
    }

    /** @return array<string, mixed> */
    private function merged(Request $request): array
    {
        $row = array_merge(['id' => 1], $this->resource->flag ? ['by' => $this->when($request->has('c'), 7)] : []);
        $row['by'] ??= 'z';

        return $row;
    }

    /** @return array<string, mixed> */
    private function matched(Request $request): array
    {
        $row = match ($this->resource->pick) {
            'x' => ['id' => 1, 'by' => $this->when($request->has('c'), 7)],
            default => ['id' => 2],
        };
        $row['by'] ??= 'z';

        return $row;
    }

    /** @return array<string, mixed> */
    private function helper(Request $request): array
    {
        $row = $this->returnedApart($request);
        $row['by'] ??= 'z';

        return $row;
    }

    /** @return array<string, mixed> */
    private function returnedApart(Request $request): array
    {
        if ($this->resource->flag) {
            return ['id' => 1, 'by' => $this->when($request->has('c'), 7)];
        }

        return ['id' => 2];
    }

    /**
     * Every path sets the key, so no default lands.
     *
     * @return array<string, mixed>
     */
    private function everyArm(Request $request): array
    {
        $row = $this->resource->flag
            ? ['id' => 1, 'by' => $this->when($request->has('c'), 7)]
            : ['id' => 2, 'by' => $this->when($request->has('c'), 8)];
        $row['by'] ??= 'z';

        return $row;
    }

    /** @return array<string, mixed> */
    private function plain(): array
    {
        $row = $this->resource->flag ? ['id' => 1, 'by' => 7] : ['id' => 2];
        $row['by'] ??= 'z';

        return $row;
    }

    /** @return array<string, mixed> */
    private function plus(Request $request): array
    {
        $row = $this->resource->flag ? ['id' => 1, 'by' => $this->when($request->has('c'), 7)] : ['id' => 2];
        $row += ['by' => 'z'];

        return $row;
    }
}
