<?php

declare(strict_types=1);

namespace AbeTwoThree\LaravelTsPublish\Tests\Fixtures\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * A test-only resource that keeps its keys, so a list a key-keeping sort reorders under a key is sent as an object.
 */
class ReturnedPreservedSortResource extends JsonResource
{
    /** @var bool */
    public $preserveKeys = true;

    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        $d = ['tags' => ['b', 'a']];
        asort($d['tags']);

        return $d;
    }
}
