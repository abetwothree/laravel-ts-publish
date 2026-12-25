<?php

declare(strict_types=1);

use AbeTwoThree\LaravelTsPublish\Analyzers\ResourceAnalysis;
use AbeTwoThree\LaravelTsPublish\Analyzers\ResourceAstAnalyzer;
use AbeTwoThree\LaravelTsPublish\Ast\Analysis\AnalysisScope;
use AbeTwoThree\LaravelTsPublish\Ast\Analysis\MethodAnalysis;
use AbeTwoThree\LaravelTsPublish\Ast\Analysis\SealLedger;
use AbeTwoThree\LaravelTsPublish\Ast\Arrays\Read\ArmJoin;
use AbeTwoThree\LaravelTsPublish\Ast\Arrays\Read\BaseForm;
use AbeTwoThree\LaravelTsPublish\Ast\Arrays\Read\KeyMarks;
use AbeTwoThree\LaravelTsPublish\Ast\Arrays\Shape\KeyMark;
use AbeTwoThree\LaravelTsPublish\Ast\Arrays\Shape\MergeHold;
use AbeTwoThree\LaravelTsPublish\Ast\Parsing\AstParser;
use AbeTwoThree\LaravelTsPublish\Ast\Parsing\BranchArms;
use AbeTwoThree\LaravelTsPublish\Support\AnalysisWarnings;
use AbeTwoThree\LaravelTsPublish\Tests\Fixtures\Http\Resources\JoinedWhenLooseDefaultResource;
use AbeTwoThree\LaravelTsPublish\Tests\Fixtures\Http\Resources\JoinFloor\JoinArmFormsResource;
use AbeTwoThree\LaravelTsPublish\Tests\Fixtures\Http\Resources\JoinFloor\ReturnedMergeTernaryArmResource;
use AbeTwoThree\LaravelTsPublish\Tests\Fixtures\Http\Resources\JoinFloor\ReturnedMergeWhenHelperResource;
use AbeTwoThree\LaravelTsPublish\Tests\Fixtures\Http\Resources\JoinFloor\ReturnedMergeWhenLocalResource;
use AbeTwoThree\LaravelTsPublish\Tests\Fixtures\ValueObjects\GapFillBox;
use AbeTwoThree\LaravelTsPublish\Transformers\ResourceTransformer;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use PhpParser\Node;
use PhpParser\Node\Expr;
use PhpParser\Node\Expr\MethodCall;
use PhpParser\Node\Expr\Variable;
use PhpParser\Node\Identifier;
use PhpParser\Node\Stmt\Expression;
use PhpParser\NodeTraverser;
use PhpParser\NodeVisitorAbstract;
use PhpParser\PrettyPrinter\Standard;
use Workbench\App\Http\Resources\CommentResource;
use Workbench\App\Http\Resources\PostResource;
use Workbench\App\Http\Resources\Spreads\BaseFormsSpreadResource;
use Workbench\App\Http\Resources\UserResource;
use Workbench\App\Models\Post;
use Workbench\Crm\Models\Deal;

beforeEach(function () {
    SealLedger::reset();
    AnalysisWarnings::reset();
});

/**
 * An expression parsed from source, each `$walked` read as the name a walk of `$d` reads `$d` under.
 */
function armJoinExpr(string $source): Expr
{
    $statement = resolve(AstParser::class)->parseSource('<?php '.$source.';')[0];
    $renamed = new NodeTraverser(new class extends NodeVisitorAbstract
    {
        /**
         * Rename `$walked` to the alias a walk of `$d` reads its own variable by.
         */
        public function leaveNode(Node $node): ?Node
        {
            return $node instanceof Variable && $node->name === 'walked' ? new Variable(AnalysisScope::walkAlias('d')) : null;
        }
    })->traverse([$statement])[0];

    return $renamed instanceof Expression ? $renamed->expr : throw new LogicException('An expression statement.');
}

/**
 * A scope on PostResource with the locals named under way: `reading:d` as a local read, `resolving:d` as a key walk.
 *
 * @param  list<string>  $underWay
 */
function armJoinScope(array $underWay = []): AnalysisScope
{
    $scope = new AnalysisScope(new ReflectionClass(PostResource::class));

    foreach ($underWay as $entry) {
        [$how, $name] = explode(':', $entry);

        if ($how === 'reading') {
            $scope->readingLocals[$name] = true;
        } else {
            $scope->resolvingLocalVars[$name] = true;
        }
    }

    return $scope;
}

/**
 * The host's answer to whether it reads a local or an own helper arm as a base: every one but `$unread` and
 * `$this->unread()`.
 *
 * @return Closure(Expr): bool
 */
function armJoinReadsBase(): Closure
{
    return static fn (Expr $arm): bool => ! ($arm instanceof Variable && $arm->name === 'unread')
        && ! ($arm instanceof MethodCall && $arm->name instanceof Identifier && $arm->name->name === 'unread');
}

