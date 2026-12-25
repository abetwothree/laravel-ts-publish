<?php

declare(strict_types=1);

use AbeTwoThree\LaravelTsPublish\Analyzers\Inertia\InertiaPageAnalyzer;
use AbeTwoThree\LaravelTsPublish\Analyzers\ResourceAnalysis;
use AbeTwoThree\LaravelTsPublish\Analyzers\ResourceAstAnalyzer;
use AbeTwoThree\LaravelTsPublish\Ast\Analysis\AnalysisMemo;
use AbeTwoThree\LaravelTsPublish\Ast\Analysis\AnalysisScope;
use AbeTwoThree\LaravelTsPublish\Ast\Analysis\DroppedUnionArms;
use AbeTwoThree\LaravelTsPublish\Ast\Analysis\MethodAnalysis;
use AbeTwoThree\LaravelTsPublish\Ast\Analysis\MissedSelfReads;
use AbeTwoThree\LaravelTsPublish\Ast\Analysis\SealLedger;
use AbeTwoThree\LaravelTsPublish\Ast\Analysis\UnreadSpreads;
use AbeTwoThree\LaravelTsPublish\Ast\Analysis\VariableWrites;
use AbeTwoThree\LaravelTsPublish\Ast\Arrays\Read\KeyMarks;
use AbeTwoThree\LaravelTsPublish\Ast\Calls\ParameterBinder;
use AbeTwoThree\LaravelTsPublish\Ast\Composition\ReturnShape\ReturnMembers;
use AbeTwoThree\LaravelTsPublish\Ast\Parsing\AstParser;
use AbeTwoThree\LaravelTsPublish\Ast\Parsing\InertiaRenderLocator;
use AbeTwoThree\LaravelTsPublish\Ast\Parsing\MethodContext;
use AbeTwoThree\LaravelTsPublish\Cache\DependencyRecorder;
use AbeTwoThree\LaravelTsPublish\ModelAttributeResolver;
use AbeTwoThree\LaravelTsPublish\Support\AnalysisWarnings;
use AbeTwoThree\LaravelTsPublish\Support\ClassTypeOverride;
use AbeTwoThree\LaravelTsPublish\Tests\Fixtures\Http\Controllers\PropsLocalController;
use AbeTwoThree\LaravelTsPublish\Tests\Fixtures\Http\Resources\HelperParameterKindsResource;
use AbeTwoThree\LaravelTsPublish\Tests\Fixtures\Http\Resources\SealLedgerDirectFirstResource;
use AbeTwoThree\LaravelTsPublish\Tests\Fixtures\Http\Resources\SealLedgerDropFirstResource;
use AbeTwoThree\LaravelTsPublish\Tests\Fixtures\Http\Resources\SealLedgerResource;
use AbeTwoThree\LaravelTsPublish\Tests\Fixtures\Models\MissingTableModel;
use AbeTwoThree\LaravelTsPublish\Tests\Fixtures\Models\UnreadableRelationTrail;
use AbeTwoThree\LaravelTsPublish\Tests\Fixtures\TsPublish\Analyzers\Inertia\SealedPagesAnalyzer;
use AbeTwoThree\LaravelTsPublish\Tests\Fixtures\TsPublish\Analyzers\Inertia\SixParameterPageDataAnalyzer;
use AbeTwoThree\LaravelTsPublish\Tests\Fixtures\TsPublish\Analyzers\SealExportHost;
use PhpParser\Node\Expr\Variable;
use PhpParser\Node\Scalar\String_;
use Workbench\App\Http\Controllers\InertiaPropsWalkController;
use Workbench\App\Models\Post;
use Workbench\App\Packages\Ui\Spark;

/**
 * Run a read as one unit of a publish root, its result checked for the seals listed by $sealsOf.
 *
 * @template T
 *
 * @param  Closure(): T  $read
 * @param  (Closure(T): list<int>)|null  $sealsOf  each id the result carries; the result read as a list if null
 * @param  (Closure(): T)|null  $unsealedRead  the read again, by default
 * @param  bool  $refusesJoins  whether the caller has the unit refuse joins from its first read
 * @return T
 */
function sealUnit(
    Closure $read,
    ?Closure $sealsOf = null,
    ?Closure $unsealedRead = null,
    string $kind = 'test',
    bool $refusesJoins = false,
): mixed {
    return SealLedger::unit($kind, $read, $sealsOf ?? sealsListed(...), $unsealedRead ?? $read, $refusesJoins);
}

/**
 * The ids a result lists: a list of ids, of values or of analyses, or a single value or analysis.
 *
 * @return list<int>
 */
function sealsListed(mixed $result): array
{
    if (is_int($result)) {
        return [$result];
    }

    if ($result instanceof MethodAnalysis || (is_array($result) && isset($result['type']) && is_string($result['type']))) {
        return KeyMarks::seals($result);
    }

    return is_array($result) ? array_merge(...array_values(array_map(sealsListed(...), $result)), ...[[]]) : [];
}

/**
 * A scope over a helper resource whose `row` parameter is bound from an argument that carries a seal.
 *
 * @return array{AnalysisScope, int}
 */
function sealTemplatedScope(): array
{
    $scope = new AnalysisScope(new ReflectionClass(HelperParameterKindsResource::class), Post::class);
    $seal = SealLedger::seal();
    SealLedger::register([$seal]);
    $argument = KeyMarks::onValue(['type' => '{ a: number }', 'optional' => false], true, [$seal]);

    resolve(ParameterBinder::class)->bindPassed(['row' => [
        'model' => null, 'classes' => null, 'elementModel' => null, 'value' => $argument, 'unsaved' => false,
        'refines' => false, 'declaredOnly' => false, 'guard' => null,
    ]], $scope);

    return [$scope, $seal];
}

/**
 * A value of one type stamped complete with the seals given.
 *
 * @param  list<int>  $seals
 * @return array{type: string, optional: bool}
 */
function sealedValue(array $seals, string $type = '{ a: number }'): array
{
    return KeyMarks::onValue(['type' => $type, 'optional' => false], true, $seals);
}

/**
 * A fresh id registered in the unit under way, as a walk exports one.
 */
function registeredSeal(): int
{
    $seal = SealLedger::seal();
    SealLedger::register([$seal]);

    return $seal;
}

/**
 * The analysis a unit publishes for the walk of `$m` over a body, its re-read falling back to the unsealed walk.
 *
 * @return array{MethodAnalysis|string, SealExportHost}
 */
function sealExported(string $body): array
{
    $host = new SealExportHost(new ReflectionClass(SealLedgerResource::class));
    $result = SealLedger::publishing(fn () => sealUnit(
        fn (): MethodAnalysis => $host->walkReturned($body),
        unsealedRead: static fn (): string => 'develop',
    ));

    return [$result, $host];
}

describe('sealing', function () {
    it('holds only inside a publish root with a unit open, outside unsealed() and suspended()', function () {
        $seen = [];

        $seen['outside'] = SealLedger::sealing();
        SealLedger::publishing(function () use (&$seen): void {
            $seen['root'] = SealLedger::sealing();
            sealUnit(function () use (&$seen): array {
                $seen['unit'] = SealLedger::sealing();
                $seen['unsealed'] = SealLedger::unsealed(SealLedger::sealing(...));
                $seen['suspended'] = SealLedger::suspended(SealLedger::sealing(...));

                return [];
            });
        });

        expect($seen)->toBe(['outside' => false, 'root' => false, 'unit' => true, 'unsealed' => false, 'suspended' => false]);
    });

    it('runs a unit outside a publish root as its read, with no frame to register in', function () {
        $register = static fn () => sealUnit(
            static fn () => SealLedger::register([1]),
            unsealedRead: static fn (): never => throw new LogicException('re-read'),
        );

        expect($register)->toThrow(LogicException::class, 'A seal was registered with no unit open.')
            ->and(SealLedger::stats()['passes'])->toBe([]);
    });

    it('throws on a seal or a registration with no unit open, and counts the registration an orphan', function () {
        expect(SealLedger::seal(...))->toThrow(LogicException::class)
            ->and(fn () => SealLedger::register([1]))->toThrow(LogicException::class)
            ->and(SealLedger::stats()['orphans'])->toBe(1);
    });

    it('does nothing for a misuse in a publish, and counts a re-mint with no unit open an orphan', function () {
        SealLedger::throwsOnMisuse(false);

        $reminted = KeyMarks::reminted(['type' => '{ a: number }', 'optional' => false], KeyMarks::mark('{ a: number }', true, [9]));
        SealLedger::register([3]);

        expect($reminted)->toBe(['type' => '{ a: number }', 'optional' => false])
            ->and(SealLedger::stats()['orphans'])->toBe(2);
    });
});

