<?php

declare(strict_types=1);

namespace AbeTwoThree\LaravelTsPublish\Tests\Fixtures\Http\Resources;

use AbeTwoThree\LaravelTsPublish\Tests\Fixtures\ValueObjects\CollectedBag;
use AbeTwoThree\LaravelTsPublish\Tests\Fixtures\ValueObjects\CollectedPairs;
use AbeTwoThree\LaravelTsPublish\Tests\Fixtures\ValueObjects\CollectedPresents;
use AbeTwoThree\LaravelTsPublish\Tests\Fixtures\ValueObjects\ConditionalPresenter;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Workbench\App\Models\Post;

/**
 * A resource collecting held objects' arrays beside `[]`. A MissingValue one holds reaches the client as `{}`, since the
 * filter never enters a Collection, whatever the method building it declares.
 *
 * @mixin Post
 */
final class CollectedPairsResource extends JsonResource
{
    /**
     * Wrap a post, holding a value object, a presenter and an Arrayable beside it.
     */
    public function __construct(
        mixed $resource,
        private readonly CollectedPairs $pairs = new CollectedPairs,
        private readonly CollectedPresents $presenter = new ConditionalPresenter,
        private readonly CollectedBag $bag = new CollectedBag,
    ) {
        parent::__construct($resource);
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'declared' => collect($this->id > 1 ? $this->pairs->declared() : []),
            'built' => collect($this->id > 1 ? $this->pairs->built() : []),
            'lied' => collect($this->id > 1 ? $this->pairs->lied() : []),
            'wrapped' => collect($this->id > 1 ? $this->pairs->wrap(['a' => 1]) : []),
            'wrapped_when' => collect($this->id > 1 ? $this->pairs->wrap(['a' => $this->when($this->title === 'x', 1)]) : []),
            'presented' => collect($this->id > 1 ? $this->presenter->present() : []),
            'bag' => collect($this->id > 1 ? $this->bag : []),
        ];
    }
}
