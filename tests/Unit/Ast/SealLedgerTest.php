<?php

declare(strict_types=1);

use AbeTwoThree\LaravelTsPublish\Analyzers\Inertia\InertiaPageAnalyzer;
use AbeTwoThree\LaravelTsPublish\Analyzers\ResourceAnalysis;
use AbeTwoThree\LaravelTsPublish\Analyzers\ResourceAstAnalyzer;
use AbeTwoThree\LaravelTsPublish\Ast\Analysis\AnalysisMemo;
use AbeTwoThree\LaravelTsPublish\Ast\Analysis\AnalysisScope;
use AbeTwoThree\LaravelTsPublish\Ast\Analysis\DroppedUnionArms;
use AbeTwoThree\LaravelTsPublish\Ast\Analysis\MethodAnalysis;
use AbeTwoThree\LaravelTsPublish\Ast\Analysis\SealLedger;
use AbeTwoThree\LaravelTsPublish\Ast\Arrays\Build\ArrayWalk;
use AbeTwoThree\LaravelTsPublish\Ast\Arrays\Read\KeyMarks;
use AbeTwoThree\LaravelTsPublish\Ast\Calls\ParameterBinder;
use AbeTwoThree\LaravelTsPublish\Ast\Composition\ReturnShape\ReturnMembers;
use AbeTwoThree\LaravelTsPublish\Ast\Parsing\AstParser;
use AbeTwoThree\LaravelTsPublish\Ast\Parsing\MethodContext;
use AbeTwoThree\LaravelTsPublish\ModelAttributeResolver;
use AbeTwoThree\LaravelTsPublish\Support\AnalysisWarnings;
use AbeTwoThree\LaravelTsPublish\Support\ClassTypeOverride;
use AbeTwoThree\LaravelTsPublish\Tests\Fixtures\Http\Controllers\PropsLocalController;
use AbeTwoThree\LaravelTsPublish\Tests\Fixtures\Http\Resources\HelperParameterKindsResource;
use AbeTwoThree\LaravelTsPublish\Tests\Fixtures\Models\MissingTableModel;
use AbeTwoThree\LaravelTsPublish\Tests\Fixtures\Models\UnreadableRelationTrail;
use Illuminate\Http\Resources\Json\JsonResource;
use PhpParser\Node\Expr\ArrayDimFetch;
use PhpParser\Node\Expr\Assign;
use PhpParser\Node\Expr\Variable;
use PhpParser\Node\Scalar\String_;
use PhpParser\Node\Stmt\Expression;
use Workbench\App\Http\Controllers\InertiaPropsWalkController;
use Workbench\App\Models\Post;
use Workbench\App\Packages\Ui\Spark;

/**
 * The resource each walked body runs on.
 */
class SealLedgerResource extends JsonResource
{
    /** @var list<bool> */
    protected array $rows = [];

    protected string $kind = 'x';

    /**
     * Writes a key into its parameter, then wraps the parameter.
     *
     * @param  array<string, mixed>  $row
     * @return array<string, mixed>
     */
    protected function vKey(array $row): array
    {
        $row['kind'] = 'user';
        $out = [];
        $out['data'] = $row;

        return $out;
    }

    /**
     * Writes a key into its parameter, then returns it inside a literal.
     *
     * @param  array<string, mixed>  $row
     * @return array<string, mixed>
     */
    protected function vLiteral(array $row): array
    {
        $row['kind'] = 'user';

        return ['data' => $row];
    }

    /**
     * Copies its parameter before writing a key into it.
     *
     * @param  array<string, mixed>  $row
     * @return array<string, mixed>
     */
    protected function vBefore(array $row): array
    {
        $copy = $row;
        $row['kind'] = 'user';

        return ['data' => $copy];
    }

    /**
     * Reads one key of its parameter, then writes another.
     *
     * @param  array<string, mixed>  $row
     * @return array<string, mixed>
     */
    protected function vOffset(array $row): array
    {
        $b = $row['b'];
        $row['kind'] = 'user';

        return ['b' => $b];
    }

    /**
     * Returns its parameter as it came.
     *
     * @param  array<string, mixed>  $row
     * @return array<string, mixed>
     */
    protected function rNoWrite(array $row): array
    {
        return $row;
    }

    /**
     * Returns its parameter under a key of a literal, never writing it.
     *
     * @param  array<string, mixed>  $row
     * @return array<string, mixed>
     */
    protected function vLiteralNoWrite(array $row): array
    {
        return ['data' => $row];
    }
}

