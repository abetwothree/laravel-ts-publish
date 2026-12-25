<?php

declare(strict_types=1);

namespace AbeTwoThree\LaravelTsPublish\Tests\Unit\Ast\Fixtures;

use AbeTwoThree\LaravelTsPublish\Attributes\TsCasts;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Workbench\App\Enums\Status;
use Workbench\App\Support\Opaque;

/**
 * A class-level cast adds a signature some of the resource's own keys do not fit.
 *
 * @property-read CoverShelf $resource
 */
#[TsCasts(['[key: string]' => 'string | number | boolean', 'cast' => 'Date'])]
final class ClassCastSignatureResource extends JsonResource
{
    public function __construct(CoverShelf $resource, private Status $status = Status::Published)
    {
        parent::__construct($resource);
    }

    public function toArray(Request $request): array
    {
        return [
            'total' => 1,
            'kind' => 'shelf',
            'status' => $this->status,
            'owner' => $this->resource->owner,
            'untyped' => Opaque::value(1),
            'cast' => 1,
        ];
    }
}
