<?php

declare(strict_types=1);

namespace AbeTwoThree\LaravelTsPublish\Attributes;

use Attribute;

/** Declares a shared fallback serializer for a model and its descendants. */
#[Attribute(Attribute::TARGET_CLASS)]
class TsDefaultResource
{
    public function __construct(
        public string $resource,
    ) {}
}
