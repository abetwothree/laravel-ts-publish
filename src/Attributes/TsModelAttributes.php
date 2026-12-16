<?php

declare(strict_types=1);

namespace AbeTwoThree\LaravelTsPublish\Attributes;

use Attribute;

/** Describes visible model attributes and resource-local computed selections. */
#[Attribute(Attribute::TARGET_METHOD)]
class TsModelAttributes
{
    public function __construct(
        public ?string $only = null,
        public ?string $except = null,
        public bool $wrapEnums = true,
        public ?string $append = null,
    ) {}
}
