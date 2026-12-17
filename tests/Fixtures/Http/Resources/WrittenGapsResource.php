<?php

declare(strict_types=1);

namespace AbeTwoThree\LaravelTsPublish\Tests\Fixtures\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Workbench\App\Models\Post;

/**
 * Locals a call or a loop writes in place with a value one arm of which no rule types, such as an offset of a list,
 * each read bare, and the pushed ones collected beside `[]`.
 *
 * @mixin Post
 */
final class WrittenGapsResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $more = ['no'];

        $ownKey = ['names' => ['ok']];
        array_push($ownKey['names'], $ownKey['names'][0] ?? 'z');
        $own = ['ok'];
        array_push($own, $own[0] ?? 'z');
        $otherKey = ['names' => ['ok']];
        array_push($otherKey['names'], $more[0] ?? 'z');
        $whole = ['ok'];
        array_push($whole, $more[0]);

        $unshiftedKey = ['names' => ['ok']];
        array_unshift($unshiftedKey['names'], $more[0] ?? 'z');
        $unshifted = ['ok'];
        array_unshift($unshifted, $unshifted[0] ?? 'z');
        $splicedKey = ['names' => ['ok']];
        array_splice($splicedKey['names'], 0, 0, [$more[0] ?? 'z']);
        $spliced = ['ok'];
        array_splice($spliced, 0, 0, [$spliced[0] ?? 'z']);

        $inList = [['ok']];
        array_push($inList[0], $more[0] ?? 'z');
        $twoKeys = ['names' => ['ok'], 'tags' => ['t']];
        array_push($twoKeys['names'], $more[0] ?? 'z');
        $rows = [['a' => 'ok']];
        array_push($rows, ['a' => $more[0] ?? 'z']);
        $open = [['a' => 'ok']];
        array_push($open, [...$more, 'a' => 'z']);
        $nullable = [$this->published_at];
        array_push($nullable, null);

        $walked = ['a' => 'ok'];
        array_walk($walked, function (string &$value) use ($more): void {
            $value = $more[0] ?? 'z';
        });
        $walkedBelow = ['a' => ['b' => 'ok']];
        array_walk_recursive($walkedBelow, function (string &$value) use ($more): void {
            $value = $more[0] ?? 'z';
        });
        $looped = ['a' => 'ok'];

        foreach ($looped as &$value) {
            $value = $more[0] ?? 'z';
        }

        unset($value);

        return [
            'own_key' => $ownKey,
            'own_key_collected' => collect($this->id > 1 ? $ownKey : []),
            'own' => $own,
            'own_collected' => collect($this->id > 1 ? $own : []),
            'other_key' => $otherKey,
            'whole' => $whole,
            'unshifted_key' => $unshiftedKey,
            'unshifted' => $unshifted,
            'unshifted_collected' => collect($this->id > 1 ? $unshifted : []),
            'spliced_key' => $splicedKey,
            'spliced' => $spliced,
            'spliced_collected' => collect($this->id > 1 ? $spliced : []),
            'in_list' => $inList,
            'two_keys' => $twoKeys,
            'rows' => $rows,
            'open' => $open,
            'nullable' => $nullable,
            'walked' => $walked,
            'walked_below' => $walkedBelow,
            'looped' => $looped,
        ];
    }
}
