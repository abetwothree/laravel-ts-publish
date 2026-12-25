<?php

declare(strict_types=1);

use AbeTwoThree\LaravelTsPublish\Ast\Analysis\AnalysisMemo;
use AbeTwoThree\LaravelTsPublish\Ast\Analysis\AnalysisScope;
use AbeTwoThree\LaravelTsPublish\Ast\Analysis\DroppedUnionArms;
use AbeTwoThree\LaravelTsPublish\Ast\Analysis\SealLedger;
use AbeTwoThree\LaravelTsPublish\Ast\Analysis\UnreadSpreads;
use AbeTwoThree\LaravelTsPublish\Ast\Arrays\Read\KeyMarks;
use AbeTwoThree\LaravelTsPublish\Ast\Members\MethodReturnTypeResolver;
use AbeTwoThree\LaravelTsPublish\Ast\Values\ValueResult;
use AbeTwoThree\LaravelTsPublish\Cache\DependencyRecorder;
use AbeTwoThree\LaravelTsPublish\Cache\PublishedModelRegistry;
use AbeTwoThree\LaravelTsPublish\Cache\PublishedResourceRegistry;
use AbeTwoThree\LaravelTsPublish\Support\AnalysisWarnings;
use AbeTwoThree\LaravelTsPublish\Support\TypeStrings\VisibleGaps;
use AbeTwoThree\LaravelTsPublish\Tests\Fixtures\Http\Resources\BaseHelperLevelResource;
use AbeTwoThree\LaravelTsPublish\Tests\Fixtures\Http\Resources\SevenHelperLevelResource;
use PhpParser\Node\Expr\Variable;
use Workbench\App\Http\Resources\PostResource;
use Workbench\App\Models\Post;

/**
 * A computation that counts its runs and answers which run it was.
 *
 * @param  ArrayObject<int, int>  $runs
 * @return Closure(): int
 */
$counting = fn (ArrayObject $runs): Closure => function () use ($runs): int {
    $runs[] = count($runs) + 1;

    return count($runs);
};

test('reuses a stored answer instead of computing it again', function () use ($counting) {
    $memo = new AnalysisMemo;
    $runs = new ArrayObject;

    expect([$memo->remember('k', $counting($runs)), $memo->remember('k', $counting($runs))])->toBe([1, 1])
        ->and(count($runs))->toBe(1);
});

test('reuses an answer a cycle inside it cut short, since nothing outside it decided where', function () {
    $memo = new AnalysisMemo;
    $runs = 0;
    $compute = function () use ($memo, &$runs): int {
        $runs++;
        $memo->enter('guard');
        $memo->enter('guard');
        $memo->leave('guard');

        return $runs;
    };

    expect([$memo->remember('k', $compute), $memo->remember('k', $compute)])->toBe([1, 1]);
});

test('reuses an answer a held guard cut short only while the same guards are held', function () use ($counting) {
    $memo = new AnalysisMemo;
    $runs = new ArrayObject;
    $guarded = function () use ($memo, $counting, $runs): int {
        if ($memo->enter('guard')) {
            $memo->leave('guard');
        }

        return $counting($runs)();
    };

    $memo->enter('guard');
    $whileHeld = [$memo->remember('k', $guarded), $memo->remember('k', $guarded)];
    $memo->leave('guard');

    expect([...$whileHeld, $memo->remember('k', $guarded), $memo->remember('k', $guarded)])->toBe([1, 1, 2, 2]);
});

test('does not reuse an answer while a guard it entered is on the stack', function () use ($counting) {
    $memo = new AnalysisMemo;
    $runs = new ArrayObject;
    $guarded = function () use ($memo, $counting, $runs): int {
        if ($memo->enter('guard')) {
            $memo->leave('guard');
        }

        return $counting($runs)();
    };

    $first = $memo->remember('k', $guarded);
    $memo->enter('guard');
    $whileGuarded = $memo->remember('k', $guarded);
    $memo->leave('guard');

    // The run made while the guard was held was cut short, so it is kept beside the first answer, not in its place.
    expect([$first, $whileGuarded, $memo->remember('k', $guarded)])->toBe([1, 2, 1]);
});

test('an answer that reused another is not reused while a guard the other entered is on the stack', function () use ($counting) {
    $memo = new AnalysisMemo;
    $runs = new ArrayObject;
    $inner = function () use ($memo): string {
        if ($memo->enter('guard')) {
            $memo->leave('guard');
        }

        return 'inner';
    };
    $outer = function () use ($memo, $counting, $runs, $inner): int {
        $memo->remember('inner', $inner);

        return $counting($runs)();
    };

    $memo->remember('inner', $inner);
    $first = $memo->remember('outer', $outer);
    $memo->enter('guard');
    $whileGuarded = $memo->remember('outer', $outer);
    $memo->leave('guard');

    // The reuse of `inner` handed its guard to `outer`, so the guarded read ran again and was cut short.
    expect([$first, $whileGuarded, $memo->remember('outer', $outer)])->toBe([1, 2, 1]);
});

test('a read re-entering once enters each guard entered before its key once more, the key held', function () {
    $memo = new AnalysisMemo;
    $read = function () use ($memo): array {
        $entered = [$memo->enter('method'), $memo->enter('method'), $memo->enter('property')];
        $memo->leave('method');

        return $entered;
    };

    $memo->enter('method');
    $memo->enter('property');
    $inside = $memo->reenterOnce('property', $read);

    expect($inside)->toBe([true, false, false])
        ->and([$memo->enter('method'), $memo->enter('property')])->toBe([false, false]);
});