/**
 * Run a read inside a unit of a kind in a publish root; with no kind, outside any unit.
 *
 * @template T
 *
 * @param  Closure(): T  $read
 * @return T
 */
function armJoinInUnit(Closure $read, ?string $kind = 'subject'): mixed
{
    return $kind === null
        ? $read()
        : SealLedger::publishing(static fn (): mixed => SealLedger::unit($kind, $read, static fn (): array => [], $read));
}

/**
 * The form ArmJoin::form() gives an expression in a unit of a kind, and how many reads it noted it would have sealed.
 *
 * @param  list<string>  $underWay
 * @return array{BaseForm|null, int}
 */
function armJoinForm(string $source, ?string $kind = 'subject', array $underWay = []): array
{
    $expr = armJoinExpr($source);
    $scope = armJoinScope($underWay);
    $before = SealLedger::sealables();
    $form = armJoinInUnit(static fn (): ?BaseForm => ArmJoin::form($expr, $scope, armJoinReadsBase()), $kind);

    return [$form, SealLedger::sealables() - $before];
}

/**
 * An analysis holding a row of each name and type given, `?` before a name marking it optional, read whole: sure, as
 * an array literal is, unless $unsure says it may be `null` in place of its keys.
 *
 * @param  array<string, string>  $rows
 */
function armJoinArm(array $rows, MergeHold $merges = MergeHold::None, bool $unsure = false): ResourceAnalysis
{
    $analysis = new ResourceAnalysis;

    foreach ($rows as $name => $type) {
        $analysis->addProperty(ltrim($name, '?'), ['type' => $type, 'optional' => false], str_starts_with($name, '?'));
    }

    KeyMarks::onAnalysis($analysis, true, [], merges: $merges, unsure: $unsure);

    return $analysis;
}

/**
 * Each key of an analysis as `name: type`, `?` marking an optional one.
 */
function armJoinMembers(MethodAnalysis $analysis): string
{
    return implode('; ', array_map(
        static fn (array $p): string => $p['name'].($p['optional'] ? '?' : '').': '.$p['type'],
        $analysis->properties,
    ));
}

/**
 * The join ArmJoin::read() makes of a base whose arms are variables, read in a sealed subject unit: its members and
 * mark (seals, owes, paid, merges, plain seals), or nulls where it refused, and the units that fell back.
 *
 * @param  array<string, Closure(): MethodAnalysis>  $arms  each arm's read, by its variable's name
 * @param  list<string>  $underWay  the locals a key walk has under way once the gate has passed
 * @param  KeyMark|null  $joinMark  set to the join's whole mark
 * @return array{string|null, array{list<int>, list<int>, bool, MergeHold, list<int>}|null, array<string, int>}
 */
function armJoinRead(string $source, array $arms, array $underWay = [], ?KeyMark &$joinMark = null): array
{
    $expr = armJoinExpr($source);
    $scope = armJoinScope();
    $joins = [];
    $read = static function () use ($expr, $scope, $arms, $underWay, &$joins): ResourceAnalysis {
        $form = ArmJoin::form($expr, $scope, armJoinReadsBase());

        if ($form === null) {
            return new ResourceAnalysis;
        }

        foreach ($underWay as $name) {
            $scope->resolvingLocalVars[$name] = true;
        }

        $readArm = static fn (Expr $arm): MethodAnalysis => $arm instanceof Variable && is_string($arm->name)
            ? $arms[$arm->name]()
            : armJoinArm(['x' => 'number']);
        $joined = ArmJoin::read($expr, $form, $scope, $readArm, new ResourceAnalysis);
        $joins[] = $joined;

        return $joined ?? new ResourceAnalysis;
    };
    SealLedger::publishing(static fn (): ResourceAnalysis => SealLedger::unit('subject', $read, KeyMarks::deliveredIn(...), $read));
    $joined = $joins[0] ?? null;
    $mark = $joined === null ? null : KeyMarks::ofAnalysis($joined);
    $joinMark = $mark;

    return [
        $joined === null ? null : armJoinMembers($joined),
        $mark === null ? null : [$mark->seals, $mark->owes, $mark->paid, $mark->merges, $mark->plain],
        SealLedger::stats()['fallbacks'],
    ];
}

/**
 * The members a sealed subject unit publishes for the walk of `$d` over a body on BaseFormsSpreadResource, and the
 * units that fell back.
 *
 * @return array{string, array<string, int>}
 */
