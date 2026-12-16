<?php

declare(strict_types=1);

namespace AbeTwoThree\LaravelTsPublish\Tests\Unit\Ast\Fixtures;

use AbeTwoThree\LaravelTsPublish\Tests\Fixtures\Models\CollectingPost;
use AbeTwoThree\LaravelTsPublish\Tests\Fixtures\ValueObjects\CollectedPairs;
use AbeTwoThree\LaravelTsPublish\Tests\Fixtures\ValueObjects\CollectedPostHolder;
use AbeTwoThree\LaravelTsPublish\Tests\Fixtures\ValueObjects\CollectedSeries;
use AbeTwoThree\LaravelTsPublish\Tests\Fixtures\ValueObjects\CollectedSeriesFactory;
use AbeTwoThree\LaravelTsPublish\Tests\Fixtures\ValueObjects\CollectedSeriesHolder;
use AbeTwoThree\LaravelTsPublish\Tests\Fixtures\ValueObjects\CollectedSeriesPresenter;
use AbeTwoThree\LaravelTsPublish\Tests\Fixtures\ValueObjects\CollectedSeriesSource;
use AbeTwoThree\LaravelTsPublish\Tests\Fixtures\ValueObjects\CollectingSeries;
use AbeTwoThree\LaravelTsPublish\Tests\Fixtures\ValueObjects\KeyedSeries;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Http\Resources\MissingValue;
use Workbench\App\Models\Post;

/*
 * Resources whose `when()` values stay inside arrays Laravel's filter enters, and resources letting one escape into an
 * object by a single path each. A collected member read in the first types its items; in the others it reads unknown.
 */

/**
 * Keeps every `when()`, `merge*()` and `whenNotNull()` value inside arrays the filter enters: nested, in a local and
 * its keys, through array functions and a union, a choice, a spread helper and a resource built of the subject; it
 * hands `$this` only to its own callers and as a callable's receiver, and writes only plain values two keys deep.
 *
 * @mixin Post
 */
final class PlaceholdersKeptResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $data = ['a' => $this->when($this->title === 'x', 1)];
        $data['b'] = $this->whenNotNull($this->id > 7 ? $this->title : null);
        $rows = $this->id > 1 ? ['c' => $this->when($this->title === 'x', 1)] : [];
        $factory = new CollectedSeriesFactory;
        $reset = new CollectedSeries(['a' => 2]);
        $reset->setSeries(['a' => 1]);
        $source = new CollectedSeries(['a' => 2]);
        $alias = $source;
        $source->setSeries(['a' => 1]);
        $inner = new CollectedSeries(['a' => 1]);
        $holder = new CollectedSeriesHolder($inner);
        $keyed = new KeyedSeries(['a' => 2]);
        $deep = ['s' => $keyed];
        $deep['s']['a'] = 1;

        return [
            'nested' => ['inner' => ['a' => $this->when($this->title === 'x', 1), 'b' => 2]],
            'local' => $data,
            'merged' => array_merge(['m' => 1], ['n' => $this->when($this->title === 'x', 1)]),
            'unioned' => ['u' => 1] + ['v' => $this->when($this->title === 'x', 1)],
            'chosen' => $this->id > 1 ? $rows : ['c' => 2],
            ...$this->extra(),
            $this->mergeWhen($this->id > 1, ['merged_when' => 1]),
            'author' => new PlaceholderPostResource($this->whenLoaded('comments', $this->resource)),
            'declared' => collect($this->id > 1 ? new CollectedPairs()->declared() : []),
            'created' => collect($this->id > 1 ? new CollectedSeries(['a' => 1])->series : []),
            'factory_local_plain' => collect($this->id > 1 ? $factory->make(['a' => 1])->series : []),
            'setter_plain' => collect($this->id > 1 ? $reset->series : []),
            'alias_after_plain' => collect($this->id > 1 ? $alias->series : []),
            'shared_plain' => collect($this->id > 1 ? $holder->all() : []),
            'made' => collect($this->id > 1 ? CollectedSeries::from(['a' => 1])->all() : []),
            'model_plain' => collect($this->id > 1 ? new Post()->forceFill(['options' => ['a' => 'y']])->options : []),
            'labels' => array_map([$this, 'label'], [1, 2]),
            'deep_plain' => collect($this->id > 1 ? $keyed->series : []),
            'called_plain' => collect($this->id > 1 ? new CollectedSeries(['a' => call_user_func('intval', '1')])->series : []),
        ];
    }

    /**
     * The resource itself, for a caller that already holds it to chain on.
     */
    public function preview(): static
    {
        return $this;
    }

    /**
     * A label for a number.
     */
    private function label(int $number): string
    {
        return 'n'.$number;
    }

    /**
     * Keys spread into the array, one shown only past the first post.
     *
     * @return array<string, mixed>
     */
    private function extra(): array
    {
        return ['extra' => $this->when($this->id > 1, 'e')];
    }
}

