<?php

declare(strict_types=1);

namespace Workbench\App\Http\Resources\Spreads;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Workbench\App\ValueObjects\CreditLine;

/**
 * Values written whole into a local that no typed seed may start a walk from, each keeping its reading (GH-161 C2).
 *
 * @property-read CreditLine $resource
 */
class SeedGuardsResource extends JsonResource
{
    /** @var array{a: int} a shape naming fewer keys than the array holds */
    private array $partlyDeclared = ['a' => 2, 'k' => 5];

    /** @var array{a: int, b: mixed} a shape holding a member nothing types */
    private array $withMixed = ['a' => 1, 'b' => 'x'];

    public function toArray(Request $request): array
    {
        $inOneArm = $this->resource->flag ? $this->resource->tones() : ['k' => 'v'];
        $inOneArm['by'] = $this->resource->title;

        $declared = $this->partlyDeclared;
        $declared['n'] = 1;

        $loose = $this->looselyDeclared();
        $loose['n'] = 1;

        $mixed = $this->withMixed;
        $mixed['n'] = 1;

        $looped = $this->resource->labels;

        foreach ($this->resource->ints as $i) {
            $looped['i'.$i] = $i;
        }

        $unset = $this->resource->tones();
        unset($unset['tone']);

        $picked = $this->pickedRow();
        $picked['z'] = 1;

        $pickedLess = $this->pickedRow();
        unset($pickedLess['n']);

        return [
            'seed_in_one_ternary_arm' => $inOneArm,
            $this->merge(function () {
                $labels = $this->resource->labels;

                if ($this->resource->flag) {
                    return $labels;
                }

                $labels['map_note'] = 'x';

                return $labels;
            }),
            $this->merge(function () {
                $row = $this->closedRow();

                if ($this->resource->flag) {
                    return $row;
                }

                $row['row_note'] = 'x';

                return $row;
            }),
            'partly_declared_given_key' => $declared,
            'helper_mixed_member_given_key' => $loose,
            'mixed_member_given_key' => $mixed,
            'map_written_in_loop' => $looped,
            'ternary_body_key_unset' => $unset,
            'helper_union_given_key' => $picked,
            'helper_union_key_unset' => $pickedLess,
        ];
    }

    /**
     * A closed row.
     *
     * @return array{row_id: int, row_name: string}
     */
    private function closedRow(): array
    {
        return ['row_id' => 1, 'row_name' => 'x'];
    }

    /**
     * A row whose `b` only the body types.
     *
     * @return array{a: int, b: mixed}
     */
    private function looselyDeclared(): array
    {
        return ['a' => 1, 'b' => $this->untyped()];
    }

    /**
     * A row writing `a` and `n`, or `n` alone.
     */
    private function pickedRow(): array
    {
        return $this->resource->flag ? ['a' => 1, 'n' => 2] : ['n' => 3];
    }

    /**
     * A number or a string, by the flag, with no return type.
     */
    private function untyped()
    {
        return $this->resource->flag ? 1 : 'x';
    }
}