describe('a unit', function () {
    it('publishes its read where every id it registered arrives on the result', function () {
        $reads = 0;

        $result = SealLedger::publishing(function () use (&$reads): int {
            return sealUnit(function () use (&$reads): int {
                $reads++;

                return registeredSeal();
            });
        });

        expect([$result, $reads])->toBe([1, 1])
            ->and(SealLedger::stats())->toMatchArray(['minted' => 1, 'registered' => 1, 'delivered' => 1, 'passes' => ['test' => 1], 'fallbacks' => []]);
    });

    it('rolls back the warnings its attempt raised, once-keys included, where it reads again', function () {
        AnalysisWarnings::addOnce('S', 'before', 'before-key');
        $read = function (): array {
            AnalysisWarnings::addOnce('S', 'attempt', 'once-key');
            AnalysisWarnings::addOnce('S', 'attempt by text');
            registeredSeal();

            return [];
        };
        $reread = function (): string {
            AnalysisWarnings::addOnce('S', 'develop', 'once-key');
            AnalysisWarnings::addOnce('S', 'again', 'before-key');

            return 'develop';
        };

        $result = SealLedger::publishing(fn () => sealUnit($read, unsealedRead: $reread));

        expect($result)->toBe('develop')
            ->and(AnalysisWarnings::all())->toBe([
                ['subject' => 'S', 'message' => 'before'],
                ['subject' => 'S', 'message' => 'develop'],
            ])
            ->and(SealLedger::stats())->toMatchArray([
                'registered' => 3, 'retired' => 3, 'fallbacks' => ['test' => 1], 'joinless' => [], 'passes' => [],
            ]);
    });

    it('discards the drops its attempt counted where it reads again', function () {
        $dropped = DroppedUnionArms::dropped();
        $read = function (): array {
            DroppedUnionArms::record(new Variable('x'), new AnalysisScope(new ReflectionClass(stdClass::class)), 'test');
            registeredSeal();

            return [];
        };

        SealLedger::publishing(fn () => sealUnit($read, unsealedRead: static fn (): array => []));

        expect(DroppedUnionArms::dropped())->toBe($dropped);
    });

    it('leaves no count of what a read taken back met, whose reader compares what stands', function (Closure $read) {
        $reader = new stdClass;
        $missed = MissedSelfReads::mark();
        $unread = UnreadSpreads::mark();
        $kept = SealLedger::publishing(fn () => sealUnit(function () use ($read, $reader): array {
            UnreadSpreads::record();
            MissedSelfReads::record($reader);

            return $read(static function () use ($reader): array {
                UnreadSpreads::replay(['all' => 3, 'below' => 1, 'held' => 2]);
                MissedSelfReads::record($reader);

                return [registeredSeal()];
            });
        }, kind: 'outer'));

        // What the unit around it met before stands, as that read does.
        expect($kept)->toBe([])
            ->and(UnreadSpreads::since($unread))->toBe(['all' => 1, 'below' => 0, 'held' => 0])
            ->and(MissedSelfReads::mark() - $missed)->toBe(1)
            ->and(MissedSelfReads::since($missed, $reader))->toBeTrue()
            ->and(MissedSelfReads::since($missed + 1, $reader))->toBeFalse()
            ->and(MissedSelfReads::since($missed, new stdClass))->toBeFalse();
    })->with([
        'a unit that falls back' => [
            static fn (Closure $meets): array => sealUnit($meets, static fn (): array => [], static fn (): array => []),
        ],
        'an attempt() declined' => [
            static fn (Closure $meets): array => SealLedger::attempt(function () use ($meets): array {
                $mark = SealLedger::mark();
                $read = $meets();
                SealLedger::retireSince($mark);

                return $read;
            }, static fn (): bool => false) ?? [],
        ],
    ]);

    it('hands the ids an inner unit delivered to the unit around it, which must deliver them too', function (bool $outerCarries) {
        $result = SealLedger::publishing(fn () => sealUnit(function () use ($outerCarries): array {
            $inner = sealUnit(registeredSeal(...));

            return $outerCarries ? [$inner] : [];
        }, unsealedRead: static fn (): string => 'develop', kind: 'outer'));

        expect($result)->toBe($outerCarries ? [1] : 'develop')
            // The outer unit's re-reads, with joins refused and at its floor, read the inner unit again.
            ->and(SealLedger::stats()['passes'])->toBe($outerCarries ? ['test' => 1, 'outer' => 1] : ['test' => 3])
            ->and(SealLedger::stats()['delivered'])->toBe($outerCarries ? 1 : 0);
    })->with(['carried' => [true], 'dropped' => [false]]);

    it('passes a null result only where it registered nothing', function (bool $registers) {
        $result = SealLedger::publishing(fn () => sealUnit(
            function () use ($registers): null {
                if ($registers) {
                    registeredSeal();
                }

                return null;
            },
            static fn (): array => [],
            static fn (): string => 'develop',
        ));

        expect($result)->toBe($registers ? 'develop' : null);
    })->with(['registers' => [true], 'registers none' => [false]]);

    it('keeps the warnings of a read that throws, and hands its ids to the unit around it', function (bool $outerCarries) {
        $outer = SealLedger::publishing(fn () => sealUnit(function () use ($outerCarries): array|string {
            try {
                sealUnit(function (): never {
                    AnalysisWarnings::addOnce('S', 'before the throw');
                    registeredSeal();

                    throw new RuntimeException('boom');
                });
            } catch (RuntimeException) {
            }

            return $outerCarries ? [1] : 'caught';
        }, unsealedRead: static fn (): string => 'develop'));

        expect($outer)->toBe($outerCarries ? [1] : 'develop')
            ->and(AnalysisWarnings::all())->toBe($outerCarries ? [['subject' => 'S', 'message' => 'before the throw']] : []);
    })->with(['the outer unit carries them' => [true], 'the outer unit drops them' => [false]]);

    // D3: a re-read never falls back again, and its registrations go to the failed unit's parent.
    it('runs a unit inside unsealed() as its unsealed read, opening no frame', function () {
        $seen = [];
        $result = SealLedger::publishing(function () use (&$seen) {
            return sealUnit(function () use (&$seen): array {
                return [SealLedger::unsealed(function () use (&$seen): int {
                    return sealUnit(
                        static fn (): never => throw new LogicException('the sealed read ran'),
                        unsealedRead: function () use (&$seen): int {
                            $seen[] = SealLedger::sealing();

                            return registeredSeal();
                        },
                    );
                })];
            }, kind: 'outer');
        });

        expect($result)->toBe([1])
            ->and($seen)->toBe([false])
            ->and(SealLedger::stats()['passes'])->toBe(['outer' => 1]);
    });

    it('retires what a provisional read it throws away registered, and keeps what one it keeps registered', function (bool $kept) {
        $result = SealLedger::publishing(fn () => sealUnit(
            fn (): array => [DroppedUnionArms::provisional(registeredSeal(...), static fn (): bool => $kept)],
            static fn (): array => [],
            static fn (): string => 'develop',
        ));

        expect($result)->toBe($kept ? 'develop' : [1]);
    })->with(['kept' => [true], 'thrown away' => [false]]);
});

