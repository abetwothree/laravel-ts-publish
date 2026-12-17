<?php

declare(strict_types=1);

namespace AbeTwoThree\LaravelTsPublish\Tests\Fixtures\ValueObjects;

/** An object holding the tags its maker hands it, under the declaration of what makers should hand it. */
final class CollectedTags
{
    /**
     * Hold tags.
     *
     * @param  array<string, int>  $tags
     */
    public function __construct(public array $tags = []) {}
}
