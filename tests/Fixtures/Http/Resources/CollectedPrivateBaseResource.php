<?php

declare(strict_types=1);

namespace AbeTwoThree\LaravelTsPublish\Tests\Fixtures\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** A base resource collecting beside `[]` a private property it fills with a `when()` value. */
abstract class CollectedPrivateBaseResource extends JsonResource
{
    /** @var array<string, string> */
    private array $options = [];

    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $this->options = ['a' => $this->when($this->title === 'x', 'y')];

        return ['options' => collect($this->options ?? [])];
    }
}