// §14.1: a failed sealed read re-reads with joins refused, whose reading is B3r's, before it reads unsealed. PR #192
// round 3, fix rounds 2 and 3: it reads between the two at its floor, where the units inside it make develop's claims.
describe('the floor (§14.1)', function () {
    it('re-reads a failed unit with joins refused, and publishes that read where it delivers', function () {
        $refused = [];
        $read = function () use (&$refused): array {
            $refused[] = SealLedger::joinsRefused();

            if (SealLedger::joining()) {
                SealLedger::refuse();

                return [];
            }

            return [registeredSeal()];
        };

        $result = SealLedger::publishing(fn () => sealUnit($read, unsealedRead: static fn (): string => 'develop'));

        expect($result)->toBe([2])
            ->and($refused)->toBe([false, true])
            ->and(SealLedger::stats())->toMatchArray([
                'registered' => 2, 'retired' => 1, 'delivered' => 1,
                'fallbacks' => ['test' => 1], 'joinless' => ['test' => 1], 'passes' => ['test' => 1],
            ]);
    });

    it('reads unsealed where the read with joins refused and the one at the floor fail too, counting one fallback', function () {
        $reads = 0;
        $read = function () use (&$reads): array {
            $reads++;
            registeredSeal();

            return [];
        };

        $result = SealLedger::publishing(fn () => sealUnit($read, unsealedRead: static fn (): string => 'develop'));

        expect([$result, $reads])->toBe(['develop', 3])
            ->and(SealLedger::stats())->toMatchArray([
                'registered' => 3, 'retired' => 3, 'fallbacks' => ['test' => 1], 'joinless' => [], 'floored' => [],
                'passes' => [],
            ]);
    });

    it('re-reads at the floor a unit that fails with joins refused, then unsealed', function (
        string $kind,
        bool $delivers,
        array $steps,
        mixed $published,
    ) {
        $seen = [];
        $read = function () use ($delivers, &$seen): array {
            $seen[] = [SealLedger::joinsRefused(), SealLedger::atFloor()];
            $seal = registeredSeal();

            return $delivers && SealLedger::atFloor() ? [$seal] : [];
        };

        $result = SealLedger::publishing(fn () => sealUnit($read, unsealedRead: static fn (): string => 'develop', kind: $kind));

        expect([$result, $seen])->toBe([$published, $steps])
            ->and(SealLedger::stats())->toMatchArray([
                'registered' => count($steps),
                'retired' => count($steps) - ($delivers ? 1 : 0),
                'fallbacks' => [$kind => 1],
                'joinless' => [],
                'floored' => $delivers ? [$kind => 1] : [],
                'passes' => $delivers ? [$kind => 1] : [],
            ]);
    })->with([
        'the floor delivers' => ['test', true, [[false, false], [true, false], [true, true]], [3]],
        'the floor fails too' => ['test', false, [[false, false], [true, false], [true, true]], 'develop'],
        'a kind that refuses joins, whose floor delivers' => ['value', true, [[true, false], [true, true]], [2]],
        'a kind that refuses joins, whose floor fails too' => ['value', false, [[true, false], [true, true]], 'develop'],
    ]);

    it('names each read of a unit apart', function () {
        $steps = [];
        $read = static function () use (&$steps): array {
            $steps[] = SealLedger::step();
            SealLedger::unproven([registeredSeal()]);

            return SealLedger::since(0);
        };
        $lost = static fn (array $seals): array => SealLedger::atFloor() ? $seals : [];

        SealLedger::publishing(static fn (): array => sealUnit($read, $lost));

        expect($steps)->toBe(['+', '-', '_', '.']);
    });

    // A claim a helper hands on may be dropped outside it, so inside such a unit each read claims what develop's does.
    it('is within a floor inside a unit a unit at its floor reads, but not in a part of its own body', function (string $kind, bool $within) {
        $seen = [];
        $inner = static function () use (&$seen): array {
            $seen[] = [SealLedger::atFloor(), SealLedger::withinFloor()];

            return [];
        };
        $outer = static function () use ($inner, $kind): array {
            $seal = registeredSeal();
            sealUnit(static fn (): array => sealUnit($inner, kind: $kind), kind: $kind);

            return SealLedger::atFloor() ? [$seal] : [];
        };

        SealLedger::publishing(static fn (): array => sealUnit($outer, kind: 'value'));

        expect([$seen, SealLedger::withinFloor()])->toBe([[[false, false], [true, $within]], false]);
    })->with([
        'a method' => ['method', true],
        'a value' => ['value', true],
        'a merge() item' => ['merge', true],
        'a part of a literal' => ['part', false],
        'the right of a +' => ['plus', false],
    ]);

    it('reads what reaches no result unsealed where it leaves a claim, but as any other read within a floor', function () {
        $seen = [];
        $part = static function () use (&$seen): bool {
            $seen[] = [SealLedger::atFloor(), SealLedger::unclaimed(static function (): bool {
                if (SealLedger::sealing()) {
                    registeredSeal();
                }

                return SealLedger::sealing();
            })];

            return true;
        };
        $outer = static function () use ($part): array {
            $seal = registeredSeal();
            $part();
            sealUnit($part, static fn (): array => [], kind: 'method');

            return SealLedger::atFloor() ? [$seal] : [];
        };

        SealLedger::publishing(static fn (): array => sealUnit($outer, kind: 'value'));

        expect($seen)->toBe([[false, false], [false, false], [true, false], [true, true], [false, false]])
            ->and(SealLedger::stats()['fallbacks'])->toBe(['unclaimed' => 3, 'value' => 1, 'method' => 1]);
    });

    it('keeps what reaches no result, read once with no join, where a later write took each claim over', function () {
        $reads = 0;
        $read = static function () use (&$reads): array {
            $reads++;
            SealLedger::retire([registeredSeal()], bound: true);

            return [SealLedger::sealing(), SealLedger::joining()];
        };

        // The unit under way delivers its own claim, and owes none of that read's.
        $result = SealLedger::publishing(static fn (): array => sealUnit(
            static fn (): array => [registeredSeal(), SealLedger::unclaimed($read)],
            static fn (array $result): array => [$result[0]],
        ));

        expect([$result, $reads])->toBe([[1, [true, false]], 1])
            ->and(SealLedger::stats()['fallbacks'])->toBe([]);
    });

    // Each local a declined read is made again for doubles the reads of the locals below it.
    it('reads what its caller declines again with joins refused where it met a base it may join, and nothing beside it', function (
        bool $meets,
        array $reads,
        array $fallbacks,
    ) {
        $seen = [];
        $read = static function () use ($meets, &$seen): bool {
            if ($meets && SealLedger::joining()) {
                SealLedger::noteJoinable();
            }

            return $seen[] = SealLedger::joining();
        };

        $result = SealLedger::publishing(static fn (): array => sealUnit(
            static fn (): array => [SealLedger::declinable($read, static fn (bool $joined): bool => ! $joined), SealLedger::joining()],
            static fn (): array => [],
        ));

        expect([$result, $seen])->toBe([[$reads[array_key_last($reads)], true], $reads])
            ->and(SealLedger::stats()['fallbacks'])->toBe($fallbacks)
            ->and(SealLedger::stats()['joinless'])->toBe($fallbacks);
    })->with([
        'it met one' => [true, [true, false], ['part' => 1]],
        'it met none' => [false, [true], []],
    ]);

    // Only the read without the claim stands, so the reader is given that one, whatever the unit around it holds. With
    // no base met that it may join, a read with joins refused would be the first again, so the next is at the floor.
    it('reads what its caller declines for a claim again without it where asked to, and nothing beside it', function (
        string $for,
        bool $meets,
        array $reads,
        array $fallbacks,
    ) {
        $seen = [];
        $read = static function () use ($meets, &$seen): bool {
            $seen[] = SealLedger::sealing() ? SealLedger::step() : 'unsealed';

            if ($meets && SealLedger::joining()) {
                SealLedger::noteJoinable();
            }

            if (SealLedger::sealing()) {
                SealLedger::retire([registeredSeal()], bound: true);
            }

            return SealLedger::sealing();
        };

        $result = SealLedger::publishing(static fn (): array => sealUnit(
            static fn (): array => [
                SealLedger::declinable($read, static fn (bool $sealed): bool => ! $sealed, $for),
                SealLedger::joining(),
            ],
            static fn (): array => [],
        ));

        expect([$result, $seen])->toBe([[$for === 'joins', true], $reads])
            ->and(SealLedger::stats()['fallbacks'])->toBe($fallbacks);
    })->with([
        'a reader any claim may cost, a base met' => ['claims', true, ['+', '-', '_', 'unsealed'], ['part' => 1]],
        'a reader any claim may cost, none met' => ['claims', false, ['+', '_', 'unsealed'], ['part' => 1]],
        'a reader a join alone may cost' => ['joins', false, ['+'], []],
    ]);

    // The unit around it may read again unsealed, where all of it stands; hiding the loss would keep that from it.
    it('leaves a claim that a read its caller may decline loses for the unit around it to miss', function () {
        $read = static function (): bool {
            if (SealLedger::sealing()) {
                registeredSeal();
            }

            return true;
        };

        SealLedger::publishing(static fn (): bool => sealUnit(
            static fn (): bool => SealLedger::declinable($read, static fn (): bool => true),
            static fn (): array => [],
        ));

        expect(SealLedger::stats()['fallbacks'])->toBe(['test' => 1]);
    });

    // Develop, whose unit loses a claim there, publishes no fill a merge() may void, whatever the floor kept instead.
    it('reads once more, as within a floor, a unit that holds an unproven claim at its floor', function (
        bool $unproven,
        bool $keeps,
        array $reads,
        string $result,
        array $floored,
    ) {
        $seen = [];
        $read = static function () use ($unproven, $keeps, &$seen): array {
            $seen[] = [SealLedger::atFloor(), SealLedger::withinFloor()];
            $seal = registeredSeal();

            if ($unproven) {
                SealLedger::unproven([$seal]);
            }

            return SealLedger::atFloor() && ($keeps || ! SealLedger::withinFloor()) ? [$seal] : [];
        };

        $published = SealLedger::publishing(static fn (): string => sealUnit(
            static fn (): string => ($ids = $read()) === [] ? 'lost' : 'kept '.implode($ids),
            static fn (string $text): array => array_map(intval(...), array_slice(explode(' ', $text), 1)),
            static fn (): string => 'develop',
            'value',
        ));

        expect([$seen, $published, SealLedger::stats()['floored']])->toBe([$reads, $result, $floored]);
    })->with([
        'a claim of any other kind' => [false, true, [[false, false], [true, false]], 'kept 2', ['value' => 1]],
        'one a merge() may void, kept within a floor' => [
            true, true, [[false, false], [true, false], [true, true]], 'kept 3', ['value' => 1],
        ],
        'one a merge() may void, lost within a floor' => [
            true, false, [[false, false], [true, false], [true, true]], 'develop', [],
        ],
    ]);

    it('keeps each unit inside a floor read at the floor from its first read', function () {
        $seen = [];
        $inner = function () use (&$seen): string {
            $seen[] = SealLedger::atFloor();
            registeredSeal();

            return 'lost';
        };
        $outer = function () use ($inner, &$seen): array {
            $seal = registeredSeal();

            if (! SealLedger::atFloor()) {
                return [];
            }

            sealUnit($inner, static fn (): array => [], static fn (): string => 'develop', 'subject');
            $seen['suspended'] = SealLedger::suspended(SealLedger::atFloor(...));
            $seen['unsealed'] = SealLedger::unsealed(SealLedger::atFloor(...));

            return [$seal];
        };

        SealLedger::publishing(fn () => sealUnit($outer, unsealedRead: static fn (): array => []));

        expect($seen)->toBe([true, 'suspended' => false, 'unsealed' => false])
            ->and(SealLedger::stats())->toMatchArray(['fallbacks' => ['test' => 1, 'subject' => 1], 'floored' => ['test' => 1]]);
    });

    it('reads a mark that rests as one whose keys were not all read at the floor', function () {
        $marks = static function (): array {
            $value = KeyMarks::onValue(['type' => '{ a: number }', 'optional' => false], true, [], rests: true);
            $analysis = new MethodAnalysis([], []);
            KeyMarks::onAnalysis($analysis, true, [], rests: true);

            return [KeyMarks::complete($value), KeyMarks::rests($value), KeyMarks::complete($analysis), KeyMarks::rests($analysis)];
        };
        $seen = [];
        $read = static function () use ($marks, &$seen): array {
            $seen[] = $marks();
            registeredSeal();

            return [];
        };

        SealLedger::publishing(fn () => sealUnit($read, unsealedRead: static fn (): array => [], kind: 'value'));

        expect($seen)->toBe([[true, true, true, true], [false, false, false, false]]);
    });

    // §14.4 R4: a caller has a spread or subject unit refuse joins where its body can end without a value.
    it('reads at its floor next, then unsealed, in a unit that already refuses joins', function (array $kinds, bool $refuses = false) {
        $reads = 0;
        $refused = [];
        $read = function () use (&$reads, &$refused): array {
            $reads++;
            $refused[] = SealLedger::joinsRefused();
            registeredSeal();

            return [];
        };
        $kind = array_pop($kinds);
        $outermost = $kinds === [];
        $nested = array_reduce(
            array_reverse(array_keys($kinds)),
            static fn (Closure $inner, int $at): Closure => static fn (): mixed => sealUnit(
                $inner,
                static fn (): array => [],
                kind: $kinds[$at],
                refusesJoins: $refuses && $at === 0,
            ),
            static fn (): string => sealUnit(
                $read,
                unsealedRead: static fn (): string => 'develop',
                kind: $kind,
                refusesJoins: $refuses && $outermost,
            ),
        );

        $result = SealLedger::publishing($nested);

        expect([$result, $reads, $refused])->toBe(['develop', 2, [true, true]])
            ->and(SealLedger::stats())->toMatchArray(['fallbacks' => [$kind => 1], 'joinless' => []]);
    })->with([
        'value' => [['value']],
        'method-value' => [['method-value']],
        'closure' => [['closure']],
        'a subject below a value' => [['value', 'subject']],
        'a subject its caller has refuse joins' => [['subject'], true],
        'a spread its caller has refuse joins' => [['spread'], true],
        'a spread below a subject its caller has refuse joins' => [['subject', 'spread'], true],
    ]);

    // A memo replay registers a join's ids in a unit that never ran ArmJoin::form(), so no "saw a join" flag gates it.
    it('re-reads with joins refused a unit whose ids came from a memo answer another root stored', function () {
        $computed = [];
        $remembered = function () use (&$computed): mixed {
            return resolve(AnalysisMemo::class)->remember('joined', function () use (&$computed): int|string {
                $computed[] = SealLedger::joining();

                return SealLedger::joining() ? registeredSeal() : 'unjoined';
            });
        };

        $first = SealLedger::publishing(fn () => sealUnit(static fn (): array => [$remembered()]));
        $second = SealLedger::publishing(fn () => sealUnit(function () use ($remembered): array {
            $remembered();

            return [];
        }, unsealedRead: static fn (): string => 'develop'));

        expect([$first, $second])->toBe([[1], []])
            ->and($computed)->toBe([true, false])
            ->and(SealLedger::stats())->toMatchArray([
                'fallbacks' => ['test' => 1], 'joinless' => ['test' => 1], 'passes' => ['test' => 2],
            ]);
    });
});

