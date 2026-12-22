<?php

declare(strict_types=1);

namespace AbeTwoThree\LaravelTsPublish\Tests\Fixtures\Http\Resources\CoalesceJoins;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Workbench\App\Models\Tag;

/**
 * A test-only resource spreading a helper's filled row past a guard returning a declared property.
 *
 * @mixin Tag
 */
class CoalesceGuardSpreadRoadResource extends JsonResource
{
    /** @var array{id: int} */
    private array $row = ['id' => 1, 'href' => 5];

    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        if ($request->boolean('guard')) {
            return $this->row;
        }

        $d = ['n' => 1, ...$this->filled(['id' => $this->id])];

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
}
