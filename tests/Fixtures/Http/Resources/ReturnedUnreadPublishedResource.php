<?php

declare(strict_types=1);

namespace AbeTwoThree\LaravelTsPublish\Tests\Fixtures\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * A test-only resource whose helpers, each read as a value or spread, build an array past a write the walk cannot read,
 * and publish it open, closed, only in part, not at all, or as a key a by-reference built-in sorts or pushes onto.
 */
class ReturnedUnreadPublishedResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        return [
            'open' => $this->open(),
            'closed' => $this->closed(),
            'part' => $this->part(),
            'sorted' => $this->sorted(),
            'pushed' => $this->pushed(),
            'mispushed' => $this->mispushed(),
            'reordered' => $this->reordered(),
            ...$this->spreadOrSettings(),
        ];
    }

    /**
     * Fill a key into an array it takes by reference.
     *
     * @param  array<string, mixed>  $d
     */
    protected function fillK(array &$d): void
    {
        $d['k'] = 5;
    }

    /**
     * An array a callee fills beside a key the walk holds unread.
     *
     * @return array<string, mixed>
     */
    private function open(): array
    {
        $d = ['a' => 1];
        $d['k'] ??= 'z';
        $this->fillK($d);

        return $d;
    }

    /**
     * An array a callee fills past a key the walk reads.
     *
     * @return array<string, mixed>
     */
    private function closed(): array
    {
        $d = ['a' => 1];
        $d['k'] = 'z';
        $this->fillK($d);

        return $d;
    }

    /**
     * One key of an array a condition writes another key of.
     *
     * @return array<string, mixed>
     */
    private function part(): array
    {
        $d = ['a' => 1];
        $d['k'] = 'z';
        $this->resource !== null && ($d['k'] = 5);

        return ['x' => $d['a']];
    }

    /**
     * A list under a key, sorted, and an object under a key, sorted by key.
     *
     * @return array<string, mixed>
     */
    private function sorted(): array
    {
        $d = ['tags' => ['b', 'a'], 'm' => ['c' => 1, 'b' => 2]];
        sort($d['tags']);
        usort($d['tags'], fn (string $x, string $y): int => $x <=> $y);
        ksort($d['m']);

        return $d;
    }

    /**
     * A number pushed onto a list of numbers under a key.
     *
     * @return array<string, mixed>
     */
    private function pushed(): array
    {
        $d = ['tags' => [1, 2]];
        array_push($d['tags'], 3);

        return $d;
    }

    /**
     * A string pushed onto a list of numbers under a key.
     *
     * @return array<string, mixed>
     */
    private function mispushed(): array
    {
        $d = ['tags' => [1, 2]];
        array_push($d['tags'], 'x');

        return $d;
    }

    /**
     * An object under a key sorted into a list.
     *
     * @return array<string, mixed>
     */
    private function reordered(): array
    {
        $d = ['m' => ['c' => 1, 'b' => 2]];
        sort($d['m']);

        return $d;
    }

    /**
     * The settings, or an array a condition writes a key of, spread where the first return is read alone.
     *
     * @return array<string, mixed>
     */
    private function spreadOrSettings(): array
    {
        if ($this->resource === null) {
            return $this->settings();
        }

        $d = ['s' => 1];
        $d['k'] = 'z';
        $this->resource !== null && ($d['k'] = 5);

        return $d;
    }

    /**
     * The settings a spread falls back to.
     *
     * @return array{s: int}
     */
    private function settings(): array
    {
        return ['s' => 1];
    }
}