function armJoinedWalk(string $body): array
{
    $stmts = resolve(AstParser::class)->parseSource('<?php '.$body);
    $walk = static fn (): ResourceAnalysis => (new class(new ReflectionClass(BaseFormsSpreadResource::class)) extends ResourceAstAnalyzer
    {
        /**
         * The walk of `$d` over a body, each other local bound to its writes first, as a method body's read binds them.
         *
         * @param  array<Node\Stmt>  $stmts
         */
        public function walkD(array $stmts): ResourceAnalysis
        {
            $this->seedVarBindings(null, $stmts);

            return $this->resolveVariableReturnAnalysis($stmts, 'd');
        }
    })->walkD($stmts);
    $analysis = SealLedger::publishing(static fn (): ResourceAnalysis => SealLedger::unit('subject', $walk, KeyMarks::deliveredIn(...), $walk));

    return [armJoinMembers($analysis), SealLedger::stats()['fallbacks']];
}

// An arm that throws gives no value, so an expression whose every arm throws leaves none to join.
it('reads no arm that throws', function (string $source, array $printed) {
    $arms = BranchArms::of(armJoinExpr($source)) ?? [null];

    expect(array_map(static fn (?Expr $arm): ?string => $arm === null ? null : new Standard()->prettyPrintExpr($arm), $arms))
        ->toBe($printed);
})->with([
    'a match arm' => ['match ($k) { 1 => $a, 2 => throw new LogicException(), default => $b }', ['$a', '$b']],
    'a ternary arm' => ['$c ? throw new LogicException() : $d', ['$d']],
    'every arm of a match' => ['match ($k) { default => throw new LogicException() }', []],
]);

