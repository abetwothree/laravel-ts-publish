<?php

declare(strict_types=1);

namespace AbeTwoThree\LaravelTsPublish\Tests\Fixtures\Models;

use AbeTwoThree\LaravelTsPublish\Attributes\TsDefaultResource;
use AbeTwoThree\LaravelTsPublish\Tests\Fixtures\Models\Concerns\HasProjectionModelResource;
use Workbench\App\Http\Resources\ModelAttributesResource;
use Workbench\App\Models\Concerns\HasSharedModelResource;
use Workbench\App\Models\SerializedPost;

#[TsDefaultResource(ModelAttributesResource::class)]
class ExplicitDefaultSerializedPost extends SerializedPost
{
    use HasProjectionModelResource;
    use HasSharedModelResource;
}
