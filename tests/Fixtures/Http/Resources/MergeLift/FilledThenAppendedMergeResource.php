<?php

declare(strict_types=1);

namespace AbeTwoThree\LaravelTsPublish\Tests\Fixtures\Http\Resources\MergeLift;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Workbench\App\ValueObjects\CreditLine;

/**
 * A test-only resource spreading a local a `??=` fills and a `merge()` is then appended to (GH-161 B2r §13 M-3).
 *
 * @property-read CreditLine $resource
 */
class FilledThenAppendedMergeResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        return [...$this->h()];
    }

    /**
     * The nested literal the filled local spreads into, after a `by` of its own.
     *
     * @return array<string, mixed>
     */
    private function h(): array
    {
        return [
            'filled_then_appended_merge' => ['id' => 0, 'by' => $this->resource->author, ...$this->filledAppended()],
        ];
    }

    /**
     * A local whose `by` a `??=` fills before a `merge()` of another `by` is appended.
     *
     * @return array<int|string, mixed>
     */
    private function filledAppended(): array
    {
        $d = ['n' => 1];
        $d['by'] ??= 'q';
        $d[] = $this->merge(['by' => 'z']);

        return $d;
    }
}
