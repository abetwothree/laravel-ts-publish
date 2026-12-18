<?php

declare(strict_types=1);

namespace AbeTwoThree\LaravelTsPublish\Tests\Fixtures\Http\Resources;

use Workbench\App\Models\Post;

/**
 * A resource over a post, whose `options` attribute has the name of its base's private property.
 *
 * @mixin Post
 */
final class CollectedPrivateResource extends CollectedPrivateBaseResource {}
