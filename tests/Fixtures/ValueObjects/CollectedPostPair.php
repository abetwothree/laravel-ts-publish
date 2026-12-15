<?php

declare(strict_types=1);

namespace AbeTwoThree\LaravelTsPublish\Tests\Fixtures\ValueObjects;

use Workbench\App\Models\Post;

/** A pair holding the post its builder passes, sharing the post object. */
final class CollectedPostPair
{
    /**
     * Hold the pair.
     *
     * @param  array{post: Post}  $pair
     */
    public function __construct(public array $pair) {}
}
