<?php

declare(strict_types=1);

namespace AbeTwoThree\LaravelTsPublish\Tests\Fixtures\ValueObjects;

use Illuminate\Http\Resources\MissingValue;

/**
 * A value object whose members hold what their declarations do not tell: a MissingValue a generator, a written or a
 * defaulted parameter sends, values of any type, and objects.
 */
final class CollectedGuards
{
    /**
     * Hold values of any type, an Arrayable and an object.
     *
     * @param  array<string, mixed>  $open
     */
    public function __construct(
        public array $open = ['a' => 1],
        public CollectedBag $bag = new CollectedBag,
        public MapOption $option = new MapOption,
    ) {}

    /**
     * Yields a value left missing.
     *
     * @return iterable<string, int>
     */
    public function generated(): iterable
    {
        yield 'a' => new MissingValue;
    }

    /**
     * The array its caller passes, with a value left missing.
     *
     * @param  array<string, int>  $pair
     * @return array<string, int>
     */
    public function filled(array $pair): array
    {
        $pair['b'] = new MissingValue;

        return $pair;
    }

    /**
     * The array its caller passes, or one with a value left missing.
     *
     * @param  array<string, int>  $pair
     * @return array{a: int}
     */
    public function defaulted(array $pair = ['a' => new MissingValue]): array
    {
        return $pair;
    }

    /**
     * An object holding the tags its caller passes.
     *
     * @param  array<string, int>  $tags
     */
    public function tagged(array $tags): CollectedTags
    {
        return new CollectedTags($tags);
    }

    /**
     * The array its caller passes, or a plain one.
     *
     * @param  array<string, int>  $pair
     * @return array{a: int}
     */
    public function wrapped(array $pair = ['a' => 1]): array
    {
        return $pair;
    }
}
