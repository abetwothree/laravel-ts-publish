<?php

declare(strict_types=1);

namespace AbeTwoThree\LaravelTsPublish\Tests\Fixtures\DroppedArmsCorpus;

use AbeTwoThree\LaravelTsPublish\Tests\Fixtures\ValueObjects\CapturedWriteBase;

/**
 * A test-only payload whose closure writes a helper's row whose `k` no rule types, or a typed one, over a default its
 * `toArray()` reads.
 */
final class ClosureWrittenRowPayload extends CapturedWriteBase
{
    /** Writes the helper's row from a closure. */
    public function fill(): static
    {
        array_map(function (int $i): void {
            $this->loose = $this->coveredRow();
        }, [1]);

        return $this;
    }

    /**
     * A row whose `k` no rule types, or a typed one.
     */
    private function coveredRow(): array
    {
        if ($this->used === 'x') {
            $row = ['k' => json_decode((string) $this->anon)];

            return $row;
        }

        return ['k' => 1];
    }
}
