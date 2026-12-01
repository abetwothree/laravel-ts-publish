<?php

declare(strict_types=1);

namespace AbeTwoThree\LaravelTsPublish\Tests\Fixtures\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Support\Arr;

/**
 * A test-only resource whose helpers pass, map, pick or loop over an array past a write the walk cannot read.
 */
class ReturnedUnreadSeedResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        return [
            'seeded' => $this->seeded(),
            'picked' => $this->picked(),
            'pickedK' => $this->pickedK(),
            'mapped' => $this->mapped(),
            'got' => $this->got(),
            'dynamic' => $this->dynamic(),
            'labels' => $this->labels(),
        ];
    }

    /**
     * An array a condition writes a key of that the walk does not name, passed to a helper that returns it.
     *
     * @return array<string, mixed>
     */
    private function seeded(): array
    {
        $d = ['a' => 1];
        $this->resource !== null && ($d['k'] = 5);

        return ['h' => $this->withN($d)];
    }

    /**
     * The same array passed to a helper that picks one key of it.
     *
     * @return array<string, mixed>
     */
    private function picked(): array
    {
        $d = ['a' => 1];
        $this->resource !== null && ($d['k'] = 5);

        return ['h' => $this->onlyA($d)];
    }

    /**
     * An array a condition writes a typed key of, passed to a helper that reads that key.
     *
     * @return array<string, mixed>
     */
    private function pickedK(): array
    {
        $d = ['a' => 1];
        $d['k'] = 'z';
        $this->resource !== null && ($d['k'] = 5);

        return ['x' => $this->keyK($d)];
    }

    /**
     * An array a condition writes a key of, each value cast to a string.
     *
     * @return array<string, mixed>
     */
    private function mapped(): array
    {
        $d = ['a' => 1];
        $d['k'] = 'z';
        $this->resource !== null && ($d['k'] = 5);

        return ['row' => array_map(fn (mixed $v): string => (string) $v, $d)];
    }

    /**
     * The key a condition writes, read through a dotted getter.
     *
     * @return array<string, mixed>
     */
    private function got(): array
    {
        $d = ['a' => 1];
        $d['k'] = 'z';
        $this->resource !== null && ($d['k'] = 5);

        return ['x' => Arr::get($d, 'k')];
    }

    /**
     * A key read alone beside a write under a key no literal names.
     *
     * @return array<string, mixed>
     */
    private function dynamic(): array
    {
        $d = ['a' => 1];
        $d['k'] = 'z';
        $this->resource !== null && ($d[$this->resource === 'x' ? 'k' : 'm'] = 5);

        return ['x' => $d['k']];
    }

    /**
     * An object under a key, each value lowered in place.
     *
     * @return array<string, mixed>
     */
    private function labels(): array
    {
        $d = ['m' => ['b' => 'X', 'c' => 'Y']];

        foreach ($d['m'] as &$label) {
            $label = strtolower($label);
        }

        unset($label);

        return $d;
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
     * One key of an array.
     *
     * @param  array<string, mixed>  $d
     * @return array<string, mixed>
     */
    private function onlyA(array $d): array
    {
        return ['a' => $d['a']];
    }

    /**
     * One key of an array.
     *
     * @param  array<string, mixed>  $d
     */
    private function keyK(array $d): mixed
    {
        return $d['k'];
    }
}
