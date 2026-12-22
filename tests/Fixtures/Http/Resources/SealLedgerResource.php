<?php

declare(strict_types=1);

namespace AbeTwoThree\LaravelTsPublish\Tests\Fixtures\Http\Resources;

use Illuminate\Http\Resources\Json\JsonResource;

/**
 * The resource each walked body runs on.
 */
class SealLedgerResource extends JsonResource
{
    /** @var list<bool> */
    protected array $rows = [];

    protected string $kind = 'x';

    /**
     * Writes a key into its parameter, then wraps the parameter.
     *
     * @param  array<string, mixed>  $row
     * @return array<string, mixed>
     */
    protected function vKey(array $row): array
    {
        $row['kind'] = 'user';
        $out = [];
        $out['data'] = $row;

        return $out;
    }

    /**
     * Writes a key into its parameter, then returns it inside a literal.
     *
     * @param  array<string, mixed>  $row
     * @return array<string, mixed>
     */
    protected function vLiteral(array $row): array
    {
        $row['kind'] = 'user';

        return ['data' => $row];
    }

    /**
     * Copies its parameter before writing a key into it.
     *
     * @param  array<string, mixed>  $row
     * @return array<string, mixed>
     */
    protected function vBefore(array $row): array
    {
        $copy = $row;
        $row['kind'] = 'user';

        return ['data' => $copy];
    }

    /**
     * Reads one key of its parameter, then writes another.
     *
     * @param  array<string, mixed>  $row
     * @return array<string, mixed>
     */
    protected function vOffset(array $row): array
    {
        $b = $row['b'];
        $row['kind'] = 'user';

        return ['b' => $b];
    }

    /**
     * Returns its parameter as it came.
     *
     * @param  array<string, mixed>  $row
     * @return array<string, mixed>
     */
    protected function rNoWrite(array $row): array
    {
        return $row;
    }

    /**
     * Returns its parameter under a key of a literal, never writing it.
     *
     * @param  array<string, mixed>  $row
     * @return array<string, mixed>
     */
    protected function vLiteralNoWrite(array $row): array
    {
        return ['data' => $row];
    }
}
