<?php

declare(strict_types=1);

namespace AbeTwoThree\LaravelTsPublish\Tests\Fixtures\Http\Resources\CoalesceJoins;

/**
 * A test-only helper several resources reach, whose local fills with `??=` a key it lacks.
 */
final class SealedFillHelper
{
    /**
     * A local filled by `??=`.
     *
     * @return array<string, mixed>
     */
    public static function filled(): array
    {
        $m = ['a' => 1];
        $m['k'] ??= 'z';

        return $m;
    }
}
