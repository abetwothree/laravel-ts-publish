<?php

declare(strict_types=1);

use AbeTwoThree\LaravelTsPublish\Analyzers\ResourceAnalysis;
use AbeTwoThree\LaravelTsPublish\Ast\Analysis\AnalysisScope;
use AbeTwoThree\LaravelTsPublish\Ast\Analysis\BaseReadMemo;
use AbeTwoThree\LaravelTsPublish\Ast\Analysis\SealLedger;
use AbeTwoThree\LaravelTsPublish\Ast\Analysis\UnreadSpreads;
use AbeTwoThree\LaravelTsPublish\Ast\Arrays\Read\KeyMarks;
use AbeTwoThree\LaravelTsPublish\Cache\DependencyRecorder;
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
    return $memo->remembered('session', [], [], $read, declined: null);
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
        $memo->remembered('read', [$node], [], $read, declined: null);
        $memo->remembered('read', [$node], [], $read, declined: null);

        return $memo->remembered('read', [new Variable('a')], [], $read, declined: null);
    });
    $inOne = $computes;
    inMemoSession($memo, fn (): bool => $memo->remembered('read', [$node], [], $read, declined: null));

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
    $remembered = fn (): bool => $memo->remembered('read', [$node], $scope->readingLocals, $read, declined: null);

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
    $remembered = fn (): bool => $memo->remembered('read', [$node], $scope->readingLocals, $read, declined: null);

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
    $remembered = fn (): bool => $memo->remembered('read', [$node], [], $read, declined: null);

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
            $memo->remembered('read', [$node], [], $read, declined: null),
            $memo->remembered('read', [$node], [], $read, declined: null),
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
        $refusing = static fn (): bool => $memo->remembered('read', [$node], [], $read, declined: null);

        inMemoSession($memo, fn (): bool => $memo->remembered('read', [$node], [], $read, declined: null)
            && SealLedger::unit('test', $refusing, static fn (): array => [], $refusing, refusesJoins: true));
    });

    expect($joining)->toBe([true, false]);
});

it('keeps apart a read at the floor of a unit, one in a unit it reads and one in a unit that only refuses joins', function () {
    $memo = new BaseReadMemo;
    $node = new Variable('a');
    $floors = [];

    inSealUnit(function () use ($memo, $node, &$floors): void {
        $compute = static function () use (&$floors): bool {
            $floors[] = [SealLedger::atFloor(), SealLedger::withinFloor()];

            return true;
        };
        $read = static fn (): bool => $memo->remembered('read', [$node], [], $compute, declined: null);
        $floored = static function () use ($read): array {
            $seal = SealLedger::seal();
            SealLedger::register([$seal]);

            return SealLedger::atFloor() && $read() && SealLedger::unit('value', $read, static fn (): array => [], $read)
                ? [$seal]
                : [];
        };

        inMemoSession($memo, static fn (): array => [
            SealLedger::unit('value', $floored, static fn (array $seals): array => $seals, static fn (): array => []),
            SealLedger::unit('value', $read, static fn (): array => [], $read),
        ]);
        SealLedger::retireSince(0);
    });

    expect($floors)->toBe([[true, false], [true, true], [false, false]]);
});

it('reuses a read a unit inside it passed, and never one a unit inside it fell back in', function (bool $refuses, int $computes) {
    $memo = new BaseReadMemo;
    $node = new Variable('a');
    $passes = [];

    inSealUnit(function () use ($memo, $node, $refuses, &$passes): void {
        $count = 0;
        $link = function () use ($refuses): ResourceAnalysis {
            if ($refuses && SealLedger::joining()) {
                SealLedger::refuse();
            }

            // A recompute the run's memo counts, as a helper read again makes.
            SealLedger::recompute('helper');

            return new ResourceAnalysis;
        };
        $read = function () use ($link, &$count): ResourceAnalysis {
            $count++;

            return SealLedger::unit('spread', $link, KeyMarks::passedIn(...), $link);
        };

        inMemoSession($memo, fn (): array => [
            $memo->remembered('read', [$node], [], $read, declined: null),
            $memo->remembered('read', [$node], [], $read, declined: null),
        ]);
        $passes[] = $count;
    });

    expect($passes[0])->toBe($computes);
})->with([
    'a unit that falls back' => [true, 2],
    'a unit that passes' => [false, 1],
]);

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
            $memo->remembered('read', [$node], [], $read, declined: null),
            $memo->remembered('read', [$node], [], $read, declined: null),
            $memo->remembered('read', [$node], [], $read, declined: null),
        ]);
    });

    $reads = $passes[0];
    $seals = array_map(KeyMarks::seals(...), $reads);

    expect($reads[1])->not->toBe($reads[0])
        ->and($reads[2])->not->toBe($reads[1])
        ->and(array_map(count(...), $seals))->toBe([1, 1, 1])
        ->and(array_unique(array_merge(...$seals)))->toHaveCount(3);
});

