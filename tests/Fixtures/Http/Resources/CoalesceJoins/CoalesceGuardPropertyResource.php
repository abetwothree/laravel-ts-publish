<?php

declare(strict_types=1);

namespace AbeTwoThree\LaravelTsPublish\Tests\Fixtures\Http\Resources\CoalesceJoins;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Workbench\App\Models\Tag;

/**
 * A test-only resource that fills a key with `??=` past a guard returning a declared property.
 *
 * @mixin Tag
 */
class CoalesceGuardPropertyResource extends JsonResource
{
    /** @var array{id: int} */
    private array $row = ['id' => 1, 'href' => 5];

    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        if ($request->boolean('guard')) {
            return $this->row;
        }

        $d = ['id' => $this->id];
        $d['href'] ??= '/';

        return $d;
    }
}