test('a re-entry lifts only the guards entered before its key, and a cut read holds them again', function () {
    $memo = new AnalysisMemo;
    $read = function () use ($memo): array {
        $entered = [$memo->enter('outermost'), $memo->cut(fn (): bool => $memo->enter('method')), $memo->enter('method')];
        $memo->leave('method');

        return $entered;
    };

    $memo->enter('method');
    $memo->enter('property');
    $memo->enter('outermost');

    expect($memo->reenterOnce('property', $read))->toBe([false, false, true])
        ->and([$memo->enter('method'), $memo->enter('property'), $memo->enter('outermost')])->toBe([false, false, false]);
});

test('a re-entry inside one that lifted a guard throws, and the outer one still holds its guards again', function () {
    $memo = new AnalysisMemo;
    $memo->enter('method');
    $memo->enter('property');
    $memo->enter('inner');

    expect(fn (): bool => $memo->reenterOnce('property', fn (): bool => $memo->reenterOnce('inner', fn (): bool => true)))
        ->toThrow(LogicException::class)
        ->and([$memo->enter('method'), $memo->enter('property'), $memo->enter('inner')])->toBe([false, false, false]);
});

test('an answer read while a re-entry lifts a guard is not reused where the guard is held, nor the other way round', function () use ($counting) {
    $memo = new AnalysisMemo;
    $runs = new ArrayObject;
    $guarded = function () use ($memo, $counting, $runs): int {
        if ($memo->enter('method')) {
            $memo->leave('method');
        }

        return $counting($runs)();
    };

    $memo->enter('method');
    $memo->enter('property');
    $held = $memo->remember('k', $guarded);
    $lifted = $memo->reenterOnce('property', fn (): array => [$memo->remember('k', $guarded), $memo->remember('k', $guarded)]);

    expect([$held, ...$lifted, $memo->remember('k', $guarded)])->toBe([1, 2, 2, 1]);
});

test('an answer a cut read shaped is reused only where the guards it held again are lifted again', function () use ($counting) {
    $memo = new AnalysisMemo;
    $runs = new ArrayObject;
    $cutRead = fn (): int => $memo->cut(function () use ($memo, $counting, $runs): int {
        if ($memo->enter('method')) {
            $memo->leave('method');
        }

        return $counting($runs)();
    });
    $plain = fn (): int => $memo->remember('k', $cutRead);

    $memo->enter('method');
    $memo->enter('property');
    $lifted = $memo->reenterOnce('property', fn (): array => [$plain(), $plain()]);
    $memo->leave('property');
    $memo->leave('method');

    expect([...$lifted, $plain()])->toBe([1, 1, 2]);
});

test('a reused answer a cut read shaped counts the re-entries its fresh computation counted', function () {
    $memo = new AnalysisMemo;
    $enters = function (string $key) use ($memo): string {
        if ($memo->enter($key)) {
            $memo->leave($key);
        }

        return $key;
    };
    $cutOnly = fn (): string => $memo->cut(fn (): string => $enters('method'));
    $outerThenCut = fn (): string => $enters('outer').$memo->cut(fn (): string => $enters('method'));

    $memo->enter('outer');
    $memo->enter('method');
    $memo->enter('property');
    $counts = $memo->reenterOnce('property', function () use ($memo, $cutOnly, $outerThenCut): array {
        $counts = [];

        foreach (['h' => $cutOnly, 'g' => $outerThenCut, 'h2' => $cutOnly, 'g2' => $outerThenCut] as $key => $read) {
            $before = $memo->reentries();
            $memo->remember(rtrim($key, '2'), $read);
            $counts[] = $memo->reentries() - $before;
        }

        return $counts;
    });

    expect($counts)->toBe([0, 1, 0, 1]);
});

test('counts each entry into a guard a re-entry lifted, and each reused answer that entered one, but none in a cut read', function () {
    $memo = new AnalysisMemo;
    $guarded = function () use ($memo): string {
        if ($memo->enter('method')) {
            $memo->leave('method');
        }

        return 'read';
    };

    $memo->remember('k', $guarded);
    $fresh = $memo->reentries();
    $memo->enter('method');
    $memo->enter('property');
    $counts = $memo->reenterOnce('property', function () use ($memo, $guarded): array {
        $before = $memo->reentries();
        $memo->remember('k', $guarded);
        $reused = $memo->reentries();
        $memo->remember('other', $guarded);
        $computed = $memo->reentries();
        $memo->cut(fn (): string => $memo->remember('third', $guarded));

        return [$reused - $before, $computed - $reused, $memo->reentries() - $computed];
    });

    expect([$fresh, ...$counts])->toBe([0, 1, 1, 0]);
});

test('counts each read that meets a guard already on the stack, and each reuse of an answer that met one, past a reset', function () {
    $memo = new AnalysisMemo;
    $cutRead = fn (): bool => $memo->enter('guard');
    $memo->enter('guard');

    $memo->remember('cut', $cutRead);
    $computed = $memo->cuts();
    $memo->remember('cut', $cutRead);
    $reused = $memo->cuts();
    $memo->remember('whole', fn (): string => 'read');
    $memo->leave('guard');
    $memo->reset();

    expect([$computed, $reused - $computed, $memo->cuts()])->toBe([1, 1, 2]);
});

