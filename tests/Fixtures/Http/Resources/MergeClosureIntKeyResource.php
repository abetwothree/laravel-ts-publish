<?php

declare(strict_types=1);

namespace AbeTwoThree\LaravelTsPublish\Tests\Fixtures\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Workbench\App\Models\Tag;

/**
 * A test-only resource whose merge closure returns a variable an int key names on one path and an append fills on the
 * other.
 *
 * @mixin Tag
 */
class MergeClosureIntKeyResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            $this->merge(function () use ($request) {
                $m = ['intk_v' => 1];
                $m[] = 5;

                if ($request->boolean('early')) {
                    return $m;
                }

                $m = ['intk_v' => 1];
                $m[0] = 'y';
                $m[] = 2;

                return $m;
            }),
        ];
    }
}
