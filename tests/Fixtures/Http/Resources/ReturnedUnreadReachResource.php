<?php

declare(strict_types=1);

namespace AbeTwoThree\LaravelTsPublish\Tests\Fixtures\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Support\Arr;

/**
 * A test-only resource whose helpers build an array past a write the walk cannot read, and publish it by key, by
 * count, through a conditional value, a cast or a seed, open beside a key it names, or re-listed after a sort.
 */
class ReturnedUnreadReachResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        return [
            'keyed' => $this->keyed(),
            'other' => $this->other(),
            'counted' => $this->counted(),
            'when' => $this->whenLocal(),
            'cast' => $this->cast(),
            'seeded' => $this->seeded(),
            'openNamed' => $this->openNamed(),
            'openFilled' => $this->openFilled(),
            'openNamedFilled' => $this->openNamedFilled(),
            'set' => $this->set(),
            'lowered' => $this->lowered(),
            'resorted' => $this->resorted(),
        ];
    }

    /**
     * Fill a key into an array it takes by reference.
     *
     * @param  array<string, mixed>  $d
     */
    protected function fillK(array &$d): void
    {
        $d['k'] = 5;
    }

    /**
     * The key a condition writes, read alone.
     *
     * @return array<string, mixed>
     */
    private function keyed(): array
    {
        $d = ['a' => 1];
        $d['k'] = 'z';
        $this->resource !== null && ($d['k'] = 5);

        return ['x' => $d['k']];
    }

    /**
     * A key other than the one a condition writes, read alone.
     *
     * @return array<string, mixed>
     */
    private function other(): array
    {
        $d = ['a' => 1];
        $d['k'] = 'z';
        $this->resource !== null && ($d['k'] = 5);

        return ['x' => $d['a']];
    }

    /**
     * The count of an array a condition writes a key of.
     *
     * @return array<string, mixed>
     */
    private function counted(): array
    {
        $d = ['a' => 1];
        $d['k'] = 'z';
        $this->resource !== null && ($d['k'] = 5);

        return ['n' => count($d)];
    }

    /**
     * An array a condition writes a key of, sent when another holds.
     *
     * @return array<string, mixed>
     */
    private function whenLocal(): array
    {
        $d = ['a' => 1];
        $d['k'] = 'z';
        $this->resource !== null && ($d['k'] = 5);

        return ['row' => $this->when($this->resource !== null, $d)];
    }

    /**
     * An array a condition writes a key of, cast to an object.
     *
     * @return array<string, mixed>
     */
    private function cast(): array
    {
        $d = ['a' => 1];
        $d['k'] = 'z';
        $this->resource !== null && ($d['k'] = 5);

        return ['row' => (object) $d];
    }

    /**
     * An array a condition writes a key of, passed to a helper that adds a key.
     *
     * @return array<string, mixed>
     */
    private function seeded(): array
    {
        $d = ['a' => 1];
        $d['k'] = 'z';
        $this->resource !== null && ($d['k'] = 5);

        return ['h' => $this->withN($d)];
    }

    /**
     * An array with one key more.
     *
     * @param  array<string, mixed>  $d
     * @return array<string, mixed>
     */
    private function withN(array $d): array
    {
        $d['n'] = 1;

        return $d;
    }

    /**
     * An array published open whose named key a reference writes.
     *
     * @return array<string, mixed>
     */
    private function openNamed(): array
    {
        $d = ['a' => 1, 'm' => 1];
        $d['k'] ??= 'z';
        $r = &$d['m'];
        $r = 'x';

        return $d;
    }

    /**
     * An array published open that a helper fills with a key it does not name.
     *
     * @return array<string, mixed>
     */
    private function openFilled(): array
    {
        $d = ['a' => 1];
        $d['k'] ??= 'z';
        $this->fillK($d);

        return $d;
    }

    /**
     * An array published open that a helper fills with a key it names.
     *
     * @return array<string, mixed>
     */
    private function openNamedFilled(): array
    {
        $d = ['a' => 1, 'k' => 'y'];
        $d['n'] ??= 'z';
        $this->fillK($d);

        return $d;
    }

    /**
     * An array a dotted setter writes a key of.
     *
     * @return array<string, mixed>
     */
    private function set(): array
    {
        $d = ['a' => 1];
        $d['k'] = 'z';
        Arr::set($d, 'k', 5);

        return $d;
    }

    /**
     * A list under a key, each element lowered in place.
     *
     * @return array<string, mixed>
     */
    private function lowered(): array
    {
        $d = ['tags' => ['B', 'A']];

        foreach ($d['tags'] as &$tag) {
            $tag = strtolower($tag);
        }

        unset($tag);

        return $d;
    }

    /**
     * Rows under a key, sorted keeping their keys, which the response re-lists.
     *
     * @return array<string, mixed>
     */
    private function resorted(): array
    {
        $d = ['rows' => [['n' => 2], ['n' => 1]]];
        uasort($d['rows'], fn (array $x, array $y): int => $x['n'] <=> $y['n']);

        return $d;
    }
}
