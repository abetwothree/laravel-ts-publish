<?php

declare(strict_types=1);

namespace AbeTwoThree\LaravelTsPublish\Tests\Fixtures\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Support\Arr;
use Workbench\App\Models\Tag;

/**
 * A test-only resource whose helpers fill with `??=` a key their argument may lack, for arguments whose keys the body
 * spells and for ones a declaration, a later write, a merge item or a keyless item may add to.
 *
 * @mixin Tag
 */
class ReturnedCoalesceUnheldSeedResource extends JsonResource
{
    /** The key every helper fills. */
    private const string HREF = 'href';

    /** @var array{id: int} */
    private array $row = ['id' => 1, 'href' => 5];

    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        $local = ['id' => $this->id];
        $built = ['id' => $this->id];
        $built['n'] = 2;
        $set = ['id' => $this->id];
        Arr::set($set, 'href', 5);
        $fromRow = $this->row;
        $fromRow['n'] = 2;
        /** @var array{id: int} $documented */
        $documented = ['id' => $this->id, 'href' => 5];
        $early = $this->declaredRow();
        $earlyFilled = $this->filled($early);
        $early['n'] = 2;
        $spreadLocal = [...$this->row];
        $spreadLocal['n'] = 2;
        $mergedLocal = ['id' => $this->id, $this->mergeWhen(true, $this->row)];
        $mergedBuilt = ['a' => 1];
        $mergedBuilt['href'] = 5;
        $key = 'href';
        $captured = ['id' => $this->id];
        $self = $this;
        $self->setHref($captured);
        $capturedBuilt = ['id' => $this->id];
        $capturedBuilt['n'] = 2;
        $self->setHref($capturedBuilt);