describe('one carrier per registration', function () {
    // C7a and C7b: the binding takes the argument's claim over, and each read of the parameter carries a fresh id.
    it('gives each read of a templated parameter its own id, so a result missing one read fails', function (bool $both) {
        $seen = [];
        $result = SealLedger::publishing(function () use ($both, &$seen) {
            return sealUnit(function () use ($both, &$seen): array {
                [$scope, $argument] = sealTemplatedScope();
                $first = $scope->boundValue('row');
                $second = $scope->boundValue('row');
                $seen = [$argument, KeyMarks::seals($first), KeyMarks::seals($second)];

                return $both ? [$first, $second] : [$first];
            }, unsealedRead: static fn (): string => 'develop');
        });

        // Each sealed re-read of a failed unit binds and reads afresh, so the third holds the last ids.
        expect($seen)->toBe($both ? [1, [2], [3]] : [7, [8], [9]])
            ->and($result === 'develop')->toBe(! $both);
    })->with(['both reads carried' => [true], 'one read dropped' => [false]]);

    // Memo Q1: a sealed answer is computed again within a root, so its two lookups carry two ids.
    it('computes a sealed memo answer again within a root, so a result missing one lookup fails', function (bool $both) {
        $seen = [];
        $result = SealLedger::publishing(function () use ($both, &$seen) {
            return sealUnit(function () use ($both, &$seen): array {
                [$scope] = sealTemplatedScope();
                $memo = resolve(AnalysisMemo::class);
                $first = $memo->remember('templated-read', fn (): ?array => $scope->boundValue('row'));
                $second = $memo->remember('templated-read', fn (): ?array => $scope->boundValue('row'));
                $seen = [KeyMarks::seals($first), KeyMarks::seals($second)];

                return $both ? [$first, $second] : [$first];
            }, unsealedRead: static fn (): string => 'develop');
        });

        expect($seen)->toBe($both ? [[2], [3]] : [[8], [9]])
            ->and($result === 'develop')->toBe(! $both);
    })->with(['both lookups carried' => [true], 'one lookup dropped' => [false]]);

    // NM2: an argument resolved again for another use carries another id, and the binding retires only its own.
    it('gives an argument also returned or stored its own id per resolution, retiring only the one it binds', function () {
        $seen = [];
        $result = SealLedger::publishing(function () use (&$seen) {
            return sealUnit(function () use (&$seen): array {
                [$scope] = sealTemplatedScope();
                $passed = $scope->boundValue('row');
                $kept = $scope->boundValue('row');
                $callee = new AnalysisScope(new ReflectionClass(HelperParameterKindsResource::class), Post::class);
                resolve(ParameterBinder::class)->bindPassed(['row' => [
                    'model' => null, 'classes' => null, 'elementModel' => null, 'value' => $passed, 'unsaved' => false,
                    'refines' => false, 'declaredOnly' => false, 'guard' => null,
                ]], $callee);
                $read = $callee->boundValue('row');
                $seen = [KeyMarks::seals($passed), KeyMarks::seals($kept), KeyMarks::seals($read)];

                return [$kept, $read];
            }, unsealedRead: static fn (): string => 'develop');
        });

        expect($seen)->toBe([[2], [3], [4]])
            ->and($result)->not->toBe('develop');
    });

    it('throws where a unit result holds an id a binding retired', function () {
        expect(fn () => SealLedger::publishing(fn () => sealUnit(function (): array {
            $seal = registeredSeal();
            SealLedger::retire([$seal], bound: true);

            return [sealedValue([$seal])];
        })))->toThrow(LogicException::class, 'a binding retired');
    });

    it('reads again unsealed where a unit result holds an id a binding retired, in a publish', function () {
        SealLedger::throwsOnMisuse(false);

        $result = SealLedger::publishing(fn () => sealUnit(function (): array {
            $seal = registeredSeal();
            SealLedger::retire([$seal], bound: true);

            return [sealedValue([$seal])];
        }, unsealedRead: static fn (): string => 'develop'));

        expect($result)->toBe('develop')
            ->and(SealLedger::stats())->toMatchArray(['fallbacks' => ['test' => 1], 'passes' => []]);
    });

    // The memo hands an answer's ids to each root as they are, so a binding in one says nothing of the next.
    it('takes in one root a memo answer whose id a binding in another retired', function (string $bindingRoot) {
        $read = static fn (): array => resolve(AnalysisMemo::class)->remember('row', static fn (): array => sealedValue([registeredSeal()]));
        $root = static fn (Closure $body): mixed => SealLedger::publishing(
            static fn (): mixed => sealUnit($body, unsealedRead: static fn (): string => 'develop'),
        );
        $binds = static function () use ($read): array {
            SealLedger::retire(KeyMarks::seals($read()), bound: true);

            return [];
        };
        $result = null;
        $reads = static function () use ($read, $root, &$result): void {
            $result = $root($read);
        };

        match ($bindingRoot) {
            'before' => [$root($binds), $reads()],
            'inside' => $result = $root(static function () use ($root, $binds, $read): array {
                $root($binds);

                return $read();
            }),
            'around' => $root(static function () use ($binds, $reads): array {
                $binds();
                $reads();

                return [];
            }),
        };

        expect($result)->toEqual(sealedValue([1]))
            ->and(SealLedger::stats()['fallbacks'])->toBe([]);
    })->with(['the root before it' => ['before'], 'a root nested in it' => ['inside'], 'the root around it' => ['around']]);

    it('throws where a unit result holds an id a binding retired before a nested root', function () {
        expect(fn () => SealLedger::publishing(fn () => sealUnit(function (): array {
            $seal = registeredSeal();
            SealLedger::retire([$seal], bound: true);
            SealLedger::publishing(static fn (): null => null);

            return [sealedValue([$seal])];
        })))->toThrow(LogicException::class, 'a binding retired');
    });
});

