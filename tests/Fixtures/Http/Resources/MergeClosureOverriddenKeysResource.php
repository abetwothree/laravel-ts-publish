<?php

declare(strict_types=1);

namespace AbeTwoThree\LaravelTsPublish\Tests\Fixtures\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Workbench\App\Models\Tag;

/**
 * A test-only resource whose merge closures return partly read variables whose keys another value may override: a `+`
 * whose left operand retypes a key, a value whose keys the closure cannot see, a lone closure's store in a key no
 * literal names, a lost return on the other side, and a store the merge declines; an arrow function returning a local
 * it captures, a lone closure's array_walk() or `+`, a `+` of the local whose keys the walk does not read, and a `+=`
 * past a decoded start; a `+=` or `??=` of a key a `+` of the local or a decoded start may hold; beside ones read
 * soundly.
 *
 * @mixin Tag
 */
class MergeClosureOverriddenKeysResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        $arrowed = ['arrow_ka' => 1];
        $arrowed[$request->string('arrow_key')->toString()] = 5;
        $arrowedDefault = ['arrowd_ka' => 1];
        $arrowedDefault[$request->string('arrowd_key')->toString()] = 5;

        return [
            'id' => $this->id,
            $this->merge(function () use ($request) {
                $m = ['plus_left' => 1];
                $m[] = 2;
                $m = ['plus_left' => 'y'] + $m;

                if ($request->boolean('early')) {
                    return $m;
                }

                $m['plus_left_t'] = 'x';

                return $m;
            }),
            $this->merge(function () use ($request) {
                $o = ['plus_var' => 'y'];
                $m = ['plus_var' => 1];
                $m[] = 2;
                $m = $o + $m;

                if ($request->boolean('early')) {
                    return $m;
                }

                $m['plus_var_t'] = 'x';

                return $m;
            }),
            $this->merge(function () use ($request) {
                $m = ['plus_self' => 1];
                $m[] = 2;
                $m = $m + ['plus_self' => 'y', 'plus_self_w' => 'z'];

                if ($request->boolean('early')) {
                    return $m;
                }

                $m['plus_self_t'] = 'x';

                return $m;
            }),
            $this->merge(function () use ($request) {
                $m['keys_v'] = 1;
                $m[] = 2;

                if ($request->boolean('early')) {
                    return $m;
                }

                $m['keys_t'] = 'x';

                return $m;
            }),
            $this->merge(function () use ($request) {
                $m = $this->decoded('{"open_t":5}');
                $m['open_v'] = 1;
                $m[] = 2;

                if ($request->boolean('early')) {
                    return $m;
                }

                $m['open_t'] = 'x';

                return $m;
            }),
            $this->merge(function () use ($request) {
                $m = $this->decoded('{"open_set":true}');
                $m['open_set'] = 1;
                $m[] = 2;

                if ($request->boolean('early')) {
                    return $m;
                }

                $m['open_set'] = 'x';

                return $m;
            }),
            $this->mergeWhen($request->boolean('when'), function () use ($request) {
                $m = ['lone_ka' => 1];
                $m[$request->string('lone_key')->toString()] = 5;

                return $m;
            }, function () use ($request) {
                $b = ['lone_kb' => true];

                if ($request->boolean('early')) {
                    return $b;
                }

                $b['lone_t'] = 'y';
                $b[] = 2;

                return $b;
            }),
            $this->mergeWhen($request->boolean('when'), function () use ($request) {
                $m = ['lost_ka' => 1];

                if ($request->boolean('early')) {
                    return $m;
                }

                $m['lost_t'] = 'x';
                $m[] = 2;

                return $m;
            }, function () use ($request) {
                if ($request->boolean('lit')) {
                    return ['lost_bl' => 1];
                }

                $b = ['lost_ka' => 'str'];
                $b[] = 2;
                array_pop($b);

                return $b;
            }),
            $this->merge(function () use ($request) {
                $m = ['warn_n' => [], 'warn_v' => 1];
                $m[] = 2;
                $m[$request->string('warn_key')->toString()] = $request->boolean('e') ? 'a' : $this->untypedValue();
                array_push($m['warn_n'], 'x');

                if ($request->boolean('early')) {
                    return $m;
                }

                $m['warn_t'] = 'x';

                return $m;
            }),
            $this->mergeWhen($request->boolean('when'), fn () => $arrowed, function () use ($request) {
                $b = ['arrow_kb' => true];

                if ($request->boolean('early')) {
                    return $b;
                }

                $b['arrow_t'] = 'y';
                $b[] = 2;

                return $b;
            }),
            $this->mergeWhen($request->boolean('when'), function () use ($request) {
                $b = ['arrowd_kb' => true];

                if ($request->boolean('early')) {
                    return $b;
                }

                $b['arrowd_t'] = 'y';
                $b[] = 2;

                return $b;
            }, fn () => $arrowedDefault),
            $this->mergeWhen($request->boolean('when'), function () use ($request) {
                $a = ['walk_ka' => 1];
                $a[$request->string('walk_key')->toString()] = 5;
                array_walk($a, function (&$value) {
                    $value = 'x';
                });

                return $a;
            }, function () use ($request) {
                $b = ['walk_kb' => true];

                if ($request->boolean('early')) {
                    return $b;
                }

                $b['walk_t'] = 'y';
                $b[] = 2;

                return $b;
            }),
            $this->mergeWhen($request->boolean('when'), function () {
                $a = ['lplus_ka' => 1];
                $a = $a + ['lplus_kb' => 'str'];

                return $a;
            }, function () use ($request) {
                $b = ['lplus_kb' => true];

                if ($request->boolean('early')) {
                    return $b;
                }

                $b['lplus_t'] = 'y';
                $b[] = 2;

                return $b;
            }),
            $this->merge(function () use ($request) {
                $m = ['plusn_v' => 1];
                $m = $m + ['plusn_w' => 'z'];

                if ($request->boolean('early')) {
                    return $m;
                }

                $m['plusn_w'] = 1;

                return $m;
            }),
            $this->merge(function () use ($request) {
                $o = ['plusc_w' => 'z'];
                $m = ['plusc_v' => 1];
                $m[] = 2;
                $m = $m + ['plusc_a' => 1] + $o;

                if ($request->boolean('early')) {
                    return $m;
                }

                $m['plusc_w'] = 1;

                return $m;
            }),
            $this->merge(function () use ($request) {
                $o = ['plusk_w' => 'z'];
                $m = ['plusk_v' => 1];
                $m[] = 2;
                $m = $m + $o;

                if ($request->boolean('early')) {
                    return $m;
                }

                $m['plusk_t'] = 'x';

                return $m;
            }),
            $this->merge(function () use ($request) {
                $m = $this->decoded('{"openc_t":5}');
                $m['openc_v'] = 1;
                $m[] = 2;
                $m += ['openc_t' => 'z'];

                if ($request->boolean('early')) {
                    $m['openc_w'] = 1;

                    return $m;
                }

                $m['openc_w'] = 2;

                return $m;
            }),
            $this->merge(function () use ($request) {
                $m = ['plusp_v' => 1];
                $m[] = 2;
                $m = $m + ['plusp_w' => 'z'];
                $m += ['plusp_w' => 1];

                if ($request->boolean('early')) {
                    return $m;
                }

                $m['plusp_t'] = 'x';

                return $m;
            }),
            $this->merge(function () use ($request) {
                $m = ['plusq_v' => 1];
                $m[] = 2;
                $m = $m + ['plusq_w' => 'z'];
                $m += ['plusq_u' => 1];

                if ($request->boolean('early')) {
                    return $m;
                }

                $m['plusq_t'] = 'x';

                return $m;
            }),
            $this->merge(function () use ($request) {
                $m = ['plusr_v' => 1];
                $m[] = 2;

                if ($request->boolean('opt')) {
                    $m['plusr_w'] = 2;
                }

                $m = $m + ['plusr_w' => 'z'];
                $m['plusr_w'] ??= 1;

                if ($request->boolean('early')) {
                    return $m;
                }

                $m['plusr_t'] = 'x';

                return $m;
            }),
            $this->merge(function () use ($request) {
                $m = $this->decoded('{"openq_w":"j"}');
                $m['openq_v'] = 1;
                $m[] = 2;

                if ($request->boolean('opt')) {
                    $m['openq_w'] = 2;
                }

                $m['openq_w'] ??= 1;

                if ($request->boolean('early')) {
                    $m['openq_x'] = 1;

                    return $m;
                }

                $m['openq_x'] = 2;

                return $m;
            }),
        ];
    }

    /**
     * A payload whose keys the analysis cannot see.
     */
    private function decoded(string $json)
    {
        return json_decode($json, true);
    }

    /**
     * A value the analysis cannot type.
     */
    private function untypedValue()
    {
        return json_decode('7');
    }
}