test('counts the cuts of the guards under a key prefix alone, a reused answer replaying each', function () {
    $memo = new AnalysisMemo;
    $memo->enter('body:a');
    $memo->enter('sentinel');
    $memo->remember('k', fn (): bool => $memo->enter('body:a') || $memo->enter('sentinel'));
    $memo->remember('k', fn (): bool => false);
    $memo->enter('sentinel');

    expect([$memo->cuts(), $memo->cuts('body:'), $memo->cuts('sentinel'), $memo->cuts('none:')])->toBe([5, 2, 3, 0]);
});

test('a seeded check reuses no answer that met its guard outside it, and drops those it computed when it ends', function () use ($counting) {
    $memo = new AnalysisMemo;
    $runs = new ArrayObject;
    $meets = function () use ($memo, $counting, $runs): int {
        $memo->enter('property');

        return $counting($runs)();
    };
    $plain = new ArrayObject;
    $check = fn (): array => [$memo->remember('met', $meets), $memo->remember('met', $meets), $memo->remember('plain', $counting($plain))];

    $memo->enter('property');
    $before = $memo->remember('met', $meets);
    $seeded = $memo->seeding('property', $check);
    $after = [$memo->remember('met', $meets), $memo->remember('plain', $counting($plain))];

    expect([$before, ...$seeded, ...$after, $memo->seeding('property', $check)[0]])->toBe([1, 2, 2, 1, 1, 1, 3]);
});

test('replays the dependencies and dropped union arms of a reused answer', function () {
    $memo = new AnalysisMemo;
    $compute = function (): string {
        DependencyRecorder::record('/app/Summary.php');
        DroppedUnionArms::replay(2);

        return 'summary';
    };

    DependencyRecorder::start();
    $memo->remember('k', $compute);
    DependencyRecorder::start();
    $dropped = DroppedUnionArms::dropped();
    $memo->remember('k', $compute);
    $paths = DependencyRecorder::paths();
    DependencyRecorder::stop();

    expect($paths)->toBe(['/app/Summary.php'])
        ->and(DroppedUnionArms::dropped() - $dropped)->toBe(2);
});

// Each reader compares counts, so what a page's `+` reads would change with which read of a helper came first.
test('counts the unread spreads of a reused answer where it is reused, not where it was computed', function (bool $belowFirst) use ($counting) {
    $memo = new AnalysisMemo;
    $runs = new ArrayObject;
    $read = fn (): int => $memo->remember('k', function () use ($counting, $runs): int {
        UnreadSpreads::record();
        UnreadSpreads::belowKey(UnreadSpreads::record(...));
        UnreadSpreads::recordHeld();

        return $counting($runs)();
    });
    $met = function (Closure $read): array {
        $mark = UnreadSpreads::mark();
        $read();

        return UnreadSpreads::since($mark);
    };
    $below = fn (): int => UnreadSpreads::belowKey($read);
    $counts = $belowFirst ? ['below' => $met($below), 'beside' => $met($read)] : ['beside' => $met($read), 'below' => $met($below)];

    expect($counts)->toEqual([
        'below' => ['all' => 2, 'below' => 2, 'held' => 1],
        'beside' => ['all' => 2, 'below' => 1, 'held' => 1],
    ])
        ->and(count($runs))->toBe(1);
})->with(['computed below a key' => [true], 'computed beside the keys' => [false]]);

// A read thrown away withdraws the warnings it raised, so the answer it stored raises them again where a read that
// stands reuses it, and only once however often it does.
test('replays the drop warnings of a reused answer, though the read that computed it was thrown away', function (bool $shows, string $discard) {
    AnalysisWarnings::reset();
    $memo = resolve(AnalysisMemo::class);
    $memo->reset();
    $scope = new AnalysisScope(new ReflectionClass(stdClass::class));
    $arm = new Variable('arm', ['startLine' => 7]);
    $compute = static fn (): array => DroppedUnionArms::leftOut(
        [...ValueResult::unknown(), 'type' => 'string'], [[$arm, 'closure-union']], $scope,
    );
    $read = static fn (): array => $shows
        ? $memo->showingGaps(static fn (): array => $memo->remember('k', $compute))
        : $memo->hidingGaps(static fn (): array => $memo->remember('k', $compute));

    $thrownAway = $discard === 'provisional'
        ? DroppedUnionArms::provisional($read, static fn (): bool => false)
        : DroppedUnionArms::replaceable($read, static fn (): bool => false);
    $withdrawn = AnalysisWarnings::all();
    $reused = DroppedUnionArms::extent($read);
    DroppedUnionArms::extent($read);

    expect($withdrawn)->toBe([])
        ->and($reused)->toBe($thrownAway)
        ->and(array_column(AnalysisWarnings::all(), 'message'))->toBe([
            'The value on line 7 leaves out `$arm`, which could not be typed, so its published type may not admit every '
                .'value it sends. Give what it reads a return type or a `@return` docblock.',
        ]);
})->with([
    'a provisional read, gaps hidden' => [false, 'provisional'],
    'a provisional read, gaps shown' => [true, 'provisional'],
    'a replaceable read, gaps hidden' => [false, 'replaceable'],
    'a replaceable read, gaps shown' => [true, 'replaceable'],
]);