describe('the gate', function () {
    // §5.2, A1: an arm the reader can read whole by its syntax alone; else the form is no join and reads as before.
    it('admits a branched or closed-merge base whose every arm passes A1', function (string $source, ?BaseForm $form) {
        expect(armJoinForm($source))->toBe([$form, 0])
            ->and(SealLedger::stats()['minted'])->toBe(0);
    })->with([
        'a keyed literal' => ['$c ? ["a" => 1] : ["b" => "x"]', BaseForm::Branches],
        '[]' => ['$c ? ["a" => 1] : []', BaseForm::Branches],
        'a literal of when() values' => ['$c ? ["a" => $this->when($f, 1)] : []', BaseForm::Branches],
        'a ?:, whose condition is its truthy arm' => ['$this->h() ?: ["a" => 1]', BaseForm::Branches],
        'a match' => ['match ($k) { 1 => ["a" => 1], default => [] }', BaseForm::Branches],
        'a match with an arm that throws, skipped' => [
            'match ($k) { 1 => ["a" => 1], 2 => throw new LogicException(), default => [] }',
            BaseForm::Branches,
        ],
        'a match whose every arm throws' => ['match ($k) { default => throw new LogicException() }', null],
        'a local the host reads' => ['$c ? $base : []', BaseForm::Branches],
        'a local the host does not read' => ['$c ? $unread : []', null],
        'an own $this-> helper the host reads' => ['$c ? $this->h() : ["a" => 1]', BaseForm::Branches],
        'a self:: helper' => ['$c ? self::h() : []', BaseForm::Branches],
        'a static:: helper' => ['$c ? static::h() : []', BaseForm::Branches],
        'a parent:: helper' => ['$c ? parent::h() : []', BaseForm::Branches],
        'an own helper the host does not read' => ['$c ? $this->unread() : []', null],
        'a helper of another receiver' => ['$c ? $other->h() : []', null],
        'a helper of another class' => ['$c ? Other::h() : []', null],
        'a nested branch' => ['$c ? ($e ? ["a" => 1] : []) : ["b" => 2]', BaseForm::Branches],
        'a nested closed merge' => ['$c ? array_merge(["a" => 1], $this->h()) : []', BaseForm::Branches],
        'a literal holding a spread' => ['$c ? ["a" => 1, ...$this->h()] : []', null],
        'a literal holding a merge()' => ['$c ? ["a" => 1, $this->merge(["b" => 2])] : []', null],
        'a literal holding an unkeyed item' => ['$c ? ["a" => 1, 2] : []', null],
        'a literal holding an int key' => ['$c ? [5 => 1] : []', null],
        'a literal holding a numeric-string key' => ['$c ? ["5" => 1] : []', null],
        'a literal holding a computed key' => ['$c ? [$k => 1] : []', null],
        'a literal keyed by a class constant holding a name' => [
            '$c ? [\\'.JoinArmFormsResource::class.'::BY => 1] : []',
            BaseForm::Branches,
        ],
        'a literal keyed by one holding an int' => ['$c ? [\\'.JoinArmFormsResource::class.'::FIVE => 1] : []', null],
        'a literal keyed by one spelled as an index signature' => [
            '$c ? [\\'.JoinArmFormsResource::class.'::SIGNATURE => 1] : []',
            null,
        ],
        'a literal keyed by an index signature\'s text' => ['$c ? ["[key: string]" => 1] : []', null],
        'a literal keyed by one no class declares' => ['$c ? [self::MISSING => 1] : []', null],
        'a null arm' => ['$c ? ["a" => 1] : null', null],
        'a scalar arm' => ['$c ? ["a" => 1] : "x"', null],
        'an object arm' => ['$c ? ["a" => 1] : new ArrayObject()', null],
        'a closed merge' => ['array_merge(["a" => 1], $this->h(), $base)', BaseForm::ClosedMerge],
        'a closed merge spelled in another case' => ['ARRAY_MERGE(["a" => 1], ["b" => 2])', BaseForm::ClosedMerge],
        'a closed merge of one argument' => ['array_merge(["a" => 1])', BaseForm::ClosedMerge],
        'a merge with an unpacked argument' => ['array_merge(["a" => 1], ...$rows)', null],
        'a merge with a named argument' => ['array_merge(arrays: ["a" => 1])', null],
        'a merge with an int key' => ['array_merge(["a" => 1], [5 => 1])', null],
        'a merge with an argument no arm stands for' => ['array_merge(["a" => 1], $this->resource->meta)', null],
        'a merge of no argument' => ['array_merge()', null],
        'another call' => ['array_replace(["a" => 1], ["b" => 2])', null],
        'a +' => ['["a" => 1] + $base', null],
        'a literal' => ['["a" => 1]', null],
    ]);

    // §5.1, J1/J2: outside a read that may join, a form reads as develop reads it and notes it would have sealed.
    it('admits no join outside a sealing unit or in a unit that refuses joins, noting that it would have joined', function (?string $kind) {
        expect(armJoinForm('$c ? ["a" => 1] : []', $kind))->toBe([null, 1])
            ->and(armJoinForm('array_merge(["a" => 1], $this->h())', $kind))->toBe([null, 1])
            ->and(SealLedger::stats()['minted'])->toBe(0);
    })->with([
        'outside a unit' => [null],
        'a value read' => ['value'],
        'a method read as a value' => ['method-value'],
        'a closure' => ['closure'],
    ]);

    it('admits no join in a suspended read, noting that it would have joined', function () {
        $scope = armJoinScope();
        $expr = armJoinExpr('$c ? ["a" => 1] : []');

        expect(armJoinInUnit(static fn (): ?BaseForm => SealLedger::suspended(
            static fn (): ?BaseForm => ArmJoin::form($expr, $scope, armJoinReadsBase()),
        )))->toBeNull()
            ->and(SealLedger::sealables())->toBe(1);
    });

    // A read its caller declines is made again with joins refused only where it met such a base.
    it('notes each base it may join, and none where joins are refused or no form is admitted', function (string $source, ?string $kind, int $noted) {
        armJoinForm($source, $kind);

        expect(SealLedger::joinables())->toBe($noted);
    })->with([
        'a base a join may read' => ['$c ? ["a" => 1] : []', 'subject', 1],
        'a base read with joins refused' => ['$c ? ["a" => 1] : []', 'value', 0],
        'a base no join reads' => ['$c ? $unread : []', 'subject', 0],
    ]);

    // §13 G6, A5 at the gate: a form an arm of which reads a variable under way is no join, so it reads as before,
    // refusing nothing and noting nothing, whether or not a join may be read there.
    it('admits no form an arm of which reads a variable under way, refusing and noting nothing', function (string $source, array $underWay, ?string $kind) {
        expect(armJoinForm($source, $kind, $underWay))->toBe([null, 0])
            ->and(SealLedger::stats()['minted'])->toBe(0);
    })->with([
        'a self-merge in an if, the walk reading $d' => ['array_merge($walked, ["b" => 1])', [], 'subject'],
        'the same, outside a unit' => ['array_merge($walked, ["b" => 1])', [], null],
        'an arm reading a key of a local whose key walk is under way' => ['$c ? ["x" => $d["x"]] : []', ['resolving:d'], 'subject'],
        'an arm that is a local whose read is under way' => ['$c ? $d : ["a" => 1]', ['reading:d'], 'subject'],
        'the same, outside a unit' => ['$c ? $d : ["a" => 1]', ['reading:d'], null],
        'a nested arm reading the walk' => ['$c ? ($e ? $walked : []) : ["a" => 1]', [], 'subject'],
    ]);
});

