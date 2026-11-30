<?php

declare(strict_types=1);

namespace AbeTwoThree\LaravelTsPublish\Tests\Fixtures\DroppedArmsCorpus;

use Illuminate\Http\Resources\Json\JsonResource;
use Workbench\App\Models\Post;
use Workbench\App\Support\Opaque;

/**
 * A resource base whose helper returns a row whose `k` no rule types, or a typed one beside a spread no rule reads, for
 * a subclass to spread through `parent::`.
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
}