describe('re-mints (NH2)', function () {
    it('re-mints a templated read under suspended(), so a consumer that drops the mark fails its unit', function () {
        $result = SealLedger::publishing(fn () => sealUnit(function (): array {
            [$scope] = sealTemplatedScope();
            $read = SealLedger::suspended(fn (): ?array => $scope->boundValue('row'));

            return [KeyMarks::withoutMark($read ?? [])];
        }, unsealedRead: static fn (): string => 'develop'));

        expect($result)->toBe('develop')
            ->and(SealLedger::stats()['minted'])->toBe(6);
    });

    it('registers a re-read\'s re-mints in the failed unit\'s parent, which must deliver them', function (bool $parentCarries) {
        $template = null;
        $result = SealLedger::publishing(function () use (&$template, $parentCarries) {
            return sealUnit(function () use (&$template, $parentCarries): array {
                [$scope] = sealTemplatedScope();
                $inner = sealUnit(
                    function (): array {
                        registeredSeal();

                        return [];
                    },
                    unsealedRead: static fn (): array => [$scope->boundValue('row')],
                    kind: 'inner',
                );

                return $parentCarries ? $inner : [];
            }, unsealedRead: static fn (): string => 'develop', kind: 'outer');
        });

        expect($result === 'develop')->toBe(! $parentCarries)
            // A parent that drops them reads twice more, with joins refused and at its floor, as the inner falls back.
            ->and(SealLedger::stats()['fallbacks'])->toBe($parentCarries ? ['inner' => 1] : ['inner' => 3, 'outer' => 1]);
    })->with(['the parent carries them' => [true], 'the parent drops them' => [false]]);

    it('retires nothing where a closure captures a template, so the claim it captured stands', function (bool $bindsPassed) {
        $result = SealLedger::publishing(fn () => sealUnit(function () use ($bindsPassed): array {
            $scope = new AnalysisScope(new ReflectionClass(HelperParameterKindsResource::class), Post::class);
            $value = sealedValue([registeredSeal()]);

            if ($bindsPassed) {
                resolve(ParameterBinder::class)->bindPassed(['row' => [
                    'model' => null, 'classes' => null, 'elementModel' => null, 'value' => $value, 'unsaved' => false,
                    'refines' => false, 'declaredOnly' => false, 'guard' => null,
                ]], $scope);
            } else {
                $outer = new AnalysisScope(new ReflectionClass(HelperParameterKindsResource::class), Post::class);
                $outer->bindValue('row', $value, template: true);
                $scope->copyBindings(new Variable('row'), 'row', $outer->nameBindings());
            }

            return [];
        }, unsealedRead: static fn (): string => 'develop'));

        expect($result)->toBe($bindsPassed ? [] : 'develop');
    })->with(['a call binds it' => [true], 'a closure captures it' => [false]]);
});

// PR #192 round 2: a claim a merge() may void stays one where it is read again.
describe('an unproven claim', function () {
    it('stays unproven where it is re-minted, and a proven one stays proven', function (array $unproven, bool $holds) {
        SealLedger::unproven($unproven);
        $ids = SealLedger::publishing(static fn () => sealUnit(static fn (): array => SealLedger::remintAs([101, 102]) ?? []));

        expect($ids)->toHaveCount(1)->and(SealLedger::holdsUnproven($ids))->toBe($holds);
    })->with(['one of the group is' => [[102], true], 'none is' => [[103], false]]);

    it('is no part of the proven ids, and a reset forgets it', function () {
        SealLedger::unproven([101]);
        $proven = SealLedger::proven([101, 102]);
        SealLedger::reset();

        expect($proven)->toBe([102])->and(SealLedger::proven([101, 102]))->toBe([101, 102]);
    });

    it('re-mints nothing for no id', function () {
        expect(SealLedger::publishing(static fn () => sealUnit(static fn (): ?array => SealLedger::remintAs([]))))->toBe([]);
    });
});

describe('a failed unit\'s memo answers (NM1)', function () {
    it('evicts the answers its attempt stored, so the re-read raises their warnings again', function () {
        $runs = 0;
        $read = function () use (&$runs): array {
            resolve(AnalysisMemo::class)->remember('warns', function () use (&$runs): int {
                AnalysisWarnings::addOnce('S', 'from the answer');

                return ++$runs;
            });

            return [];
        };

        SealLedger::publishing(fn () => sealUnit(function () use ($read): array {
            $read();
            registeredSeal();

            return [];
        }, unsealedRead: $read));

        expect($runs)->toBe(4)
            ->and(AnalysisWarnings::all())->toBe([['subject' => 'S', 'message' => 'from the answer']]);
    });
});