// A read its caller declines reads again only where it met a base it may join, so a reused answer says it met one.
it('notes a base it may join each time it reuses a read that met one', function (bool $meets, int $noted) {
    $memo = new BaseReadMemo;
    $node = new Variable('a');
    $read = static function () use ($meets): bool {
        if ($meets) {
            SealLedger::noteJoinable();
        }

        return true;
    };

    inMemoSession($memo, static fn (): array => array_map(
        static fn (): bool => $memo->remembered('read', [$node], [], $read, declined: null),
        range(1, 3),
    ));

    expect(SealLedger::joinables())->toBe($noted);
})->with(['a read that met one' => [true, 3], 'a read that met none' => [false, 0]]);

it('refuses the join of each read past its budget where a join may be read, and reads afresh in the next session', function () {
    $memo = new BaseReadMemo;
    $passes = [];

    inSealUnit(function () use ($memo, &$passes): void {
        $computes = 0;
        $read = function () use (&$computes): bool {
            $computes++;

            return true;
        };
        [$refusals, $joinables] = [SealLedger::refusals(), SealLedger::joinables()];
        // The session's own read is the first of its budget.
        $answers = inMemoSession($memo, fn (): array => array_map(
            fn (int $at): bool => $memo->remembered('read', [new Variable("v{$at}")], [], $read, declined: false),
            range(1, BaseReadMemo::BUDGET),
        ));
        $refused = [SealLedger::refusals() - $refusals, SealLedger::joinables() - $joinables];
        $next = inMemoSession($memo, fn (): bool => $memo->remembered('read', [new Variable('w')], [], $read, declined: false));
        $passes[] = [$computes, count(array_filter($answers, fn (bool $answer): bool => ! $answer)), $refused, $next];
    });

    expect($passes)->toBe([
        [BaseReadMemo::BUDGET, 1, [1, 1], true],
        [BaseReadMemo::BUDGET + 1, 0, [0, 0], true],
    ]);
});

// A page's `+` compares both counts, and a reused answer replays neither.
it('never stores a read that counted a spread', function (Closure $counts) {
    $memo = new BaseReadMemo;
    $node = new Variable('a');
    $computes = 0;
    $read = function () use ($counts, &$computes): bool {
        $counts();
        $computes++;

        return true;
    };

    inMemoSession($memo, static fn (): array => array_map(
        static fn (): bool => $memo->remembered('read', [$node], [], $read, declined: null),
        range(1, 2),
    ));

    expect($computes)->toBe(2);
})->with([
    'one left unread' => [UnreadSpreads::record(...)],
    'one whose keys a walk held' => [UnreadSpreads::recordHeld(...)],
]);

it('never stores a read that asked after one local twice with two answers', function (bool $twice, int $computes) {
    $scope = new AnalysisScope(new ReflectionClass(stdClass::class));
    $memo = $scope->baseReads();
    $node = new Variable('a');
    $count = 0;
    $read = function () use ($scope, $twice, &$count): bool {
        $count++;

        return $scope->readsLocal('a') || ($twice && $scope->readingLocal('a', fn (): bool => $scope->readsLocal('a')));
    };
    $remembered = fn (): bool => $memo->remembered('read', [$node], $scope->readingLocals, $read, declined: false);

    inMemoSession($memo, fn (): array => [$remembered(), $remembered()]);

    expect($count)->toBe($computes);
})->with([
    'a read that asks twice with two answers' => [true, 2],
    'a read that asks once' => [false, 1],
]);

it('reads afresh where dependencies are recorded and were not when it was read', function () {
    $memo = new BaseReadMemo;
    $node = new Variable('a');
    $computes = 0;
    $read = function () use (&$computes): bool {
        $computes++;

        return true;
    };

    inMemoSession($memo, function () use ($memo, $node, $read): bool {
        $memo->remembered('read', [$node], [], $read, declined: false);
        DependencyRecorder::start();

        try {
            return $memo->remembered('read', [$node], [], $read, declined: false)
                && $memo->remembered('read', [$node], [], $read, declined: false);
        } finally {
            DependencyRecorder::stop();
        }
    });

    expect($computes)->toBe(2);
});
