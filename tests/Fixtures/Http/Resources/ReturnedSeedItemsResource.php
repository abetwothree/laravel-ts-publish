<?php

declare(strict_types=1);

namespace AbeTwoThree\LaravelTsPublish\Tests\Fixtures\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Workbench\App\Models\Post;

/**
 * A test-only resource whose helpers each fill a key into the array they are passed, a literal holding a merge of a
 * value no rule reads, a computed key, or a merge of a literal the merge reader reads.
 *
 * @mixin Post
 */
class ReturnedSeedItemsResource extends JsonResource
{
    /** @var array{a: int} */
    private array $settings = ['a' => 1, 'k' => 5];

    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        return [
            'merged' => $this->mergedFilled(['b' => 1, $this->mergeWhen(true, $this->settings)]),
            'computed' => $this->computedFilled(['b' => 1, $this->title => 5]),
            'read' => $this->readFilled(['b' => 1, $this->merge(['m' => 1])]),
        ];
    }

    /**
     * Fill a key into the array a merge of the settings is passed in.
     *
     * @param  array<string, mixed>  $d
     * @return array<string, mixed>
     */
    private function mergedFilled(array $d): array
    {
        $d['n'] = 1;

        return $d;
    }

    /**
     * Fill a key into the array a computed key is passed in.
     *
     * @param  array<string, mixed>  $d
     * @return array<string, mixed>
     */
    private function computedFilled(array $d): array
    {
        $d['n'] = 1;

        return $d;
    }

    /**
     * Fill a key into the array a merged literal is passed in.
     *
     * @param  array<string, mixed>  $d
     * @return array<string, mixed>
     */
    private function readFilled(array $d): array
    {
        $d['n'] = 1;

        return $d;
    }
}