describe('refused joins (J2)', function () {
    it('refuses joins in a unit that reads a value and in every unit below one, and nowhere else', function (array $kinds, bool $refused) {
        $seen = [];
        $read = function () use (&$seen): array {
            $seen = [SealLedger::joinsRefused(), SealLedger::joining()];

            return [];
        };
        $nested = array_reduce(
            array_reverse($kinds),
            static fn (Closure $inner, string $kind): Closure => static fn (): mixed => sealUnit($inner, kind: $kind),
            $read,
        );

        SealLedger::publishing($nested);

        expect($seen)->toBe([$refused, ! $refused]);
    })->with([
        'value' => [['value'], true],
        'method-value' => [['method-value'], true],
        'closure' => [['closure'], true],
        'subject' => [['subject'], false],
        'spread' => [['spread'], false],
        'merge' => [['merge'], false],
        'page' => [['page'], false],
        'method' => [['method'], false],
        'a subject below a value' => [['value', 'subject'], true],
        'a spread below a closure' => [['closure', 'spread'], true],
        'a method below a method-value' => [['method-value', 'method'], true],
        'a value below a subject' => [['subject', 'value'], true],
    ]);

    // M-4: the refusal lives on the frame stack, which a throw and a nested root put back.
    it('keeps the refusal of the unit around a unit that throws and around a nested publish root', function (string $outer, string $inner) {
        $seen = [];
        SealLedger::publishing(function () use ($outer, $inner, &$seen): array {
            return sealUnit(function () use ($inner, &$seen): array {
                try {
                    sealUnit(static fn (): never => throw new RuntimeException('boom'), kind: $inner);
                } catch (RuntimeException) {
                }

                $seen['after a throw'] = SealLedger::joinsRefused();
                $seen['in a nested root'] = SealLedger::publishing(
                    static fn (): bool => sealUnit(SealLedger::joinsRefused(...), static fn (): array => [], kind: 'subject'),
                );
                $seen['after a nested root'] = SealLedger::joinsRefused();

                return [];
            }, kind: $outer);
        });

        $refused = $outer === 'value';
        expect($seen)->toBe(['after a throw' => $refused, 'in a nested root' => false, 'after a nested root' => $refused]);
    })->with([
        'a subject throws inside a value' => ['value', 'subject'],
        'a value throws inside a subject' => ['subject', 'value'],
    ]);

    it('joins only while sealing', function () {
        $seen = ['outside' => SealLedger::joining()];

        SealLedger::publishing(function () use (&$seen): void {
            $seen['root'] = SealLedger::joining();
            sealUnit(function () use (&$seen): array {
                $seen['unit'] = SealLedger::joining();
                $seen['suspended'] = SealLedger::suspended(SealLedger::joining(...));
                $seen['unsealed'] = SealLedger::unsealed(SealLedger::joining(...));

                return [];
            }, kind: 'subject');
        });

        expect($seen)->toBe(['outside' => false, 'root' => false, 'unit' => true, 'suspended' => false, 'unsealed' => false]);
    });
});

describe('a refusal (J4, J5)', function () {
    it('makes its unit fall back, though a provisional read that raised it is thrown away', function () {
        $result = SealLedger::publishing(fn () => sealUnit(
            fn (): array => [DroppedUnionArms::provisional(SealLedger::refuse(...), static fn (): bool => false)],
            static fn (): array => [],
            static fn (): string => 'develop',
        ));

        expect($result)->toBe('develop')
            ->and(SealLedger::stats())->toMatchArray(['minted' => 3, 'registered' => 3, 'fallbacks' => ['test' => 1]]);
    });

    it('stands past every site that discards a read', function (Closure $discard) {
        $standing = null;
        $result = SealLedger::publishing(function () use ($discard, &$standing): array|string {
            return sealUnit(function () use ($discard, &$standing): array {
                $mark = SealLedger::mark();
                $discard($mark);
                $standing = SealLedger::since($mark);

                return [];
            }, unsealedRead: static fn (): string => 'develop');
        });

        // Each re-read raises the refusal again, the one at the floor as id 3.
        expect($standing)->toBe([3])
            ->and($result)->toBe('develop');
    })->with([
        'retire()' => [function (int $mark): void {
            SealLedger::refuse();
            SealLedger::retire(SealLedger::since($mark));
        }],
        'retireSince()' => [function (int $mark): void {
            SealLedger::refuse();
            SealLedger::retireSince($mark);
        }],
        'attempt()\'s decline' => [static fn (): mixed => SealLedger::attempt(SealLedger::refuse(...), static fn (): bool => false)],
        'a bound retire' => [function (int $mark): void {
            SealLedger::refuse();
            SealLedger::retire(SealLedger::since($mark), bound: true);
        }],
    ]);

    it('is cleared by its unit\'s fallback, so a later unit retires the id as any other', function () {
        $result = SealLedger::publishing(function (): array {
            $first = sealUnit(function (): array {
                SealLedger::refuse();

                return [];
            }, unsealedRead: static fn (): string => 'develop');
            $second = sealUnit(function (): array {
                SealLedger::register([1]);
                SealLedger::retire([1]);

                return [];
            }, unsealedRead: static fn (): string => 'develop');

            return [$first, $second];
        });

        expect($result)->toBe(['develop', []]);
    });

    it('ends with the root a unit\'s throw ends, so the next root retires the id as any other', function () {
        try {
            SealLedger::publishing(fn () => sealUnit(function (): never {
                SealLedger::refuse();

                throw new RuntimeException('boom');
            }));
        } catch (RuntimeException) {
        }

        $result = SealLedger::publishing(fn () => sealUnit(function (): array {
            SealLedger::retire([registeredSeal()]);

            return [];
        }, unsealedRead: static fn (): string => 'develop'));

        expect($result)->toBe([]);
    });

    // A refusal outside every root is an orphan no publishing() sets aside, so only reset() clears it.
    it('is cleared by reset()', function () {
        SealLedger::throwsOnMisuse(false);
        SealLedger::refuse();
        $standing = SealLedger::refusals();
        SealLedger::reset();

        expect([$standing, SealLedger::refusals()])->toBe([1, 0]);
    });

    it('is set aside by a nested publish root and put back when it ends', function () {
        $standing = null;
        SealLedger::publishing(function () use (&$standing): array {
            return sealUnit(function () use (&$standing): array {
                $mark = SealLedger::mark();
                SealLedger::refuse();
                SealLedger::refuse();
                [$first, $second] = SealLedger::since($mark);

                SealLedger::publishing(static fn () => SealLedger::retire([$first]));
                SealLedger::retire([$second]);
                $standing = SealLedger::since($mark);

                return [];
            }, unsealedRead: static fn (): array => []);
        });

        expect($standing)->toBe([6])
            ->and(SealLedger::stats()['retired'])->toBe(6);
    });
});

