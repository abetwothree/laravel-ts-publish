<?php

declare(strict_types=1);

namespace AbeTwoThree\LaravelTsPublish\Attributes;

use Attribute;

/** Describes a helper that serializes canonical model relationships. */
#[Attribute(Attribute::TARGET_METHOD)]
class TsModelRelationships
{
    public function __construct(
        public ?string $only = null,
        public ?string $except = null,
        public bool $loadedOnly = true,
    ) {}
}
