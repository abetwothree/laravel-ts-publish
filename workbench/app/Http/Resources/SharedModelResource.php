<?php

declare(strict_types=1);

namespace Workbench\App\Http\Resources;

use Illuminate\Http\Request;

class SharedModelResource extends ModelAttributesResource
{
    public function toArray(Request $request): array
    {
        return [
            ...$this->resourceAttributes(),
            ...$this->relationships($request),
            'meta' => ['canonical' => true],
        ];
    }
}