// A gap's warning a read raised stays raised, whatever a merge filled after it, so an answer reused in place of a read
// thrown away raises it too.
test('replays the warning a gap raised before a merge in the same answer filled it', function (string $raise) {
    AnalysisWarnings::reset();
    $memo = resolve(AnalysisMemo::class);
    $memo->reset();
    $scope = new AnalysisScope(new ReflectionClass(stdClass::class));
    $arm = new Variable('arm', ['startLine' => 7]);
    $drop = static fn (): string => DroppedUnionArms::leftOut(
        [...ValueResult::unknown(), 'type' => 'string'], [[$arm, 'closure-union']], $scope,
    )['type'];
    $compute = static function () use ($raise, $drop): string {
        $mark = DroppedUnionArms::gapMark();
        $type = $raise === 'extent' ? DroppedUnionArms::extent($drop) : $drop();
        $ids = VisibleGaps::ids($type);

        match ($raise) {
            'consumed' => DroppedUnionArms::consumed($mark, 'number'),
            'stripped' => DroppedUnionArms::stripped($ids),
            'extent' => null,
        };
        DroppedUnionArms::filled($ids);

        return $type;
    };
    $read = static fn (): string => $memo->showingGaps(static fn (): string => $memo->remember('k', $compute));

    DroppedUnionArms::replaceable($read, static fn (): bool => false);
    $withdrawn = AnalysisWarnings::all();
    $computed = $memo->computations();
    DroppedUnionArms::extent($read);

    expect($withdrawn)->toBe([])
        ->and($memo->computations())->toBe($computed)
        ->and(array_column(AnalysisWarnings::all(), 'message'))->toBe([
            'The value on line 7 leaves out `$arm`, which could not be typed, so its published type may not admit every '
                .'value it sends. Give what it reads a return type or a `@return` docblock.',
        ]);
})->with(['a read that consumed it' => ['consumed'], 'a strip' => ['stripped'], 'the end of its extent' => ['extent']]);

// A drop no typed arm stands beside counts as lone, so a reused answer counts it again as computing it would.
test('replays the lone drops of a reused answer, though the read that computed it was thrown away', function (bool $shows) {
    AnalysisWarnings::reset();
    $memo = resolve(AnalysisMemo::class);
    $memo->reset();
    $scope = new AnalysisScope(new ReflectionClass(stdClass::class));
    $arm = new Variable('arm', ['startLine' => 7]);
    $compute = static fn (): array => DroppedUnionArms::leftOut(
        [...ValueResult::unknown(), 'type' => 'null'], [[$arm, 'closure-union']], $scope,
    );
    $read = static fn (): array => $shows
        ? $memo->showingGaps(static fn (): array => $memo->remember('k', $compute))
        : $memo->hidingGaps(static fn (): array => $memo->remember('k', $compute));

    $thrownAway = DroppedUnionArms::provisional($read, static fn (): bool => false);
    $alone = DroppedUnionArms::droppedAlone();
    $computed = $memo->computations();
    $reused = DroppedUnionArms::extent($read);

    // The extent read reuses the answer, so its count and warning come from the replay, not from computing it again.
    expect($reused)->toBe($thrownAway)
        ->and($memo->computations())->toBe($computed)
        ->and(DroppedUnionArms::droppedAlone() - $alone)->toBe(1)
        ->and(array_column(AnalysisWarnings::all(), 'message'))->toBe([
            'The value on line 7 publishes `null`, as if it were always null, because `$arm` could not be typed and was '
                .'left out of its union. Give what it reads a return type or a `@return` docblock.',
        ]);
})->with(['gaps hidden' => [false], 'gaps shown' => [true]]);

test('replays the gap ids a reused answer logged when it was computed, its own and a reused answer\'s inside it', function () {
    $memo = new AnalysisMemo;
    $scope = new AnalysisScope(new ReflectionClass(stdClass::class));
    [$own, $inner] = [new Variable('own'), new Variable('inner')];
    $compute = fn (): array => [
        DroppedUnionArms::gap($scope, 'closure-union', $own, 'string'),
        $memo->remember('inner', fn (): int => DroppedUnionArms::gap($scope, 'match-arm', $inner, 'null')),
    ];

    $memo->remember('inner', fn (): int => DroppedUnionArms::gap($scope, 'match-arm', $inner, 'null'));
    $ids = $memo->remember('outer', $compute);
    $mark = DroppedUnionArms::gapMark();
    $reused = $memo->remember('outer', $compute);

    expect($reused)->toBe($ids)
        ->and(DroppedUnionArms::gapsSince($mark))->toBe($ids);
});

test('replays the gaps a reused answer filled when it was computed, and no fill made outside it', function () {
    $memo = new AnalysisMemo;
    $scope = new AnalysisScope(new ReflectionClass(stdClass::class));
    [$own, $outside] = [new Variable('own'), new Variable('outside')];
    $fills = function () use ($scope, $own): int {
        $id = DroppedUnionArms::gap($scope, 'match-arm', $own, 'null');
        DroppedUnionArms::filled([$id]);

        return $id;
    };
    $leaves = fn (): int => DroppedUnionArms::gap($scope, 'match-arm', $outside, 'null');

    $filled = $memo->remember('fills', $fills);
    $left = $memo->remember('leaves', $leaves);
    DroppedUnionArms::filled([$left]);
    $mark = DroppedUnionArms::gapMark();
    $memo->remember('fills', $fills);
    $memo->remember('leaves', $leaves);

    expect(DroppedUnionArms::filledSince($mark))->toBe([$filled])
        ->and(DroppedUnionArms::gapsSince($mark))->toBe([$filled, $left]);
});

