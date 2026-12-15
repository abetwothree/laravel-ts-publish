<?php

declare(strict_types=1);

namespace AbeTwoThree\LaravelTsPublish\Tests\Fixtures\Http\Resources;

use AbeTwoThree\LaravelTsPublish\Tests\Fixtures\ValueObjects\CollectedSeries;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Workbench\App\Models\Post;

/**
 * A resource collecting beside `[]` the arrays of series it builds. A `when()` value it passes a series reaches the
 * client as `{}`, since the filter never enters a Collection, whatever the series declares.
 *
 * @mixin Post
 */
final class CollectedBuiltResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $series = new CollectedSeries(['a' => $this->when($this->title === 'x', 1)]);

        return [
            'built' => collect($this->id > 1 ? new CollectedSeries(['a' => $this->when($this->title === 'x', 1)])->series : []),
            'held' => collect($this->id > 1 ? $series->series : []),
            'returned' => collect($this->id > 1 ? new CollectedSeries(['a' => $this->when($this->title === 'x', 1)])->all() : []),
            'coalesced' => collect(new CollectedSeries(['a' => $this->when($this->title === 'x', 1)])->maybe ?? []),
            'helped' => collect($this->id > 1 ? $this->conditionalSeries()->series : []),
            'passed' => $this->collectedSeries(new CollectedSeries(['a' => $this->when($this->title === 'x', 1)])),
            'plain' => collect($this->id > 1 ? new CollectedSeries(['a' => 1])->series : []),
            'plain_returned' => collect($this->id > 1 ? new CollectedSeries(['a' => 1])->all() : []),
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
     * Collects a series' array, or none.
     */
    private function collectedSeries(CollectedSeries $series)
    {
        return collect($this->id > 1 ? $series->series : []);
    }
}