/**
 * The resource a kept `whenLoaded()` value builds.
 *
 * @mixin Post
 */
final class PlaceholderPostResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return ['id' => $this->id];
    }
}

/**
 * Hands a `when()` value to a `new` (I1).
 *
 * @mixin Post
 */
final class EscapeIntoNewResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'built' => collect($this->id > 1 ? new CollectedSeries(['a' => $this->when($this->title === 'x', 1)])->series : []),
            'kept' => collect($this->id > 1 ? new CollectedSeries(['a' => 1])->series : []),
        ];
    }
}

/**
 * Hands a `when()` value to a factory's method (C1).
 *
 * @mixin Post
 */
final class EscapeIntoFactoryResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $factory = new CollectedSeriesFactory;

        return [
            'made' => collect($this->id > 1 ? $factory->make(['a' => $this->when($this->title === 'x', 1)])->series : []),
            'kept' => collect($this->id > 1 ? $factory->make(['a' => 1])->series : []),
        ];
    }
}

/**
 * Hands a `when()` value to a setter (C1).
 *
 * @mixin Post
 */
final class EscapeIntoSetterResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $set = new CollectedSeries(['a' => 2]);
        $set->setSeries(['a' => $this->when($this->title === 'x', 1)]);

        return [
            'set' => collect($this->id > 1 ? $set->series : []),
            'kept' => collect($this->id > 1 ? new CollectedSeries(['a' => 1])->series : []),
        ];
    }
}

/**
 * Hands a `when()` value to `collect()`.
 *
 * @mixin Post
 */
final class EscapeIntoCollectResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'held' => collect(['a' => $this->when($this->title === 'x', 1)]),
            'kept' => collect($this->id > 1 ? new CollectedSeries(['a' => 1])->series : []),
        ];
    }
}

/**
 * Writes a `when()` value to an object's property.
 *
 * @mixin Post
 */
final class EscapeIntoPropertyResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $series = new CollectedSeries(['a' => 2]);
        $series->series = ['a' => $this->when($this->title === 'x', 1)];

        return [
            'written' => collect($this->id > 1 ? $series->series : []),
            'kept' => collect($this->id > 1 ? new CollectedSeries(['a' => 1])->series : []),
        ];
    }
}

/**
 * Hands a `new` the array its own helper returns, holding a `when()` value.
 *
 * @mixin Post
 */
final class EscapeHelperIntoNewResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'helped' => collect($this->id > 1 ? new CollectedSeries($this->pairs())->series : []),
            'kept' => collect($this->id > 1 ? new CollectedSeries(['a' => 1])->series : []),
        ];
    }

    /**
     * The pair, its key shown only for one title.
     *
     * @return array{a: int}
     */
    private function pairs(): array
    {
        return ['a' => $this->when($this->title === 'x', 1)];
    }
}

/**
 * Changes an object through one name after another name was given it by a choice (N1).
 *
 * @mixin Post
 */
final class EscapeThroughAliasResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $coalesced = new CollectedSeries(['a' => 1]);
        $fallback = $coalesced ?? new CollectedSeries(['a' => 1]);
        $chosen = new CollectedSeries(['a' => 1]);
        $ternary = $this->id > 1 ? $chosen : new CollectedSeries(['a' => 1]);
        $matched = new CollectedSeries(['a' => 1]);
        $match = match (true) {
            default => $matched,
        };
        $coalesced->setSeries(['a' => $this->when($this->title === 'x', 1)]);
        $chosen->setSeries(['a' => $this->when($this->title === 'x', 1)]);
        $matched->setSeries(['a' => $this->when($this->title === 'x', 1)]);

        return [
            'coalesce' => collect($this->id > 1 ? $fallback->series : []),
            'ternary' => collect($this->id > 1 ? $ternary->series : []),
            'match' => collect($this->id > 1 ? $match->series : []),
        ];
    }
}

