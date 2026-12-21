<?php

declare(strict_types=1);

namespace AbeTwoThree\LaravelTsPublish\Tests\Fixtures\Http\Resources;

use Illuminate\Http\Resources\Json\JsonResource;

/**
 * A direct warning, then a drop warning, then another direct one, in one subject read.
 */
class SealLedgerDirectFirstResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray($request): array
    {
        return [
            'b' => $this->label(...),
            'a' => $this->resource ? cache('u') : 'x',
            'c' => $this->other(...),
        ];
    }

    /**
     * A label a first-class callable names.
     */
    public function label(): string
    {
        return 'x';
    }

    /**
     * Another label a first-class callable names.
     */
    public function other(): string
    {
        return 'y';
    }
}
