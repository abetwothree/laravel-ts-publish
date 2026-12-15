<?php

declare(strict_types=1);

namespace AbeTwoThree\LaravelTsPublish\Tests\Fixtures\Http\Resources;

use AbeTwoThree\LaravelTsPublish\Tests\Fixtures\ValueObjects\ConditionalDefaultedPresenter;
use AbeTwoThree\LaravelTsPublish\Tests\Fixtures\ValueObjects\ConditionalHolder;
use AbeTwoThree\LaravelTsPublish\Tests\Fixtures\ValueObjects\ConditionalOpenPresenter;
use AbeTwoThree\LaravelTsPublish\Tests\Fixtures\ValueObjects\DefaultedPresenter;
use AbeTwoThree\LaravelTsPublish\Tests\Fixtures\ValueObjects\OpenPresenter;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Workbench\App\Models\Post;

/**
 * A resource collecting pairs beside `[]` from presenters a subclass overrides and from a holder making `when()`
 * values. A MissingValue one holds reaches the client as `{}`, since the filter never enters a Collection.
 *
 * @mixin Post
 */
final class CollectedOverridesResource extends JsonResource
{
    /**
     * Wrap a post, holding presenters typed as their open or abstract parent, and a holder, beside it.
     */
    public function __construct(
        mixed $resource,
        private readonly OpenPresenter $open = new ConditionalOpenPresenter,
        private readonly DefaultedPresenter $defaulted = new ConditionalDefaultedPresenter,
        private readonly ConditionalHolder $holder = new ConditionalHolder,
    ) {
        parent::__construct($resource);
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'overridden' => collect($this->id > 1 ? $this->open->present() : []),
            'defaulted' => collect($this->id > 1 ? $this->defaulted->present() : []),
            'held' => collect($this->id > 1 ? $this->holder->pair : []),
            'fixed' => collect($this->id > 1 ? $this->open->fixed() : []),
            'created' => collect($this->id > 1 ? new OpenPresenter()->present() : []),
        ];
    }
}
