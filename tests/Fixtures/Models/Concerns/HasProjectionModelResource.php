<?php

declare(strict_types=1);

namespace AbeTwoThree\LaravelTsPublish\Tests\Fixtures\Models\Concerns;

use AbeTwoThree\LaravelTsPublish\Attributes\TsDefaultResource;
use Workbench\App\Http\Resources\ModelAttributesResource;
use Workbench\App\Models\Concerns\HasSharedModelResource;

#[TsDefaultResource(ModelAttributesResource::class)]
trait HasProjectionModelResource
{
    use HasSharedModelResource;
}
