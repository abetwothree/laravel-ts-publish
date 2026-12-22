<?php

declare(strict_types=1);

namespace AbeTwoThree\LaravelTsPublish\Tests\Fixtures\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Workbench\App\Models\Tag;

/**
 * A test-only resource whose merge closures return partly read variables: one returned twice, written between, one
 * beside a variable an unset() it cannot name may shrink, ones past a write the walk does not read, ones skipped
 * beside a literal, ones a key no literal names writes, ones beside a variable read not at all, and imported ones;
 * then the design review's DR20 to DR25, past a write PHP makes by reference.
 *
 * @mixin Tag
 */
class MergeClosureReturnedThereResource extends JsonResource
{
    /** A key the analysis reads by name. */
    public const string KQ = 'q';

    /** A key the analysis cannot read, as it holds neither an int nor a string. */
    public const bool SWITCH = true;

    /** A key the analysis reads though it is not public. */
    protected const string HIDDEN = 'q';

    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        $used = ['used_t' => 1];
        $usedWritten = ['used_w' => 1];

        return [
            'id' => $this->id,
            $this->merge(function () use ($request) {
                $m = ['there_kept' => 1];
                $m[] = 2;

                if ($request->boolean('early')) {
                    return $m;
                }

                $m['there_later'] = 'x';

                return $m;
            }),
            $this->merge(function () use ($request) {
                $m = ['there_retyped' => 1];
                $m[] = 2;

                if ($request->boolean('early')) {
                    return $m;
                }

                $m['there_retyped'] = 'x';

                return $m;
            }),
            $this->merge(function () use ($request) {
                if ($request->boolean('early')) {
                    $m = ['there_unset_kept' => 1, 'there_unset_named' => 'x'];
                    unset($m[$request->string('hide')->toString()]);

                    return $m;
                }

                $b = ['there_beside_unset' => 'x'];
                $b[] = 2;

                return $b;
            }),
            $this->merge(function () use ($request) {
                if ($request->boolean('lit')) {
                    return ['skip_lit' => 1];
                }

                $m = ['skip_retyped' => 1];
                $m[] = 2;

                if ($request->boolean('early')) {
                    return $m;
                }

                $m['skip_retyped'] = 'x';

                return $m;
            }),
            $this->merge(function () use ($request) {
                if ($request->boolean('lit')) {
                    return ['skip_two_lit' => 1];
                }

                $a = ['skip_shared' => 1];
                $a[] = 2;

                if ($request->boolean('early')) {
                    return $a;
                }

                $b = ['skip_shared' => 'x'];
                $b[] = 3;

                return $b;
            }),
            $this->merge(function () use ($request) {
                $m = ['filtered_zero' => 0, 'filtered_kept' => 2];
                $m = array_filter($m);

                if ($request->boolean('early')) {
                    return $m;
                }

                $m['filtered_after'] = 'x';

                return $m;
            }),
            $this->merge(function () use ($request) {
                $m = ['popped_first' => 1, 'popped_last' => 2];
                array_pop($m);

                if ($request->boolean('early')) {
                    return $m;
                }

                $m['popped_after'] = 'x';

                return $m;
            }),
            $this->merge(function () use ($request) {
                $m = ['walked' => 1];
                array_walk($m, function (&$value) {
                    $value = (string) $value;
                });

                if ($request->boolean('early')) {
                    return $m;
                }

                $m['walked_after'] = 'x';

                return $m;
            }),
            $this->merge(function () use ($request) {
                $m = ['referenced' => 1, 'referenced_kept' => 2];
                $r = &$m;
                unset($r['referenced']);

                if ($request->boolean('early')) {
                    return $m;
                }

                $m['referenced_after'] = 'x';

                return $m;
            }),
            $this->merge(function () use ($request) {
                $m = ['nested_root' => [], 'nested_kept' => 1];
                $m['nested_root'][$request->string('key')->toString()] = 1;

                if ($request->boolean('early')) {
                    return $m;
                }

                $m['nested_after'] = 'x';

                return $m;
            }),
            $this->merge(function () use ($request) {
                $m = ['sorted_b' => 1, 'sorted_a' => 2];
                ksort($m);

                if ($request->boolean('early')) {
                    return $m;
                }

                $m['sorted_after'] = 'x';

                return $m;
            }),
            $this->merge(function () use ($request) {
                $m = ['reset_v' => 1, 'reset_w' => 2];
                unset($m[$request->string('hide')->toString()]);

                if ($request->boolean('early')) {
                    return $m;
                }

                $m = ['reset_v' => 1];
                $m[] = 2;

                return $m;
            }),
            $this->merge(function () use ($request) {
                $m = ['pushed_inside' => []];
                $m[] = 2;
                array_push($m['pushed_inside'], 'x');

                if ($request->boolean('early')) {
                    return $m;
                }

                $m['pushed_after'] = 'x';

                return $m;
            }),
            $this->merge(function () use ($request) {
                $m = ['plus_zero' => 0, 'plus_kept' => 2];
                $m = array_filter($m) + ['plus_added' => 1];

                if ($request->boolean('early')) {
                    return $m;
                }

                $m['plus_after'] = 'x';

                return $m;
            }),
            $this->merge(function () use ($request) {
                $m = ['dyn_set' => 1];

                if ($request->boolean('early')) {
                    return $m;
                }

                $m[$request->string('set_key')->toString()] = 'x';

                return $m;
            }),
            $this->merge(function () use ($request) {
                $m = ['dyn_null' => null];

                if ($request->boolean('early')) {
                    return $m;
                }

                $m[$request->string('null_key')->toString()] ??= 'x';

                return $m;
            }),
            $this->merge(function () use ($request) {
                $m = ['dyn_list' => []];

                if ($request->boolean('early')) {
                    return $m;
                }

                $m[$request->string('list_key')->toString()][] = 'x';

                return $m;
            }),
            $this->merge(function () use ($request) {
                $m = ['dyn_inner' => null];

                if ($request->boolean('early')) {
                    return $m;
                }

                $m[$request->string('inner_key')->toString()]['x'] = 1;

                return $m;
            }),
            $this->merge(function () use ($request) {
                $m = ['dyn_input' => 1];

                if ($request->boolean('early')) {
                    return $m;
                }

                $m[$request->string('input_key')->toString()] = $request->input('value');

                return $m;
            }),
            $this->merge(function () use ($request) {
                $m = ['dyn_same' => 1];

                if ($request->boolean('early')) {
                    return $m;
                }

                $m[$request->string('same_key')->toString()] = 2;

                return $m;
            }),
            $this->merge(function () use ($request) {
                if ($request->boolean('lit')) {
                    return ['dyn_skip_lit' => 1];
                }

                $m = ['dyn_skip' => 1];

                if ($request->boolean('early')) {
                    return $m;
                }

                $m[$request->string('skip_key')->toString()] = 'x';

                return $m;
            }),
            $this->merge(function () use ($request) {
                $m = ['cross_kept' => 1];

                if ($request->boolean('early')) {
                    $m[$request->string('cross_key')->toString()] = 'x';

                    return $m;
                }

                $m['cross_later'] = true;

                return $m;
            }),
            $this->merge(function () use ($request) {
                if ($request->boolean('early')) {
                    $a = ['cross_a' => 1];
                    $a[$request->string('cross_var_key')->toString()] = 'x';

                    return $a;
                }

                $b = ['cross_b' => true];
                $b[] = 2;

                return $b;
            }),
            $this->mergeWhen($request->boolean('when'), function () use ($request) {
                if ($request->boolean('lit')) {
                    return ['side_lit' => 1];
                }

                $m = ['side_main' => 1];
                $m[$request->string('side_key')->toString()] = 'x';

                return $m;
            }, function () use ($request) {
                if ($request->boolean('lit')) {
                    return ['side_default_lit' => 1];
                }

                $d = ['side_default' => true];
                $d[] = 2;

                return $d;
            }),
            $this->merge(function () use ($request) {
                $a = ['sibling' => 1];
                $a[] = 2;
                array_pop($a);

                if ($request->boolean('early')) {
                    return $a;
                }

                $b = ['sibling' => 'x'];
                $b[] = 3;

                return $b;
            }),
            $this->merge(function () use ($request) {
                if ($request->boolean('lit')) {
                    return ['sibling_lit' => 1];
                }

                $a = ['sibling_skipped' => 1];
                $a[] = 2;
                array_pop($a);

                if ($request->boolean('early')) {
                    return $a;
                }

                $b = ['sibling_skipped' => 'x'];
                $b[] = 3;

                return $b;
            }),
            $this->merge(function () use ($request, $used) {
                if ($request->boolean('early')) {
                    return $used;
                }

                $used['used_t'] = 'x';
                $used[] = 2;

                return $used;
            }),
            $this->merge(function () use ($request, $usedWritten) {
                $usedWritten[] = 2;

                if ($request->boolean('early')) {
                    return $usedWritten;
                }

                $usedWritten['used_w'] = 'x';

                return $usedWritten;
            }),
            $this->merge(function () use ($request) {
                $m = ['dr_pop_v' => 0, 'dr_pop_w' => 2];
                array_pop($m);

                if ($request->boolean('early')) {
                    return $m;
                }

                $m['dr20_after'] = 'x';

                return $m;
            }),
            $this->merge(function () use ($request) {
                $m = ['dr_sort_v' => 0, 'dr_sort_w' => 2];
                sort($m);

                if ($request->boolean('early')) {
                    return $m;
                }

                $m['dr21_after'] = 'x';

                return $m;
            }),
            $this->merge(function () use ($request) {
                parse_str('dr_parsed=1', $m);

                if ($request->boolean('early')) {
                    return $m;
                }

                $m['dr22_after'] = 'x';

                return $m;
            }),
            $this->merge(function () use ($request) {
                $m = ['dr_preg_v' => 0];
                preg_match('/h/', 'hi', $m['dr_preg_v']);

                if ($request->boolean('early')) {
                    return $m;
                }

                $m['dr23_after'] = 'x';

                return $m;
            }),
            $this->merge(function () use ($request) {
                $m = ['dr_split_v' => 0];
                [$m['dr_split_v']] = [[1]];

                if ($request->boolean('early')) {
                    return $m;
                }

                $m['dr24_after'] = 'x';

                return $m;
            }),
            $this->merge(function () use ($request) {
                $m = ['dr_shift_v' => 0, 'dr_shift_w' => 2];
                array_shift($m);

                if ($request->boolean('early')) {
                    return $m;
                }

                $m['dr25_after'] = 'x';

                return $m;
            }),
        ];
    }

    /**
     * A key-built array whose declared values are ints, beside a key no literal names.
     *
     * @return array<string, int>
     */
    private function built(): array
    {
        $a = ['ka' => 1];
        $a[$this->resource->k] = 5;

        return $a;
    }

    /**
     * The same key-built array with no declared return.
     */
    private function builtUntyped()
    {
        $a = ['ka' => 1];
        $a[$this->resource->k] = 5;

        return $a;
    }

    /**
     * A payload whose keys the analysis cannot see.
     */
    private function loose()
    {
        return json_decode('{"t":5,"ka":"s","w":"j"}', true);
    }
}
