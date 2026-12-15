<?php

declare(strict_types=1);

namespace AbeTwoThree\LaravelTsPublish\Tests\Fixtures\Http\Resources;

use AbeTwoThree\LaravelTsPublish\Tests\Fixtures\ValueObjects\CollectedOpenSeries;
use AbeTwoThree\LaravelTsPublish\Tests\Fixtures\ValueObjects\CollectedPostHolder;
use AbeTwoThree\LaravelTsPublish\Tests\Fixtures\ValueObjects\CollectedPostPair;
use AbeTwoThree\LaravelTsPublish\Tests\Fixtures\ValueObjects\CollectedSeries;
use AbeTwoThree\LaravelTsPublish\Tests\Fixtures\ValueObjects\CollectedSeriesHolder;
use AbeTwoThree\LaravelTsPublish\Tests\Fixtures\ValueObjects\CollectedSeriesPresenter;
use AbeTwoThree\LaravelTsPublish\Tests\Fixtures\ValueObjects\CollectedSeriesSource;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Workbench\App\Models\Post;

/**
 * A resource collecting beside `[]` the arrays of objects a call returns, the resource builds or shares between
 * names. A `when()` value that reaches one, by an argument, the resource itself or a shared handle, is sent as `{}`,
 * since the filter never enters a Collection, whatever the object declares.
 *
 * @mixin Post
 */
final class CollectedReceiversResource extends JsonResource implements CollectedSeriesSource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $aliased = new CollectedSeries(['a' => 2]);
        $alias = $aliased;
        $aliased->setSeries(['a' => $this->when($this->title === 'x', 1)]);
        $inner = new CollectedSeries(['a' => 2]);
        $shared = new CollectedSeriesHolder($inner);
        $inner->setSeries(['a' => $this->when($this->title === 'x', 1)]);
        $tapped = new CollectedSeriesHolder(new CollectedSeries(['a' => 2]));
        tap($tapped->inner, fn (CollectedSeries $series) => $series->setSeries(['a' => $this->when($this->title === 'x', 1)]));
        $replaced = new CollectedSeries(['a' => 2]);
        $after = new CollectedSeries(['a' => 1]);
        $again = new CollectedSeries(['a' => 1]);
        $paired = new CollectedPostPair(['post' => $this->resource]);

        return [
            'model_helper' => collect($this->id > 1 ? $this->draft()->options : []),
            'model_chain' => collect($this->id > 1 ? new Post()->forceFill(['options' => ['a' => $this->when($this->title === 'x', 'y')]])->options : []),
            'model_app' => collect($this->id > 1 ? app(Post::class)->forceFill(['options' => ['a' => $this->when($this->title === 'x', 'y')]])->options : []),
            'model_chain_plain' => collect($this->id > 1 ? new Post()->forceFill(['options' => ['a' => 'y']])->options : []),
            'model_ternary' => collect($this->id > 1 ? ($this->id > 2 ? $this->draft() : $this->resource)->options : []),
            'model_member' => collect($this->id > 1 ? new CollectedPostHolder($this->draft())->post->options : []),
            'presenter_new' => collect($this->id > 1 ? new CollectedSeriesPresenter($this)->series : []),
            'presenter_static' => collect($this->id > 1 ? CollectedSeriesPresenter::of($this)->series : []),
            'alias' => collect($this->id > 1 ? $alias->series : []),
            'shared' => collect($this->id > 1 ? $shared->all() : []),
            'tapped' => collect($this->id > 1 ? $tapped->all() : []),
            'replaced' => collect($this->id > 1 ? $replaced->replace(['a' => $this->when($this->title === 'x', 1)]) : []),
            'made_static' => collect($this->id > 1 ? CollectedOpenSeries::make(['a' => 1])->series : []),
            'self_static' => collect($this->id > 1 ? self::plainSeries()->series : []),
            'after_kept' => collect($this->id > 1 ? $after->series : []),
            'after_all' => $after->all(),
            'again_kept' => collect($this->id > 1 ? $again->all() : []),
            'again_all' => $again->all(),
            'pair_kept' => collect($this->id > 1 ? $paired->pair : []),
            'pair_after' => $paired->pair['post']->forceFill(['options' => ['a' => $this->when($this->title === 'x', 'y')]])->id,
        ];
    }

    /**
     * The array a series built from this resource holds, its key shown only for one title.
     *
     * @return array{a: int}
     */
    public function seriesPairs(): array
    {
        return ['a' => $this->when($this->title === 'x', 1)];
    }

    /**
     * Builds a series of plain values; a static body holds no `$this`.
     */
    private static function plainSeries(): CollectedSeries
    {
        return new CollectedSeries(['a' => 1]);
    }

    /**
     * Builds an unsaved post whose option shows only for one title.
     */
    private function draft(): Post
    {
        return new Post()->forceFill(['options' => ['a' => $this->when($this->title === 'x', 'y')]]);
    }
}