        return [
            'passed' => $this->filled(['id' => $this->id]),
            'spread' => $this->filled([...$this->row]),
            'local' => $this->filled($local),
            'built' => $this->filled($built),
            'set' => $this->filled($set),
            'returned' => $this->filled($this->declaredRow()),
            'property' => $this->filled($this->row),
            'from_row' => $this->filled($fromRow),
            'documented' => $this->filled($documented),
            'early' => $earlyFilled,
            'spread_base' => $this->spreadBase(),
            'host_base' => $this->hostBase(),
            'local_spread' => $this->filled($spreadLocal),
            'nested' => $this->withMeta(['id' => $this->id]),
            'returned_early' => $this->earlyReturn(['id' => $this->id]),
            'concatenated' => $this->concatenated(['id' => $this->id]),
            'merged' => $this->filled(['id' => $this->id, $this->mergeWhen(true, $this->row)]),
            'merged_local' => $this->filled($mergedLocal),
            'merged_literal' => $this->filled(['id' => $this->id, $this->merge(['a' => 1])]),
            'declared' => $this->filledDeclared(['id' => $this->id, 'href' => 5]),
            'merged_built' => $this->filled(['id' => $this->id, $this->merge($mergedBuilt)]),
            'keyless' => $this->filled(['id' => $this->id, 7]),
            'constant_key' => $this->filled(['id' => $this->id, self::HREF => 5]),
            'computed_key' => $this->filled(['id' => $this->id, $this->id > 5 ? 'href' : 'q' => 5]),
            'variable_key' => $this->filled(['id' => $this->id, $key => 5]),
            'merged_constant_key' => $this->filled(['id' => $this->id, $this->merge([self::HREF => 5])]),
            'overlaid' => $this->overlaid(['id' => $this->id]),
            'replaced' => $this->replaced(),
            'plus_after_branch' => $this->plusAfterBranch(),
            'aliased_local' => $this->aliasedLocal(),
            'handed_local' => $this->handedLocal(),
            'chained_local' => $this->chainedLocal(),
            'extracted_local' => $this->extractedLocal(),
            'handed_base' => $this->handedBase(),
            'captured_local' => $this->when(true, function () use ($captured): array {
                return $this->filled($captured);
            }),
            'captured_built' => $this->when(true, function () use ($capturedBuilt): array {
                return $this->filled($capturedBuilt);
            }),
            'captured_written' => $this->capturedWritten(['id' => $this->id]),
            'looped_copy' => $this->loopedCopy(),
        ];
    }

    /**
     * Fill a key the array its call passes lacks.
     *
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    private function filled(array $data): array
    {
        $data['href'] ??= '/';

        return $data;
    }

    /**
     * Fill a key its declared shape lacks.
     *
     * @param  array{id: int}  $data
     * @return array<string, mixed>
     */
    private function filledDeclared(array $data): array
    {
        $data['href'] ??= '/';

        return $data;
    }

    /**
     * Fill a key a base spreading a declared value may hold.
     *
     * @return array<string, mixed>
     */
    private function spreadBase(): array
    {
        $d = [...$this->row];
        $d['href'] ??= '/';

        return $d;
    }

    /**
     * Fill a key a helper base spreading a declared value may hold.
     *
     * @return array<string, mixed>
     */
    private function hostBase(): array
    {
        $d = $this->rowCopy();
        $d['href'] ??= '/';

        return $d;
    }

    /**
     * A copy of the declared row.
     *
     * @return array<string, mixed>
     */
    private function rowCopy(): array
    {
        return [...$this->row];
    }

    /**
     * Fill a key a later write goes under.
     *
     * @param  array<string, mixed>  $row
     * @return array<string, mixed>
     */
    private function withMeta(array $row): array
    {
        $row['meta'] ??= [];
        $row['meta']['v'] = 2;

        return $row;
    }

    /**
     * Fill a key past a return that sends the array without it.
     *
     * @param  array<string, mixed>  $d
     * @return array<string, mixed>
     */
    private function earlyReturn(array $d): array
    {
        if ($this->id > 5) {
            return $d;
        }

        $d['href'] ??= '/';

        return $d;
    }

    /**
     * Fill a key a later `.=` rewrites.
     *
     * @param  array<string, mixed>  $d
     * @return array<string, mixed>
     */
    private function concatenated(array $d): array
    {
        $d['href'] ??= 0;
        $d['href'] .= 'x';

        return $d;
    }

    /**
     * Fill a key a later spread of a declared value may hold.
     *
     * @param  array<string, mixed>  $d
     * @return array<string, mixed>
     */
    private function overlaid(array $d): array
    {
        $d['href'] ??= '/';
        $d = [...$d, ...$this->row];

        return $d;
    }

    /**
     * Fill a key a declared value a branch then assigns may hold.
     *
     * @return array<string, mixed>
     */
    private function replaced(): array
    {
        $d = ['id' => $this->id];
        $d['href'] ??= '/';

        if ($this->id > 5) {
            $d = $this->rowOf();
        }

        return $d;
    }

    /**
     * Fill a key in a branch, before a `+=` of a declared value that may hold it.
     *
     * @return array<string, mixed>
     */
    private function plusAfterBranch(): array
    {
        $d = ['id' => $this->id];

        if ($this->id < 5) {
            $d['href'] ??= '/';
        }

        $d += $this->rowOf();

        return $d;
    }

    /**
     * Fill a key of a local an array item's reference writes.
     *
     * @return array<string, mixed>
     */
    private function aliasedLocal(): array
    {
        $x = ['id' => $this->id];
        $refs = [&$x];
        $refs[0]['href'] = 5;

        return $this->filled($x);
    }

    /**
     * Fill a key of a local a by-reference method writes through a receiver the engine cannot name.
     *
     * @return array<string, mixed>
     */
    private function handedLocal(): array
    {
        $x = ['id' => $this->id];
        $self = $this;
        $self->setHref($x);

        return $this->filled($x);
    }

    /**
     * Fill a key of a local a chained write sets inside another key's value.
     *
     * @return array<string, mixed>
     */
    private function chainedLocal(): array
    {
        $x = ['id' => $this->id];
        $x['n'] = $x['href'] = 5;

        return $this->filled($x);
    }

    /**
     * Fill a key of a local extract() overwrites.
     *
     * @return array<string, mixed>
     */
    private function extractedLocal(): array
    {
        $x = ['id' => $this->id];
        extract(['x' => ['id' => 1, 'href' => 5]]);

        return $this->filled($x);
    }

    /**
     * Fill a key of a base copied from a local a by-reference method writes through a receiver the engine cannot name.
     *
     * @return array<string, mixed>
     */
    private function handedBase(): array
    {
        $x = ['id' => $this->id];
        $self = $this;
        $self->setHref($x);
        $d = $x;
        $d['href'] ??= '/';

        return $d;
    }

    /**
     * Fill, in a closure importing the argument, a key the helper wrote after its call passed the argument.
     *
     * @param  array<string, mixed>  $data
     */
    private function capturedWritten(array $data): mixed
    {
        $data['href'] = 5;

        return $this->when(true, function () use ($data): array {
            $data['href'] ??= '/';

            return $data;
        });
    }

    /**
     * Copy a filled local into a key on each pass of a loop that then hands the local to a receiver the engine cannot
     * name, whose by-reference method sets the key the next pass copies.
     *
     * @return array<string, mixed>
     */
    private function loopedCopy(): array
    {
        $d = ['id' => $this->id];
        $d['href'] ??= '/';
        $out = [];
        $self = $this;

        foreach ([1, 2] as $i) {
            $out['r'.$i] = $d;
            $self->setHref($d);
        }

        return $out;
    }

    /**
     * Set the key every helper fills.
     *
     * @param  array<string, mixed>  $d
     */
    private function setHref(array &$d): void
    {
        $d['href'] = 5;
    }

    /**
     * The declared row, under its declared shape.
     *
     * @return array{id: int}
     */
    private function rowOf(): array
    {
        return $this->row;
    }

    /**
     * A row whose declared shape names fewer keys than it returns.
     *
     * @return array{id: int}
     */
    private function declaredRow(): array
    {
        return ['id' => $this->id, 'href' => 5];
    }
}
