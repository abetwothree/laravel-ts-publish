<?php

declare(strict_types=1);

namespace AbeTwoThree\LaravelTsPublish\Tests\Fixtures\Services;

/**
 * Static helpers that each pass the array they are given on to the next, down to one whose value no walk reads.
 */
final class WalkProvenanceChain
{
    /**
     * Hand the array to middle() twice.
     *
     * @param  array<string, mixed>  $x
     * @return array<string, mixed>
     */
    public static function outer(array $x): array
    {
        $x = ['a' => 1, 'b' => 2];
        $x = self::middle($x);
        $x = self::middle($x);

        return $x;
    }

    /**
     * Hand the array to inner() twice.
     *
     * @param  array<string, mixed>  $x
     * @return array<string, mixed>
     */
    public static function middle(array $x): array
    {
        $x = ['a' => 1, 'b' => 2];
        $x = self::inner($x);
        $x = self::inner($x);

        return $x;
    }

    /**
     * Hand back a copy of the array no walk reads.
     *
     * @param  array<string, mixed>  $x
     */
    public static function inner(array $x): mixed
    {
        return json_decode((string) json_encode($x), true);
    }
}