test('keeps an answer read with gaps shown apart from one read with them hidden, whichever comes first', function () use ($counting) {
    $memo = new AnalysisMemo;
    [$offFirst, $onFirst] = [new ArrayObject, new ArrayObject];
    $showing = fn (string $key, ArrayObject $runs): int => $memo->showingGaps(fn (): int => $memo->remember($key, $counting($runs)));

    $off = [$memo->remember('off-first', $counting($offFirst)), $showing('off-first', $offFirst)];
    $on = [$showing('on-first', $onFirst), $memo->remember('on-first', $counting($onFirst))];

    expect([...$off, ...$on])->toBe([1, 2, 1, 2])
        ->and([$memo->remember('off-first', $counting($offFirst)), $showing('on-first', $onFirst)])->toBe([1, 1])
        ->and($memo->keys())->toBe(['off-first', 'off-first@gaps', 'on-first@gaps', 'on-first']);
});

test('keys an answer read with gaps shown beside one that needs enum cases as enums', function () use ($counting) {
    $memo = new AnalysisMemo;

    $memo->readingCasesAsEnums(fn (): int => $memo->showingGaps(fn (): int => $memo->remember('k', $counting(new ArrayObject))));

    expect($memo->keys())->toBe(['k@casesAsEnums@gaps']);
});

test('each gap mode read restores the mode around it, a throw included, and hiding inside showing reads hidden', function () {
    $memo = new AnalysisMemo;
    $fails = fn (): never => throw new RuntimeException('the read failed');
    $modes = [$memo->showsGaps()];

    $memo->showingGaps(function () use ($memo, $fails, &$modes): void {
        $modes[] = $memo->showsGaps();
        $modes[] = $memo->hidingGaps(fn (): bool => $memo->showsGaps());
        $modes[] = $memo->hidingGaps(fn (): bool => $memo->showingGaps(fn (): bool => $memo->showsGaps()));

        try {
            $memo->hidingGaps($fails);
        } catch (RuntimeException) {
            $modes[] = $memo->showsGaps();
        }
    });

    try {
        $memo->showingGaps($fails);
    } catch (RuntimeException) {
        $modes[] = $memo->showsGaps();
    }

    expect($modes)->toBe([false, true, false, true, true, false]);
});

test('remembers a fact under its plain key, computed with gaps hidden, so one answer serves both modes', function () use ($counting) {
    $memo = new AnalysisMemo;
    $runs = new ArrayObject;
    $modes = [];
    $fact = function () use ($memo, $counting, $runs, &$modes): int {
        $modes[] = $memo->showsGaps();
        $memo->remember('read-inside', fn (): string => 'reading');

        return $counting($runs)();
    };

    $shown = $memo->showingGaps(fn (): array => [$memo->rememberFact('fact', $fact), $memo->showsGaps()]);

    expect([...$shown, $memo->rememberFact('fact', $fact)])->toBe([1, true, 1])
        ->and($modes)->toBe([false])
        ->and($memo->keys())->toBe(['read-inside', 'fact']);
});

test('keeps an answer read in the declaration mode apart, and the gap mode, which brings the mode, keys both', function () use ($counting) {
    $memo = new AnalysisMemo;
    $runs = new ArrayObject;
    $read = fn (): int => $memo->remember('k', $counting($runs));

    expect([$read(), $memo->markingDeclared($read), $memo->showingGaps($read), $memo->markingDeclared($read)])->toBe([1, 2, 3, 2])
        ->and($memo->keys())->toBe(['k', 'k@declared', 'k@gaps']);
});

// A join under a declaration drops nothing, so its answer is kept apart from one out of it.
test('reads under a declaration in the declaration mode, and the gap mode only inside one, keyed apart', function () use ($counting) {
    $memo = new AnalysisMemo;
    $runs = new ArrayObject;
    $read = fn (): int => $memo->remember('k', $counting($runs));
    $under = fn (): bool => $memo->readsUnderDeclaration();

    expect([$under(), $memo->markingDeclared($under), $memo->showingGaps($under), $memo->markingDeclared(fn () => $memo->showingGaps($under))])
        ->toBe([false, true, false, true])
        ->and($memo->markingDeclared(fn () => $memo->hidingGaps($under)))->toBeFalse()
        ->and([$memo->showingGaps($read), $memo->markingDeclared(fn () => $memo->showingGaps($read)), $memo->showingGaps($read)])
        ->toBe([1, 2, 1])
        ->and($memo->keys())->toBe(['k@gaps', 'k@declared@gaps']);
});

test('the declaration mode restores itself around a read, a throw included, and hiding gaps or a fact ends it', function () {
    $memo = new AnalysisMemo;
    $modes = [$memo->marksDeclared()];

    $memo->markingDeclared(function () use ($memo, &$modes): void {
        $modes[] = $memo->marksDeclared();
        $modes[] = $memo->hidingGaps(fn (): bool => $memo->marksDeclared());
        $modes[] = $memo->rememberFact('fact', fn (): bool => $memo->marksDeclared());

        try {
            $memo->markingDeclared(fn () => throw new RuntimeException('read failed'));
        } catch (RuntimeException) {
            $modes[] = $memo->marksDeclared();
        }
    });

    expect([...$modes, $memo->showingGaps(fn (): bool => $memo->marksDeclared()), $memo->marksDeclared()])
        ->toBe([false, true, false, false, true, true, false]);
});

test('computes an answer again once the published resource set changes', function () use ($counting) {
    $memo = new AnalysisMemo;
    $runs = new ArrayObject;

    $before = $memo->remember('k', $counting($runs));
    PublishedResourceRegistry::register([PostResource::class]);

    expect([$before, $memo->remember('k', $counting($runs))])->toBe([1, 2]);
});

test('computes an answer again once the published model set changes', function () use ($counting) {
    $memo = new AnalysisMemo;
    $runs = new ArrayObject;

    $before = $memo->remember('k', $counting($runs));
    PublishedModelRegistry::register([Post::class]);

    expect([$before, $memo->remember('k', $counting($runs))])->toBe([1, 2]);
});

