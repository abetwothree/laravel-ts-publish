<?php

declare(strict_types=1);

namespace AbeTwoThree\LaravelTsPublish\Tests\Fixtures\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Workbench\App\Models\Post;

/**
 * A resource that keeps its int keys, so a key-keeping sort leaves a list an object, beside a push of a value one arm of
 * which no rule types. The two arms of the local hold another list under the sorted key.
 *
 * @mixin Post
 */
final class WrittenGapsKeyedResource extends JsonResource
{
    /** @var bool */
    public $preserveKeys = true;

    /**
     * @return array{sorted: array{items: list<string|int>, errors: array<int, string|int>}}
     */
    public function toArray(Request $request): array
    {
        $counts = [5];
        $sorted = $this->id > 99 ? ['items' => ['ok'], 'errors' => ['b', 'a']] : ['items' => ['no'], 'errors' => [2, 1]];
        array_push($sorted['items'], $counts[0] ?? 'z');
        asort($sorted['errors']);

        return ['sorted' => $sorted];
    }
}
