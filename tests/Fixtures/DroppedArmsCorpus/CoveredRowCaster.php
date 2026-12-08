<?php

declare(strict_types=1);

namespace AbeTwoThree\LaravelTsPublish\Tests\Fixtures\DroppedArmsCorpus;

use Illuminate\Contracts\Database\Eloquent\CastsAttributes;
use Illuminate\Contracts\Database\Eloquent\SerializesCastableAttributes;
use Illuminate\Database\Eloquent\Model;

/**
 * A test-only caster whose `get()` returns a helper's row whose `k` no rule types, or a typed one, and whose undeclared
 * `serialize()` sends a string.
 */
final class CoveredRowCaster implements CastsAttributes, SerializesCastableAttributes
{
    /** The row the value reads as. */
    public function get(Model $model, string $key, mixed $value, array $attributes)
    {
        return $this->row($value);
    }

    /** The value stored. */
    public function set(Model $model, string $key, mixed $value, array $attributes): string
    {
        return '';
    }

    /** The value prefixed. */
    public function serialize(Model $model, string $key, mixed $value, array $attributes)
    {
        return 'm'.(is_string($value) ? $value : '');
    }

    /**
     * A row whose `k` no rule types, or a typed one.
     */
    private function row(mixed $value): array
    {
        if ($value === 'x') {
            $row = ['k' => json_decode((string) $value)];

            return $row;
        }

        return ['k' => 1];
    }
}
