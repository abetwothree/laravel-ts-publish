<?php

declare(strict_types=1);

namespace AbeTwoThree\LaravelTsPublish\Tests\Fixtures\Models;

use Illuminate\Database\Eloquent\Attributes\UseResource;
use Workbench\App\Http\Resources\PostResource;
use Workbench\App\Models\SerializedPost;

#[UseResource(PostResource::class)]
class ExplicitSerializedPost extends SerializedPost {}
