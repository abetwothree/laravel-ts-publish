<?php

declare(strict_types=1);

namespace AbeTwoThree\LaravelTsPublish\Tests\Fixtures\Services;

/** Overrides read from storage, whose keys the analyzer cannot see, as a collaborator a resource or controller holds. */
class StoredOverrides
{
    /**
     * The stored overrides, decoded.
     *
     * @return array<string, mixed>
     */
    public function all(): array
    {
        return (array) json_decode('{"x":{"a":1,"k":5}}', true);
    }
}
