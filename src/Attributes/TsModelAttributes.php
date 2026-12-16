<?php

declare(strict_types=1);

namespace AbeTwoThree\LaravelTsPublish\Attributes;

use Attribute;

/** Describes a helper that serializes visible stored attributes and appends. */
#[Attribute(Attribute::TARGET_METHOD)]
class TsModelAttributes
{
    public function __construct(
        public ?string $only = null,
        public ?string $except = null,
        public bool $wrapEnums = true,
    ) {}
}