describe('the cost guard', function () {
    it('allows each memo key a capped count of sealing computations per root, counted under the unit\'s kind', function () {
        $allowed = SealLedger::publishing(fn () => sealUnit(
            fn (): array => array_map(static fn (): bool => SealLedger::recompute('k'), range(0, SealLedger::RECOMPUTE_CAP)),
            kind: 'helper',
        ));
        $nextRoot = SealLedger::publishing(fn () => sealUnit(fn (): bool => SealLedger::recompute('k')));

        expect($allowed)->toBe([...array_fill(0, SealLedger::RECOMPUTE_CAP, true), false])
            ->and($nextRoot)->toBeTrue()
            ->and(SealLedger::stats())->toMatchArray([
                'recomputed' => ['helper' => SealLedger::RECOMPUTE_CAP, 'test' => 1],
                'capped' => 1,
            ]);
    });

    it('gives a root within another a budget of its own, and the outer what it had left, though the read throws', function () {
        $spend = static fn (int $times): array => array_map(
            static fn (): bool => SealLedger::recompute('k'),
            array_fill(0, $times, null),
        );

        $allowed = SealLedger::publishing(fn () => sealUnit(function () use ($spend): array {
            $spend(2);
            $throwing = static function () use ($spend): never {
                $spend(SealLedger::RECOMPUTE_CAP);

                throw new RuntimeException('unreadable');
            };

            expect(fn () => SealLedger::rooted($throwing))->toThrow(RuntimeException::class);

            return [
                SealLedger::rooted(fn (): array => $spend(SealLedger::RECOMPUTE_CAP + 1)),
                $spend(SealLedger::RECOMPUTE_CAP - 1),
            ];
        }, sealsOf: static fn (): array => []));

        expect($allowed)->toBe([
            [...array_fill(0, SealLedger::RECOMPUTE_CAP, true), false],
            [...array_fill(0, SealLedger::RECOMPUTE_CAP - 2, true), false],
        ])->and(SealLedger::rooted(SealLedger::root(...)))->toBe(0);
    });

    // A page's root spans its render calls, each of which may spend the cap; a root opened in it is not that page's.
    it('caps a root by the parts it spans, and a root opened within it by itself, though that one throws', function () {
        // How many of so many sealing computations of one key the root under way allows.
        $spend = static fn (int $times): int => count(array_filter(array_map(
            static fn (): bool => SealLedger::recompute('k'),
            array_fill(0, $times, null),
        )));
        $throwing = static function () use ($spend): never {
            throw new RuntimeException((string) $spend(100));
        };
        $cap = SealLedger::RECOMPUTE_CAP;

        $allowed = SealLedger::publishing(static fn (): array => [
            SealLedger::rooted(static function () use ($spend, $throwing, $cap): array {
                $spend(1);
                expect(static fn () => SealLedger::publishing($throwing))->toThrow(RuntimeException::class, (string) $cap);

                return [
                    SealLedger::publishing(static fn (): int => $spend(100)),
                    SealLedger::rooted(static fn (): int => $spend(100)),
                    $spend(100),
                ];
            }, 3),
            SealLedger::rooted(static fn (): int => $spend(100), 0),
            $spend(100),
        ]);

        expect($allowed)->toBe([[$cap, $cap, 3 * $cap - 1], $cap, $cap]);
    });

    // Past the cap a helper reads with no claim, and so does what holds it, which the memo would replay to a next root.
    it('replays no answer that holds a read past the cap, and each other', function (int $reads, bool $nested) {
        $memo = resolve(AnalysisMemo::class);
        $claims = static function (): array {
            SealLedger::noteSealable();
            $seals = SealLedger::sealing() ? [SealLedger::seal()] : [];
            SealLedger::register($seals);

            return KeyMarks::onValue(['type' => '{ a: number }', 'optional' => false], true, $seals);
        };
        $holder = static fn (): array => $memo->remember('holder', static fn (): array => $memo->remember('helper', $claims));
        $runs = 0;
        $unclaiming = static function () use (&$runs): int {
            return ++$runs;
        };
        $first = static fn (): array => sealUnit(static fn (): array => [
            $memo->remember('unclaiming', $unclaiming),
            array_map(static fn (): array => $memo->remember('helper', $claims), range(1, $reads)),
            $holder(),
        ], sealsOf: static fn (array $read): array => sealsListed([$read[1], $read[2]]));
        $next = static fn (): array => sealUnit(
            static fn (): array => [$memo->remember('unclaiming', $unclaiming), $holder()],
            sealsOf: static fn (array $read): array => sealsListed([$read[1]]),
        );

        [$before, $after] = $nested
            ? SealLedger::publishing(static fn (): array => [SealLedger::publishing($first), SealLedger::publishing($next)])
            : [SealLedger::publishing($first), SealLedger::publishing($next)];

        expect(KeyMarks::sealsIn($before[2]))->toHaveCount($reads < SealLedger::RECOMPUTE_CAP ? 1 : 0)
            ->and(KeyMarks::sealsIn($after[1]))->toHaveCount(1)
            ->and($runs)->toBe(1);
    })->with([
        'at the cap' => [SealLedger::RECOMPUTE_CAP - 1],
        'past it' => [SealLedger::RECOMPUTE_CAP],
    ])->with(['one root after another' => [false], 'two roots within one' => [true]]);
});

describe('a walk\'s export (C1)', function () {
    it('registers each seal the walk holds, and exports it on a complete mark', function () {
        [$result, $host] = sealExported('$m = ["a" => 1]; $m["k"] = 2; return $m;');

        expect($host->minted)->toBe([1])
            ->and($result)->toBeInstanceOf(MethodAnalysis::class)
            ->and(KeyMarks::seals($result))->toBe([1])
            ->and(SealLedger::stats())->toMatchArray(['registered' => 1, 'delivered' => 1, 'passes' => ['test' => 1]]);
    });

    it('registers a held seal but exports none on an incomplete mark, so the unit falls back', function () {
        [$result, $host] = sealExported('$m = ["a" => 1]; $m["k"] = 2; $m[$this->kind] = 3; return $m;');

        expect($host->minted)->toBe([1, 2, 3])
            ->and($result)->toBe('develop')
            ->and(SealLedger::stats())->toMatchArray(['registered' => 3, 'fallbacks' => ['test' => 1], 'joinless' => []]);
    });

    it('never registers a seal a later write drops without naming the variable', function () {
        [$result] = sealExported('$m = ["a" => 1]; $m["k"] = 2; $m["k"] = 3; return $m;');

        expect($result)->toBeInstanceOf(MethodAnalysis::class)
            ->and(SealLedger::stats())->toMatchArray(['minted' => 2, 'registered' => 1, 'delivered' => 1]);
    });

    it('registers a seal a dropping write may have read on, which no mark then carries', function () {
        [$result] = sealExported('$m = ["a" => 1]; $m["k"] = 2; $m["k"] = $m["k"] + 1; return $m;');

        expect($result)->toBe('develop')
            ->and(SealLedger::stats()['registered'])->toBe(6);
    });

    // The walk keeps what a path holds where it leaves early, so a seal only a `break` path holds still stands.
    it('registers a seal only a path that leaves a switch early holds', function () {
        [$result] = sealExported('$m = ["a" => 1]; $m["k"] = 2; switch ($this->kind) { case "x": break; default: $m = ["x" => 1]; } return $m;');

        expect(SealLedger::stats()['registered'])->toBe(3)
            ->and($result)->toBe('develop');
    });
});

describe('a cache outside the memo (G2)', function () {
    it('keeps a warning a class type override raised behind its cache where a unit falls back', function () {
        $read = static fn (): ?array => ClassTypeOverride::resolve(Spark::class);

        $result = SealLedger::publishing(fn () => sealUnit(function () use ($read): array {
            $read();
            registeredSeal();

            return [];
        }, unsealedRead: function () use ($read): string {
            $read();

            return 'develop';
        }));

        expect($result)->toBe('develop')
            ->and(array_column(AnalysisWarnings::all(), 'subject'))->toBe([Spark::class]);
    });

    it('keeps a warning a model\'s cached inspection or context raised where a unit falls back', function (Closure $read, string $model) {
        $result = SealLedger::publishing(fn () => sealUnit(function () use ($read): array {
            $read();
            registeredSeal();

            return [];
        }, unsealedRead: function () use ($read): string {
            $read();

            return 'develop';
        }));

        expect($result)->toBe('develop')
            ->and(array_column(AnalysisWarnings::all(), 'subject'))->toBe([$model]);
    })->with([
        'its inspection' => [static fn (): mixed => resolve(ModelAttributeResolver::class)->inspect(UnreadableRelationTrail::class), UnreadableRelationTrail::class],
        'its relations alone' => [static fn (): mixed => resolve(ModelAttributeResolver::class)->keyTsType(UnreadableRelationTrail::class), UnreadableRelationTrail::class],
        'its missing table' => [static fn (): mixed => resolve(ModelAttributeResolver::class)->resolveAttribute(MissingTableModel::class, 'anything'), MissingTableModel::class],
    ]);

    // M-A (P5): the re-read raises the plain warnings again but not the cached one, which goes back where it stood.
    it('prints a durable warning a fallen-back unit raised between two plain ones in develop\'s order', function () {
        $raised = false;
        $read = function () use (&$raised): string {
            AnalysisWarnings::addOnce('S', 'plain one');

            if (! $raised) {
                AnalysisWarnings::durable(static fn () => AnalysisWarnings::addOnce('S', 'durable'));
                $raised = true;
            }

            AnalysisWarnings::addOnce('S', 'plain two');

            return 'develop';
        };

        SealLedger::publishing(fn () => sealUnit(function () use ($read): array {
            $read();
            registeredSeal();

            return [];
        }, unsealedRead: $read));

        expect(array_column(AnalysisWarnings::all(), 'message'))->toBe(['plain one', 'durable', 'plain two']);
    });

    it('keeps a durable warning first where the re-read raises nothing it followed', function () {
        $raised = false;
        $read = function () use (&$raised): string {
            if (! $raised) {
                AnalysisWarnings::durable(static fn () => AnalysisWarnings::addOnce('S', 'durable'));
                $raised = true;
            }

            AnalysisWarnings::addOnce('S', 'plain');

            return 'develop';
        };

        SealLedger::publishing(fn () => sealUnit(function () use ($read): array {
            $read();
            registeredSeal();

            return [];
        }, unsealedRead: $read));

        expect(array_column(AnalysisWarnings::all(), 'message'))->toBe(['durable', 'plain']);
    });

    it('marks a walk that reads a cached override alike on the miss and on the hit', function () {
        $host = new SealExportHost(new ReflectionClass(SealLedgerResource::class));
        $body = '$m = ["a" => 1]; $m["s"] = new \\'.Spark::class.'(); return $m;';

        $miss = $host->walkReturned($body);
        $hit = $host->walkReturned($body);

        expect(KeyMarks::ofAnalysis($hit))->toBe(KeyMarks::ofAnalysis($miss))
            ->and(KeyMarks::complete($miss))->toBeTrue()
            ->and(array_column(AnalysisWarnings::all(), 'subject'))->toBe([Spark::class]);
    });

    // A generation that only hits the cache must still name the helper's file, or editing it leaves the types stale.
    it('records a called helper\'s file on each recorded scan of a body, cached or not', function (bool $scannedUnrecorded) {
        require_once dirname(__DIR__, 2).'/Fixtures/Stubs/ByReferenceHelperFunction.php.stub';
        $helper = 'AbeTwoThree\\LaravelTsPublish\\Tests\\Fixtures\\Stubs\\byReferenceHelper';
        $body = new AstParser()->parseSource('<?php $v = 1; \\'.$helper.'($v);');
        $recordedScan = static function () use ($body): array {
            DependencyRecorder::start();

            try {
                VariableWrites::of($body);

                return DependencyRecorder::paths();
            } finally {
                DependencyRecorder::stop();
            }
        };

        if ($scannedUnrecorded) {
            VariableWrites::of($body);
        }

        $file = (string) new ReflectionFunction($helper)->getFileName();

        expect($recordedScan())->toBe([$file])
            ->and($recordedScan())->toBe([$file]);
    })->with([
        'first scanned while recording' => [false],
        'first scanned unrecorded' => [true],
    ]);
});