describe('the join', function () {
    // §2.3: an exclusive join, sealed with one fresh id beside every arm's seals; a key some arm lacks is optional.
    it('joins the arms exclusively and seals the join', function () {
        expect(armJoinRead('$c ? $a : $b', [
            'a' => static fn (): MethodAnalysis => armJoinArm(['a' => 'number', 'k' => 'string']),
            'b' => static fn (): MethodAnalysis => armJoinArm(['b' => 'string', 'k' => 'string']),
        ]))->toBe(['a?: number; k: string; b?: string', [[1], [2], true, MergeHold::None, []], []]);
    });

    it('joins every arm of a match and folds every argument of a closed merge', function (string $source, string $members) {
        $arm = static fn (array $rows): Closure => static fn (): MethodAnalysis => armJoinArm($rows);

        expect(armJoinRead($source, [
            'a' => $arm(['a' => 'number', 'k' => 'number']),
            'b' => $arm(['b' => 'number', 'k' => 'number']),
            'd' => $arm(['d' => 'number', 'k' => 'number']),
            'e' => $arm(['e' => 'number', 'k' => 'string']),
        ])[0])->toBe($members);
    })->with([
        'a match of four arms' => [
            'match ($c) { 1 => $a, 2 => $b, 3 => $d, default => $e }',
            'a?: number; k: number | string; b?: number; d?: number; e?: number',
        ],
        'a closed merge of four arguments' => ['array_merge($a, $b, $d, $e)', 'a: number; k: string; b: number; d: number; e: number'],
    ]);

    // §2.5, §14.3 R2: every join owes a second id, as a later write may empty it; its stamp pays it where every arm is
    // never empty, and leaves it unpaid where one may be empty, so the unit that delivers it falls back.
    it('owes for every branched join, paid where no arm may be empty', function (array $b, string $members, array $mark, array $fallbacks) {
        expect(armJoinRead('$c ? $a : $b', [
            'a' => static fn (): MethodAnalysis => armJoinArm(['a' => 'number']),
            'b' => static fn (): MethodAnalysis => armJoinArm($b),
        ]))->toBe([$members, $mark, $fallbacks]);
    })->with([
        'an empty arm' => [[], 'a?: number', [[1], [2], false, MergeHold::None, []], ['subject' => 1]],
        'an arm of optional keys alone' => [['?b' => 'string'], 'a?: number; b?: string', [[1], [2], false, MergeHold::None, []], ['subject' => 1]],
        'an arm holding a key it always sends' => [['b' => 'string'], 'a?: number; b?: string', [[1], [2], true, MergeHold::None, []], []],
        'arms that both hold the key' => [['a' => 'string'], 'a: number | string', [[1], [2], true, MergeHold::None, []], []],
    ]);

    // §14.3 R2: an arm whose own mark is paid is never empty, though every key it shows is optional, so the join's owe
    // and the arms' are paid at the join's stamp.
    it('pays a branched join where every arm is paid, though no key is always sent', function () {
        $paid = static function (): MethodAnalysis {
            $analysis = armJoinArm(['?a' => 'number']);
            $owe = SealLedger::seal();
            SealLedger::register([$owe]);
            KeyMarks::onAnalysis($analysis, true, [], owes: [$owe], armsPaid: true, merges: MergeHold::None, unsure: false);

            return $analysis;
        };

        expect(armJoinRead('$c ? $a : $b', ['a' => $paid, 'b' => $paid]))
            ->toBe(['a?: number', [[3], [1, 2, 4], true, MergeHold::None, []], []]);
    });

    // T1 review m3: a row a write removed may print without its `?`; it is no key the join always sends, so it pays
    // nothing.
    it('pays no owe with a removed row printed without its ?', function () {
        $removed = static function (): MethodAnalysis {
            $analysis = new ResourceAnalysis;
            $analysis->properties[] = ['name' => 'b', 'type' => 'string', 'optional' => false, 'description' => '', 'removed' => true];
            KeyMarks::onAnalysis($analysis, true, [], merges: MergeHold::None, unsure: false);

            return $analysis;
        };

        expect(armJoinRead('$c ? $a : $b', ['a' => $removed, 'b' => $removed]))
            ->toBe(['b: string', [[1], [2], false, MergeHold::None, []], ['subject' => 1]]);
    });

    // §2.3, review M-1, §14.3 R2: a closed merge folds its arguments in order as a spread does, and owes as every join
    // does, paid where the fold holds a key it always sends.
    it('folds a closed merge in order, its owe paid only where the fold holds a key it always sends', function (array $a, array $b, string $members, array $mark) {
        expect(armJoinRead('array_merge($a, $b)', [
            'a' => static fn (): MethodAnalysis => armJoinArm($a),
            'b' => static fn (): MethodAnalysis => armJoinArm($b),
        ]))->toMatchArray([0 => $members, 1 => $mark]);
    })->with([
        'a later required key overrides' => [['k' => 'number', 'n' => 'number'], ['k' => 'string'], 'k: string; n: number', [[1], [2], true, MergeHold::None, []]],
        'a later absent key unions' => [['k' => 'number'], ['?k' => 'string'], 'k: number | string', [[1], [2], true, MergeHold::None, []]],
        'nothing always sent' => [['?k' => 'number'], [], 'k?: number', [[1], [2], false, MergeHold::None, []]],
    ]);

    // §2.7, §14.2: an arm that may lift a merge refuses the join (null), so a join that seals lifts none.
    it('may lift no merge, refusing an arm that may', function (MergeHold $a, MergeHold $b, ?MergeHold $merges) {
        $mark = armJoinRead('$c ? $a : $b', [
            'a' => static fn (): MethodAnalysis => armJoinArm(['a' => 'number'], $a),
            'b' => static fn (): MethodAnalysis => armJoinArm(['b' => 'number'], $b),
        ])[1];

        expect($mark[3] ?? null)->toBe($merges);
    })->with([
        'neither arm' => [MergeHold::None, MergeHold::None, MergeHold::None],
        'one arm' => [MergeHold::None, MergeHold::Any, null],
        'one arm, a named merge' => [MergeHold::Named, MergeHold::None, null],
        'both arms' => [MergeHold::Any, MergeHold::Any, null],
    ]);

    // §14.2 R1: Laravel lifts a merge() over the keys before its spread, and array_merge() renumbers an int key;
    // neither the fold nor a later write reads that, so such an arm refuses the join in both forms.
    it('refuses a join an arm of which may lift a merge or holds an int key, in both forms', function (string $source, Closure $b) {
        expect(armJoinRead($source, ['a' => static fn (): MethodAnalysis => armJoinArm(['a' => 'number']), 'b' => $b]))
            ->toBe([null, null, ['subject' => 1]]);
    })->with([
        'a branched base' => ['$c ? $a : $b'],
        'a closed merge' => ['array_merge($a, $b)'],
    ])->with([
        'an arm that may hold any merge' => [static fn (): MethodAnalysis => armJoinArm(['b' => 'number'], MergeHold::Any)],
        'an arm that holds a named one' => [static fn (): MethodAnalysis => armJoinArm(['b' => 'number'], MergeHold::Named)],
        'an arm with no mark to say it lifts none' => [static function (): MethodAnalysis {
            $analysis = new ResourceAnalysis;
            $analysis->addProperty('b', ['type' => 'number', 'optional' => false]);

            return $analysis;
        }],
        'an arm with an int key' => [static function (): MethodAnalysis {
            $analysis = new ResourceAnalysis;
            $analysis->addProperty('5', ['type' => 'number', 'optional' => false]);
            KeyMarks::onAnalysis($analysis, true, [], merges: MergeHold::None, unsure: false);

            return $analysis;
        }],
    ]);

    // §14.4 R4: an arm that may be `null` in place of its keys, as a call to a helper that can end without a value,
    // joins with every key optional in both forms, and pays nothing; the join's own mark is sure.
    it('joins an unsure arm with its rows optional, in both forms, its own mark sure', function (string $source, bool $unsure, string $members, bool $paid, array $fallbacks) {
        $joinMark = null;
        $read = armJoinRead($source, [
            'a' => static fn (): MethodAnalysis => armJoinArm(['k' => 'number']),
            'b' => static fn (): MethodAnalysis => armJoinArm(['k' => 'string'], unsure: $unsure),
        ], joinMark: $joinMark);

        expect([$read[0], $read[1][2] ?? null, $read[2], $joinMark?->unsure])->toBe([$members, $paid, $fallbacks, false]);
    })->with([
        'a branched base, both arms sure' => ['$c ? $a : $b', false, 'k: number | string', true, []],
        'a branched base, an arm unsure' => ['$c ? $a : $b', true, 'k?: number | string', false, ['subject' => 1]],
        'a closed merge, both arms sure' => ['array_merge($a, $b)', false, 'k: string', true, []],
        'a closed merge, an arm unsure' => ['array_merge($a, $b)', true, 'k: number | string', true, []],
    ]);

    // §2.4: the join carries its arms' seals and plain seals; its own seal is never plain.
    it('carries each arm\'s seals and plain seals beside its own, which is never plain', function () {
        $sealed = static fn (string $type): Closure => static function () use ($type): MethodAnalysis {
            $seal = SealLedger::seal();
            SealLedger::register([$seal]);
            $analysis = armJoinArm(['a' => $type]);
            KeyMarks::onAnalysis($analysis, true, [$seal], plain: [$seal], merges: MergeHold::None, unsure: false);

            return $analysis;
        };

        expect(armJoinRead('$c ? $a : $b', ['a' => $sealed('number'), 'b' => $sealed('string')]))
            ->toBe(['a: number | string', [[1, 2, 3], [4], true, MergeHold::None, [1, 2]], []]);
    });

    // J4: an arm A1 admits but whose read is not whole (A2), typed at every depth (A3), or free of drops and warnings
    // (A4) refuses the join, so its unit reads again with joins refused.
    it('refuses a join an arm of which fails A2 to A4 at read time, so its unit falls back', function (Closure $b) {
        expect(armJoinRead('$c ? $a : $b', ['a' => static fn (): MethodAnalysis => armJoinArm(['a' => 'number']), 'b' => $b]))
            ->toBe([null, null, ['subject' => 1]]);
    })->with([
        'A2: an arm not read completely' => [static function (): MethodAnalysis {
            $analysis = armJoinArm(['b' => 'number']);
            $analysis->readsCompletely = false;

            return $analysis;
        }],
        'A2: an arm holding unread keys' => [static function (): MethodAnalysis {
            $analysis = armJoinArm(['b' => 'number']);
            $analysis->holdUnreadKeys();

            return $analysis;
        }],
        'A2: an arm holding unnamed keys' => [static function (): MethodAnalysis {
            $analysis = armJoinArm(['b' => 'number']);
            $analysis->holdsUnnamedKeys = true;

            return $analysis;
        }],
        'A2: an arm with an index signature' => [static fn (): MethodAnalysis => armJoinArm(['[key: string]' => 'number'])],
        'A3: an arm holding unknown' => [static fn (): MethodAnalysis => armJoinArm(['b' => 'unknown'])],
        'A3: an arm holding unknown at depth' => [static fn (): MethodAnalysis => armJoinArm(['b' => '{ x: unknown }'])],
        'A4: an arm whose read warns' => [static function (): MethodAnalysis {
            AnalysisWarnings::add('Subject', 'A read that warns.');

            return armJoinArm(['b' => 'number']);
        }],
    ]);

    // A3 asks after the type `unknown`: a key and a literal spelled so name none.
    it('joins an arm holding a key or a literal spelled unknown', function (string $type) {
        $read = armJoinRead('$c ? $a : $b', [
            'a' => static fn (): MethodAnalysis => armJoinArm(['a' => 'number']),
            'b' => static fn (): MethodAnalysis => armJoinArm(['b' => $type]),
        ]);

        expect([$read[0], $read[2]])->toBe(["a?: number; b?: {$type}", []]);
    })->with([
        'a key at depth' => ['{ active: number; unknown: number }'],
        'an optional key at depth' => ['{ active: number; unknown?: number }'],
        'a literal' => ["'known' | 'unknown'"],
    ]);

    // A5 stays at read time as a guard: a variable under way since the gate refuses the join.
    it('refuses a join an arm of which reads a variable that went under way after the gate', function () {
        expect(armJoinRead('$c ? $a : ["b" => $d]', ['a' => static fn (): MethodAnalysis => armJoinArm(['a' => 'number'])], ['d']))
            ->toBe([null, null, ['subject' => 1]]);
    });

    it('refuses a match whose every arm throws', function () {
        $expr = armJoinExpr('match ($k) { default => throw new LogicException() }');
        $joins = [];
        $read = static function () use ($expr, &$joins): ResourceAnalysis {
            if (SealLedger::joining()) {
                $joins[] = ArmJoin::read(
                    $expr,
                    BaseForm::Branches,
                    armJoinScope(),
                    static fn (): MethodAnalysis => armJoinArm(['a' => 'number']),
                    new ResourceAnalysis,
                );
            }

            return new ResourceAnalysis;
        };
        SealLedger::publishing(static fn (): ResourceAnalysis => SealLedger::unit('subject', $read, KeyMarks::deliveredIn(...), $read));

        expect($joins)->toBe([null])
            ->and(SealLedger::stats()['fallbacks'])->toBe(['subject' => 1]);
    });
});

