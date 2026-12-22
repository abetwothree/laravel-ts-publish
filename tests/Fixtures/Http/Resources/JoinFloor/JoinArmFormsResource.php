<?php

declare(strict_types=1);

namespace AbeTwoThree\LaravelTsPublish\Tests\Fixtures\Http\Resources\JoinFloor;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Workbench\App\ValueObjects\CreditLine;

/**
 * A test-only resource whose helpers join arms keyed by a class constant, one form to a key (GH-161 PR #192 T7).
 *
 * @property-read CreditLine $resource
 */
class JoinArmFormsResource extends JsonResource
{
    public const string BY = 'by';

    public const int FIVE = 5;

    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        return [
            'constantSpread' => ['by' => $this->resource->author, ...$this->constantSpread()],
            'constantLocal' => [...$this->constantLocal()],
            'intConstant' => [...$this->intConstant()],
            'besideIntConstant' => [...$this->besideIntConstant()],
        ];
    }

    /** @return array<string, mixed> */
    private function constantSpread(): array
    {
        return $this->resource->flag ? [self::BY => 1] : [self::BY => 'z'];
    }

    /** @return array<string, mixed> */
    private function constantLocal(): array
    {
        $row = $this->resource->flag ? [self::BY => 1] : ['id' => 2];
        $row['k'] = 1;

        return $row;
    }

    /** @return array<int|string, mixed> */
    private function intConstant(): array
    {
        $row = $this->resource->flag ? [self::FIVE => 1] : ['id' => 2];
        $row['k'] = 1;

        return $row;
    }

    /** @return array<string, mixed> */
    private function besideIntConstant(): array
    {
        $five = $this->resource->flag ? [self::FIVE => 1] : ['id' => 2];
        $five['k'] = 1;
        $row = $this->resource->flag ? ['a' => 1] : ['a' => 'x'];
        $row['k'] = 1;

        return ['five' => $five, 'row' => $row];
    }
}
