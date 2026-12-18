<?php

declare(strict_types=1);

namespace AbeTwoThree\LaravelTsPublish\Tests\Fixtures\Http\Resources\CoalesceJoins;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Workbench\App\Models\Tag;

/**
 * A test-only resource whose helpers, each read as a value, fill with `??=` a key their literal lacks beside a guard
 * return of one form or another, which the return join reads fully or not.
 *
 * @mixin Tag
 */
class CoalesceJoinsHelpersResource extends JsonResource
{
    /** @var array{id: int} */
    private array $row = ['id' => 1, 'href' => 5];

    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        return [
            'property_guard' => $this->propertyGuard(),
            'helper_guard' => $this->helperGuard(),
            'merge_guard' => $this->mergeGuard(),
            'plus_guard' => $this->plusGuard(),
            'ternary_guard' => $this->ternaryGuard(),
            'declare_guard' => $this->declareGuard(),
            'declare_helper_base' => $this->declareHelperBase(),
            'helper_road_guard' => $this->helperRoadGuard(),
            'literal_guard' => $this->literalGuard(),
            'returned_twice' => $this->returnedTwice(),
        ];
    }

    /**
     * Fill a key beside a guard returning a declared property.
     *
     * @return array<string, mixed>
     */
    private function propertyGuard(): array
    {
        if ($this->id > 5) {
            return $this->row;
        }

        $d = ['id' => $this->id];
        $d['href'] ??= '/';

        return $d;
    }

    /**
     * Fill a key beside a guard returning a helper's declared row.
     *
     * @return array<string, mixed>
     */
    private function helperGuard(): array
    {
        if ($this->id > 5) {
            return $this->declaredRow();
        }

        $d = ['id' => $this->id];
        $d['href'] ??= '/';

        return $d;
    }

    /**
     * Fill a key past a guard returning a merge of the local and a declared row.
     *
     * @return array<string, mixed>
     */
    private function mergeGuard(): array
    {
        $d = ['id' => $this->id];

        if ($this->id > 5) {
            return array_merge($d, $this->row);
        }

        $d['href'] ??= '/';

        return $d;
    }

    /**
     * Fill a key past a guard returning the local plus a declared row.
     *
     * @return array<string, mixed>
     */
    private function plusGuard(): array
    {
        $d = ['id' => $this->id];

        if ($this->id > 5) {
            return $d + $this->row;
        }

        $d['href'] ??= '/';

        return $d;
    }

    /**
     * Fill a key past a guard returning the local or a literal.
     *
     * @return array<string, mixed>
     */
    private function ternaryGuard(): array
    {
        $d = ['id' => $this->id];

        if ($this->id > 5) {
            return $this->id > 8 ? $d : ['id' => 3];
        }

        $d = ['id' => 2];
        $d['href'] ??= '/';

        return $d;
    }

    /**
     * Fill a key past a guard inside a `declare` block that returns the local before its last whole write.
     *
     * @return array<string, mixed>
     */
    private function declareGuard(): array
    {
        $d = ['id' => $this->id];

        declare(ticks=1) {
            if ($this->id > 5) {
                return $d;
            }
        }

        $d = ['id' => 2];
        $d['href'] ??= '/';

        return $d;
    }

    /**
     * Fill a key of a base a helper returns, past that helper's guard inside a `declare` block.
     *
     * @return array<string, mixed>
     */
    private function declareHelperBase(): array
    {
        $d = $this->declaredLiteral();
        $d['href'] ??= '/';

        return $d;
    }

    /**
     * Return a helper's filled row beside a guard returning a declared property.
     *
     * @return array<string, mixed>
     */
    private function helperRoadGuard(): array
    {
        if ($this->id > 5) {
            return $this->row;
        }

        $d = $this->filled(['id' => $this->id]);

        return $d;
    }

    /**
     * Fill a key beside a guard returning a literal, which the join reads whole.
     *
     * @return array<string, mixed>
     */
    private function literalGuard(): array
    {
        if ($this->id > 5) {
            return ['id' => 1, 'href' => 5];
        }

        $d = ['id' => $this->id];
        $d['href'] ??= '/';

        return $d;
    }

    /**
     * Fill a key, then return the local early and again past one more key.
     *
     * @return array<string, mixed>
     */
    private function returnedTwice(): array
    {
        $d = ['id' => $this->id];
        $d['href'] ??= '/';

        if ($this->id > 5) {
            return $d;
        }

        $d['n'] = 1;

        return $d;
    }

    /**
     * Fill a key the array its call passes lacks.
     *
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    private function filled(array $data): array
    {
        $data['href'] ??= '/';

        return $data;
    }

    /**
     * The declared row, under its declared shape.
     *
     * @return array{id: int}
     */
    private function declaredRow(): array
    {
        return $this->row;
    }

    /**
     * A literal, or the declared row from inside a `declare` block.
     *
     * @return array<string, mixed>
     */
    private function declaredLiteral(): array
    {
        declare(ticks=1) {
            if ($this->id > 5) {
                return $this->row;
            }
        }

        return ['id' => 1];
    }
}
