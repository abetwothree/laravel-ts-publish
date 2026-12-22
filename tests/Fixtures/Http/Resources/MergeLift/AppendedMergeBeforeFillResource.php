<?php

declare(strict_types=1);

namespace AbeTwoThree\LaravelTsPublish\Tests\Fixtures\Http\Resources\MergeLift;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Workbench\App\ValueObjects\CreditLine;

/**
 * A test-only resource spreading a local a `merge()` is appended to, then one whose key a `??=` fills (GH-161 §6.7).
 *
 * @property-read CreditLine $resource
 */
class AppendedMergeBeforeFillResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        return ['id' => 0, ...$this->appended(), ...$this->unheld()];
    }

    /**
     * A local a `merge()` is appended to.
     *
     * @return array<int|string, mixed>
     */
    private function appended(): array
    {
        $d = ['a' => 1];
        $d[] = $this->merge(['b' => 5]);

        return $d;
    }

    /**
     * A local whose `b` a `??=` fills, which the earlier merge's `b` already holds.
     *
     * @return array<string, mixed>
     */
    private function unheld(): array
    {
        $d = ['a' => 1];
        $d['b'] ??= 'z';

        return $d;
    }
}
