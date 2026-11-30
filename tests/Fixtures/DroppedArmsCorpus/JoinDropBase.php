<?php

declare(strict_types=1);

namespace AbeTwoThree\LaravelTsPublish\Tests\Fixtures\DroppedArmsCorpus;

use Illuminate\Http\Resources\Json\JsonResource;
use Workbench\App\Models\Post;
use Workbench\App\Support\Opaque;

/**
 * A resource base whose helpers return a row whose `k` no rule types, or a typed one beside a spread no rule reads, a
 * value no rule types, or rows beside the model's attributes, for a subclass to spread through `parent::`.
 *
 * @mixin Post
 */
abstract class JoinDropBase extends JsonResource
{
    /**
     * A row whose `k` no rule types, or a typed one beside a spread no rule reads.
     */
    protected function relayed(): array
    {
        if ($this->id > 2) {
            $row = $this->opaqueRow();

            return $row;
        }

        return ['k' => $this->title, ...Opaque::value([])];
    }

    /**
     * A row whose `k` no rule types.
     */
    protected function opaqueRow(): array
    {
        return ['k' => Opaque::value($this->title)];
    }

    /**
     * A value no rule types, or a row whose `k` may be one.
     */
    protected function twoReturns(): array
    {
        if ($this->id > 5) {
            return Opaque::value($this->title);
        }

        return ['k' => $this->maybeTitle()];
    }

    /**
     * A row whose `k` may be a value no rule types, beside the model's attributes.
     */
    protected function withAttributes(): array
    {
        return ['k' => $this->maybeTitle(), ...$this->resource->getAttributes()];
    }

    /**
     * The title, or a value no rule types.
     */
    protected function maybeTitle(): mixed
    {
        return $this->id > 1 ? $this->title : Opaque::value($this->title);
    }
}
