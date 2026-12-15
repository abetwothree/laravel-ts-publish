<?php

declare(strict_types=1);

namespace AbeTwoThree\LaravelTsPublish\Tests\Fixtures\ValueObjects;

use Workbench\App\Models\Post;

/** A holder keeping the post its builder passes. */
final class CollectedPostHolder
{
    /**
     * Hold the post.
     */
    public function __construct(public Post $post) {}
}