/**
 * Fills a model through a holder after another name was given it (N2).
 *
 * @mixin Post
 */
final class EscapeThroughSharedModelResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $holder = new CollectedPostHolder(new Post);
        $post = $holder->post;
        $holder->post->forceFill(['options' => ['a' => $this->when($this->title === 'x', 'y')]]);

        return [
            'shared' => collect($this->id > 1 ? $post->options : []),
        ];
    }
}

/**
 * Fills its own model inside toArray() (N3).
 *
 * @mixin Post
 */
final class EscapeIntoSubjectResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $post = $this->resource;
        $post->forceFill(['options' => ['a' => $this->when($this->title === 'x', 'y')]]);

        return [
            'subject' => collect($this->id > 1 ? $this->options : []),
            'aliased' => collect($this->id > 1 ? $this->resource->options : []),
        ];
    }
}

/**
 * Reads a model another resource's helper builds of a `when()` value (N4), and one another builds of plain values;
 * its own `when()` stays in its array.
 *
 * @mixin Post
 */
final class ReadsOtherResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'drafted' => collect($this->id > 1 ? new EscapeDraftResource($this->resource)->draft()->options : []),
            'drafted_plain' => collect($this->id > 1 ? new PlainDraftResource($this->resource)->draft()->options : []),
            'kept' => collect($this->id > 1 ? new CollectedSeries(['a' => 1])->series : []),
            'shown' => $this->when($this->title === 'x', 1),
        ];
    }
}

/**
 * Builds a post whose option shows only for one title, for another resource to read.
 *
 * @mixin Post
 */
final class EscapeDraftResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return ['id' => $this->id];
    }

    /**
     * An unsaved post whose option shows only for one title.
     */
    public function draft(): Post
    {
        return new Post()->forceFill(['options' => ['a' => $this->when($this->title === 'x', 'y')]]);
    }
}

/**
 * Builds a post of plain values for another resource to read, its own `when()` kept in its array.
 *
 * @mixin Post
 */
final class PlainDraftResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return ['id' => $this->id, 'shown' => $this->when($this->title === 'x', 1)];
    }

    /**
     * An unsaved post with one option.
     */
    public function draft(): Post
    {
        return new Post()->forceFill(['options' => ['a' => 'y']]);
    }
}

/**
 * Hands itself to a presenter, which reads a `when()` value its helper returns (I2).
 *
 * @mixin Post
 */
final class EscapeThroughPresenterResource extends JsonResource implements CollectedSeriesSource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'presented' => collect($this->id > 1 ? new CollectedSeriesPresenter($this)->series : []),
            'kept' => collect($this->id > 1 ? new CollectedSeries(['a' => 1])->series : []),
        ];
    }

    /**
     * The pair, its key shown only for one title.
     *
     * @return array{a: int}
     */
    public function seriesPairs(): array
    {
        return ['a' => $this->when($this->title === 'x', 1)];
    }
}

/**
 * Hands itself to a presenter, which reads a `when()` value its helper returns, though toArray() calls the helper too.
 *
 * @mixin Post
 */
final class EscapeThisHandedResource extends JsonResource implements CollectedSeriesSource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'pairs' => $this->seriesPairs(),
            'presented' => collect($this->id > 1 ? new CollectedSeriesPresenter($this)->series : []),
            'kept' => collect($this->id > 1 ? new CollectedSeries(['a' => 1])->series : []),
        ];
    }

    /**
     * The pair, its key shown only for one title.
     *
     * @return array{a: int}
     */
    public function seriesPairs(): array
    {
        return ['a' => $this->when($this->title === 'x', 1)];
    }
}

/**
 * Captures a `when()` value in a closure.
 *
 * @mixin Post
 */
