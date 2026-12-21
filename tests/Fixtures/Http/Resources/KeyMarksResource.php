<?php

declare(strict_types=1);

namespace AbeTwoThree\LaravelTsPublish\Tests\Fixtures\Http\Resources;

use Illuminate\Http\Resources\Json\JsonResource;

/**
 * The resource each walked body runs on: an array property, and helpers that build an array from literals, from that
 * property, or from what a caller passes.
 */
class KeyMarksResource extends JsonResource
{
    /** @var array<string, int> */
    protected array $cfg = ['c' => 1];

    /**
     * Fill a key with a default the engine cannot type, on the path past an early return of another literal.
     *
     * @return array<string, mixed>
     */
    public function coalescedBesideReturn(): array
    {
        if ($this->resource->on) {
            return ['b' => true];
        }

        $m = ['b' => null];
        $m['b'] ??= $this->resource->x;

        return $m;
    }

    /**
     * Build an array whose every key the body writes from a literal.
     *
     * @return array<string, int|string>
     */
    protected function built(): array
    {
        $o = ['a' => 1];
        $o['b'] = 'x';

        return $o;
    }

    /**
     * Add a key to the array a caller passes.
     *
     * @param  array<string, mixed>  $m
     * @return array<string, mixed>
     */
    protected function extended(array $m): array
    {
        $m['z'] = 1;

        return $m;
    }

    /**
     * Write a key into what a caller passes, then nest it under `data`.
     *
     * @param  array<string, mixed>  $row
     * @return array<string, mixed>
     */
    protected function keyed(array $row): array
    {
        $row['kind'] = 'user';
        $out = [];
        $out['data'] = $row;

        return $out;
    }

    /**
     * Retype a key of what a caller passes, then nest it under `data`.
     *
     * @param  array<string, mixed>  $row
     * @return array<string, mixed>
     */
    protected function retyped(array $row): array
    {
        $row['b'] = 'now a string';
        $out = [];
        $out['data'] = $row;

        return $out;
    }

    /**
     * Remove a key from what a caller passes, then nest it under `data`.
     *
     * @param  array<string, mixed>  $row
     * @return array<string, mixed>
     */
    protected function unkeyed(array $row): array
    {
        unset($row['b']);
        $out = [];
        $out['data'] = $row;

        return $out;
    }

    /**
     * Write a key the engine cannot type into what a caller passes, then nest it under `data`.
     *
     * @param  array<string, mixed>  $row
     * @return array<string, mixed>
     */
    protected function keyedUntyped(array $row): array
    {
        $row['z'] = $this->resource->x;
        $out = [];
        $out['data'] = $row;

        return $out;
    }

    /**
     * Write a key into what a caller passes on one path, then nest it under `data`.
     *
     * @param  array<string, mixed>  $row
     * @return array<string, mixed>
     */
    protected function keyedInBranch(array $row): array
    {
        if ($this->resource->on) {
            $row['z'] = $this->resource->x;
        }

        $out = [];
        $out['data'] = $row;

        return $out;
    }

    /**
     * Push an element onto what a caller passes, then nest it under `data`.
     *
     * @param  array<string, mixed>  $row
     * @return array<string, mixed>
     */
    protected function pushed(array $row): array
    {
        $row[] = 1;
        $out = [];
        $out['data'] = $row;

        return $out;
    }

    /**
     * Add keys to what a caller passes with `+=`, then nest it under `data`.
     *
     * @param  array<string, mixed>  $row
     * @return array<string, mixed>
     */
    protected function added(array $row): array
    {
        $row += ['z' => 1];
        $out = [];
        $out['data'] = $row;

        return $out;
    }

    /**
     * Write a nested key into what a caller passes, then nest it under `data`.
     *
     * @param  array<string, mixed>  $row
     * @return array<string, mixed>
     */
    protected function nestedKey(array $row): array
    {
        $row['a']['b'] = 1;
        $out = [];
        $out['data'] = $row;

        return $out;
    }

    /**
     * Sort what a caller passes in place, then nest it under `data`.
     *
     * @param  array<string, mixed>  $row
     * @return array<string, mixed>
     */
    protected function sorted(array $row): array
    {
        sort($row);
        $out = [];
        $out['data'] = $row;

        return $out;
    }

    /**
     * Write a key into what a caller passes through a closure that captures it by reference, then nest it under `data`.
     *
     * @param  array<string, mixed>  $row
     * @return array<string, mixed>
     */
    protected function closedOver(array $row): array
    {
        $f = function () use (&$row): void {
            $row['z'] = 1;
        };
        $f();

        $out = [];
        $out['data'] = $row;

        return $out;
    }

    /**
     * Write nothing to what a caller passes, then nest it under `data`.
     *
     * @param  array<string, mixed>  $row
     * @return array<string, mixed>
     */
    protected function asIs(array $row): array
    {
        $out = [];
        $out['data'] = $row;

        return $out;
    }
}