/**
 * An analyzer that mints a seal past each top-level `$<mintsFor>['…'] = …;` while sealing, as a fill on a lacking key
 * would.
 */
final class SealExportHost extends ResourceAstAnalyzer
{
    /** The variable whose key writes mint. */
    public string $mintsFor = 'm';

    /** @var list<int> */
    public array $minted = [];

    /**
     * The analysis the walk of `$m` over a body returns.
     */
    public function walkReturned(string $body): MethodAnalysis
    {
        $stmts = resolve(AstParser::class)->parseSource('<?php '.$body);
        $this->seedVarBindings(null, $stmts);

        return $this->resolveVariableReturnAnalysis($stmts, 'm');
    }

    /**
     * Mint a seal tied to the key each top-level key write of `$m` names, while sealing.
     */
    protected function collectVariableArrayAssignments(
        array $stmts,
        string $varName,
        bool $isConditional,
        ArrayWalk $walk,
        bool $topLevel = true,
        bool $nested = false,
    ): void {
        if ($nested || $varName !== $this->mintsFor) {
            parent::collectVariableArrayAssignments($stmts, $varName, $isConditional, $walk, $topLevel, $nested);

            return;
        }

        foreach ($stmts as $stmt) {
            parent::collectVariableArrayAssignments([$stmt], $varName, $isConditional, $walk, $topLevel, $nested);

            if (! SealLedger::sealing() || ! $stmt instanceof Expression || ! $stmt->expr instanceof Assign
                || ! $stmt->expr->var instanceof ArrayDimFetch || ! $stmt->expr->var->dim instanceof String_) {
                continue;
            }

            $key = $stmt->expr->var->dim->value;
            $seal = SealLedger::seal();
            $this->minted[] = $seal;
            (function () use ($seal, $key): void {
                $this->provenance = $this->provenance->sealed($seal, $key, false);
            })->call($walk);
        }
    }
}

/**
 * A page analyzer whose props analyses each carry a test seal while sealing, as T3's sealed props will.
 *
 * @phpstan-import-type InertiaPageData from InertiaPageAnalyzer
 */
final class SealedPagesAnalyzer extends InertiaPageAnalyzer
{
    /**
     * The page data one action publishes.
     *
     * @param  class-string  $controller
     * @return InertiaPageData|null
     */
    public function action(string $controller, string $method): ?array
    {
        return $this->analyzeAction($controller, $method);
    }

    /**
     * The action's props analyses, each stamped complete with one seal registered in the unit under way.
     *
     * @return array<string, list<ResourceAnalysis>>
     */
    protected function collectComponentBranches(MethodContext $context, ResourceAstAnalyzer $analyzer, AnalysisScope $scope): array
    {
        $branches = parent::collectComponentBranches($context, $analyzer, $scope);

        if (! SealLedger::sealing()) {
            return $branches;
        }

        $seal = registeredSeal();

        foreach ($branches as $analyses) {
            foreach ($analyses as $analysis) {
                KeyMarks::onAnalysis($analysis, true, [$seal]);
            }
        }

        return $branches;
    }
}

/**
 * A drop warning, then a direct one, in one subject read.
 */
class SealLedgerDropFirstResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray($request): array
    {
        return [
            'a' => $this->resource ? cache('u') : 'x',
            'b' => $this->label(...),
        ];
    }

    /**
     * A label a first-class callable names.
     */
    public function label(): string
    {
        return 'x';
    }
}

/**
 * A direct warning, then a drop warning, then another direct one, in one subject read.
 */
class SealLedgerDirectFirstResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray($request): array
    {
        return [
            'b' => $this->label(...),
            'a' => $this->resource ? cache('u') : 'x',
            'c' => $this->other(...),
        ];
    }

    /**
     * A label a first-class callable names.
     */
    public function label(): string
    {
        return 'x';
    }

    /**
     * Another label a first-class callable names.
     */
    public function other(): string
    {
        return 'y';
    }
}

/**
 * Run a read as one unit of a publish root, its result checked for the seals listed by $sealsOf.
 *
 * @template T
 *
 * @param  Closure(): T  $read
 * @param  (Closure(T): list<int>)|null  $sealsOf  each id the result carries; the result read as a list if null
 * @param  (Closure(): T)|null  $unsealedRead  the read again, by default
 * @return T
 */
