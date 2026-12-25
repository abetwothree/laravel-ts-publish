<?php

declare(strict_types=1);

namespace AbeTwoThree\LaravelTsPublish\Tests\Fixtures\Models;

use AbeTwoThree\LaravelTsPublish\Attributes\TsCasts;
use Workbench\App\Models\Post;

/** A test-only model on the `posts` table whose own `#[TsCasts]` types every `label_` key. */
#[TsCasts(['[key: `label_${string}`]' => 'number'])]
class LabelCastPost extends Post
{
    protected $table = 'posts';
}
