<?php

declare(strict_types=1);

namespace AbeTwoThree\LaravelTsPublish\Tests\Fixtures\Models;

use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Workbench\App\Models\Post;

/** A test-only post on the `posts` table, after another, collecting its own options in a method and in two accessors. */
class CollectingPost extends Post
{
    protected $table = 'posts';

    /**
     * The post this one follows.
     *
     * @return BelongsTo<self, $this>
     */
    public function previous(): BelongsTo
    {
        return $this->belongsTo(self::class, 'category_id');
    }

    /**
     * The options' items, none where it holds none.
     */
    public function optionList()
    {
        return collect($this->options ?? []);
    }

    /**
     * The options' items, as the old-style accessor `option_bag_old` reads them.
     */
    public function getOptionBagOldAttribute()
    {
        return collect($this->options ?? []);
    }

    /**
     * The options' items, as the `option_bag` accessor reads them.
     */
    protected function optionBag(): Attribute
    {
        return Attribute::make(get: fn () => collect($this->options ?? []));
    }
}
