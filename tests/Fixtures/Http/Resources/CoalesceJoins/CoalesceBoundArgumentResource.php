<?php

declare(strict_types=1);

namespace AbeTwoThree\LaravelTsPublish\Tests\Fixtures\Http\Resources\CoalesceJoins;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Workbench\App\Models\Tag;

/**
 * A test-only resource whose helpers, each read as a value, fill with `??=` a key their local lacks, then pass the
 * local to another helper, capture it in a closure, or read a filled helper more than once.
 *
 * @mixin Tag
 */
class CoalesceBoundArgumentResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        return [
            'passed' => $this->passed(),
            'read_twice' => $this->readTwice(),
            'transformed' => $this->transformed(),
            'unless_null' => $this->unlessNull(),
            'returned_and_passed' => $this->returnedAndPassed(),
            'stored_and_passed' => $this->storedAndPassed(),
            'key_rewritten' => $this->keyRewritten(),
            'key_kept' => $this->keyKept(),
            'helper_twice' => $this->helperTwice(),
            'captured_whole' => $this->capturedWhole(),
            'captured_body' => $this->capturedBody(),
            'captured_written' => $this->capturedWritten(),
            'captured_written_set' => $this->capturedWrittenSet(),
            'captured_offset' => $this->capturedOffset(),
        ];
    }

    /**
     * Pass a filled local to a helper that returns it.
     *
     * @return array<string, mixed>
     */
    private function passed(): array
    {
        $m = ['a' => 1];
        $m['k'] ??= 'z';

        return ['row' => $this->same($m)];
    }

    /**
     * Pass a filled local to a helper that reads it twice.
     *
     * @return array<string, mixed>
     */
    private function readTwice(): array
    {
        $m = ['a' => 1];
        $m['k'] ??= 'z';

        return ['row' => $this->twice($m)];
    }

    /**
     * Hand a filled local to transform().
     *
     * @return array<string, mixed>
     */
    private function transformed(): array
    {
        $m = ['a' => 1];
        $m['k'] ??= 'z';

        return ['row' => transform($m, fn (array $v): array => $v)];
    }

    /**
     * Hand a filled local to whenNotNull().
     *
     * @return array<string, mixed>
     */
    private function unlessNull(): array
    {
        $m = ['a' => 1];
        $m['k'] ??= 'z';

        return ['row' => $this->whenNotNull($m)];
    }

    /**
     * Pass a filled local to a helper, and return it too.
     *
     * @return array<string, mixed>
     */
    private function returnedAndPassed(): array
    {
        $m = ['a' => 1];
        $m['k'] ??= 'z';

        return ['row' => $this->same($m), 'm' => $m];
    }

    /**
     * Pass a filled local to a helper, and store a copy of it.
     *
     * @return array<string, mixed>
     */
    private function storedAndPassed(): array
    {
        $m = ['a' => 1];
        $m['k'] ??= 'z';
        $r = $this->same($m);
        $s = $m;

        return ['r' => $r, 's' => $s];
    }

    /**
     * Pass a filled local to a helper that writes the filled key before it returns the local in a literal.
     *
     * @return array<string, mixed>
     */
    private function keyRewritten(): array
    {
        $m = ['a' => 1];
        $m['k'] ??= 'z';

        return $this->rewritten($m);
    }

    /**
     * Pass a filled local to a helper that returns it in a literal.
     *
     * @return array<string, mixed>
     */
    private function keyKept(): array
    {
        $m = ['a' => 1];
        $m['k'] ??= 'z';

        return $this->kept($m);
    }

    /**
     * Read a filled helper whole and by one key.
     *
     * @return array<string, mixed>
     */
    private function helperTwice(): array
    {
        return ['row' => $this->filled(), 'u' => $this->filled()['k']];
    }

    /**
     * Capture a filled local in an arrow function.
     *
     * @return array<string, mixed>
     */
    private function capturedWhole(): array
    {
        $m = ['a' => 1];
        $m['k'] ??= 'z';

        return ['f' => $this->when(true, fn () => $m)];
    }

    /**
     * Fill a local inside a closure.
     *
     * @return array<string, mixed>
     */
    private function capturedBody(): array
    {
        return ['f' => $this->when(true, function (): array {
            $m = ['a' => 1];
            $m['k'] ??= 'z';

            return $m;
        })];
    }

    /**
     * Capture a filled local, then set its filled key by reference inside the closure.
     *
     * @return array<string, mixed>
     */
    private function capturedWritten(): array
    {
        $m = ['a' => 1];
        $m['k'] ??= 'z';

        return ['label' => $this->when(true, function () use ($m) {
            $this->setInt($m['k']);

            return $m['k'];
        })];
    }

    /**
     * Capture a local with its key set, then set that key by reference inside the closure.
     *
     * @return array<string, mixed>
     */
    private function capturedWrittenSet(): array
    {
        $m = ['a' => 1];
        $m['k'] = 'z';

        return ['label' => $this->when(true, function () use ($m) {
            $this->setInt($m['k']);

            return $m['k'];
        })];
    }

    /**
     * Capture a filled local and read its filled key.
     *
     * @return array<string, mixed>
     */
    private function capturedOffset(): array
    {
        $m = ['a' => 1];
        $m['k'] ??= 'z';

        return ['label' => $this->when(true, fn () => $m['k'])];
    }

    /**
     * A local filled by `??=`.
     *
     * @return array<string, mixed>
     */
    private function filled(): array
    {
        $m = ['a' => 1];
        $m['k'] ??= 'z';

        return $m;
    }

    /**
     * The array it is passed.
     *
     * @param  array<string, mixed>  $x
     * @return array<string, mixed>
     */
    private function same(array $x): array
    {
        return $x;
    }

    /**
     * The array it is passed, after one of its keys.
     *
     * @param  array<string, mixed>  $x
     * @return array<string, mixed>
     */
    private function twice(array $x): array
    {
        return ['c' => $x['k'], ...$x];
    }

    /**
     * The array it is passed, in a literal, after a write of its filled key.
     *
     * @param  array<string, mixed>  $row
     * @return array<string, mixed>
     */
    private function rewritten(array $row): array
    {
        $row['k'] = 5;

        return ['data' => $row];
    }

    /**
     * The array it is passed, in a literal.
     *
     * @param  array<string, mixed>  $row
     * @return array<string, mixed>
     */
    private function kept(array $row): array
    {
        return ['data' => $row];
    }

    /**
     * Set a value by reference.
     */
    private function setInt(mixed &$v): void
    {
        $v = 3;
    }
}
