<?php

declare(strict_types=1);

namespace AbeTwoThree\LaravelTsPublish\Tests\Fixtures\Http\Resources;

use Illuminate\Http\Resources\Json\JsonResource;

/**
 * A drop warning, then a direct one, in one subject read.
 */
class SealLedgerDropFirstResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray($request): array
    {
        return [
            'a' => $this->resource ? cache('u') : 'x',
            'b' => $this->label(...),
        ];
    }

    /**
     * A label a first-class callable names.
     */
    public function label(): string
    {
        return 'x';
    }
}