function sealUnit(Closure $read, ?Closure $sealsOf = null, ?Closure $unsealedRead = null, string $kind = 'test'): mixed
{
    return SealLedger::unit($kind, $read, $sealsOf ?? sealsListed(...), $unsealedRead ?? $read);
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
            ->and(SealLedger::stats())->toMatchArray(['registered' => 1, 'retired' => 1, 'fallbacks' => ['test' => 1], 'passes' => []]);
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

    it('hands the ids an inner unit delivered to the unit around it, which must deliver them too', function (bool $outerCarries) {
        $result = SealLedger::publishing(fn () => sealUnit(function () use ($outerCarries): array {
            $inner = sealUnit(registeredSeal(...));

            return $outerCarries ? [$inner] : [];
        }, unsealedRead: static fn (): string => 'develop', kind: 'outer'));

        expect($result)->toBe($outerCarries ? [1] : 'develop')
            ->and(SealLedger::stats()['passes'])->toBe($outerCarries ? ['test' => 1, 'outer' => 1] : ['test' => 1])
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

        expect($seen)->toBe([1, [2], [3]])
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

        expect($seen)->toBe([[2], [3]])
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
});

describe('re-mints (NH2)', function () {
    it('re-mints a templated read under suspended(), so a consumer that drops the mark fails its unit', function () {
        $result = SealLedger::publishing(fn () => sealUnit(function (): array {
            [$scope] = sealTemplatedScope();
            $read = SealLedger::suspended(fn (): ?array => $scope->boundValue('row'));

            return [KeyMarks::withoutMark($read ?? [])];
        }, unsealedRead: static fn (): string => 'develop'));

        expect($result)->toBe('develop')
            ->and(SealLedger::stats()['minted'])->toBe(2);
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
            ->and(SealLedger::stats()['fallbacks'])->toBe($parentCarries ? ['inner' => 1] : ['inner' => 1, 'outer' => 1]);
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

        expect($runs)->toBe(2)
            ->and(AnalysisWarnings::all())->toBe([['subject' => 'S', 'message' => 'from the answer']]);
    });
});

describe('the cost guard', function () {
    it('allows each memo key eight sealing computations per root, counted under the unit\'s kind', function () {
        $allowed = SealLedger::publishing(fn () => sealUnit(
            fn (): array => array_map(static fn (): bool => SealLedger::recompute('k'), range(1, 9)),
            kind: 'helper',
        ));
        $nextRoot = SealLedger::publishing(fn () => sealUnit(fn (): bool => SealLedger::recompute('k')));

        expect($allowed)->toBe([...array_fill(0, 8, true), false])
            ->and($nextRoot)->toBeTrue()
            ->and(SealLedger::stats())->toMatchArray(['recomputed' => ['helper' => 8, 'test' => 1], 'capped' => 1]);
    });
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

        expect($host->minted)->toBe([1])
            ->and($result)->toBe('develop')
            ->and(SealLedger::stats())->toMatchArray(['registered' => 1, 'fallbacks' => ['test' => 1]]);
    });

    it('never registers a seal a later write drops without naming the variable', function () {
        [$result] = sealExported('$m = ["a" => 1]; $m["k"] = 2; $m["k"] = 3; return $m;');

        expect($result)->toBeInstanceOf(MethodAnalysis::class)
            ->and(SealLedger::stats())->toMatchArray(['minted' => 2, 'registered' => 1, 'delivered' => 1]);
    });

    it('registers a seal a dropping write may have read on, which no mark then carries', function () {
        [$result] = sealExported('$m = ["a" => 1]; $m["k"] = 2; $m["k"] = $m["k"] + 1; return $m;');

        expect($result)->toBe('develop')
            ->and(SealLedger::stats()['registered'])->toBe(2);
    });

    // The walk keeps what a path holds where it leaves early, so a seal only a `break` path holds still stands.
    it('registers a seal only a path that leaves a switch early holds', function () {
        [$result] = sealExported('$m = ["a" => 1]; $m["k"] = 2; switch ($this->kind) { case "x": break; default: $m = ["x" => 1]; } return $m;');

        expect(SealLedger::stats()['registered'])->toBe(1)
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

    // M-A (P5): the re-read raises the plain warnings again but not the cached one, which goes back where it was raised.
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

        expect(SealLedger::stats())->toMatchArray(['fallbacks' => [], 'passes' => ['page' => 1], 'delivered' => 1])
            ->and($data['pageType'] ?? null)->toBe('Inertia.SharedData & { heading: string, total?: number }');
    });

    it('passes where one render\'s props arrive with their seal', function () {
        $pages = new SealedPagesAnalyzer;
        SealLedger::publishing(fn (): ?array => $pages->action(InertiaPropsWalkController::class, 'plusOperator'));

        expect(SealLedger::stats())->toMatchArray(['fallbacks' => [], 'passes' => ['page' => 1], 'delivered' => 1]);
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