// §2.3, review M-1: a closed merge folds its arguments left to right by each later key's presence, as a spread does.
it('folds a walked closed merge by each later key\'s presence', function (string $body, string $members) {
    expect(armJoinedWalk($body))->toBe([$members, []]);
})->with([
    'M1: a helper\'s when() value replaces the key, optional' => [
        '$d = array_merge(["id" => 1, "by" => 1], $this->titledWhen()); return $d;',
        'id: number; by?: string',
    ],
    'M2: a local\'s when() value replaces the key, optional' => [
        '$o = ["by" => $this->when($this->resource->flag, "x")]; $d = array_merge(["id" => 1, "by" => 1], $o); return $d;',
        'id: number; by?: string',
    ],
    'M3: a ternary arm that may lack the key unions it' => [
        '$d = array_merge(["id" => 1, "k" => 1], $this->resource->pick === "x" ? ["k" => $this->when($this->resource->flag, "x")] : ["z" => 1]); return $d;',
        'id: number; k?: number | string; z?: number',
    ],
]);

// T3 review minor 6: the same merges returned whole from `toArray()` (§6.4).
it('folds a returned closed merge by each later key\'s presence', function (string $resource, string $members) {
    SealLedger::reset();
    $published = collect((new ResourceTransformer($resource))->properties)
        ->map(fn (array $p, string $name): string => $name.($p['optional'] ? '?' : '').': '.$p['type'])
        ->implode('; ');

    expect([$published, SealLedger::stats()['fallbacks']])->toBe([$members, []]);
})->with([
    'M1: a helper\'s when() value replaces the key, optional' => [ReturnedMergeWhenHelperResource::class, 'id: number; by?: string'],
    'M2: a local\'s when() value replaces the key, optional' => [ReturnedMergeWhenLocalResource::class, 'id: number; by?: string'],
    'M3: a ternary arm that may lack the key unions it' => [
        ReturnedMergeTernaryArmResource::class,
        'id: number; k?: number | string; z?: number',
    ],
]);