final class EscapeIntoClosureResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $value = $this->when($this->title === 'x', 1);
        $later = fn (): CollectedSeries => new CollectedSeries(['a' => $value]);

        return [
            'later' => collect($this->id > 1 ? $later()->series : []),
            'kept' => collect($this->id > 1 ? new CollectedSeries(['a' => 1])->series : []),
        ];
    }
}

/**
 * Builds a series of a `when()` value and sends the series' own `collect()` of it (I1).
 *
 * @mixin Post
 */
final class EscapeIntoCollectingSeriesResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $series = new CollectingSeries($this->id > 1, ['a' => $this->when($this->title === 'x', 1)]);

        return ['kept' => $series->items()];
    }
}

/**
 * Hands a factory an array holding a `when()` value and sends the series' own `collect()` of it (I1).
 *
 * @mixin Post
 */
final class EscapeIntoMadeSeriesResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $pairs = ['a' => $this->when($this->title === 'x', 1)];

        return ['kept' => CollectingSeries::of($pairs)->items()];
    }
}

/**
 * Fills a built post with a `when()` value and sends the post's own `collect()` of it (I1).
 *
 * @mixin Post
 */
final class EscapeIntoCollectingPostResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'kept' => new CollectingPost()->forceFill(['options' => ['a' => $this->when($this->title === 'x', 'y')]])->optionList(),
        ];
    }
}

/**
 * Fills its own post with a `when()` value and sends the post's own `collect()` of it, by a method and two accessors
 * (I1).
 *
 * @mixin CollectingPost
 */
final class EscapeIntoCollectingSubjectResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $this->resource->forceFill(['options' => ['a' => $this->when($this->title === 'x', 'y')]]);

        return [
            'listed' => $this->resource->optionList(),
            'bagged' => $this->resource->option_bag,
            'bagged_old' => $this->resource->option_bag_old,
        ];
    }
}

/**
 * Fills its own post with a `when()` value and sends another resource's helper collecting it (I1).
 *
 * @mixin Post
 */
final class EscapeThroughOtherHelperResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $this->resource->forceFill(['options' => ['a' => $this->when($this->title === 'x', 'y')]]);

        return ['kept' => new CollectingOptionsResource($this->resource)->optionList()];
    }
}

/**
 * A resource making no placeholder, whose helper collects its post's options.
 *
 * @mixin Post
 */
final class CollectingOptionsResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return ['id' => $this->id];
    }

    /**
     * The options' items, none where the post holds none.
     */
    public function optionList()
    {
        return collect($this->resource->options ?? []);
    }
}

/**
 * Keeps its `when()` value in its array, and sends what series, posts and another resource's helper collect, each
 * built of plain values (the I1 twins).
 *
 * @mixin CollectingPost
 */
final class CollectsThroughCalleesResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $series = new CollectingSeries($this->id > 1, ['a' => 1]);

        return [
            'series' => $series->items(),
            'made' => CollectingSeries::of(['a' => 1])->items(),
            'built' => new CollectingPost()->forceFill(['options' => ['a' => 'y']])->optionList(),
            'listed' => $this->resource->optionList(),
            'bagged' => $this->resource->option_bag,
            'bagged_old' => $this->resource->option_bag_old,
            'other' => new CollectingOptionsResource($this->resource)->optionList(),
            'shown' => $this->when($this->title === 'x', 1),
        ];
    }
}

/**
 * Writes a `when()` value two keys deep, through an array holding a series by name (M1).
 *
 * @mixin Post
 */
final class EscapeTwoKeysDeepResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $series = new KeyedSeries(['a' => 1]);
        $rows = ['s' => $series];
        $rows['s']['a'] = $this->when($this->title === 'x', 1);

        return ['kept' => collect($this->id > 1 ? $series->series : [])];
    }
}

/**
 * Writes a `when()` value two keys deep, through a list holding a series (M1).
 *
 * @mixin Post
 */
final class EscapeTwoIndexesDeepResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $series = new KeyedSeries(['a' => 1]);
        $rows = [$series];
        $rows[0]['a'] = $this->when($this->title === 'x', 1);

        return ['kept' => collect($this->id > 1 ? $series->series : [])];
    }
}

/**
 * Writes a `when()` value two keys deep, through an array holding a post (M1).
 *
 * @mixin Post
 */
final class EscapeTwoKeysIntoPostResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $post = new Post;
        $rows = ['p' => $post];
        $rows['p']['options'] = ['a' => $this->when($this->title === 'x', 'y')];

        return ['kept' => collect($this->id > 1 ? $post->options : [])];
    }
}

/**
 * Makes a `when()` value through a local holding itself (M2).
 *
 * @mixin Post
 */
final class EscapeThroughSelfAliasResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $self = $this;
        $series = new CollectedSeries(['a' => $self->when($this->title === 'x', 1)]);

        return ['kept' => collect($this->id > 1 ? $series->series : [])];
    }
}

/**
 * Makes a `when()` value through a local its own method declared `static` hands back (N1).
 *
 * @mixin Post
 */
final class EscapeThroughFluentLocalResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $copy = $this->marked();
        $series = new CollectedSeries(['a' => $copy->when($this->title === 'x', 1)]);

        return ['kept' => collect($this->id > 1 ? $series->series : [])];
    }

    /**
     * Hand back the same instance.
     */
    public function marked(): static
    {
        return $this;
    }
}

/**
 * Makes a `when()` value through a local its own untyped method hands back (N1).
 *
 * @mixin Post
 */
final class EscapeThroughUntypedLocalResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $copy = $this->selfish();
        $series = new CollectedSeries(['a' => $copy->when($this->title === 'x', 1)]);

        return ['kept' => collect($this->id > 1 ? $series->series : [])];
    }

    /**
     * Hand back the same instance, no return type declared.
     */
    public function selfish()
    {
        return $this;
    }
}

/**
 * Makes a `when()` value on what its own untyped method hands back (N1).
 *
 * @mixin Post
 */
final class EscapeThroughUntypedChainResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $series = new CollectedSeries(['a' => $this->selfish()->when($this->title === 'x', 1)]);

        return ['kept' => collect($this->id > 1 ? $series->series : [])];
    }

    /**
     * Hand back the same instance, no return type declared.
     */
    public function selfish()
    {
        return $this;
    }
}

/**
 * Makes a missing value of an anonymous class (M2).
 *
 * @mixin Post
 */
final class EscapeAnonymousMissingResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $series = new CollectedSeries(['a' => $this->id > 7 ? 1 : new class extends MissingValue {}]);

        return ['kept' => collect($this->id > 1 ? $series->series : [])];
    }
}

/**
 * Makes a `when()` value through call_user_func() (M2).
 *
 * @mixin Post
 */
final class EscapeCalledWhenResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $series = new CollectedSeries(['a' => call_user_func([$this, 'when'], $this->title === 'x', 1)]);

        return ['kept' => collect($this->id > 1 ? $series->series : [])];
    }
}

/**
 * Makes a `when()` value by a method name read at runtime (M2).
 *
 * @mixin Post
 */
final class EscapeNamedWhenResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $series = new CollectedSeries(['a' => $this->{'when'}($this->title === 'x', 1)]);

        return ['kept' => collect($this->id > 1 ? $series->series : [])];
    }
}

/**
 * Hands a copy of itself to a presenter, which reads a `when()` value its helper returns, though toArray() calls the
 * helper too (M3).
 *
 * @mixin Post
 */
final class EscapeCloneHandedResource extends JsonResource implements CollectedSeriesSource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'pairs' => $this->seriesPairs(),
            'presented' => collect($this->id > 1 ? new CollectedSeriesPresenter(clone $this)->series : []),
        ];
    }

    /**
     * The pair, its key shown only for one title.
     *
     * @return array{a: int}
     */
    public function seriesPairs(): array
    {
        return ['a' => $this->when($this->title === 'x', 1)];
    }
}

/**
 * Hands a new instance of itself to a presenter, which reads a `when()` value its helper returns, though toArray()
 * calls the helper too (M3).
 *
 * @mixin Post
 */
final class EscapeNewSelfHandedResource extends JsonResource implements CollectedSeriesSource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'pairs' => $this->seriesPairs(),
            'presented' => collect($this->id > 1 ? new CollectedSeriesPresenter(new self($this->resource))->series : []),
        ];
    }

    /**
     * The pair, its key shown only for one title.
     *
     * @return array{a: int}
     */
    public function seriesPairs(): array
    {
        return ['a' => $this->when($this->title === 'x', 1)];
    }
}

