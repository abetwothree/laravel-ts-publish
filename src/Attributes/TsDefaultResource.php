<?php

declare(strict_types=1);

namespace AbeTwoThree\LaravelTsPublish\Attributes;

use Attribute;

/** Declares a shared fallback serializer on a model or reusable model trait. */
#[Attribute(Attribute::TARGET_CLASS)]
class TsDefaultResource
{
    public function __construct(
        public string $resource,
    ) {}
}