// §13 G7, the owner's D1 rule: the untypable `when()` default is left out beside the typed join and warned of; the
// join is not refused for it. The gap mode keeps the default as a gap, which refuses the join: `row` reads develop's.
it('publishes a joined walked local beside a when() default it cannot type, leaving out and warning of the default', function () {
    $sent = static function (array $query): array {
        $box = new GapFillBox;
        $box->loose = 'str';

        return (new JoinedWhenLooseDefaultResource($box))->resolve(Request::create('/', 'GET', $query));
    };
    $props = new ResourceTransformer(JoinedWhenLooseDefaultResource::class)->properties;

    expect(array_map(static fn (array $p): string => ($p['optional'] ? '?' : '').$p['type'], $props))
        ->toBe(['row' => '{ a: number; k: number }'])
        ->and(SealLedger::stats()['fallbacks'])->toBe([])
        ->and(array_column(AnalysisWarnings::all(), 'message'))->toHaveCount(1)
        ->and(AnalysisWarnings::all()[0]['message'] ?? '')->toContain('leaves out `$this->resource->loose`')
        ->and($sent(['f' => '1', 'x' => '1']))->toBe(['row' => ['a' => 1, 'k' => 1]])
        ->and($sent(['x' => '1']))->toBe(['row' => ['a' => 2, 'k' => 1]])
        ->and($sent([]))->toBe(['row' => 'str']);
})->group('gap-mode');

