<?php

declare(strict_types=1);

namespace AbeTwoThree\LaravelTsPublish\Tests\Unit\Ast\Fixtures;

use AbeTwoThree\LaravelTsPublish\Attributes\TsCasts;
use AbeTwoThree\LaravelTsPublish\Tests\Fixtures\Models\LabelCastPost;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Workbench\App\Support\Opaque;

/**
 * An untyped entry after one a helper casts, in a pattern the model casts too.
 *
 * @mixin LabelCastPost
 */
final class CastThenUntypedEntryResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [...$this->labels(), "label_{$request->input('id')}" => Opaque::value(1)];
    }

    #[TsCasts(['[key: `label_${string}`]' => 'string'])]
    private function labels(): array
    {
        return ['label_main' => 1, "label_{$this->resource->title}" => 2];
    }
}