test('computes an answer again when it was worked out without recording the dependencies a reuse now needs', function () use ($counting) {
    $memo = new AnalysisMemo;
    $runs = new ArrayObject;

    $unrecorded = $memo->remember('k', $counting($runs));
    DependencyRecorder::start();
    $recorded = $memo->remember('k', $counting($runs));
    DependencyRecorder::stop();

    expect([$unrecorded, $recorded, $memo->remember('k', $counting($runs))])->toBe([1, 2, 2]);
});

// A cut read holds its lifted guards again after the others, so one held set may come in either order.
test('replaces an answer computed under the same held guards entered in another order', function () use ($counting) {
    $memo = new AnalysisMemo;
    $runs = new ArrayObject;
    $guarded = function () use ($memo, $counting, $runs): int {
        $memo->enter('method');
        $memo->enter('property');

        return $counting($runs)();
    };

    $memo->enter('method');
    $memo->enter('property');
    $unrecorded = $memo->remember('k', $guarded);
    $memo->leave('method');
    $memo->enter('method');
    DependencyRecorder::start();
    $recorded = $memo->remember('k', $guarded);
    DependencyRecorder::stop();

    expect([$unrecorded, $recorded, $memo->remember('k', $guarded)])->toBe([1, 2, 2]);
});

test('reset drops every answer', function () use ($counting) {
    $memo = new AnalysisMemo;
    $runs = new ArrayObject;

    $memo->remember('k', $counting($runs));
    $memo->reset();

    expect($memo->remember('k', $counting($runs)))->toBe(2);
});

// A static method called through a class's name binds `static` to that class, so its read is that class's own.
test('keys a static call through a class\'s name that forwards nothing as a read of that class itself', function () {
    $memo = resolve(AnalysisMemo::class);
    $memo->reset();
    $published = publishedResourceKeyTypes(SevenHelperLevelResource::class, Post::class);
    $computed = $memo->computations();
    $own = resolve(MethodReturnTypeResolver::class)->resolve(BaseHelperLevelResource::class, 'staticConst');

    expect($published['static_named'])->toBe('string')
        ->and($own['type'] ?? null)->toBe('string')
        ->and($memo->computations())->toBe($computed)
        ->and(new SevenHelperLevelResource(new Post)->resolve(request())['static_named'])->toBe('base');
})->group('gap-mode');

/**
 * Run a read inside one unit of a publish root, where it seals; the result is checked for the seals its marks hold.
 *
 * @template T
 *
 * @param  Closure(): T  $read
 * @param  bool  $claimsAll  whether the result counts as carrying every id, so a read that drops some still passes
 * @return T
 */
function memoSealing(Closure $read, bool $claimsAll = false): mixed
{
    $sealsOf = $claimsAll ? static fn (): array => range(1, 50) : KeyMarks::sealsIn(...);

    return SealLedger::publishing(fn () => SealLedger::unit('test', $read, $sealsOf, $read));
}

/**
 * A computation that counts its runs and, while sealing, mints and registers a seal its answer carries; outside
 * sealing it answers a value with no mark.
 *
 * @param  ArrayObject<int, array{type: string, optional: bool}>  $runs
 * @return Closure(): array{type: string, optional: bool}
 */
function memoMinting(ArrayObject $runs): Closure
{
    return function () use ($runs): array {
        $value = ['type' => '{ a: number }', 'optional' => false];

        if (SealLedger::sealing()) {
            $seal = SealLedger::seal();
            SealLedger::register([$seal]);
            $value = KeyMarks::onValue($value, true, [$seal]);
        }

        $runs[] = $value;

        return $value;
    };
}