// A key may hold one class itself in one arm and another inside an object in the other: the file imports both.
// An enum that two arms read into a key prints one token, so the next enum of its name keeps its own.
it('imports every class a joined key names, its own beside the ones inside its object', function (string $resource, string $row, array $imported) {
    $published = new ResourceTransformer($resource);

    expect($published->properties['row']['type'])->toBe($row)
        ->and(collect($published->typeImports)->flatten()->sort()->values()->all())->toBe($imported);
})->with([
    'resources' => [
        JoinedResourceRowResource::class,
        '{ by: { user: UserResource } | CommentResource[]; id: number }',
        ['CommentResource', 'UserResource'],
    ],
    'models' => [JoinedModelRowResource::class, '{ by: { user: User } | Comment[]; id: number }', ['Comment', 'User']],
    'two enums of one name, the first read twice' => [
        JoinedEnumRowResource::class,
        '{ stage: CrmStatusType | null; status: WorkbenchStatusType }',
        ['StatusType as CrmStatusType', 'StatusType as WorkbenchStatusType'],
    ],
    'two enums of one name, the first read as its value and its name' => [
        JoinedEnumNameRowResource::class,
        '{ stage: CrmStatusType | CrmStatusKind; status: WorkbenchStatusType }',
        ['StatusKind as CrmStatusKind', 'StatusType as CrmStatusType', 'StatusType as WorkbenchStatusType'],
    ],
]);

/**
 * A row whose `by` is a resource collection in one arm and an object holding another resource in the other.
 *
 * @mixin Post
 */
class JoinedResourceRowResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        $row = $this->is_pinned
            ? ['by' => ['user' => UserResource::make($this->author)]]
            : ['by' => CommentResource::collection($this->comments)];
        $row['id'] = $this->id;

        return ['row' => $row];
    }
}

/**
 * The same row with the models themselves, built by a `match`.
 *
 * @mixin Post
 */
class JoinedModelRowResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        $row = match ($this->is_pinned) {
            true => ['by' => ['user' => $this->author]],
            default => ['by' => $this->comments],
        };
        $row['id'] = $this->id;

        return ['row' => $row];
    }
}

/**
 * A row whose `stage` each arm reads from one enum, beside a `status` of another enum of that name.
 *
 * @mixin Deal
 */
class JoinedEnumRowResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        $row = $this->customer_id
            ? ['stage' => $this->crm_status]
            : ['stage' => $request->user() ? $this->crm_status : null];
        $row['status'] = $this->status;

        return ['row' => $row];
    }
}

/**
 * A row whose `stage` is one enum's value in one arm and its case name in the other, beside another enum of that name.
 *
 * @mixin Deal
 */
class JoinedEnumNameRowResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        $row = $this->customer_id ? ['stage' => $this->crm_status] : ['stage' => $this->crm_status->name];
        $row['status'] = $this->status;

        return ['row' => $row];
    }
}
