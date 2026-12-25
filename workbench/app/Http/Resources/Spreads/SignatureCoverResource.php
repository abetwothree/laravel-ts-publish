<?php

declare(strict_types=1);

namespace Workbench\App\Http\Resources\Spreads;

use AbeTwoThree\LaravelTsPublish\Attributes\TsCasts;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Workbench\App\ValueObjects\Spreads\ArmShelf;

/**
 * Index signatures beside keys and signatures TypeScript checks them against (GH-80, GH-161 C1).
 *
 * @property-read ArmShelf $resource
 */
class SignatureCoverResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        $side = $this->resource->title;

        return [
            'classes_under_pattern' => ['x_a' => $this->resource->owner, 'x_'.$side => $this->resource->contact],
            'scalars_under_pattern' => ['x_a' => 1, 'x_'.$side => 'str'],
            'keys_under_string' => ['name' => $this->resource->title, ...$this->countsByKey()],
            'class_under_string' => ['owner' => $this->resource->owner, ...$this->countsByKey()],
            'pattern_under_string' => ['x_'.$side => $this->resource->flag, ...$this->countsByKey()],
            'pattern_in_pattern' => ['total_'.$side => 1, 'total_label_'.$side => 'str'],
            'same_type_under_string' => ['total' => 1, ...$this->countsByKey()],
        ];
    }

    /**
     * The shelf's counts, its keys cast as one signature.
     */
    #[TsCasts(['[key: string]' => 'number'])]
    private function countsByKey(): array
    {
        return $this->resource->counts;
    }
}
