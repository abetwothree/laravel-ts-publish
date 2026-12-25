<?php

declare(strict_types=1);

namespace AbeTwoThree\LaravelTsPublish\Tests\Fixtures\Http\Resources\JoinFloor;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Workbench\App\ValueObjects\CreditLine;

/**
 * A test-only resource filling a key of a local that holds a `merge()`, one form to a key, each a helper spread alone
 * so its unit reads apart (GH-161 PR #192, review round 2 T5, T7 and T8, round 3 T4, T5 and fix rounds).
 *
 * @property-read CreditLine $resource
 */
class FillPastMergeResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        return [
            'writtenOver' => [...$this->writtenOver()],
            'filledFirst' => [...$this->filledFirst()],
            'writtenOverSpread' => [...$this->writtenOverSpread()],
            'ifBuilt' => [...$this->ifBuilt()],
            'spreadPastKey' => [...$this->spreadPastKey()],
            'spreadFilledFirst' => [...$this->spreadFilledFirst()],
            'spreadFromHelper' => [...$this->spreadFromHelper()],
            'besideJoin' => [...$this->besideJoin()],
            'mergeWrittenOver' => [...$this->mergeWrittenOver()],
            'spreadPastMerge' => [...$this->spreadPastMerge()],
            'unsetMerged' => [...$this->unsetMerged()],
            'nullMergedKey' => [...$this->nullMergedKey()],
            'namedThenEmpty' => [...$this->namedThenEmpty()],
            'emptyThenNamed' => [...$this->emptyThenNamed()],
            'conditionalNames' => [...$this->conditionalNames()],
            'ownKeyPastSpread' => [...$this->ownKeyPastSpread()],
            'emptyUnguarded' => [...$this->emptyUnguarded()],
            'unfilledBesideJoin' => [...$this->unfilledBesideJoin()],
            'guardedFill' => [...$this->guardedFill()],
            'guardedMergeFill' => [...$this->guardedMergeFill()],
            'unsetOwnKey' => [...$this->unsetOwnKey()],
            'spreadFill' => [...$this->spreadFill()],
            'claimFilled' => [...$this->claimFilled()],
            'claimWritten' => [...$this->claimWritten()],
            'claimWrittenOver' => [...$this->claimWrittenOver()],
            'mergedKeyHeld' => [...$this->mergedKeyHeld()],
            'twoNamed' => [...$this->twoNamed()],
            'emptyDefault' => [...$this->emptyDefault()],
            'filledBesideGuard' => [...$this->filledBesideGuard()],
            'filledInMerge' => [...$this->filledInMerge()],
            'helperWritesHeld' => [...$this->helperWritesHeld()],
            'helperFillsHeld' => [...$this->helperFillsHeld()],
            'helperAddsHeld' => [...$this->helperAddsHeld()],
            'helperFillsBranched' => [...$this->helperFillsBranched()],
            'plusTwoMerges' => [...$this->plusTwoMerges()],
            'unsetLaidTwice' => [...$this->unsetLaidTwice()],
            'filledUnderKey' => [...$this->filledUnderKey()],
            'guardUnderKey' => [...$this->guardUnderKey()],
            'guardCoalesced' => [...$this->guardCoalesced()],
            'guardDefault' => [...$this->guardDefault()],
            'guardInHelper' => [...$this->guardInHelper()],
            'guardPassedBeside' => [...$this->guardPassedBeside()],
            'guardsJoined' => [...$this->guardsJoined()],
            'guardWrittenOver' => [...$this->guardWrittenOver()],
            'spreadInPlace' => [...$this->spreadInPlace()],
            'guardUnset' => [...$this->guardUnset()],
            'guardBesideLocal' => [...$this->guardBesideLocal()],
            'conditionalSpread' => [...$this->conditionalSpread()],
            'conditionalMergeWhen' => [...$this->conditionalMergeWhen()],
            'localPastGuard' => [...$this->localPastGuard()],
            'conditionalPastGuard' => [...$this->conditionalPastGuard()],
            'fillPastArm' => [...$this->fillPastArm()],
            'conditionalPastArm' => [...$this->conditionalPastArm()],
            'joinPastGuard' => [...$this->joinPastGuard()],
            'joinPastBuilt' => [...$this->joinPastBuilt()],
            'ownFillPastEmpty' => [...$this->ownFillPastEmpty()],
            'keyedPastGuard' => [...$this->keyedPastGuard()],
            'guardedFillBesideFill' => [...$this->guardedFillBesideFill()],
            'joinBesideJoin' => [...$this->joinBesideJoin()],
            'localFillPastBuilt' => [...$this->localFillPastBuilt()],
            'localFillPastNamed' => [...$this->localFillPastNamed()],
            'passedFillPastBuilt' => [...$this->passedFillPastBuilt()],
            'plusJoinPastGuard' => [...$this->plusJoinPastGuard()],
            'plusJoinPastBuilt' => [...$this->plusJoinPastBuilt()],
            'plusJoinPastNamed' => [...$this->plusJoinPastNamed()],
            'plusFillPastEmpty' => [...$this->plusFillPastEmpty()],
            'guardedFillPastSpread' => [...$this->guardedFillPastSpread()],
            'localGuardPastSpread' => [...$this->localGuardPastSpread()],
            'plusGuardedFill' => [...$this->plusGuardedFill()],
            'plusGuardedFillFirst' => [...$this->plusGuardedFillFirst()],
            'plusDeclaredFill' => [...$this->plusDeclaredFill()],
            'plusNullableFills' => [...$this->plusNullableFills()],
            'plusSelfFill' => [...$this->plusSelfFill()],
            'plusLocalFill' => [...$this->plusLocalFill()],
            'plusTwoLiterals' => [...$this->plusTwoLiterals()],
            'plusTwoLiteralsOwnFill' => [...$this->plusTwoLiteralsOwnFill()],
            'plusInPlus' => [...$this->plusInPlus()],
            'plusBase' => [...$this->plusBase()],
            'resourceArm' => [...$this->resourceArm()],
            'plusResourceArm' => [...$this->plusResourceArm()],
            'keyedPastSpread' => [...$this->keyedPastSpread()],
            'plusPastSpread' => [...$this->plusPastSpread()],
            'guardInTernary' => [...$this->guardInTernary()],
            'guardInCoalesce' => [...$this->guardInCoalesce()],
            'guardInKeyWrite' => [...$this->guardInKeyWrite()],
            'guardInKeyPlus' => [...$this->guardInKeyPlus()],
            'guardBeforeJoin' => [...$this->guardBeforeJoin()],
            'plusGuardBeforeJoin' => [...$this->plusGuardBeforeJoin()],
            'guardFirstInKeyPlus' => [...$this->guardFirstInKeyPlus()],
            'guardPastWrite' => [...$this->guardPastWrite()],
            'guardPastItem' => [...$this->guardPastItem()],
            'guardAsDefault' => [...$this->guardAsDefault()],
            'guardPastSpread' => [...$this->guardPastSpread()],
            'plusFillPastHeld' => [...$this->plusFillPastHeld()],
        ];
    }

    /** @return array<string, mixed> */
    private function writtenOver(): array
    {
        $row = $this->guardedWhen();
        $row['c'] = 'x';
        $row['b'] ??= 'z';

        return ['row' => $row];
    }

    /** @return array<string, mixed> */
    private function filledFirst(): array
    {
        $row = $this->guardedWhen();
        $row['b'] ??= 'z';
        $row['c'] = 'x';

        return ['row' => $row];
    }

    /** @return array<string, mixed> */
    private function writtenOverSpread(): array
    {
        $row = $this->guardedWhen();
        $row['c'] = 'x';
        $row['b'] ??= 'z';

        return ['row' => [...$row]];
    }

    /** @return array<string, mixed> */
    private function ifBuilt(): array
    {
        $row = $this->guardedLocal();
        $row['q'] ??= 2;

        return ['row' => $row];
    }

    /** @return array<string, mixed> */
    private function spreadPastKey(): array
    {
        $row = ['b' => 'x', $this->mergeWhen($this->resource->flag, ['a' => 1])];
        $row['a'] = 'n';
        $row['c'] ??= 2;

        return ['row' => ['z' => 1, ...$row]];
    }

    /** @return array<string, mixed> */
    private function spreadFilledFirst(): array
    {
        $row = ['b' => 'x', $this->mergeWhen($this->resource->flag, ['a' => 1])];
        $row['c'] ??= 2;
        $row['a'] = 'n';

        return ['row' => ['z' => 1, ...$row]];
    }

    /** @return array<string, mixed> */
    private function spreadFromHelper(): array
    {
        $row = $this->held();
        $row['a'] = 'n';
        $row['c'] ??= 2;

        return ['row' => ['z' => 1, ...$row]];
    }

    /** @return array<string, mixed> */
    private function besideJoin(): array
    {
        $data = $this->resource->flag ? ['a' => 1] : ['a' => 'x'];
        $data['z'] = 1;
        $row = ['b' => 's', $this->merge(['w' => 1])];
        $row['q'] ??= 2;

        return [...$data, 'row' => $row];
    }

    /** @return array<string, mixed> */
    private function mergeWrittenOver(): array
    {
        $row = $this->guardedMerge();
        $row['c'] = 'x';
        $row['b'] ??= 'z';

        return ['row' => $row];
    }

    /** @return array<string, mixed> */
    private function spreadPastMerge(): array
    {
        $row = ['b' => 'x', $this->merge(['a' => 1])];
        $row['a'] = 'n';
        $row['c'] ??= 2;

        return ['row' => ['z' => 1, ...$row]];
    }

    /** @return array<string, mixed> */
    private function unsetMerged(): array
    {
        $row = ['b' => 'x', $this->merge(['a' => 1])];
        $row['c'] ??= 2;
        unset($row['a']);

        return ['row' => ['z' => 1, ...$row]];
    }

    /** @return array<string, mixed> */
    private function nullMergedKey(): array
    {
        $row = ['b' => 'x', $this->mergeWhen($this->resource->flag, ['a' => $this->resource->pick === 'x' ? null : 1])];
        $row['a'] ??= 'n';
        $row['c'] ??= 2;

        return ['row' => ['z' => 1, ...$row]];
    }

    /** @return array<string, mixed> */
    private function namedThenEmpty(): array
    {
        $row = ['b' => 'x', $this->merge(['a' => 1]), $this->merge($this->built())];
        $row['q'] ??= 2;

        return ['row' => ['z' => 1, ...$row]];
    }

    /** @return array<string, mixed> */
    private function emptyThenNamed(): array
    {
        $row = ['b' => 'x', $this->merge($this->built()), $this->merge(['a' => 1])];
        $row['q'] ??= 2;

        return ['row' => ['z' => 1, ...$row]];
    }

    /** @return array<string, mixed> */
    private function conditionalNames(): array
    {
        $row = $this->guardedConditional();
        $row['q'] ??= 2;

        return ['row' => $row];
    }

    /** @return array<string, mixed> */
    private function ownKeyPastSpread(): array
    {
        $held = $this->held();
        $row = [...$held, 'a' => 'n'];
        $row['c'] ??= 2;

        return ['row' => ['z' => 1, ...$row]];
    }

    /** @return array<string, mixed> */
    private function emptyUnguarded(): array
    {
        $row = ['b' => 's', $this->merge(['c' => $this->when($this->resource->flag, 1)])];
        $row['q'] ??= 2;

        return ['row' => $row];
    }

    /** @return array<string, mixed> */
    private function unfilledBesideJoin(): array
    {
        $data = $this->resource->flag ? ['a' => 1] : ['a' => 'x'];
        $data['z'] = 1;
        $row = $this->guardedConditional();
        $row['q'] ??= 2;

        return ['data' => $data, 'row' => $row];
    }

    /** @return array<string, mixed> */
    private function guardedFill(): array
    {
        $row = $this->guardedWhen();
        $row['b'] ??= 'z';

        return ['row' => $row];
    }

    /** @return array<string, mixed> */
    private function guardedMergeFill(): array
    {
        $row = $this->guardedMerge();
        $row['q'] ??= 2;

        return ['row' => $row];
    }

    /** @return array<string, mixed> */
    private function unsetOwnKey(): array
    {
        $row = ['b' => 'x', $this->mergeWhen($this->resource->flag, ['a' => 1])];
        unset($row['b']);
        $row['c'] ??= 2;

        return ['row' => ['z' => 1, ...$row]];
    }

    /** @return array<string, mixed> */
    private function spreadFill(): array
    {
        $row = ['b' => 'x', $this->mergeWhen($this->resource->flag, ['a' => 1])];
        $row['c'] ??= 2;

        return ['row' => ['z' => 1, ...$row]];
    }

    /** @return array<string, mixed> */
    private function claimFilled(): array
    {
        $row = ['b' => 's', $this->merge($this->resource->flag ? ['c' => 1] : ['c' => 'x'])];
        $row['q'] ??= 2;

        return ['row' => $row];
    }

    /** @return array<string, mixed> */
    private function claimWritten(): array
    {
        $row = ['b' => 's', $this->merge($this->resource->flag ? ['c' => 1] : ['c' => 'x'])];
        $row['q'] = 2;

        return ['row' => $row];
    }

    /** @return array<string, mixed> */
    private function claimWrittenOver(): array
    {
        $row = ['b' => 's', $this->merge($this->resource->flag ? ['c' => 1] : ['c' => 'x'])];
        $row['c'] = 2;

        return ['row' => $row];
    }

    /** @return array<string, mixed> */
    private function mergedKeyHeld(): array
    {
        $row = ['b' => 's', $this->merge(['c' => 1])];
        $row['c'] ??= 'x';
        $row += ['c' => 'y', 'd' => 1];
        $row['q'] ??= 2;

        return ['row' => ['z' => 1, ...$row]];
    }

    /** @return array<string, mixed> */
    private function twoNamed(): array
    {
        $row = ['b' => 's', $this->merge(['c' => 1]), $this->mergeWhen($this->resource->flag, ['d' => 1], ['e' => 1])];
        $row['q'] ??= 2;

        return ['row' => ['z' => 1, ...$row]];
    }

    /** @return array<string, mixed> */
    private function emptyDefault(): array
    {
        $row = ['b' => 's', $this->mergeWhen($this->resource->flag, fn () => ['c' => 1], fn () => [])];
        $row['q'] ??= 2;

        return ['row' => ['z' => 1, ...$row]];
    }

    /** @return array<string, mixed> */
    private function filledBesideGuard(): array
    {
        $row = ['b' => 's', $this->merge(['c' => $this->when($this->resource->flag, 1)])];
        $row['q'] ??= 2;

        return ['row' => $row, $this->merge($this->guarded())];
    }

    /** @return array<string, mixed> */
    private function filledInMerge(): array
    {
        return ['z' => 1, $this->merge($this->filledBesideGuard())];
    }

    /** @return array<string, mixed> */
    private function helperWritesHeld(): array
    {
        return ['row' => $this->writesHeld($this->filled())];
    }

    /** @return array<string, mixed> */
    private function helperFillsHeld(): array
    {
        return ['row' => $this->fillsHeld($this->filled())];
    }

    /** @return array<string, mixed> */
    private function helperAddsHeld(): array
    {
        return ['row' => ['z' => 1, ...$this->addsHeld($this->filled())]];
    }

    /** @return array<string, mixed> */
    private function helperFillsBranched(): array
    {
        $row = ['b' => 's', $this->merge(['c' => 1])];

        if ($this->resource->flag) {
            $row['c'] = 'n';
        } else {
            $row['q'] ??= 2;
        }

        return ['row' => $this->fillsLacking($row)];
    }

    /** @return array<string, mixed> */
    private function plusTwoMerges(): array
    {
        $row = ['b' => 's', $this->merge(['c' => 1])];
        $row += ['k' => 1, $this->merge(['m' => 1])];
        $row['q'] ??= 2;

        return ['row' => ['z' => 1, ...$row]];
    }

    /** @return array<string, mixed> */
    private function unsetLaidTwice(): array
    {
        $row = ['c' => 'x', $this->merge(['c' => 1])];
        unset($row['c']);
        $row['c'] ??= 'n';

        return ['row' => ['z' => 1, ...$row]];
    }

    /** @return array<string, mixed> */
    private function filledUnderKey(): array
    {
        $data = ['k' => $this->filledPastBuilt()];
        $data['w'] = 1;

        return ['row' => $data];
    }

    /** @return array<string, mixed> */
    private function guardUnderKey(): array
    {
        $row = ['b' => 's', $this->merge($this->built())];
        $row['y'] = $this->guarded();
        $row['q'] ??= 2;

        return ['row' => $row];
    }

    /** @return array<string, mixed> */
    private function guardCoalesced(): array
    {
        $row = ['b' => 's', $this->merge($this->built())];

        if ($this->resource->flag) {
            $row['y'] = 1;
        }

        $row['y'] ??= $this->guarded();
        $row['q'] ??= 2;

        return ['row' => $row];
    }

    /** @return array<string, mixed> */
    private function guardDefault(): array
    {
        $data = $this->resource->flag ? ['a' => 1] : ['a' => 'x'];
        $data['z'] = 1;
        $row = ['b' => 's', $this->merge($this->built())];
        $row['q'] ??= $this->guarded();

        return ['data' => $data, 'row' => $row];
    }

    /** @return array<string, mixed> */
    private function guardInHelper(): array
    {
        return [$this->merge($this->keyedGuard()), 'row' => $this->filledPastBuilt()];
    }

    /** @return array<string, mixed> */
    private function guardPassedBeside(): array
    {
        $row = ['b' => 's', $this->merge($this->built())];
        $row['q'] ??= 2;

        return ['row' => $this->besideGuard($row)];
    }

    /** @return array<string, mixed> */
    private function guardsJoined(): array
    {
        return [
            'row' => $this->filledPastBuilt(),
            ...($this->resource->flag ? $this->guarded() : $this->guardedToo()),
        ];
    }

    /** @return array<string, mixed> */
    private function guardWrittenOver(): array
    {
        $row = ['b' => 's', $this->merge(['c' => $this->when($this->resource->flag, 1)])];
        $row['y'] = $this->guarded();
        $row['q'] ??= 2;
        $row['y'] = 1;

        return ['row' => $row];
    }

    /** @return array<array-key, mixed> */
    private function spreadInPlace(): array
    {
        return ['z' => 1, ...['row' => $this->ownFilled(), $this->merge($this->guardFilled())]];
    }

    /** @return array<string, mixed> */
    private function guardUnset(): array
    {
        return ['row' => [
            'id' => 1,
            $this->merge(function (): array {
                $row = $this->guarded();
                unset($row[$this->resource->pick]);

                return $row;
            }),
            ...$this->conditionalFill(),
        ]];
    }

    /** @return array<string, mixed> */
    private function guardBesideLocal(): array
    {
        return ['row' => [
            'id' => 1,
            $this->merge(function (): array {
                if ($this->resource->flag) {
                    return [...$this->guarded()];
                }

                $row = ['k' => 1];
                unset($row[$this->resource->pick]);

                return $row;
            }),
            ...$this->conditionalFill(),
        ]];
    }

    /** @return array<string, mixed> */
    private function conditionalSpread(): array
    {
        $row = ['b' => 's', $this->merge(['c' => $this->when($this->resource->flag, 1)])];
        $row['q'] ??= 2;

        return ['row' => ['z' => 1, ...$row]];
    }

    /** @return array<string, mixed> */
    private function conditionalMergeWhen(): array
    {
        $row = [$this->mergeWhen($this->resource->flag, ['c' => $this->when($this->resource->pick === 'x', 1)])];
        $row['q'] ??= 2;

        return ['row' => ['id' => 1, ...$row]];
    }

    /** @return array<string, mixed> */
    private function localPastGuard(): array
    {
        return ['row' => [
            'id' => 1,
            $this->merge(function (): array {
                $row = $this->guarded();

                return $row;
            }),
            ...$this->filled(),
        ]];
    }

    /** @return array<string, mixed> */
    private function conditionalPastGuard(): array
    {
        return ['row' => ['id' => 1, $this->merge($this->guarded()), ...$this->conditionalFill()]];
    }

    /** @return array<string, mixed> */
    private function fillPastArm(): array
    {
        return ['row' => ['id' => 1, $this->merge($this->resource->flag ? ['c' => 1] : []), ...$this->filled()]];
    }

    /** @return array<string, mixed> */
    private function conditionalPastArm(): array
    {
        return ['row' => ['id' => 1, $this->merge($this->resource->flag ? ['c' => 1] : []), ...$this->conditionalFill()]];
    }

    /** @return array<string, mixed> */
    private function joinPastGuard(): array
    {
        return ['row' => ['id' => 1, $this->merge($this->guarded()), ...$this->joined()]];
    }

    /** @return array<string, mixed> */
    private function joinPastBuilt(): array
    {
        return ['row' => ['id' => 1, $this->merge($this->built()), ...$this->joined()]];
    }

    /** @return array<string, mixed> */
    private function ownFillPastEmpty(): array
    {
        return ['row' => ['id' => 1, $this->merge([]), ...$this->ownFilled()]];
    }

    /** @return array<string, mixed> */
    private function keyedPastGuard(): array
    {
        return ['row' => [$this->merge($this->guarded()), 'fill' => $this->ownFilled(), 'join' => [...$this->joined()]]];
    }

    /** @return array<string, mixed> */
    private function guardedFillBesideFill(): array
    {
        return ['row' => ['id' => 1, $this->merge($this->built()), ...$this->filledGuard()], 'fill' => $this->ownFilled()];
    }

    /** @return array<string, mixed> */
    private function joinBesideJoin(): array
    {
        $data = $this->resource->flag ? ['a' => 1] : ['a' => 'x'];
        $data['z'] = 1;

        return ['row' => ['id' => 1, $this->merge($this->built()), ...$this->joined()], 'data' => $data];
    }

    /** @return array<string, mixed> */
    private function localFillPastBuilt(): array
    {
        $row = ['b' => 's'];
        $row['q'] ??= 2;

        return ['row' => ['id' => 1, $this->merge($this->built()), ...$row]];
    }

    /** @return array<string, mixed> */
    private function localFillPastNamed(): array
    {
        $row = ['b' => 's'];
        $row['q'] ??= 2;

        return ['row' => ['id' => 1, $this->merge(['c' => 1]), ...$row]];
    }

    /** @return array<string, mixed> */
    private function passedFillPastBuilt(): array
    {
        $row = ['b' => 's'];
        $row['q'] ??= 2;

        return ['row' => $this->laidPastBuilt($row)];
    }

    /** @return array<string, mixed> */
    private function plusJoinPastGuard(): array
    {
        return ['row' => ['id' => 1, $this->merge($this->guarded())] + $this->joined()];
    }

    /** @return array<string, mixed> */
    private function plusJoinPastBuilt(): array
    {
        return ['row' => ['id' => 1, $this->merge($this->built())] + $this->joined()];
    }

    /** @return array<string, mixed> */
    private function plusJoinPastNamed(): array
    {
        return ['row' => ['id' => 1, $this->merge(['c' => 1])] + $this->joined()];
    }

    /** @return array<string, mixed> */
    private function plusFillPastEmpty(): array
    {
        return ['row' => ['id' => 1, $this->merge([])] + [...$this->ownFilled()]];
    }

    /** @return array<string, mixed> */
    private function guardedFillPastSpread(): array
    {
        $fill = ['b' => 's'];
        $fill['q'] ??= 2;

        return ['row' => ['id' => 1, ...$this->heldNamed(), ...$this->filledGuard()], 'fill' => $fill];
    }

    /** @return array<string, mixed> */
    private function localGuardPastSpread(): array
    {
        $row = $this->guarded();
        $row['q'] ??= 2;
        $fill = ['b' => 's'];
        $fill['q'] ??= 2;

        return ['row' => ['id' => 1, ...$this->heldBuilt(), ...$row], 'fill' => $fill];
    }

    /** @return array<string, mixed> */
    private function plusGuardedFill(): array
    {
        $fill = ['b' => 's'];
        $fill['q'] ??= 2;

        return ['row' => ['id' => 1] + $this->filledGuard(), 'fill' => $fill];
    }

    /** @return array<string, mixed> */
    private function plusGuardedFillFirst(): array
    {
        $fill = ['b' => 's'];
        $fill['q'] ??= 2;

        return ['row' => $this->filledGuard() + ['id' => 1], 'fill' => $fill];
    }

    /** @return array<string, mixed> */
    private function plusDeclaredFill(): array
    {
        $fill = ['b' => 's'];
        $fill['q'] ??= 2;

        return ['row' => ['id' => 1] + $this->declaredFill(), 'fill' => $fill];
    }

    /** @return array<string, mixed> */
    private function plusNullableFills(): array
    {
        return ['row' => $this->nullableFill() + $this->nullableFill()];
    }

    /** @return array<string, mixed> */
    private function plusSelfFill(): array
    {
        $fill = ['b' => 's'];
        $fill['q'] ??= 2;

        return ['row' => ['id' => 1] + self::filledGuard(), 'fill' => $fill];
    }

    /** @return array<string, mixed> */
    private function plusLocalFill(): array
    {
        $row = $this->guarded();
        $row['q'] ??= 2;
        $fill = ['b' => 's'];
        $fill['q'] ??= 2;

        return ['row' => ['id' => 1] + $row, 'fill' => $fill];
    }

    /** @return array<string, mixed> */
    private function plusTwoLiterals(): array
    {
        $row = ['id' => 1];

        if ($this->resource->flag) {
            $row = ['ib' => 1];
        }

        $fill = ['b' => 's'];
        $fill['q'] ??= 2;

        return ['row' => $row + $this->filledGuard(), 'fill' => $fill];
    }

    /** @return array<string, mixed> */
    private function plusTwoLiteralsOwnFill(): array
    {
        $row = ['id' => 1];

        if ($this->resource->flag) {
            $row = ['ib' => 1];
        }

        $fill = ['b' => 's'];
        $fill['q'] ??= 2;

        return ['row' => $row + $this->ownFilled(), 'fill' => $fill];
    }

    /** @return array<string, mixed> */
    private function plusInPlus(): array
    {
        $fill = ['b' => 's'];
        $fill['q'] ??= 2;

        return ['row' => ['id' => 1] + self::keyedPlus(), 'fill' => $fill];
    }

    /** @return array<string, mixed> */
    private function plusBase(): array
    {
        $fill = ['b' => 's'];
        $fill['q'] ??= 2;
        $row = ['id' => 1] + ['in' => $this->filledGuard()];
        $row['z'] = 1;

        return ['row' => $row, 'fill' => $fill];
    }

    /** @return array<string, mixed> */
    private function resourceArm(): array
    {
        $fill = ['b' => 's'];
        $fill['q'] ??= 2;

        return ['row' => ['id' => 1, ...(new FillBesideUntypedJoinResource($this->resource))->resolve()], 'fill' => $fill];
    }

    /** @return array<string, mixed> */
    private function plusResourceArm(): array
    {
        $fill = ['b' => 's'];
        $fill['q'] ??= 2;

        return ['row' => (new FillBesideUntypedJoinResource($this->resource))->resolve() + ['id' => 1], 'fill' => $fill];
    }

    /** @return array<string, mixed> */
    private function keyedPastSpread(): array
    {
        $fill = ['b' => 's'];
        $fill['q'] ??= 2;
        $row = $this->guarded();
        $row['q'] ??= 2;

        return ['row' => ['id' => 1, ...$this->heldNamed(), ...$row], 'fill' => $fill];
    }

    /** @return array<string, mixed> */
    private function plusPastSpread(): array
    {
        return ['row' => ['id' => 1, ...$this->heldNamed()] + $this->filledGuard()];
    }

    /** @return array<string, mixed> */
    private function guardInTernary(): array
    {
        $fill = ['b' => 's'];
        $fill['q'] ??= 2;

        return ['row' => ['id' => 1, ...($this->resource->flag ? $this->guardFill(['a' => 1]) : [])], 'fill' => $fill];
    }

    /** @return array<string, mixed> */
    private function guardInCoalesce(): array
    {
        $fill = ['b' => 's'];
        $fill['q'] ??= 2;

        return ['row' => ['id' => 1, ...($this->guardFill(['d' => 1]) ?? [])], 'fill' => $fill];
    }

    /** @return array<string, mixed> */
    private function guardInKeyWrite(): array
    {
        $fill = ['b' => 's'];
        $fill['q'] ??= 2;
        $row = ['id' => 1];
        $row['k'] = ['n' => 1, ...$this->guardFill(['e' => 1])];

        return ['row' => $row, 'fill' => $fill];
    }

    /** @return array<string, mixed> */
    private function guardInKeyPlus(): array
    {
        $fill = ['b' => 's'];
        $fill['q'] ??= 2;
        $row = ['id' => 1, 'k' => ['n' => 1]];
        $row['k'] += $this->guardFill(['g' => 1]);

        return ['row' => $row, 'fill' => $fill];
    }

    /** @return array<string, mixed> */
    private function guardBeforeJoin(): array
    {
        $fill = ['b' => 's'];
        $fill['q'] ??= 2;

        return [
            'row' => ['id' => 1, $this->merge($this->built()), 'k' => $this->guardFill(['h' => 1]), ...$this->joined()],
            'fill' => $fill,
        ];
    }

    /** @return array<string, mixed> */
    private function plusGuardBeforeJoin(): array
    {
        $fill = ['b' => 's'];
        $fill['q'] ??= 2;

        return [
            'row' => ['id' => 1, $this->merge($this->built())] + ['k' => $this->guardFill(['i' => 1]), ...$this->joined()],
            'fill' => $fill,
        ];
    }

    /** @return array<string, mixed> */
    private function guardFirstInKeyPlus(): array
    {
        $fill = ['b' => 's'];
        $fill['q'] ??= 2;
        $row = ['id' => 1, 'k' => ['n' => 1]];
        $row['k'] += ['m' => 1, ...$this->earlyFill(['l' => 1])];

        return ['row' => $row, 'fill' => $fill];
    }

    /** @return array<string, mixed> */
    private function guardPastWrite(): array
    {
        $fill = ['b' => 's'];
        $fill['q'] ??= 2;
        $row = ['id' => 1, $this->merge($this->earlyFill(['m' => 1]))];
        $row['z'] = 1;

        return ['row' => $row, 'fill' => $fill];
    }

    /** @return array<string, mixed> */
    private function guardPastItem(): array
    {
        $fill = ['b' => 's'];
        $fill['q'] ??= 2;
        $row = $this->guarded();
        $row['r'] ??= 2;
        $row[] = 1;

        return ['row' => ['id' => 1, ...$row], 'fill' => $fill];
    }

    /** @return array<string, mixed> */
    private function guardAsDefault(): array
    {
        $fill = ['b' => 's'];
        $fill['q'] ??= 2;
        $row = ['a' => 1];
        $row['r'] ??= $this->guarded();
        $row[] = 1;

        return ['row' => ['id' => 1, ...$row], 'fill' => $fill];
    }

    /** @return array<string, mixed> */
    private function guardPastSpread(): array
    {
        return [
            'row' => ['id' => 1, ...($this->resource->flag ? $this->guardFill(['j' => 1]) : [])],
            'in' => [...$this->keyedGuard(), 'n' => $this->filledPastBuilt()],
        ];
    }

    /** @return array<string, mixed> */
    private function plusFillPastHeld(): array
    {
        return ['row' => ['id' => 1, ...$this->heldBuilt()] + [...$this->loneFill()]];
    }

    /**
     * @param  array<array-key, mixed>  $row
     * @return array<array-key, mixed>
     */
    private function writesHeld(array $row): array
    {
        $row['b'] = 4;

        return $row;
    }

    /**
     * @param  array<array-key, mixed>  $row
     * @return array<array-key, mixed>
     */
    private function fillsHeld(array $row): array
    {
        $row['c'] ??= 'n';

        return $row;
    }

    /**
     * @param  array<array-key, mixed>  $row
     * @return array<array-key, mixed>
     */
    private function addsHeld(array $row): array
    {
        $row += ['b' => 4, 'v' => 1];

        return $row;
    }

    /**
     * @param  array<array-key, mixed>  $row
     * @return array<array-key, mixed>
     */
    private function fillsLacking(array $row): array
    {
        $row['w'] ??= 1;

        return $row;
    }

    /**
     * @param  array<array-key, mixed>  $row
     * @return array<string, mixed>
     */
    private function besideGuard(array $row): array
    {
        return [...$this->guarded(), 'n' => $row];
    }

    /** @return array<string, mixed> */
    private function keyedGuard(): array
    {
        $data = ['y' => $this->guarded()];

        return $data;
    }

    /** @return array<string, mixed> */
    private function ownFilled(): array
    {
        $row = ['b' => 's', 'c' => 1];
        $row['q'] ??= 2;

        return $row;
    }

    /** @return array<string, mixed> */
    private function loneFill(): array
    {
        $row = ['f' => 's'];
        $row['q'] ??= 2;

        return $row;
    }

    /**
     * A key filled past a guard. Each row that reads it gives a value of a type of its own, so has a memo key of its
     * own: past SealLedger::RECOMPUTE_CAP reads of one key in a root, no read claims.
     *
     * @param  array<string, mixed>  $held
     * @return array<string, mixed>
     */
    private function guardFill(array $held): array
    {
        $row = $this->guarded();
        $row['in'] = $held;
        $row['q'] ??= 2;

        return $row;
    }

    /**
     * guardFill() with the guard its own, so the fill rests only as the method is read.
     *
     * @param  array<string, mixed>  $held
     * @return array<string, mixed>
     */
    private function earlyFill(array $held): array
    {
        if ($this->resource->flag) {
            return [];
        }

        $row = ['in' => $held];
        $row['q'] ??= 2;

        return $row;
    }

    /** @return array<string, mixed> */
    private function guardFilled(): array
    {
        $data = ['a' => 1];
        $data['y'] ??= $this->guarded();

        return $data;
    }

    /** @return array<array-key, mixed> */
    private function filled(): array
    {
        $row = ['b' => 's', $this->merge(['c' => 1])];
        $row['q'] ??= 2;

        return $row;
    }

    /** @return array<array-key, mixed> */
    private function conditionalFill(): array
    {
        $row = [$this->merge(['e' => $this->when($this->resource->flag, 1)])];
        $row['q'] ??= 2;

        return $row;
    }

    /** @return array<string, mixed> */
    private function joined(): array
    {
        return $this->resource->flag ? ['e' => 1] : ['e' => 'x'];
    }

    /** @return array<array-key, mixed> */
    private function filledPastBuilt(): array
    {
        $row = ['b' => 's', $this->merge($this->built())];
        $row['q'] ??= 2;

        return $row;
    }

    /** @return array<string, mixed> */
    private function filledGuard(): array
    {
        $row = $this->guarded();
        $row['q'] ??= 2;

        return $row;
    }

    /** @return array{w?: int, q: int} */
    private function declaredFill(): array
    {
        $row = $this->guarded();
        $row['q'] ??= 2;

        return $row;
    }

    /** @return array<string, mixed> */
    private function keyedPlus(): array
    {
        return ['in' => ['a' => 1] + $this->filledGuard()];
    }

    private function nullableFill(): ?array
    {
        if ($this->resource->flag) {
            return null;
        }

        $row = ['b' => 's'];
        $row['q'] ??= 2;

        return $row;
    }

    /** @return array<array-key, mixed> */
    private function heldNamed(): array
    {
        return ['b' => 'x', $this->merge(['a' => 1])];
    }

    /** @return array<array-key, mixed> */
    private function heldBuilt(): array
    {
        return ['b' => 'x', $this->merge($this->built())];
    }

    /**
     * @param  array<string, mixed>  $row
     * @return array<array-key, mixed>
     */
    private function laidPastBuilt(array $row): array
    {
        return ['id' => 1, $this->merge($this->built()), ...$row];
    }

    /** @return array<string, mixed> */
    private function guarded(): array
    {
        if ($this->resource->pick === 'x') {
            return [];
        }

        return ['w' => 1];
    }

    /** @return array<string, mixed> */
    private function guardedToo(): array
    {
        if ($this->resource->flag) {
            return [];
        }

        return ['w' => 2];
    }

    /** @return array<array-key, mixed> */
    private function held(): array
    {
        return ['b' => 'x', $this->mergeWhen($this->resource->flag, ['a' => 1])];
    }

    /** @return array<array-key, mixed> */
    private function guardedWhen(): array
    {
        if ($this->resource->pick === 'x') {
            return [];
        }

        return ['id' => 1, $this->mergeWhen($this->resource->flag, ['c' => 1])];
    }

    /** @return array<array-key, mixed> */
    private function guardedMerge(): array
    {
        if ($this->resource->pick === 'x') {
            return [];
        }

        return ['id' => 1, $this->merge(['c' => 1])];
    }

    /** @return array<array-key, mixed> */
    private function guardedConditional(): array
    {
        if ($this->resource->pick === 'x') {
            return [];
        }

        return ['id' => 1, $this->merge(['c' => $this->when($this->resource->flag, 1)])];
    }

    /** @return array<array-key, mixed> */
    private function guardedLocal(): array
    {
        if ($this->resource->pick === 'x') {
            return [];
        }

        return ['id' => 1, $this->merge($this->built())];
    }

    /** @return array<string, mixed> */
    private function built(): array
    {
        $extras = [];

        if ($this->resource->flag) {
            $extras['c'] = 1;
        }

        return $extras;
    }
}
