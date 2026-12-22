<?php

declare(strict_types=1);

namespace AbeTwoThree\LaravelTsPublish\Tests\Fixtures\Http\Resources\JoinFloor;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Workbench\App\ValueObjects\CreditLine;

/**
 * A test-only resource returning an `array_merge()` whose later helper writes `by` as a `when()` value (GH-161 B2r M1).
 *
 * @property-read CreditLine $resource
 */
class ReturnedMergeWhenHelperResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        return array_merge(['id' => 1, 'by' => 1], $this->titledWhen());
    }

    /**
     * The title under `by` where the line is flagged.
     *
     * @return array<string, mixed>
     */
    private function titledWhen(): array
    {
        return ['by' => $this->when($this->resource->flag, $this->resource->title)];
    }
}
