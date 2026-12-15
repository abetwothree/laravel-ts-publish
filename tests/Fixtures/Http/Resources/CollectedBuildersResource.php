<?php

declare(strict_types=1);

namespace AbeTwoThree\LaravelTsPublish\Tests\Fixtures\Http\Resources;

use AbeTwoThree\LaravelTsPublish\Tests\Fixtures\ValueObjects\CollectedSeries;
use AbeTwoThree\LaravelTsPublish\Tests\Fixtures\ValueObjects\CollectedSeriesBuilder;
use AbeTwoThree\LaravelTsPublish\Tests\Fixtures\ValueObjects\CollectedSeriesFactory;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Workbench\App\Models\Post;

/**
 * A resource collecting beside `[]` the arrays of series that factories, builders, withers, setters and its own
 * helpers make or are handed. A `when()` value any of them is handed reaches the client as `{}`, since the filter never
 * enters a Collection, whatever the series declares. Left open, so its `static::` helper call keeps that spelling.
 *
 * @mixin Post
 */
class CollectedBuildersResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $factory = new CollectedSeriesFactory;
        $made = new CollectedSeriesFactory()->make(['a' => $this->when($this->title === 'x', 1)]);
        $data = ['a' => $this->when($this->title === 'x', 1)];
        $set = new CollectedSeries(['a' => 2]);
        $set->setSeries(['a' => $this->when($this->title === 'x', 1)]);
        $reset = new CollectedSeries(['a' => 2]);
        $reset->setSeries(['a' => 1]);

        return [
            'factory_local' => collect($this->id > 1 ? $factory->make(['a' => $this->when($this->title === 'x', 1)])->series : []),
            'factory_new' => collect($this->id > 1 ? new CollectedSeriesFactory()->make(['a' => $this->when($this->title === 'x', 1)])->series : []),
            'factory_app' => collect($this->id > 1 ? app(CollectedSeriesFactory::class)->make(['a' => $this->when($this->title === 'x', 1)])->series : []),
            'factory_local_all' => collect($this->id > 1 ? $factory->make(['a' => $this->when($this->title === 'x', 1)])->all() : []),
            'factory_held' => collect($this->id > 1 ? $made->series : []),
            'factory_data_local' => collect($this->id > 1 ? $factory->make($data)->series : []),
            'app_params' => collect($this->id > 1 ? app(CollectedSeries::class, ['series' => ['a' => $this->when($this->title === 'x', 1)]])->series : []),
            'builder_new' => collect($this->id > 1 ? new CollectedSeriesBuilder()->with(['a' => $this->when($this->title === 'x', 1)])->build()->series : []),
            'builder_static' => collect($this->id > 1 ? CollectedSeriesBuilder::make()->with(['a' => $this->when($this->title === 'x', 1)])->build()->series : []),
            'builder_all' => collect($this->id > 1 ? new CollectedSeriesBuilder()->with(['a' => $this->when($this->title === 'x', 1)])->build()->all() : []),
            'wither' => collect($this->id > 1 ? CollectedSeries::from(['a' => 2])->withSeries(['a' => $this->when($this->title === 'x', 1)])->series : []),
            'setter' => collect($this->id > 1 ? $set->series : []),
            'self_helper' => collect($this->id > 1 ? self::conditionalSeries()->series : []),
            'static_helper' => collect($this->id > 1 ? static::conditionalSeries()->series : []),
            'setter_plain' => collect($this->id > 1 ? $reset->series : []),
            'created' => collect($this->id > 1 ? new CollectedSeries(['a' => 1])->series : []),
            'made' => collect($this->id > 1 ? CollectedSeries::from(['a' => 1])->series : []),
            'made_returned' => collect($this->id > 1 ? CollectedSeries::from(['a' => 1])->all() : []),
            'helper_set' => $this->resetSeries(new CollectedSeries(['a' => 2])),
            'helper_read' => $this->readSeries(new CollectedSeries(['a' => 1])),
            'helper_all' => $this->allSeries(new CollectedSeries(['a' => 1])),
        ];
    }

    /**
     * Builds a series whose key shows only for one title.
     */
    private function conditionalSeries(): CollectedSeries
    {
        return new CollectedSeries(['a' => $this->when($this->title === 'x', 1)]);
    }

    /**
     * Collects a series, or none, after setting on it a key that shows only for one title; no return type is declared,
     * so its body is read.
     */
    private function resetSeries(CollectedSeries $series)
    {
        $series->setSeries(['a' => $this->when($this->title === 'x', 1)]);

        return collect($this->id > 1 ? $series->series : []);
    }

    /**
     * Collects a series as it was built, or none.
     */
    private function readSeries(CollectedSeries $series)
    {
        return collect($this->id > 1 ? $series->series : []);
    }

    /**
     * Collects a series' own array, or none.
     */
    private function allSeries(CollectedSeries $series)
    {
        return collect($this->id > 1 ? $series->all() : []);
    }
}