describe('the plain and sealing slots', function () {
    it('replays a plain answer while sealing where it holds no seal and noted none', function () {
        $memo = resolve(AnalysisMemo::class);
        $runs = new ArrayObject;
        $memo->remember('k', memoMinting($runs));

        $sealed = memoSealing(fn (): array => $memo->remember('k', memoMinting($runs)));

        expect(count($runs))->toBe(1)
            ->and(KeyMarks::sealsIn($sealed))->toBe([]);
    });

    it('computes while sealing into the sealing slot where the plain answer noted it would seal', function () {
        $memo = resolve(AnalysisMemo::class);
        $runs = new ArrayObject;
        $memo->remember('k', function () use ($runs): array {
            SealLedger::noteSealable();

            return memoMinting($runs)();
        });

        $sealed = memoSealing(fn (): array => $memo->remember('k', memoMinting($runs)));
        $plain = $memo->remember('k', memoMinting($runs));

        expect(count($runs))->toBe(2)
            ->and(KeyMarks::sealsIn($sealed))->toBe([1])
            ->and(KeyMarks::sealsIn($plain))->toBe([])
            ->and(SealLedger::stats()['recomputed'])->toBe(['test' => 1]);
    });

    it('computes while sealing where the plain answer holds a seal a re-mint gave it', function () {
        $memo = resolve(AnalysisMemo::class);
        $runs = new ArrayObject;
        $template = KeyMarks::mark('{ a: number }', true, [7]);
        $remint = function () use ($runs, $template): array {
            $runs[] = [];

            return KeyMarks::reminted(['type' => '{ a: number }', 'optional' => false], $template);
        };

        $seen = memoSealing(fn (): array => [
            SealLedger::suspended(fn (): array => $memo->remember('k', $remint)),
            SealLedger::suspended(fn (): array => $memo->remember('k', $remint)),
            $memo->remember('k', $remint),
        ]);

        expect(count($runs))->toBe(3)
            ->and(array_map(KeyMarks::sealsIn(...), $seen))->toBe([[1], [2], [3]]);
    });

    it('replays a sealing answer that holds no seal', function () {
        $memo = resolve(AnalysisMemo::class);
        $runs = 0;
        $retired = function () use (&$runs): array {
            $runs++;
            $seal = SealLedger::seal();
            SealLedger::register([$seal]);
            SealLedger::retire([$seal]);

            return [];
        };

        memoSealing(fn (): array => [$memo->remember('k', $retired), $memo->remember('k', $retired)]);

        expect($runs)->toBe(1);
    });

    // Memo Q1, condition 3: one carrier per id, so a sealed answer is computed again within a root.
    it('computes a sealed answer again within the root that stored it, with a fresh id', function () {
        $memo = resolve(AnalysisMemo::class);
        $runs = new ArrayObject;

        $seen = memoSealing(fn (): array => [$memo->remember('k', memoMinting($runs)), $memo->remember('k', memoMinting($runs))]);

        expect(array_map(KeyMarks::sealsIn(...), $seen))->toBe([[1], [2]]);
    });

    it('replays a sealed answer in another root, registering its ids there, then computes it again in that root', function () {
        $memo = resolve(AnalysisMemo::class);
        $runs = new ArrayObject;
        memoSealing(fn (): array => $memo->remember('k', memoMinting($runs)));
        $registered = SealLedger::stats()['registered'];

        $seen = memoSealing(fn (): array => [$memo->remember('k', memoMinting($runs)), $memo->remember('k', memoMinting($runs))]);

        expect(array_map(KeyMarks::sealsIn(...), $seen))->toBe([[1], [2]])
            ->and(count($runs))->toBe(2)
            ->and(SealLedger::stats()['registered'] - $registered)->toBe(2)
            ->and(SealLedger::stats()['passes'])->toBe(['test' => 2]);
    });

    it('computes a key past the cap under suspended(), through the plain slot', function () {
        $memo = resolve(AnalysisMemo::class);
        $sealing = [];
        $compute = function () use (&$sealing): array {
            $sealing[] = SealLedger::sealing();

            return memoMinting(new ArrayObject)();
        };

        memoSealing(fn (): array => array_map(fn (): array => $memo->remember('k', $compute), range(1, SealLedger::RECOMPUTE_CAP + 2)));

        expect($sealing)->toBe([...array_fill(0, SealLedger::RECOMPUTE_CAP, true), false])
            ->and(SealLedger::stats())->toMatchArray(['recomputed' => ['test' => SealLedger::RECOMPUTE_CAP], 'capped' => 2]);
    });

    it('replays a plain answer outside sealing, though it noted it would seal', function () {
        $memo = resolve(AnalysisMemo::class);
        $runs = 0;
        $noting = function () use (&$runs): int {
            SealLedger::noteSealable();

            return ++$runs;
        };

        expect([$memo->remember('k', $noting), $memo->remember('k', $noting)])->toBe([1, 1]);
    });

    // A read its caller declines reads again only where it met a base it may join, so a replay says it met one.
    it('notes a base it may join each time it replays an answer that met one', function (bool $meets, int $noted) {
        $memo = resolve(AnalysisMemo::class);
        $runs = 0;
        $read = static function () use ($meets, &$runs): int {
            if ($meets) {
                SealLedger::noteJoinable();
            }

            return ++$runs;
        };

        memoSealing(static fn (): array => array_map(static fn (): int => $memo->remember('k', $read), range(1, 3)));

        expect([$runs, SealLedger::joinables()])->toBe([1, $noted]);
    })->with(['an answer that met one' => [true, 3], 'an answer that met none' => [false, 0]]);

    // D2: an outside-sealing computation never overwrites the sealing slot, so alternating consumers cost no more.
    it('leaves the sealing slot to sealing reads, so a key read by turns costs at most the cap in a root', function () {
        $memo = resolve(AnalysisMemo::class);
        $runs = new ArrayObject;
        memoSealing(fn (): array => $memo->remember('k', memoMinting($runs)));

        memoSealing(fn (): array => array_map(
            fn (int $turn): array => $turn % 2 === 0
                ? SealLedger::suspended(fn (): array => $memo->remember('k', memoMinting($runs)))
                : $memo->remember('k', memoMinting($runs)),
            range(1, 2 * (SealLedger::RECOMPUTE_CAP + 2)),
        ));
        $sealingRuns = count(array_filter($runs->getArrayCopy(), static fn (array $value): bool => KeyMarks::sealsIn($value) !== []));

        expect($sealingRuns)->toBe(1 + SealLedger::RECOMPUTE_CAP)
            ->and(count($runs) - $sealingRuns)->toBe(1)
            ->and(SealLedger::stats()['fallbacks'])->toBe([]);
    });

    // Memo Q1, condition 1: an id registered in the window, or one on the answer from outside it, seals the entry.
    it('seals an answer that registered an id, or carries one from outside, though the other is absent', function (bool $carries) {
        $memo = resolve(AnalysisMemo::class);
        $runs = 0;

        memoSealing(function () use ($memo, $carries, &$runs): array {
            $outer = SealLedger::seal();
            SealLedger::register([$outer]);
            $compute = function () use ($carries, $outer, &$runs): array {
                $runs++;
                $value = ['type' => '{ a: number }', 'optional' => false];

                if (! $carries) {
                    SealLedger::register([SealLedger::seal()]);
                }

                return $carries ? KeyMarks::onValue($value, true, [$outer]) : $value;
            };

            $memo->remember('k', $compute);
            $memo->remember('k', $compute);

            return [];
        }, claimsAll: true);

        expect($runs)->toBe(2);
    })->with(['an id on the answer' => [true], 'an id registered in the window' => [false]]);

    it('reads and writes only the plain slot inside unsealed()', function () {
        $memo = resolve(AnalysisMemo::class);
        $runs = new ArrayObject;

        $seen = memoSealing(fn (): array => [
            SealLedger::unsealed(fn (): array => $memo->remember('k', memoMinting($runs))),
            $memo->remember('k', memoMinting($runs)),
            SealLedger::unsealed(fn (): array => $memo->remember('k', memoMinting($runs))),
        ]);

        expect(array_map(KeyMarks::sealsIn(...), $seen))->toBe([[], [], []])
            ->and(count($runs))->toBe(1);
    });

    // NM1: a failed unit's re-read recomputes what its attempt stored.
    it('evicts every answer stored since a generation, in both slots', function () {
        $memo = resolve(AnalysisMemo::class);
        $runs = new ArrayObject;
        $memo->remember('before', memoMinting($runs));
        $generation = $memo->generation();
        $memo->remember('after', memoMinting($runs));
        memoSealing(fn (): array => $memo->remember('sealed', memoMinting($runs)));

        $memo->evictSince($generation);
        $memo->remember('before', memoMinting($runs));
        $memo->remember('after', memoMinting($runs));

        expect(count($runs))->toBe(4)
            ->and($memo->keys())->toBe(['before', 'after']);
    });

    it('reads a fact under suspended(), so it mints nothing while sealing', function () {
        $memo = resolve(AnalysisMemo::class);

        $sealing = memoSealing(fn (): array => [$memo->rememberFact('fact', SealLedger::sealing(...))]);

        expect($sealing)->toBe([false]);
    });
});

