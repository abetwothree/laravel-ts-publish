<?php

declare(strict_types=1);

namespace Workbench\App\Models\Concerns;

use AbeTwoThree\LaravelTsPublish\Attributes\TsDefaultResource;
use Workbench\App\Http\Resources\SharedModelResource;

#[TsDefaultResource(SharedModelResource::class)]
trait HasSharedModelResource {}
