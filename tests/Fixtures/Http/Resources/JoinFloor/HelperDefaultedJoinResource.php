<?php

declare(strict_types=1);

namespace AbeTwoThree\LaravelTsPublish\Tests\Fixtures\Http\Resources\JoinFloor;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Workbench\App\ValueObjects\CreditLine;

/**
 * A test-only resource passing a branched local to a helper that fills a default into it, one form to a key, each
 * spread alone so its unit reads apart (GH-161 PR #192 T10).
 *
 * @property-read CreditLine $resource
 */
class HelperDefaultedJoinResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        $joined = $this->resource->flag ? ['n' => 1, 'a' => true] : ['n' => 2];
        $joined['k'] = 1;

        $built = ['n' => 2];

        if ($this->resource->flag) {
            $built['a'] = true;
        }

        $built['k'] = 1;

        $whenValue = ['n' => 1, 'a' => $this->when($request->has('c'), true)];
        $whenValue['k'] = 1;

        $whenInOneArm = $this->resource->flag ? ['n' => 1, 'a' => $this->when($request->has('c'), true)] : ['n' => 2];
        $whenInOneArm['k'] = 1;

        $eitherWay = ['n' => 1];

        if ($this->resource->flag) {
            $eitherWay['a'] = $this->when($request->has('c'), true);
        }

        $eitherWay['k'] = 1;

        $mergesIt = ['b' => 's', $this->merge($this->extras())];
        $holdsWhen = ['b' => 't', 'a' => $this->when($this->resource->flag, 1)];

        return [
            'coalesced' => [...$this->filled($joined)],
            'added' => [...$this->summed($joined)],
            'ifBuilt' => [...$this->filled($built)],
            'whenValue' => [...$this->filled($whenValue)],
            'whenInOneArm' => [...$this->filled($whenInOneArm)],
            'eitherArm' => [...$this->filled($this->resource->pick === 'x' ? $eitherWay : $built)],
            'spreadArm' => ['a' => 5, ...($this->resource->pick === 'x' ? $eitherWay : $built)],
            'pastMerge' => [...$this->filled(['b' => 's', $this->merge($this->extras())])],
            'addedPastMerge' => [...$this->summed(['b' => 's', $this->merge($this->extras())])],
            'eitherMerge' => [...$this->filled($this->resource->pick === 'x' ? $mergesIt : ['b' => 't', $this->merge($this->extras())])],
            'mergeOrWhen' => [...$this->filled($this->resource->pick === 'x' ? $mergesIt : $holdsWhen)],
        ];
    }

    /**
     * The row given, with a default for a key it may lack.
     *
     * @param  array<string, mixed>  $row
     * @return array<string, mixed>
     */
    private function filled(array $row): array
    {
        $row['a'] ??= 'none';

        return $row;
    }

    /**
     * The row given, with a default laid by `+=`.
     *
     * @param  array<string, mixed>  $row
     * @return array<string, mixed>
     */
    private function summed(array $row): array
    {
        $row += ['a' => 'none'];

        return $row;
    }

    /**
     * An array `merge()` lays under `a`, and nothing where the flag is off.
     *
     * @return array<string, mixed>
     */
    private function extras(): array
    {
        $extras = [];

        if ($this->resource->flag) {
            $extras['a'] = 1;
        }

        return $extras;
    }
}