describe('refused joins and owes', function () {
    // J3: a join read where joins are allowed is more than develop's union of its arms, so neither replays into the
    // other.
    it('keeps an answer read where joins are refused apart from one read where they are allowed', function (string $first, string $second) {
        $memo = resolve(AnalysisMemo::class);
        $runs = [];
        $read = static function (string $kind) use ($memo, &$runs): string {
            $remembered = static function () use ($memo, $kind, &$runs): string {
                return $memo->remember('k', static function () use ($kind, &$runs): string {
                    $runs[] = $kind;

                    return $kind;
                });
            };

            return SealLedger::unit($kind, $remembered, static fn (): array => [], static fn (): string => 'develop');
        };

        $seen = SealLedger::publishing(static fn (): array => [$read($first), $read($second), $read($first), $read($second)]);

        expect($seen)->toBe([$first, $second, $first, $second])
            ->and($runs)->toBe([$first, $second])
            ->and($memo->keys())->toEqualCanonicalizing(['k', 'k@joinsRefused']);
    })->with([
        'allowed, then refused' => ['subject', 'value'],
        'refused, then allowed' => ['closure', 'spread'],
    ]);

    // PR #192 round 3, fix round 2: at its floor a unit makes fewer claims than with joins refused.
    it('keeps an answer read at a unit\'s floor apart from the ones read before it', function () {
        $memo = resolve(AnalysisMemo::class);
        $read = static function () use ($memo): array {
            $seal = SealLedger::seal();
            SealLedger::register([$seal]);

            return [$memo->remember('k', SealLedger::atFloor(...))];
        };
        $seen = SealLedger::publishing(static fn (): array => SealLedger::unit(
            'subject',
            static fn (): array => $read(),
            static fn (array $result): array => $result[0] ? SealLedger::since(0) : [],
            static fn (): array => ['develop'],
        ));

        expect($seen)->toBe([true])
            ->and($memo->keys())->toBe(['k@floor']);
    });

    it('keys an answer apart only while sealing inside a refused frame', function () {
        $memo = resolve(AnalysisMemo::class);
        $answer = static fn (): string => 'a';

        SealLedger::publishing(static fn (): string => SealLedger::unit(
            'value',
            static fn (): string => SealLedger::suspended(static fn (): string => $memo->remember('k', $answer)),
            static fn (): array => [],
            static fn (): string => 'develop',
        ));
        $memo->remember('outside', $answer);

        expect($memo->keys())->toBe(['k', 'outside']);
    });

    // N-3: an owe the answer carries from outside its window is one of its recorded ids, so another root's replay of
    // it registers the owe there, which the unit must then deliver.
    it('records an unpaid owe an answer carries from outside its window, and registers it where it replays', function () {
        $memo = resolve(AnalysisMemo::class);
        $runs = 0;
        $compute = static function () use (&$runs): array {
            $runs++;

            return KeyMarks::onValue(['type' => '{ a?: number }', 'optional' => false], true, [], owes: [1]);
        };

        memoSealing(function () use ($memo, $compute): array {
            SealLedger::register([SealLedger::seal()]);

            return $memo->remember('k', $compute);
        });
        $registered = [];
        $replayed = memoSealing(function () use ($memo, $compute, &$registered): array {
            $mark = SealLedger::mark();
            $value = $memo->remember('k', $compute);
            $registered = SealLedger::since($mark);

            return $value;
        });

        expect($runs)->toBe(1)
            ->and($registered)->toBe([1])
            ->and(KeyMarks::ofValue($replayed)?->paid)->toBeFalse()
            ->and(SealLedger::stats()['passes'])->toBe(['test' => 2]);
    });
});