/**
 * Hands a new instance of itself, through a fluent method, to a presenter, which reads a `when()` value its helper
 * returns, though toArray() calls the helper too (M3).
 *
 * @mixin Post
 */
final class EscapeChainedSelfHandedResource extends JsonResource implements CollectedSeriesSource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'pairs' => $this->seriesPairs(),
            'presented' => collect($this->id > 1 ? new CollectedSeriesPresenter(new self($this->resource)->marked())->series : []),
        ];
    }

    /**
     * Hand back the same instance.
     */
    public function marked(): static
    {
        return $this;
    }

    /**
     * The pair, its key shown only for one title.
     *
     * @return array{a: int}
     */
    public function seriesPairs(): array
    {
        return ['a' => $this->when($this->title === 'x', 1)];
    }
}

/**
 * Hands an instance of itself, built by `new (static::class)`, to a presenter, which reads a `when()` value its helper
 * returns, though toArray() calls the helper too (N1).
 *
 * @mixin Post
 */
class EscapeNewStaticHandedResource extends JsonResource implements CollectedSeriesSource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'pairs' => $this->seriesPairs(),
            'presented' => collect($this->id > 1 ? new CollectedSeriesPresenter(new (static::class)($this->resource))->series : []),
        ];
    }

    /**
     * The pair, its key shown only for one title.
     *
     * @return array{a: int}
     */
    public function seriesPairs(): array
    {
        return ['a' => $this->when($this->title === 'x', 1)];
    }
}

/**
 * Hands an instance of itself, built by `new` of a class name in a local, to a presenter, which reads a `when()` value
 * its helper returns, though toArray() calls the helper too (N1).
 *
 * @mixin Post
 */
class EscapeNewVariableHandedResource extends JsonResource implements CollectedSeriesSource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $class = static::class;

        return [
            'pairs' => $this->seriesPairs(),
            'presented' => collect($this->id > 1 ? new CollectedSeriesPresenter(new $class($this->resource))->series : []),
        ];
    }

    /**
     * The pair, its key shown only for one title.
     *
     * @return array{a: int}
     */
    public function seriesPairs(): array
    {
        return ['a' => $this->when($this->title === 'x', 1)];
    }
}

/**
 * Sends new instances of itself, through chains of its fluent methods, only as its own `when()` values (M3).
 *
 * @mixin Post
 */
final class SendsChainedSelvesResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'built' => $this->when($this->id > 99, fn () => new self($this->resource)->marked()->marked()),
            'made' => $this->when($this->id > 99, fn () => self::make($this->resource)->marked()),
        ];
    }

    /**
     * Hand back the same instance.
     *
     * @return $this
     */
    public function marked()
    {
        return $this;
    }
}

/**
 * Hands an instance of itself make() builds to a presenter, which reads a `when()` value its helper returns, though
 * toArray() calls the helper too (M3).
 *
 * @mixin Post
 */
final class EscapeMadeSelfHandedResource extends JsonResource implements CollectedSeriesSource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'pairs' => $this->seriesPairs(),
            'presented' => collect($this->id > 1 ? new CollectedSeriesPresenter(self::make($this->resource))->series : []),
        ];
    }

    /**
     * The pair, its key shown only for one title.
     *
     * @return array{a: int}
     */
    public function seriesPairs(): array
    {
        return ['a' => $this->when($this->title === 'x', 1)];
    }
}

/**
 * Hands copies and new instances of itself to presenters, making no placeholder anywhere (the M3 twins).
 *
 * @mixin Post
 */
final class HandsPlainSelvesResource extends JsonResource implements CollectedSeriesSource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'pairs' => $this->seriesPairs(),
            'cloned' => collect($this->id > 1 ? new CollectedSeriesPresenter(clone $this)->series : []),
            'built' => collect($this->id > 1 ? new CollectedSeriesPresenter(new self($this->resource))->series : []),
            'made' => collect($this->id > 1 ? new CollectedSeriesPresenter(self::make($this->resource))->series : []),
        ];
    }

    /**
     * The pair.
     *
     * @return array{a: int}
     */
    public function seriesPairs(): array
    {
        return ['a' => 1];
    }
}
