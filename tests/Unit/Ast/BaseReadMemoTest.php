<?php

declare(strict_types=1);

use AbeTwoThree\LaravelTsPublish\Analyzers\ResourceAnalysis;
use AbeTwoThree\LaravelTsPublish\Ast\Analysis\AnalysisScope;
use AbeTwoThree\LaravelTsPublish\Ast\Analysis\BaseReadMemo;
use AbeTwoThree\LaravelTsPublish\Ast\Analysis\SealLedger;
use AbeTwoThree\LaravelTsPublish\Ast\Arrays\Read\KeyMarks;
use PhpParser\Node\Expr\Variable;

/**
 * Run a read in a session of the memo, as the outermost remembered read of a base read opens one.
 *
 * @template T
 *
 * @param  Closure(): T  $read
 * @return T
 */
function inMemoSession(BaseReadMemo $memo, Closure $read): mixed
{
    return $memo->remembered('session', [], [], $read);
}

/**
 * Run a read as the one unit of a publish root, which carries no id: a read that registers one reads again with joins
 * refused, then unsealed, so a test reads its first pass.
 *
 * @param  Closure(): void  $read
 */
function inSealUnit(Closure $read): void
{
    $unit = static function () use ($read): array {
        $read();

        return [];
    };

    SealLedger::publishing(static fn (): array => SealLedger::unit('test', $unit, static fn (): array => [], $unit));
}

it('reuses a read in its session, of the same node, and reads afresh in the next session', function () {
    $memo = new BaseReadMemo;
    $node = new Variable('a');
    $computes = 0;
    $read = function () use (&$computes): bool {
        $computes++;

        return true;
    };

    inMemoSession($memo, function () use ($memo, $node, $read): bool {
        $memo->remembered('read', [$node], [], $read);
        $memo->remembered('read', [$node], [], $read);

        return $memo->remembered('read', [new Variable('a')], [], $read);
    });
    $inOne = $computes;
    inMemoSession($memo, fn (): bool => $memo->remembered('read', [$node], [], $read));

    expect([$inOne, $computes])->toBe([2, 3]);
});

it('reads afresh where a local the read asked about went under way, and reuses it past one it did not ask about', function () {
    $scope = new AnalysisScope(new ReflectionClass(stdClass::class));
    $memo = $scope->baseReads();
    $node = new Variable('a');
    $computes = 0;
    $read = function () use ($scope, &$computes): bool {
        $computes++;

        return $scope->readsLocal('a');
    };
    $remembered = fn (): bool => $memo->remembered('read', [$node], $scope->readingLocals, $read);

    $seen = inMemoSession($memo, fn (): array => [
        $remembered(),
        $scope->readingLocal('b', $remembered),
        $scope->readingLocal('a', $remembered),
    ]);

    expect([$seen, $computes])->toBe([[false, false, true], 2]);
});

it('hands what a read behind a barrier asked to the read around it', function () {
    $scope = new AnalysisScope(new ReflectionClass(stdClass::class));
    $memo = $scope->baseReads();
    $node = new Variable('a');
    $computes = 0;
    $read = function () use ($scope, $memo, &$computes): bool {
        $computes++;

        return $memo->barrier(fn (): bool => $scope->readsLocal('a'));
    };
    $remembered = fn (): bool => $memo->remembered('read', [$node], $scope->readingLocals, $read);

    $seen = inMemoSession($memo, fn (): array => [$remembered(), $scope->readingLocal('a', $remembered)]);

    expect([$seen, $computes])->toBe([[false, true], 2]);
});

it('reads afresh behind a barrier, in a session of its own', function () {
    $memo = new BaseReadMemo;
    $node = new Variable('a');
    $computes = 0;
    $read = function () use (&$computes): bool {
        $computes++;

        return true;
    };
    $remembered = fn (): bool => $memo->remembered('read', [$node], [], $read);

    inMemoSession($memo, function () use ($memo, $remembered): bool {
        $remembered();
        $memo->barrier(fn (): bool => inMemoSession($memo, fn (): bool => $remembered() && $remembered()));

        return $remembered();
    });

    expect($computes)->toBe(2);
});

it('never reuses a read that refused a join', function (bool $refuses, int $computes) {
    $memo = new BaseReadMemo;
    $node = new Variable('a');
    $passes = [];

    inSealUnit(function () use ($memo, $node, $refuses, &$passes): void {
        $count = 0;
        $read = function () use ($refuses, &$count): ResourceAnalysis {
            $count++;

            if ($refuses && SealLedger::sealing()) {
                SealLedger::refuse();
            }

            return new ResourceAnalysis;
        };

        inMemoSession($memo, fn (): array => [
            $memo->remembered('read', [$node], [], $read),
            $memo->remembered('read', [$node], [], $read),
        ]);
        $passes[] = $count;
    });

    expect($passes[0])->toBe($computes);
})->with([
    'a read that refuses' => [true, 2],
    'a read that does not' => [false, 1],
]);

it('keeps apart a read where a join may be read and one in a unit that refuses joins', function () {
    $memo = new BaseReadMemo;
    $node = new Variable('a');
    $joining = [];

    inSealUnit(function () use ($memo, $node, &$joining): void {
        $read = function () use (&$joining): bool {
            $joining[] = SealLedger::joining();

            return true;
        };
        $refusing = static fn (): bool => $memo->remembered('read', [$node], [], $read);

        inMemoSession($memo, fn (): bool => $memo->remembered('read', [$node], [], $read)
            && SealLedger::unit('test', $refusing, static fn (): array => [], $refusing, refusesJoins: true));
    });

    expect($joining)->toBe([true, false]);
});

it('reuses an analysis as a copy of its own, its ids registered afresh', function () {
    $memo = new BaseReadMemo;
    $node = new Variable('a');
    $passes = [];

    inSealUnit(function () use ($memo, $node, &$passes): void {
        $read = static function (): ResourceAnalysis {
            $analysis = new ResourceAnalysis;

            if (! SealLedger::sealing()) {
                return $analysis;
            }

            $seal = SealLedger::seal();
            SealLedger::register([$seal]);
            KeyMarks::onAnalysis($analysis, true, [$seal]);

            return $analysis;
        };

        $passes[] = inMemoSession($memo, fn (): array => [
            $memo->remembered('read', [$node], [], $read),
            $memo->remembered('read', [$node], [], $read),
            $memo->remembered('read', [$node], [], $read),
        ]);
    });

    $reads = $passes[0];
    $seals = array_map(KeyMarks::seals(...), $reads);

    expect($reads[1])->not->toBe($reads[0])
        ->and($reads[2])->not->toBe($reads[1])
        ->and(array_map(count(...), $seals))->toBe([1, 1, 1])
        ->and(array_unique(array_merge(...$seals)))->toHaveCount(3);
});