describe('a written templated parameter (C-A)', function () {
    // Re-mint, then strip: the helper's read registers a fresh id no carrier delivers, so its unit reads as develop.
    it('falls back where a helper writes the parameter it reads', function (string $helper) {
        $host = new SealExportHost(new ReflectionClass(SealLedgerResource::class));
        $host->mintsFor = 'row';
        $body = "\$row = []; \$row['id'] = 1; \$row['b'] = 2; \$m = \$this->{$helper}(\$row); return \$m;";

        SealLedger::publishing(fn () => sealUnit(
            fn (): MethodAnalysis => $host->walkReturned($body),
            KeyMarks::sealsIn(...),
            static fn (): string => 'develop',
        ));

        expect(SealLedger::stats()['fallbacks'])->toHaveKey('spread')
            ->and(SealLedger::stats()['passes'])->not->toHaveKey('spread');
    })->with(['vKey', 'vLiteral', 'vBefore', 'vOffset']);

    it('passes where a helper returns the parameter it never writes', function (string $helper) {
        $host = new SealExportHost(new ReflectionClass(SealLedgerResource::class));
        $host->mintsFor = 'row';
        $body = "\$row = []; \$row['id'] = 1; \$row['b'] = 2; \$m = \$this->{$helper}(\$row); return \$m;";

        SealLedger::publishing(fn () => sealUnit(
            fn (): MethodAnalysis => $host->walkReturned($body),
            KeyMarks::sealsIn(...),
            static fn (): string => 'develop',
        ));

        expect(SealLedger::stats()['passes'])->toHaveKey('spread')
            ->and(SealLedger::stats()['fallbacks'])->not->toHaveKey('spread');
    })->with(['rNoWrite', 'vLiteralNoWrite']);
});

describe('the page unit (C-B)', function () {
    // The render join and the rewrites after it may drop a claim the branches carried, so the unit checks past them.
    it('falls back where the render join drops the props\' seal', function () {
        $pages = new SealedPagesAnalyzer;
        $data = SealLedger::publishing(fn (): ?array => $pages->action(PropsLocalController::class, 'late'));

        expect(SealLedger::stats())->toMatchArray(['fallbacks' => ['page' => 1], 'passes' => []])
            ->and($data['pageType'] ?? null)->toBe('Inertia.SharedData & { heading: string }');
    });

    // J3: each render is an own `return`'s value and each branch complete, so the join carries both seals.
    it('passes where two renders of one component are returned', function () {
        $pages = new SealedPagesAnalyzer;
        $data = SealLedger::publishing(fn (): ?array => $pages->action(InertiaPropsWalkController::class, 'blockBuilt'));

        expect(SealLedger::stats())->toMatchArray(['fallbacks' => [], 'passes' => ['part' => 1, 'page' => 1], 'delivered' => 1])
            ->and($data['pageType'] ?? null)->toBe('Inertia.SharedData & { heading: string, total?: number }');
    });

    it('passes where one render\'s props arrive with their seal', function () {
        $pages = new SealedPagesAnalyzer;
        SealLedger::publishing(fn (): ?array => $pages->action(InertiaPropsWalkController::class, 'plusOperator'));

        expect(SealLedger::stats())->toMatchArray(['fallbacks' => [], 'passes' => ['part' => 2, 'page' => 1], 'delivered' => 1]);
    });

    // An app's override keeps the released signature, so it hands seals over only by calling the parent.
    it('passes an app\'s six-parameter buildPageData() override only where it calls the parent', function (bool $skipsParent, array $stats, int $builds) {
        $pages = new SixParameterPageDataAnalyzer;
        $pages->sealsProps = true;
        $pages->skipsParent = $skipsParent;
        SealLedger::publishing(fn (): ?array => $pages->analyze(['uses' => InertiaPropsWalkController::class.'@plusOperator']));

        expect(SealLedger::stats())->toMatchArray($stats)
            ->and($pages->built)->toHaveCount($builds)
            ->and(AnalysisWarnings::all())->toBe([]);
    })->with([
        'through the parent' => [false, ['fallbacks' => [], 'passes' => ['part' => 2, 'page' => 1], 'delivered' => 1], 1],
        'without the parent' => [true, ['fallbacks' => ['page' => 1], 'joinless' => [], 'passes' => ['part' => 6]], 4],
    ]);

    // An override that collects without the parent proves nothing, whatever an earlier read of the analyzer proved.
    it('vouches only for branches the collector built in the read under way', function () {
        $pages = new class extends InertiaPageAnalyzer
        {
            public bool $skipsParent = false;

            /**
             * The action's props analyses, read without the parent's proof and sealed where asked.
             *
             * @return array<string, list<ResourceAnalysis>>
             */
            protected function collectComponentBranches(
                MethodContext $context,
                ResourceAstAnalyzer $analyzer,
                AnalysisScope $scope,
            ): array {
                if (! $this->skipsParent) {
                    return parent::collectComponentBranches($context, $analyzer, $scope);
                }

                $branches = [];
                $seal = SealLedger::sealing() ? SealLedger::seal() : null;

                foreach (resolve(InertiaRenderLocator::class)->findRenderCalls($context->method) as $call) {
                    if ($call->nameArg instanceof String_) {
                        foreach ($this->analyzeProps($call->propsArg, $context, $analyzer, $scope) as $analysis) {
                            $seal === null || KeyMarks::onAnalysis($analysis, true, [$seal]);
                            $branches[$call->nameArg->value][] = $analysis;
                        }
                    }
                }

                $seal === null || SealLedger::register([$seal]);

                return $branches;
            }
        };
        $uses = ['uses' => InertiaPropsWalkController::class.'@plusOperator'];

        SealLedger::publishing(fn (): ?array => $pages->analyze($uses));
        $pages->skipsParent = true;
        SealLedger::publishing(fn (): ?array => $pages->analyze($uses));

        expect(SealLedger::stats())->toMatchArray(['fallbacks' => ['page' => 1], 'passes' => ['part' => 8, 'page' => 1]])
            ->and(AnalysisWarnings::all())->toBe([]);
    });
});

describe('warning order (I-A)', function () {
    // A unit raises each warning where develop raises it, so a drop warning keeps its place among the direct ones.
    // Under the gap gate develop raises the drop last, so each row carries that order too.
    it('prints a unit\'s drop and direct warnings in the order develop raises them', function (string $resource, array $order, array $gapOrder) {
        SealLedger::publishing(static fn () => new ResourceAstAnalyzer(new ReflectionClass($resource), null)->analyze());

        expect(array_map(
            static fn (array $warning): string => str_contains($warning['message'], 'leaves out') ? 'drop' : 'callable',
            AnalysisWarnings::all(),
        ))->toBe(ReturnMembers::$typesEveryKey ? $gapOrder : $order);
    })->with([
        'a drop warning first' => [SealLedgerDropFirstResource::class, ['drop', 'callable'], ['callable', 'drop']],
        'a direct warning first' => [
            SealLedgerDirectFirstResource::class,
            ['callable', 'drop', 'callable'],
            ['callable', 'callable', 'drop'],
        ],
    ]);
});
