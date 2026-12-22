<?php

declare(strict_types=1);

namespace AbeTwoThree\LaravelTsPublish\Tests\Fixtures\Http\Resources;

use AbeTwoThree\LaravelTsPublish\Tests\Fixtures\ValueObjects\GapFillBox;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * A test-only resource sending a joined walked local under a `when()` whose default no rule types (GH-161 B2r §13 G7).
 * Its private helpers are what ReturnedVariableTest's joined walks call.
 *
 * @property-read GapFillBox $resource
 */
final class JoinedWhenLooseDefaultResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        $d = $request->boolean('f') ? ['a' => 1] : ['a' => 2];
        $d['k'] = 1;

        return ['row' => $this->when($request->boolean('x'), $d, $this->resource->loose)];
    }

    /**
     * A local set to a literal holding the untyped value, or to none: a join no read can type.
     *
     * @return array<string, mixed>
     */
    private function looseRow(): array
    {
        $d = $this->resource->plain !== [] ? ['q' => $this->resource->loose] : [];

        return $d;
    }

    /**
     * A literal holding a key, or none: a join that may be empty.
     *
     * @return array<string, mixed>
     */
    private function maybeKeyed(): array
    {
        return $this->resource->plain !== [] ? ['a' => 1] : [];
    }

    /**
     * The array it is passed.
     *
     * @param  array<string, mixed>  $p
     * @return array<string, mixed>
     */
    private function same(array $p): array
    {
        return $p;
    }
}
