<?php

declare(strict_types=1);

use AbeTwoThree\LaravelTsPublish\Analyzers\ResourceAstAnalyzer;
use AbeTwoThree\LaravelTsPublish\Ast\Analysis\AnalysisMemo;
use AbeTwoThree\LaravelTsPublish\Ast\Analysis\AnalysisScope;
use AbeTwoThree\LaravelTsPublish\Ast\Analysis\RuntimeClass;
use AbeTwoThree\LaravelTsPublish\Ast\Analysis\SealLedger;
use AbeTwoThree\LaravelTsPublish\Ast\Analysis\UnreadSpreads;
use AbeTwoThree\LaravelTsPublish\Ast\Arrays\Read\KeyMarks;
use AbeTwoThree\LaravelTsPublish\Ast\Calls\ByReferenceEffect;
use AbeTwoThree\LaravelTsPublish\Ast\Concerns\Bodies\CollectsLocalVarBindings;
use AbeTwoThree\LaravelTsPublish\Ast\Parsing\AstParser;
use AbeTwoThree\LaravelTsPublish\Tests\Fixtures\Http\Resources\JoinFloor\JoinArmFormsResource;
use AbeTwoThree\LaravelTsPublish\Tests\Fixtures\Http\Resources\MergeClosureReturnedThereResource;
use AbeTwoThree\LaravelTsPublish\Tests\Fixtures\Http\Resources\PageItemCollection;
use AbeTwoThree\LaravelTsPublish\Tests\Fixtures\Http\Resources\StaticSyntaxResource;
use AbeTwoThree\LaravelTsPublish\Tests\Fixtures\Models\DraftPost;
use AbeTwoThree\LaravelTsPublish\Tests\Unit\Ast\Fixtures\ReceiverProbeResource;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use PhpParser\Node;
use PhpParser\Node\ArrayItem;
use PhpParser\Node\Expr;
use PhpParser\Node\Expr\Array_;
use PhpParser\Node\Expr\ArrayDimFetch;
use PhpParser\Node\Expr\ArrowFunction;
use PhpParser\Node\Expr\ClassConstFetch;
use PhpParser\Node\Expr\Closure;
use PhpParser\Node\Expr\ConstFetch;
use PhpParser\Node\Expr\Variable;
use PhpParser\Node\Identifier;
use PhpParser\Node\Name;
use PhpParser\Node\Param;
use PhpParser\Node\Scalar\Int_;
use PhpParser\Node\Stmt;
use PhpParser\Node\Stmt\Return_;
use PhpParser\NodeFinder;
use PhpParser\PrettyPrinter\Standard;
use Workbench\App\Enums\Priority;
use Workbench\App\Http\Resources\AbstractVersionedResource;
use Workbench\App\Http\Resources\BareFuncCallResource;
use Workbench\App\Http\Resources\Concerns\IncludesMorphValue;
use Workbench\App\Http\Resources\PostResource;
use Workbench\App\Http\Resources\StatsSummaryResource;
use Workbench\App\Http\Resources\TeamSubscriberResource;
use Workbench\App\Models\Post;
use Workbench\App\Models\SubscribedTeam;
use Workbench\App\Models\Team;
use Workbench\App\Models\User;
use Workbench\App\Services\ChannelDefaults;
use Workbench\App\ValueObjects\BasePanelPayload;
use Workbench\App\ValueObjects\PanelPayload;
use Workbench\App\ValueObjects\PostStats;

it('constructs with the given subject reflection and model class', function () {
    $reflection = new ReflectionClass(stdClass::class);

    $scope = new AnalysisScope($reflection, 'App\\Models\\Post');

    expect($scope->subjectReflection)->toBe($reflection)
        ->and($scope->modelClass)->toBe('App\\Models\\Post')
        ->and($scope->instanceOfWrappedClass)->toBeNull()
        ->and($scope->forwardsUndeclaredMembersTo)->toBeNull()
        ->and($scope->closureParamExprBindings)->toBe([])
        ->and($scope->varModelBindings)->toBe([])
        ->and($scope->varCollectionBindings)->toBe([])
        ->and($scope->localVarBindings)->toBe([])
        ->and($scope->varDocBindings)->toBe([])
        ->and($scope->declaringFileClass)->toBe($reflection)
        ->and($scope->declaringClass)->toBe($reflection)
        ->and($scope->runtime->class)->toBe($reflection)
        ->and($scope->runtime->known)->toBeTrue()
        ->and($scope->resolvingLocalVars)->toBe([])
        ->and($scope->visitedSpreadMethods)->toBe([]);
});

it('defaults modelClass to null when omitted', function () {
    $scope = new AnalysisScope(new ReflectionClass(stdClass::class));

    expect($scope->modelClass)->toBeNull();
});

it('derives the forwarding target from a JsonResource subject with a backing model', function () {
    $scope = new AnalysisScope(new ReflectionClass(TeamSubscriberResource::class), SubscribedTeam::class);

    expect($scope->forwardsUndeclaredMembersTo)->toBe(SubscribedTeam::class);
});

it('derives no forwarding target without both a proxying subject and a backing model', function () {
    $nonResource = new AnalysisScope(new ReflectionClass(SubscribedTeam::class), SubscribedTeam::class);
    $resourceWithoutModel = new AnalysisScope(new ReflectionClass(TeamSubscriberResource::class));

    expect($nonResource->forwardsUndeclaredMembersTo)->toBeNull()
        ->and($resourceWithoutModel->forwardsUndeclaredMembersTo)->toBeNull();
});

// The held class is a separate field, so a scope built with no model still forwards nowhere.
it('derives the classes other than a model a subject declares it holds, and no forwarding target from them', function () {
    $held = new AnalysisScope(new ReflectionClass(StatsSummaryResource::class));
    $model = new AnalysisScope(new ReflectionClass(PostResource::class), Post::class);

    expect($held->declaredHeld)->toBe([PostStats::class])
        ->and($held->forwardsUndeclaredMembersTo)->toBeNull()
        ->and($model->declaredHeld)->toBeNull();

    $held->rebase(new ReflectionClass(PostResource::class), Post::class);

    expect($held->declaredHeld)->toBeNull();
});

it('rebases a model scope onto an API resource over the model, which forwards to it, and keeps the body\'s file and declaring class', function () {
    $model = new ReflectionClass(Post::class);
    $resource = new ReflectionClass(PostResource::class);
    $scope = new AnalysisScope($model, Post::class);

    $scope->rebase($resource, Post::class);

    expect($scope->subjectReflection)->toBe($resource)
        ->and($scope->modelClass)->toBe(Post::class)
        ->and($scope->forwardsUndeclaredMembersTo)->toBe(Post::class)
        ->and($scope->declaringFileClass)->toBe($model)
        ->and($scope->runtime->class)->toBe($resource)
        ->and($scope->declaringClass)->toBe($model);
});

it('rebases a resource scope onto a resource collection, which forwards nothing: its items are the proxy', function () {
    $collection = new ReflectionClass(PageItemCollection::class);
    $scope = new AnalysisScope(new ReflectionClass(PostResource::class), Post::class);

    $scope->rebase($collection, Post::class);

    expect($scope->subjectReflection)->toBe($collection)
        ->and($scope->modelClass)->toBe(Post::class)
        ->and($scope->forwardsUndeclaredMembersTo)->toBeNull();
});

/** A scope with `item`, `key` and `kept` bound in every name-keyed binding table. */
function analysisScopeWithEveryTableBound(): AnalysisScope
{
    $scope = new AnalysisScope(new ReflectionClass(stdClass::class));
    $expr = new Variable('outer');

    foreach (['item', 'key', 'kept'] as $name) {
        $scope->closureParamExprBindings[$name] = $expr;
        $scope->varClassBindings[$name] = [User::class];
        $scope->varGuardBindings[$name] = [AnalysisScope::armProof([User::class])];
        $scope->varDocBindings[$name] = [['type' => 'User', 'context' => $scope->declaringFileClass, 'after' => 0, 'before' => null, 'expr' => new Variable('outer')]];
        $scope->varModelBindings[$name] = User::class;
        $scope->varDeclaredBindings[$name] = [User::class];
        $scope->varCollectionBindings[$name] = ['type' => 'User[]', 'modelFqcn' => User::class];
        $scope->varValueBindings[$name] = ['type' => 'string', 'optional' => false];
        $scope->localVarBindings[$name] = $expr;
        $scope->byReferenceForms[$name] = [['effect' => ByReferenceEffect::KeepsList, 'values' => [], 'path' => [], 'callback' => null, 'after' => PHP_INT_MIN, 'before' => null, 'sole' => false]];
        $scope->requestVarNames[$name] = Request::class;
        $scope->nonNullReads[$name] = [['read' => new Variable($name), 'after' => null, 'before' => null]];
        $scope->bindingEnds[$name] = 0;
        $scope->bindingGaps[$name] = [[5, 9, null, false, false]];
        $scope->keyBuiltLocals[$name] = [new Return_(new Variable('outer'))];
        $scope->walkFirstSpans[$name] = [[5, 9]];
        $scope->passedValues[$name] = $expr;
        $scope->relativeParameters[$name] = true;
        $scope->referenceParameters[$name] = true;
        $scope->guardedParameters[$name] = 'guarded';
        $scope->leftOutParameters[$name] = [['name' => 'outer', 'value' => $expr]];
        $scope->declaredParameters[$name] = ['type' => 'string', 'optional' => false];
        $scope->argumentSends[$name] = true;
        $scope->sealTemplates[$name] = KeyMarks::mark('string', true);
        $scope->writtenTemplates[$name] = true;
    }

    return $scope;
}

/**
 * The names each binding table holds, leaving out the claimed-closure marks.
 *
 * @return array<string, list<array-key>>
 */
function analysisScopeBoundNames(AnalysisScope $scope): array
{
    return array_map(array_keys(...), array_diff_key($scope->nameBindings(), ['claimedClosures' => true]));
}

it('claims every closure parameter out of every name-keyed binding table, and restores them from a capture', function () {
    $scope = analysisScopeWithEveryTableBound();
    $captured = $scope->nameBindings();
    $closure = new ArrowFunction([
        'params' => [new Param(new Variable('item')), new Param(new Variable('key'))],
        'expr' => new Variable('item'),
    ]);

    $scope->claimParameters($closure);

    expect(analysisScopeBoundNames($scope))->each->toBe(['kept'])
        ->and($scope->claimedClosures)->toBe([spl_object_id($closure) => true]);

    $scope->restoreNameBindings($captured);

    expect($scope->nameBindings())->toBe($captured)
        ->and($scope->claimedClosures)->toBe([]);
});

it('releases an unclaimed closure parameter and leaves a claimed closure parameter bound', function () {
    $unclaimed = analysisScopeWithEveryTableBound();
    $claimed = analysisScopeWithEveryTableBound();
    $closure = new ArrowFunction(['params' => [new Param(new Variable('item'))], 'expr' => new Variable('item')]);

    $unclaimed->releaseUnclaimedParameters($closure);
    $claimed->claimParameters($closure);
    $claimed->varModelBindings['item'] = User::class;
    $claimed->releaseUnclaimedParameters($closure);

    expect(analysisScopeBoundNames($unclaimed))->each->toBe(['key', 'kept'])
        ->and($claimed->varModelBindings)->toBe(['key' => User::class, 'kept' => User::class, 'item' => User::class]);
});

// A proof spells the read it proves, `$item` here, so it never holds for a read of another name; a binding's end is an
// offset in the caller's body, which the parameter's body never reaches, as a walk-first span is, a key-built local
// walks the caller's body, a by-reference mark is the parameter's own declaration's, and a write note is the caller
// body's, which the closure's body notes again as it is seeded.
it('copies every entry a variable held in a capture onto a parameter, in every name-keyed table but the proofs, ends, gaps, key-built locals, walk-first spans, reference marks and write notes', function () {
    $captured = analysisScopeWithEveryTableBound()->nameBindings();
    $scope = new AnalysisScope(new ReflectionClass(stdClass::class));

    $scope->copyBindings(new Variable('item'), 'param', $captured);

    expect(array_map(array_keys(...), array_diff_key($scope->nameBindings(), ['claimedClosures' => true, 'nonNullReads' => true, 'bindingEnds' => true, 'bindingGaps' => true, 'keyBuiltLocals' => true, 'walkFirstSpans' => true, 'referenceParameters' => true, 'writtenTemplates' => true])))->each->toBe(['param'])
        ->and($scope->nonNullReads)->toBe([])
        ->and($scope->writtenTemplates)->toBe([])
        ->and($scope->referenceParameters)->toBe([])
        ->and($scope->bindingEnds)->toBe([])
        ->and($scope->bindingGaps)->toBe([])
        ->and($scope->keyBuiltLocals)->toBe([])
        ->and($scope->walkFirstSpans)->toBe([])
        ->and($scope->closureParamExprBindings['param'])->toBe($captured['closureParamExprBindings']['item'])
        ->and($scope->varClassBindings['param'])->toBe([User::class])
        ->and($scope->varGuardBindings['param'])->toBe($captured['varGuardBindings']['item'])
        ->and($scope->varDocBindings['param'])->toBe($captured['varDocBindings']['item'])
        ->and($scope->varModelBindings['param'])->toBe(User::class)
        ->and($scope->varDeclaredBindings['param'])->toBe([User::class])
        ->and($scope->varCollectionBindings['param'])->toBe(['type' => 'User[]', 'modelFqcn' => User::class])
        ->and($scope->varValueBindings['param'])->toBe(['type' => 'string', 'optional' => false])
        ->and($scope->passedValues['param'])->toBe($captured['passedValues']['item'])
        ->and($scope->localVarBindings['param'])->toBe($captured['localVarBindings']['item'])
        ->and($scope->byReferenceForms['param'])->toBe($captured['byReferenceForms']['item'])
        ->and($scope->requestVarNames['param'])->toBe(Request::class)
        ->and($scope->argumentSends['param'])->toBeTrue()
        ->and($scope->sealTemplates['param'])->toBe(KeyMarks::mark('string', false));
});

// C7a and C8: a binding holds a value without its mark; only a template keeps the mark beside it, for a read to take.
it('binds a value without its mark, and keeps a template\'s mark beside it for a read while the text holds', function () {
    $scope = new AnalysisScope(new ReflectionClass(stdClass::class));
    $value = ['type' => '{ a: number }', 'optional' => false];
    $marked = KeyMarks::onValue($value, true, []);

    $scope->bindValue('plain', $marked);
    $scope->bindValue('kept', $marked, template: true);
    $scope->bindValue('rebound', $marked, template: true);
    $scope->bindValue('rebound', $value);
    $scope->bindValue('unmarked', $value, template: true);

    expect($scope->varValueBindings)->toBe(['plain' => $value, 'kept' => $value, 'rebound' => $value, 'unmarked' => $value])
        ->and($scope->sealTemplates)->toBe(['kept' => KeyMarks::ofValue($marked)])
        ->and($scope->boundValue('plain'))->toBe($value)
        ->and($scope->boundValue('kept'))->toBe($marked)
        ->and($scope->boundValue('missing'))->toBeNull();

    $scope->varValueBindings['kept'] = ['type' => '{ a: string }', 'optional' => false];

    expect($scope->boundValue('kept'))->toBe(['type' => '{ a: string }', 'optional' => false]);
});

// C7b: a value read takes a template back only where the body writes the name in no form; a walk's start always does.
it('gives a written parameter\'s template to a walk\'s start but not to a value read, until the name is bound again', function () {
    $scope = new AnalysisScope(new ReflectionClass(stdClass::class));
    $value = ['type' => '{ a: number }', 'optional' => false];
    $marked = KeyMarks::onValue($value, true, []);
    $scope->bindValue('row', $marked, template: true);
    $scope->writtenTemplates['row'] = true;

    expect($scope->boundValue('row'))->toBe($value)
        ->and($scope->seedValue('row'))->toBe($marked);

    $scope->bindValue('row', $marked, template: true);

    expect($scope->writtenTemplates)->toBe([])
        ->and($scope->boundValue('row'))->toBe($marked);
});

// SentAsRead::binding() tells a declaration's own value by `===` of the two tables, so both hold it alike.
it('binds a declared parameter\'s value alike in both tables, without its mark', function () {
    $scope = new AnalysisScope(new ReflectionClass(stdClass::class));
    $scope->sealTemplates['declared'] = KeyMarks::mark('string', true);
    $value = ['type' => 'Record<string, string> | null', 'optional' => false];

    $scope->bindDeclared('declared', KeyMarks::onValue($value, true, []));

    expect($scope->varValueBindings['declared'])->toBe($value)
        ->and($scope->declaredParameters['declared'])->toBe($scope->varValueBindings['declared'])
        ->and($scope->sealTemplates)->toBe([]);
});

// C8: a capture carries what a template claims, never that the claim was read whole.
it('passes a closure the templates it captures without their completeness, an arrow function its enclosing ones', function () {
    $scope = new AnalysisScope(new ReflectionClass(stdClass::class));
    $scope->bindValue('m', KeyMarks::onValue(['type' => '{ a: number }', 'optional' => false], true, [], ['string']), template: true);
    $captured = KeyMarks::mark('{ a: number }', false, [], ['string']);

    $closure = $scope->within(
        fn (AnalysisScope $entered) => $entered->enterClosureBody(new Closure(['uses' => [new Node\ClosureUse(new Variable('m'))]])),
        fn (): array => $scope->sealTemplates,
    );
    $arrow = $scope->within(
        fn (AnalysisScope $entered) => $entered->enterClosureBody(new ArrowFunction(['expr' => new Variable('m')])),
        fn (): array => $scope->sealTemplates,
    );

    expect($closure)->toBe(['m' => $captured])
        ->and($arrow)->toBe(['m' => $captured])
        ->and($scope->sealTemplates['m']->complete)->toBeTrue();
});

// The binding retired the argument's owe, so a capture that dropped it would leave a read of the parameter owing
// nothing.
it('passes a closure the owes of a template it captures, so each read in its body owes a fresh id', function (
    Closure|ArrowFunction $function,
) {
    $read = static function () use ($function): array {
        $scope = new AnalysisScope(new ReflectionClass(stdClass::class));
        $seal = SealLedger::seal();
        $owe = SealLedger::seal();
        SealLedger::register([$seal, $owe]);
        $value = KeyMarks::onValue(['type' => '{ a: number }', 'optional' => false], true, [$seal], owes: [$owe]);
        $scope->bindValue('m', $value, template: true);

        return $scope->within(
            fn (AnalysisScope $entered) => $entered->enterClosureBody($function),
            fn (): array => [$scope->sealTemplates['m'], $scope->boundValue('m')],
        );
    };
    [$template, $bound] = SealLedger::publishing(static fn (): array => SealLedger::unit(
        'test',
        $read,
        static fn (): array => [1, 2, 3, 4],
        static fn (): array => [],
    ));
    $marks = [KeyMarks::seals($bound), KeyMarks::owes($bound), KeyMarks::ofValue($bound)?->paid];

    expect([$template->seals, $template->owes, $template->complete])->toBe([[1], [2], false])
        ->and($marks)->toBe([[3], [4], false]);
})->with([
    'a closure\'s import' => [fn (): Closure => new Closure(['uses' => [new Node\ClosureUse(new Variable('m'))]])],
    'an arrow function\'s enclosing scope' => [fn (): ArrowFunction => new ArrowFunction([
        'expr' => new Variable('m'),
    ])],
]);

// Every writer of a value binding goes through bindValue(), so a name it rebinds keeps no template of an earlier value.
it('drops a name\'s template where an unpassed closure parameter binds it to its default', function () {
    $scope = new AnalysisScope(new ReflectionClass(PostResource::class), Post::class);
    $scope->sealTemplates['limit'] = KeyMarks::mark('number', true);
    $closure = new ArrowFunction(['params' => [new Param(new Variable('limit'), new Int_(5))], 'expr' => new Variable('limit')]);

    $scope->bindUnpassedParameters($closure, 0, new ResourceAstAnalyzer(new ReflectionClass(PostResource::class), Post::class, 'toArray', null, $scope));

    expect($scope->varValueBindings)->toBe(['limit' => ['type' => 'number', 'optional' => false]])
        ->and($scope->sealTemplates)->toBe([]);
});

it('holds a binding for a read up to its end, and always for a name with no end or a variable with no name', function () {
    $scope = new AnalysisScope(new ReflectionClass(stdClass::class));
    $scope->bindingEnds['post'] = 10;
    $at = fn (string $name, int $offset): Variable => new Variable($name, ['startFilePos' => $offset]);

    expect($scope->holdsBinding($at('post', 10)))->toBeTrue()
        ->and($scope->holdsBinding($at('post', 11)))->toBeFalse()
        ->and($scope->holdsBinding(new Variable('post')))->toBeTrue()
        ->and($scope->holdsBinding($at('other', 11)))->toBeTrue()
        ->and($scope->holdsBinding(new Variable(new Variable('post'), ['startFilePos' => 11])))->toBeTrue();
});

it('says an item spreads a binding where it spreads a bound name whose binding still holds', function () {
    $scope = new AnalysisScope(new ReflectionClass(stdClass::class));
    $scope->bindValue('post', ['type' => '{ a: number }', 'optional' => false]);
    $scope->bindingEnds['post'] = 10;
    $spread = fn (Expr $value, bool $unpack = true): ArrayItem => new ArrayItem($value, unpack: $unpack);
    $at = fn (string $name, int $offset): Variable => new Variable($name, ['startFilePos' => $offset]);

    expect($scope->spreadsBinding($spread($at('post', 10))))->toBeTrue()
        ->and($scope->spreadsBinding($spread($at('post', 11))))->toBeFalse()
        ->and($scope->spreadsBinding($spread($at('post', 10), unpack: false)))->toBeFalse()
        ->and($scope->spreadsBinding($spread($at('other', 10))))->toBeFalse()
        ->and($scope->spreadsBinding($spread(new Variable($at('post', 10)))))->toBeFalse()
        ->and($scope->spreadsBinding($spread(new Array_([]))))->toBeFalse();
});

it('holds no binding inside a gap, and holds it again past the gap', function () {
    $scope = new AnalysisScope(new ReflectionClass(stdClass::class));
    $scope->bindingGaps['post'] = [[10, 20, null, false, false]];
    $at = fn (int $offset): Variable => new Variable('post', ['startFilePos' => $offset]);

    expect($scope->holdsBinding($at(10)))->toBeTrue()
        ->and($scope->holdsBinding($at(11)))->toBeFalse()
        ->and($scope->holdsBinding($at(20)))->toBeFalse()
        ->and($scope->holdsBinding($at(21)))->toBeTrue();
});

it('walks a read first only inside a walk-first span of its own name', function () {
    $scope = new AnalysisScope(new ReflectionClass(stdClass::class));
    $scope->walkFirstSpans['post'] = [[10, 20], [30, 40]];
    $at = fn (string $name, int $offset): Variable => new Variable($name, ['startFilePos' => $offset]);

    expect($scope->walksFirst($at('post', 10)))->toBeFalse()
        ->and($scope->walksFirst($at('post', 11)))->toBeTrue()
        ->and($scope->walksFirst($at('post', 20)))->toBeTrue()
        ->and($scope->walksFirst($at('post', 25)))->toBeFalse()
        ->and($scope->walksFirst($at('post', 35)))->toBeTrue()
        ->and($scope->walksFirst($at('other', 15)))->toBeFalse()
        ->and($scope->walksFirst(new Variable(new Variable('post'), ['startFilePos' => 15])))->toBeFalse();
});

it('finds the gap a read falls in, the one whose write came latest', function () {
    $scope = new AnalysisScope(new ReflectionClass(stdClass::class));
    $first = [10, 30, [new Variable('first')], false, false];
    $second = [20, 30, [new Variable('second')], true, false];
    $third = [40, 50, null, false, false];
    $scope->bindingGaps['post'] = [$first, $second, $third];
    $at = fn (int $offset): Variable => new Variable('post', ['startFilePos' => $offset]);

    expect($scope->gapAt($at(15)))->toBe($first)
        ->and($scope->gapAt($at(25)))->toBe($second)
        ->and($scope->gapAt($at(45)))->toBe($third)
        ->and($scope->gapAt($at(35)))->toBeNull();
});

it('finds the guard a read falls in, the one that starts latest, or the one bound last where two start together', function () {
    $scope = new AnalysisScope(new ReflectionClass(stdClass::class));
    $outer = ['classes' => [Post::class], 'after' => 10, 'before' => null];
    $inner = ['classes' => [User::class], 'after' => 20, 'before' => 30];
    $sameStart = ['classes' => [SubscribedTeam::class], 'after' => 20, 'before' => 30];
    $scope->varGuardBindings['post'] = [$outer, $inner];
    $at = fn (string $name, int $offset): Variable => new Variable($name, ['startFilePos' => $offset]);

    expect($scope->guardAt($at('post', 10)))->toBeNull()
        ->and($scope->guardAt($at('post', 15)))->toBe($outer)
        ->and($scope->guardAt($at('post', 25)))->toBe($inner)
        ->and($scope->guardAt($at('post', 30)))->toBe($inner)
        ->and($scope->guardAt($at('post', 31)))->toBe($outer)
        ->and($scope->guardAt($at('other', 25)))->toBeNull()
        ->and($scope->guardAt(new Variable(new Variable('post'), ['startFilePos' => 25])))->toBeNull();

    $scope->varGuardBindings['post'][] = $sameStart;

    expect($scope->guardAt($at('post', 25)))->toBe($sameStart);
});

// One key per subject: a `$this` chain's key spells its property names whatever arrows it reads them through.
it('keys an instanceof proof by the variable or the chain of property reads on $this it tests', function (string $subject, ?string $key) {
    $stmts = new AstParser()->parseSource('<?php '.$subject.';');
    $expr = $stmts[0] instanceof Stmt\Expression ? $stmts[0]->expr : null;

    expect($expr)->not->toBeNull()
        ->and(AnalysisScope::proofKey($expr))->toBe($key);
})->with([
    'a variable' => ['$post', 'post'],
    '$this' => ['$this', 'this'],
    '$this->resource' => ['$this->resource', AnalysisScope::PROXY_GUARDS],
    'a chain of property reads on $this' => ['$this->owner?->team', '$this->owner->team'],
    'a chain through $this->resource' => ['$this->resource->imageable', '$this->resource->imageable'],
    'a member of a variable' => ['$post->author', null],
    'a chain through a method call' => ['$this->owner()->team', null],
    'a property named at runtime' => ['$this->{$name}', null],
    'a variable named at runtime' => ['${$name}', null],
]);

// The parameter holds the value the call passed, so the guard in force at the call holds for each of its reads.
it('passes a parameter the guard in force where its variable is passed, for every read of the parameter', function () {
    $captured = analysisScopeWithEveryTableBound()->nameBindings();
    $captured['varGuardBindings']['item'] = [
        ['classes' => [Post::class], 'after' => 10, 'before' => null],
        ['classes' => [SubscribedTeam::class], 'after' => 20, 'before' => 30],
    ];
    $passedAt = function (int $offset) use ($captured): array {
        $scope = new AnalysisScope(new ReflectionClass(stdClass::class));
        $scope->copyBindings(new Variable('item', ['startFilePos' => $offset]), 'param', $captured);

        return $scope->varGuardBindings;
    };

    expect($passedAt(5))->toBe([])
        ->and($passedAt(25))->toBe(['param' => [AnalysisScope::armProof([SubscribedTeam::class])]])
        ->and($passedAt(35))->toBe(['param' => [AnalysisScope::armProof([Post::class])]]);
});

// The proofs on `$this->resource` sit under a key no variable spells, and their offsets are the body's that set them.
it('keeps the proofs on $this->resource from every parameter, and sets them aside for a subject method\'s body', function () {
    $scope = new AnalysisScope(new ReflectionClass(PostResource::class), Post::class);
    $proof = [['classes' => [SubscribedTeam::class], 'after' => 0, 'before' => 99]];
    $scope->varGuardBindings = [AnalysisScope::PROXY_GUARDS => $proof, 'item' => $proof];
    $captured = $scope->nameBindings();

    $scope->claimParameters(new ArrowFunction(['params' => [new Param(new Variable('item'))], 'expr' => new Variable('item')]));
    $scope->copyBindings(new Variable('item', ['startFilePos' => 5]), 'param', $captured);
    $claimed = array_keys($scope->varGuardBindings);
    $inside = $scope->within(
        fn (AnalysisScope $entered) => $entered->enterMethod(new ReflectionMethod(PostResource::class, 'toArray'), []),
        fn (): array => $scope->varGuardBindings,
    );

    expect($claimed)->toBe([AnalysisScope::PROXY_GUARDS, 'param'])
        ->and($inside)->toBe([])
        ->and($scope->varGuardBindings[AnalysisScope::PROXY_GUARDS])->toBe($proof);
});

// A closure binds `$this` as its caller does, so a proof on a `$this` chain reaches its body; a variable's needs a use.
it('keeps the proofs on a $this chain for a closure\'s body, and sets the others aside', function () {
    $scope = new AnalysisScope(new ReflectionClass(PostResource::class), Post::class);
    $proof = [['classes' => [SubscribedTeam::class], 'after' => PHP_INT_MIN, 'before' => null]];
    $scope->varGuardBindings = [AnalysisScope::PROXY_GUARDS => $proof, '$this->author' => $proof, 'item' => $proof];

    $inside = $scope->within(
        fn (AnalysisScope $entered) => $entered->enterClosureBody(new Closure),
        fn (): array => $scope->varGuardBindings,
    );

    expect($inside)->toBe(['$this->author' => $proof])
        ->and(array_keys($scope->varGuardBindings))->toBe([AnalysisScope::PROXY_GUARDS, '$this->author', 'item']);
});

it('lifts one gap for a read, and puts it back', function () {
    $scope = new AnalysisScope(new ReflectionClass(stdClass::class));
    $lifted = [10, 30, null, true, false];
    $kept = [40, 50, null, false, false];
    $scope->bindingGaps['post'] = [$lifted, $kept];

    $during = $scope->beforeGap('post', $lifted, fn (): array => $scope->bindingGaps);

    expect($during)->toBe(['post' => [$kept]])
        ->and($scope->bindingGaps)->toBe(['post' => [$lifted, $kept]])
        ->and($scope->beforeGap('post', $kept, fn (): bool => $scope->holdsBinding(new Variable('post', ['startFilePos' => 45]))))
        ->toBeTrue();
});

it('passes a variable inside a gap on as one past its end', function () {
    $captured = analysisScopeWithEveryTableBound()->nameBindings();
    $captured['bindingEnds'] = [];
    $scope = new AnalysisScope(new ReflectionClass(stdClass::class));

    $scope->copyBindings(new Variable('item', ['startFilePos' => 6]), 'param', $captured);

    expect($scope->varModelBindings)->toBe([])
        ->and($scope->holdsBinding(new Variable('param', ['startFilePos' => 0])))->toBeFalse();
});

// The old binding may still hold where it is passed, so the parameter holds it and the writes the gap carries alike.
it('passes a variable inside a gap its old binding may hold past as that binding joined with the gap\'s writes', function () {
    $captured = analysisScopeWithEveryTableBound()->nameBindings();
    $written = new Variable('written');
    $captured['bindingEnds'] = [];
    $captured['bindingGaps']['item'] = [[5, 9, [$written], true, true]];
    $scope = new AnalysisScope(new ReflectionClass(stdClass::class));

    $scope->copyBindings(new Variable('item', ['startFilePos' => 6]), 'param', $captured);

    expect($scope->varModelBindings)->toBe(['param' => User::class])
        ->and($scope->varValueBindings)->toBe(['param' => ['type' => 'string', 'optional' => false]])
        ->and($scope->bindingEnds)->toBe([])
        ->and($scope->bindingGaps)->toBe(['param' => [[PHP_INT_MIN, PHP_INT_MAX, [$written], true, true]]])
        ->and($scope->gapAt(new Variable('param', ['startFilePos' => 0])))->toBe([PHP_INT_MIN, PHP_INT_MAX, [$written], true, true]);
});

it('binds a name a parameter or a seeded binding holds, never one only the body\'s own tables hold', function () {
    $scope = analysisScopeWithEveryTableBound();
    $bodyOnly = new AnalysisScope(new ReflectionClass(stdClass::class));
    $bodyOnly->localVarBindings['item'] = new Variable('outer');
    $bodyOnly->varDocBindings['item'] = $scope->varDocBindings['item'];
    $bodyOnly->varGuardBindings['item'] = $scope->varGuardBindings['item'];
    $bodyOnly->nonNullReads['item'] = $scope->nonNullReads['item'];
    $tables = ['varModelBindings', 'varDeclaredBindings', 'varCollectionBindings', 'varClassBindings', 'varValueBindings', 'closureParamExprBindings', 'requestVarNames'];

    foreach ($tables as $table) {
        $one = new AnalysisScope(new ReflectionClass(stdClass::class));
        $one->{$table}['item'] = $scope->{$table}['item'];

        expect($one->bindsName('item'))->toBeTrue("{$table} binds the name");
    }

    expect($bodyOnly->bindsName('item'))->toBeFalse()
        ->and($scope->bindsName('missing'))->toBeFalse();
});

it('binds a class name from every parameter table but the plain values', function () {
    $scope = analysisScopeWithEveryTableBound();
    $bodyOnly = new AnalysisScope(new ReflectionClass(stdClass::class));
    $bodyOnly->localVarBindings['item'] = new Variable('outer');
    $tables = ['varModelBindings', 'varDeclaredBindings', 'varCollectionBindings', 'varClassBindings', 'varValueBindings', 'closureParamExprBindings', 'requestVarNames'];

    foreach ($tables as $table) {
        $one = new AnalysisScope(new ReflectionClass(stdClass::class));
        $one->{$table}['item'] = $scope->{$table}['item'];

        expect($one->bindsClassName('item'))->toBe($table !== 'varValueBindings', $table);
    }

    expect($bodyOnly->bindsClassName('item'))->toBeFalse()
        ->and($scope->bindsClassName('missing'))->toBeFalse();
});

// Past its end the variable holds only what the body assigned, so the parameter must not inherit the old class.
it('copies only the body\'s own bindings of a variable passed past its end, and ends the parameter\'s before any read', function () {
    $captured = analysisScopeWithEveryTableBound()->nameBindings();
    $scope = new AnalysisScope(new ReflectionClass(stdClass::class));

    $scope->copyBindings(new Variable('item', ['startFilePos' => 1]), 'param', $captured);

    expect(array_keys(array_filter(array_diff_key($scope->nameBindings(), ['claimedClosures' => true]))))
        ->toBe(['varGuardBindings', 'varDocBindings', 'localVarBindings', 'byReferenceForms', 'bindingEnds', 'passedValues', 'argumentSends'])
        ->and($scope->holdsBinding(new Variable('param', ['startFilePos' => 0])))->toBeFalse();
});

// The tables a body write can end are the ones a variable passed past its end stops passing on: a new table must join
// both lists or neither.
it('ends a name\'s binding in exactly the tables a variable passed past its end no longer passes on', function () {
    $every = analysisScopeWithEveryTableBound();

    foreach (array_keys(array_diff_key(AnalysisScope::NO_NAME_BINDINGS, ['claimedClosures' => true, 'bindingEnds' => true])) as $table) {
        $one = new AnalysisScope(new ReflectionClass(stdClass::class));
        $one->{$table}['item'] = $every->{$table}['item'];
        $captured = [...$one->nameBindings(), 'bindingEnds' => ['item' => 0]];
        $within = new AnalysisScope(new ReflectionClass(stdClass::class));
        $past = new AnalysisScope(new ReflectionClass(stdClass::class));

        $within->copyBindings(new Variable('item', ['startFilePos' => 0]), 'param', $captured);
        $past->copyBindings(new Variable('item', ['startFilePos' => 1]), 'param', $captured);

        expect($one->bindsName('item'))->toBe(isset($within->{$table}['param']) && ! isset($past->{$table}['param']), $table);
    }
});

it('finds the seeded bodies a read sits in, outermost first, and puts them back after a read or a method', function () {
    $body = new AstParser()->parseSource('<?php $a = 1; $f = function () { $b = 2; return $b; };');
    $closure = new NodeFinder()->findFirstInstanceOf($body, Closure::class);
    $read = new NodeFinder()->findFirst($closure->stmts, fn (Node $node): bool => $node instanceof Variable && $node->name === 'b');
    $scope = new AnalysisScope(new ReflectionClass(stdClass::class));
    $scope->enterBody($body);

    $inner = $scope->within(function (AnalysisScope $scope) use ($closure): void {
        $scope->enterBody($closure->stmts);
    }, fn (): array => $scope->bodiesHolding($read));
    $method = $scope->within(function (AnalysisScope $scope): void {
        $scope->enterMethod(new ReflectionMethod(PostResource::class, 'toArray'), []);
    }, fn (): array => $scope->bodiesHolding($read));

    expect($inner)->toBe([$body, $closure->stmts])
        ->and($scope->bodiesHolding($read))->toBe([$body])
        ->and($method)->toBe([])
        ->and($scope->bodiesHolding(new Variable('b')))->toBe([]);
});

it('captures every public array table but the re-entrancy guards as a name binding', function () {
    $tables = array_map(
        fn (ReflectionProperty $property): string => $property->getName(),
        array_filter(
            new ReflectionClass(AnalysisScope::class)->getProperties(ReflectionProperty::IS_PUBLIC),
            fn (ReflectionProperty $property): bool => ! $property->isStatic() && (string) $property->getType() === 'array',
        ),
    );
    $notNameKeyed = ['resolvingLocalVars', 'readingLocals', 'visitedSpreadMethods'];
    $scope = new AnalysisScope(new ReflectionClass(stdClass::class));

    expect(array_values(array_diff($tables, $notNameKeyed)))->toEqualCanonicalizing(array_keys($scope->nameBindings()))
        ->and(array_keys(AnalysisScope::NO_NAME_BINDINGS))->toBe(array_keys($scope->nameBindings()));
});

/**
 * The scope fields a builder sets once, which within() leaves alone.
 *
 * @return list<string>
 */
function analysisScopeSetOnceFields(): array
{
    return [
        'subjectReflection', 'declaredHeld', 'instanceOfWrappedClass', 'carriesImports', 'casesAsLiterals',
        'reindexesNumericKeys', 'trustsThis',
    ];
}

/**
 * The bool fields within() puts back, one dataset row each; a placeholder row where there are none, so the test runs.
 *
 * @return list<string>
 */
function analysisScopeRestoredBools(): array
{
    $bools = array_values(array_map(
        fn (ReflectionProperty $field): string => $field->getName(),
        array_filter(
            new ReflectionClass(AnalysisScope::class)->getProperties(ReflectionProperty::IS_PUBLIC),
            fn (ReflectionProperty $field): bool => ! $field->isStatic() && (string) $field->getType() === 'bool'
                && ! in_array($field->getName(), analysisScopeSetOnceFields(), true),
        ),
    ));

    return $bools === [] ? [''] : $bools;
}

/**
 * A value for a scope field, from its name and the phase, so a field each phase sets reads as changed and a field
 * put back from another's value differs. A bool holds one of two values, so only $odd starts apart from the others.
 */
function analysisScopeFieldValue(ReflectionProperty $field, string $phase, string $odd): mixed
{
    $name = $field->getName();

    return match ((string) $field->getType()) {
        'array', '?array', 'array|true' => [$name.$phase => true],
        '?string' => "{$name}:{$phase}",
        'bool' => ($phase === 'before') === ($name === $odd),
        'ReflectionClass' => new ReflectionClass($phase === 'before' ? User::class : Post::class),
        RuntimeClass::class => RuntimeClass::known(new ReflectionClass($phase === 'before' ? User::class : Post::class)),
        default => throw new LogicException("No value for {$name}'s type."),
    };
}

// Every field but those a builder sets once is given a value, and $enter changes each, so a field added to the scope
// fails here until within() puts it back or it joins the fields set once.
it('within() restores every name table and ambient field after a read, a throw included', function (string $throws, string $odd) {
    $setOnce = analysisScopeSetOnceFields();
    $ambient = [
        'provenProxy', 'modelClass', 'forwardsUndeclaredMembersTo', 'declaringFileClass', 'declaringClass',
        'runtime', 'collectedElement', 'resolvingLocalVars', 'readingLocals', 'visitedSpreadMethods',
        'appliedProxyProof', 'filtersNestedResources', 'mapResultArrayed', 'readsCallableReturn', 'typedKeys', 'declaredKeys',
    ];
    $scope = new AnalysisScope(new ReflectionClass(PostResource::class), Post::class);
    $fields = array_values(array_filter(
        new ReflectionClass(AnalysisScope::class)->getProperties(ReflectionProperty::IS_PUBLIC),
        fn (ReflectionProperty $field): bool => ! $field->isStatic() && ! in_array($field->getName(), $setOnce, true),
    ));
    $names = array_map(fn (ReflectionProperty $field): string => $field->getName(), $fields);

    foreach ($fields as $field) {
        $field->setValue($scope, analysisScopeFieldValue($field, 'before', $odd));
    }

    $before = get_object_vars($scope);
    $seen = [];
    $read = null;

    try {
        $read = $scope->within(
            function (AnalysisScope $entered) use ($fields, &$seen, $throws, $odd): void {
                foreach ($fields as $field) {
                    $field->setValue($entered, analysisScopeFieldValue($field, 'entered', $odd));
                }

                if ($throws === 'enter') {
                    $seen = get_object_vars($entered);

                    throw new RuntimeException('The enter failed.');
                }
            },
            function () use ($scope, &$seen, $throws): string {
                $seen = get_object_vars($scope);

                return $throws === 'read' ? throw new RuntimeException('The read failed.') : 'read';
            },
        );
    } catch (RuntimeException) {
    }

    expect($names)->toEqualCanonicalizing([...array_keys(AnalysisScope::NO_NAME_BINDINGS), ...$ambient])
        ->and(array_keys(array_filter($seen, fn (mixed $value, string $name): bool => $value !== $before[$name], ARRAY_FILTER_USE_BOTH)))
        ->toEqualCanonicalizing($names)
        ->and(get_object_vars($scope))->toBe($before)
        ->and($read)->toBe($throws === 'none' ? 'read' : null);
})->with([
    'a read that returns' => ['none'],
    'a read that throws' => ['read'],
    'an enter that throws' => ['enter'],
])->with(analysisScopeRestoredBools());

// within() puts back each field enterMethod() set aside, the body's own writes included.
it('restores every field a subject method read sets aside', function () {
    $scope = analysisScopeWithEveryTableBound();
    $scope->resolvingLocalVars = ['item' => true];
    $declaring = $scope->declaringFileClass;
    $before = $scope->nameBindings();
    $proofs = ['this' => [['read' => new Variable('this'), 'after' => null, 'before' => null]]];
    $inside = [];

    $scope->within(
        fn (AnalysisScope $entered) => $entered->enterMethod(new ReflectionMethod(Post::class, 'publishable'), $proofs),
        function () use ($scope, &$inside): void {
            $inside = [
                $scope->nameBindings(),
                $scope->resolvingLocalVars,
                $scope->declaringFileClass->getName(),
                $scope->visitedSpreadMethods,
                $scope->readsSpreadMethod(new ReflectionMethod(DraftPost::class, 'publishable')),
                $scope->readsSpreadMethod(new ReflectionMethod(StaticSyntaxResource::class, 'publishable')),
            ];

            $scope->localVarBindings['inner'] = new Variable('body');
            $scope->bindingEnds['inner'] = 3;
            $scope->resolvingLocalVars['inner'] = true;
            $scope->declaringFileClass = new ReflectionClass(User::class);
        },
    );

    expect($inside)->toBe([
        [...AnalysisScope::NO_NAME_BINDINGS, 'nonNullReads' => $proofs], [], Post::class, [Post::class.'::publishable' => true], true, false,
    ])
        ->and($scope->nameBindings())->toBe($before)
        ->and($scope->resolvingLocalVars)->toBe(['item' => true])
        ->and($scope->declaringFileClass)->toBe($declaring)
        ->and($scope->visitedSpreadMethods)->toBe([]);
});

// `self` names the class whose method the body is, and a trait's method is the using class's own.
it('restores the declaring class with the rest of the state', function (string $subject, string $method, string $declaring, string $file) {
    $scope = new AnalysisScope(new ReflectionClass($subject));
    $inside = [];

    $scope->within(
        fn (AnalysisScope $entered) => $entered->enterMethod(new ReflectionMethod($subject, $method), []),
        function () use ($scope, &$inside): void {
            $inside = [
                $scope->declaringClass->getName(),
                $scope->declaringFileClass->getName(),
                $scope->runtime->class->getName(),
            ];

            $scope->declaringClass = new ReflectionClass(User::class);
        },
    );

    expect($inside)->toBe([$declaring, $file, $subject])
        ->and($scope->declaringClass->getName())->toBe($subject)
        ->and($scope->declaringFileClass->getName())->toBe($subject)
        ->and($scope->runtime->class->getName())->toBe($subject);
})->with([
    'an inherited method' => [PanelPayload::class, 'toArray', BasePanelPayload::class, BasePanelPayload::class],
    'a trait\'s method' => [BareFuncCallResource::class, 'includeMorphValue', BareFuncCallResource::class, IncludesMorphValue::class],
]);

// PHP binds a private member to the class whose body reads it; any other member is the runtime class's.
it('reaches a $this member on the declaring class only where it declares that member private', function (string $member, bool $isMethod, string $reached) {
    $scope = new AnalysisScope(new ReflectionClass(PanelPayload::class));
    $scope->declaringClass = new ReflectionClass(BasePanelPayload::class);

    expect($scope->thisMemberClass($member, $isMethod)->getName())->toBe($reached);
})->with([
    'a private method' => ['weight', true, BasePanelPayload::class],
    'a private property' => ['secret', false, BasePanelPayload::class],
    'a public method the runtime class overrides' => ['title', true, PanelPayload::class],
    'a protected method the runtime class overrides' => ['extra', true, PanelPayload::class],
    'a protected property the runtime class redeclares' => ['tier', false, PanelPayload::class],
    'a member neither declares' => ['missing', true, PanelPayload::class],
]);

it('reaches an ancestor\'s private member on the runtime class, since the declaring class cannot see it', function () {
    $child = new ReflectionClass(new class extends BasePanelPayload {});
    $scope = new AnalysisScope($child);

    expect($scope->thisMemberClass('weight', true))->toBe($child)
        ->and($scope->thisMemberClass('secret', false))->toBe($child);
});

// A named class or `$var::` reaches a class only the caller can name; `self::` reaches the declaring class.
it('binds no class for a named or variable static call, leaving the fallback to the caller', function () {
    $scope = new AnalysisScope(new ReflectionClass(PostResource::class));

    expect($scope->staticCallClass(runtimeClassCall('Foo::bar()')))->toBeNull()
        ->and($scope->staticCallClass(runtimeClassCall('$x::bar()')))->toBeNull()
        ->and($scope->staticCallClass(runtimeClassCall('self::bar()'))?->getName())->toBe(PostResource::class);
});

it('maps self, static and parent with the declaring class first, as memberClassOf() takes it', function () {
    $declaring = new ReflectionClass(JsonResource::class);
    $runtime = new ReflectionClass(PostResource::class);

    expect(AnalysisScope::relativeClassOf(new Name('self'), $declaring, $runtime)?->getName())->toBe(JsonResource::class)
        ->and(AnalysisScope::relativeClassOf(new Name('static'), $declaring, $runtime)?->getName())->toBe(PostResource::class)
        ->and(AnalysisScope::relativeClassOf(new Name('parent'), $declaring, $runtime))->toBeNull();
});

// A write scan or a constant evaluation reads a body apart from any analysis, so no caller's name reaches it.
it('reads a detached body with no name bound, `self` the declaring class and `$this` the runtime class it is given', function () {
    $runtime = RuntimeClass::assumed(new ReflectionClass(PanelPayload::class));
    $scope = AnalysisScope::detached(new ReflectionClass(BasePanelPayload::class), $runtime);

    expect($scope->declaringClass->getName())->toBe(BasePanelPayload::class)
        ->and($scope->runtime)->toBe($runtime)
        ->and($scope->nameBindings())->toBe(AnalysisScope::NO_NAME_BINDINGS)
        ->and($scope->relativeClass(new Name('static'))?->getName())->toBe(PanelPayload::class);
});

// A call on the scope's own runtime instance keeps its flag; a held or injected object may be a subclass.
it('assumes a callee\'s runtime class unless the call runs on this runtime instance of a known scope, a build or a final class', function (bool $assumed) {
    $panel = new ReflectionClass(PanelPayload::class);
    $base = new ReflectionClass(BasePanelPayload::class);
    $scope = new AnalysisScope($panel);
    $scope->runtime = $assumed ? RuntimeClass::assumed($panel) : RuntimeClass::known($panel);
    $assumes = fn (RuntimeClass ...$runtimes): array => array_map(fn (RuntimeClass $runtime): bool => ! $runtime->known, $runtimes);

    expect($assumes(
        $scope->calleeRuntime($panel, true), $scope->calleeRuntime($panel, false),
        $scope->builtRuntime(PanelPayload::class), $scope->builtRuntime(BasePanelPayload::class),
    ))->toBe([$assumed, true, $assumed, false])
        ->and($assumes(RuntimeClass::injected($panel), RuntimeClass::injected($base), RuntimeClass::assumed($panel)))
        ->toBe([false, true, true])
        ->and($scope->builtRuntime(BasePanelPayload::class)->class->getName())->toBe(BasePanelPayload::class)
        ->and([$scope->calleeRuntime($base, true)->class, $scope->calleeRuntime($base, false)->class])->toBe([$base, $base])
        ->and($assumes($scope->calleeRuntime($base, true)))->toBe([$assumed]);
})->with(['a known scope' => [false], 'an assumed scope' => [true]]);

// The mark names a proof no position bounds, so a proof at the same offsets that armProof() did not make is not one.
it('reads a proof as an arm\'s only where armProof() made it', function () {
    expect(AnalysisScope::isArmProof(AnalysisScope::armProof([User::class])))->toBeTrue()
        ->and(AnalysisScope::isArmProof(['classes' => [User::class], 'after' => PHP_INT_MIN, 'before' => null]))->toBeFalse()
        ->and(AnalysisScope::isArmProof(['classes' => [User::class], 'after' => 10, 'before' => 90]))->toBeFalse();
});

// An `if` proof's offsets are the caller's, so only one a ternary's arm binds, at no offsets, reaches the callee.
it('keeps a caller\'s proof on a $this chain for a subject method\'s body only where it holds at every offset', function () {
    $scope = new AnalysisScope(new ReflectionClass(PostResource::class), Post::class);
    $arm = AnalysisScope::armProof([User::class]);
    $block = ['classes' => [Team::class], 'after' => 10, 'before' => 90];
    $scope->varGuardBindings = ['$this->author' => [$arm], '$this->editor' => [$block], '$this->owner' => [$block, $arm]];

    $inside = $scope->within(
        fn (AnalysisScope $entered) => $entered->enterMethod(new ReflectionMethod(PostResource::class, 'toArray'), []),
        fn (): array => $scope->varGuardBindings,
    );

    expect($inside)->toBe(['$this->author' => [$arm], '$this->owner' => [$arm]]);
});

// A write replaces what the caller's test saw on that path and every path through it, and only those.
it('keeps the caller\'s instanceof proofs on $this for a subject method\'s body but on a path the body writes whole', function (array $rewritten, bool $keepsProxy, array $kept) {
    $scope = new AnalysisScope(new ReflectionClass(PostResource::class), Post::class);
    $scope->provenProxy = [SubscribedTeam::class];
    $scope->varGuardBindings = [
        '$this->author' => [AnalysisScope::armProof([User::class])],
        '$this->author->team' => [AnalysisScope::armProof([Team::class])],
        'item' => [AnalysisScope::armProof([Post::class])],
    ];
    $before = $scope->varGuardBindings;

    $inside = $scope->within(
        fn (AnalysisScope $entered) => $entered->enterMethod(new ReflectionMethod(PostResource::class, 'toArray'), [], $rewritten),
        fn (): array => [$scope->provenProxy, array_keys($scope->varGuardBindings)],
    );

    expect($inside)->toBe([$keepsProxy ? [SubscribedTeam::class] : null, $kept])
        ->and($scope->provenProxy)->toBe([SubscribedTeam::class])
        ->and($scope->varGuardBindings)->toBe($before);
})->with([
    'a body that writes nothing' => [[], true, ['$this->author', '$this->author->team']],
    'an unrelated $this->marker' => [[['marker']], true, ['$this->author', '$this->author->team']],
    'a member of $this->resource' => [[['resource', 'title']], true, ['$this->author', '$this->author->team']],
    'the inner path' => [[['author', 'team']], true, ['$this->author']],
    'the outer path, and every path through it' => [[['author']], true, []],
    '$this->resource, which every undeclared $this->prop reads through' => [[['resource']], false, []],
]);

/**
 * What writesSeenBy() answers for a body's last `$x` read, the body seeded as a Post-backed resource's, each write
 * printed; null where it declines.
 *
 * @param  array<string, class-string<Model>>  $parameters  each parameter's model, bound before the body is seeded
 * @return list<string>|null
 */
function writesSeenByLastRead(string $body, array $parameters = []): ?array
{
    $scope = new AnalysisScope(new ReflectionClass(ReceiverProbeResource::class), Post::class);
    $scope->varModelBindings = $parameters;
    /** @var list<Stmt> $stmts */
    $stmts = new AstParser()->parseSource('<?php '.$body);

    $host = new class
    {
        use CollectsLocalVarBindings;

        /**
         * Seed the scope from the body, as every body reader does.
         *
         * @param  list<Stmt>  $stmts
         */
        public function run(array $stmts, AnalysisScope $scope): void
        {
            $this->seedBody($stmts, $scope);
        }
    };

    $host->run($stmts, $scope);
    $reads = new NodeFinder()->find($stmts, fn (Node $node): bool => $node instanceof Variable && $node->name === 'x');
    $read = $reads[array_key_last($reads)];
    $writes = $read instanceof Variable ? $scope->writesSeenBy($read) : null;

    return $writes === null ? null : array_map(fn (Expr $write): string => new Standard()->prettyPrintExpr($write), $writes);
}

it('answers which writes a read of a local sees, and declines where a parameter\'s binding holds', function (string $body, array $parameters, ?array $writes) {
    expect(writesSeenByLastRead($body, $parameters))->toBe($writes);
})->with([
    'a single write' => ['$x = 1; return $x;', [], ['1']],
    'a block write, read in its block' => ['if ($c) { $x = 1; return $x; }', [], ['1']],
    'a two-arm join' => ['if ($c) { $x = 1; } else { $x = 2; } return $x;', [], ['1', '2']],
    'a join over an earlier write' => ['$x = 1; if ($c) { $x = 2; } return $x;', [], ['1', '2']],
    'a branch that throws' => ['if ($c) { $x = 1; } else { throw new \\RuntimeException(); } return $x;', [], ['1']],
    'a block write, read past a block that may not run' => ['if ($c) { $x = 1; } return $x;', [], null],
    'a write in a condition every branch replaces' => ['if ($x = $c) { $x = 1; } else { $x = 2; } return $x;', [], ['1', '2']],
    'a branch holding a closure, which a join leaves unbound' => ['if ($c) { $x = fn () => 1; } else { $x = 2; } return $x;', [], null],
    'a branch copying a variable the seed cannot follow, which may hold a closure' => ['if ($c) { $x = $f; } else { $x = 2; } return $x;', [], null],
    'a branch copying a model parameter, which holds none' => ['if ($c) { $x = $post; } else { $x = 2; } return $x;', ['post' => Post::class], ['$post', '2']],
    'a parameter whose binding holds' => ['return $x;', ['x' => Post::class], null],
    'a parameter whose binding a branch may keep' => ['if ($c) { $x = 1; } return $x;', ['x' => Post::class], null],
]);

it('binds any name only while a parameter table holds one', function () {
    $scope = new AnalysisScope(new ReflectionClass(stdClass::class));
    $scope->localVarBindings['item'] = new Variable('outer');
    $bound = new AnalysisScope(new ReflectionClass(stdClass::class));
    $bound->requestVarNames['item'] = Request::class;

    expect($scope->bindsAnyName())->toBeFalse()
        ->and($bound->bindsAnyName())->toBeTrue();
});

it('binds each parameter a call passes nothing to what it holds: a default, or an empty list', function () {
    $scope = new AnalysisScope(new ReflectionClass(PostResource::class), Post::class);
    $engine = new ResourceAstAnalyzer(new ReflectionClass(PostResource::class), Post::class, 'toArray', null, $scope);
    $closure = new ArrowFunction([
        'params' => [
            new Param(new Variable('passed'), default: new Int_(1)),
            new Param(new Variable('required')),
            new Param(new Variable('none'), default: new ConstFetch(new Name('null'))),
            new Param(new Variable('rest'), variadic: true),
        ],
        'expr' => new Variable('passed'),
    ]);

    $scope->bindUnpassedParameters($closure, 1, $engine);

    expect($scope->varValueBindings)->toBe([
        'none' => ['type' => 'null', 'optional' => false],
        'rest' => ['type' => 'never[]', 'optional' => false],
    ]);
});

it('binds a default to the value PHP evaluates it to, and one the evaluator cannot read only where the engine reads it right', function () {
    $scope = new AnalysisScope(new ReflectionClass(PostResource::class), Post::class);
    $engine = new ResourceAstAnalyzer(new ReflectionClass(PostResource::class), Post::class, 'toArray', null, $scope);
    $closure = new AstParser()->parseSource('<?php fn ($list = [1, [2]], $record = ["a" => new Foo],
        $recordList = ["a" => [new Foo]], $intLike = ["0" => new Foo], $numeric = ["1.5" => new Foo], $reads = $list,
        $new = new Foo, $date = new \\Illuminate\\Support\\Carbon) => 1;')[0]->expr;

    $scope->bindUnpassedParameters($closure, 0, $engine);

    // The engine types a keyed literal by its keys, so a numeric one binds too; `"0"` alone is the list key 0.
    expect(array_map(fn (array $held): string => $held['type'], $scope->varValueBindings))->toBe([
        'list' => '(number | number[])[]',
        'record' => '{ a: unknown }',
        'intLike' => 'unknown[]',
        'numeric' => '{ "1.5": unknown }',
        'date' => 'string',
    ]);
});

// No PHP variable can be named `@…`, so a read of the alias reaches only the keys the walk binds to it.
it('names a walked variable\'s alias with a name no PHP variable has', function () {
    expect(AnalysisScope::walkAlias('data'))->toBe('@data')
        ->and(AnalysisScope::walkAlias('row'))->not->toBe(AnalysisScope::walkAlias('data'));
});

it('tells the walk\'s alias from a variable PHP reads', function (Expr $value, bool $alias) {
    expect(AnalysisScope::isWalkAlias($value))->toBe($alias);
})->with([
    'the alias' => [fn (): Expr => new Variable(AnalysisScope::walkAlias('data')), true],
    'the variable it stands for' => [fn (): Expr => new Variable('data'), false],
    'a variable variable' => [fn (): Expr => new Variable(new Variable('name')), false],
    'a read of the alias\'s key' => [fn (): Expr => new ArrayDimFetch(new Variable(AnalysisScope::walkAlias('data'))), false],
]);

/**
 * A scope over a resource, its frame typing $typed.
 *
 * @param  list<string>|true  $typed
 */
function scopeTyping(array|bool $typed): AnalysisScope
{
    $scope = new AnalysisScope(new ReflectionClass(PostResource::class), Post::class);
    $scope->typedKeys = $typed;

    return $scope;
}

it('reads a key in the gap mode only where the frame types it, never an index signature', function (array|bool $typed, string $name, bool $shows) {
    $memo = resolve(AnalysisMemo::class);

    expect(scopeTyping($typed)->readingKey($name, fn (): bool => $memo->showsGaps()))->toBe($shows)
        ->and($memo->showsGaps())->toBeFalse();
})->with([
    'a typed key' => [['title', 'body'], 'body', true],
    'an int key' => [['0'], '0', true],
    'every key' => [true, 'body', true],
    'an untyped key' => [['title'], 'body', false],
    'no typed key' => [[], 'body', false],
    'an index signature the set names' => [['[key: string]'], '[key: string]', false],
    'an index signature under every key' => [true, '[key: `${string}_tag`]', false],
])->group('gap-mode');

it('counts a spread a key\'s value leaves unread at any depth, and not at the key\'s own level', function (array $typed, bool $throws) {
    $mark = UnreadSpreads::mark();
    $read = function () use ($throws): void {
        UnreadSpreads::record();

        if ($throws) {
            throw new RuntimeException('The read failed.');
        }
    };

    try {
        scopeTyping($typed)->readingKey('body', $read);
    } catch (RuntimeException) {
    }

    expect(UnreadSpreads::since($mark))->toBe(['all' => 1, 'below' => 1, 'held' => 0]);
})->with([
    'an untyped key' => [[], false],
    'a typed key' => [['body'], false],
    'a read that throws' => [[], true],
]);

it('counts a spread a value leaves unread below a key of it at the level that takes the value', function () {
    $mark = UnreadSpreads::mark();
    $value = UnreadSpreads::inValue(fn (): string => scopeTyping([])->readingKey('body', function (): string {
        UnreadSpreads::record();

        return '{ page: number }';
    }));

    expect([$value, UnreadSpreads::since($mark)])->toBe(['{ page: number }', ['all' => 1, 'below' => 0, 'held' => 0]]);
});

it('reads a level in the gap mode where the set given, else the frame\'s own, types a key', function (array|bool $typed, array|bool|null $given, bool $shows) {
    $memo = resolve(AnalysisMemo::class);

    expect(scopeTyping($typed)->readingLevel(fn (): bool => $memo->showsGaps(), $given))->toBe($shows)
        ->and($memo->showsGaps())->toBeFalse();
})->with([
    'the frame types a key' => [['title'], null, true],
    'the frame types every key' => [true, null, true],
    'the frame types none' => [[], null, false],
    'a set given types a key' => [[], ['title'], true],
    'a set given types every key' => [[], true, true],
    'a set given types none' => [['title'], [], false],
])->group('gap-mode');

it('never turns off a gap mode a key or level read is already in', function () {
    $memo = resolve(AnalysisMemo::class);
    $scope = scopeTyping([]);

    $reads = $memo->showingGaps(fn (): array => [
        $scope->readingKey('body', fn (): bool => $memo->showsGaps()),
        $scope->readingKey('[key: string]', fn (): bool => $memo->showsGaps()),
        $scope->readingLevel(fn (): bool => $memo->showsGaps()),
        $scope->readingLevel(fn (): bool => $memo->showsGaps(), []),
    ]);

    expect($reads)->toBe([true, true, true, true]);
})->group('gap-mode');

it('reads with the typed keys given and puts the frame\'s own back, a throw included', function () {
    $scope = scopeTyping(['title']);
    $inside = [];

    try {
        $scope->typingKeys(true, function () use ($scope, &$inside): never {
            $inside[] = $scope->typedKeys;

            throw new RuntimeException('The read failed.');
        });
    } catch (RuntimeException) {
    }

    $inside[] = $scope->typingKeys([], fn (): array|bool => $scope->typedKeys);

    expect([...$inside, $scope->typedKeys])->toBe([true, [], ['title']]);
})->group('gap-mode');

it('puts the typed keys back after a read within() runs, a throw included, and enters a method with none', function () {
    $scope = scopeTyping(['title']);
    $inside = null;

    try {
        $scope->within(
            fn (AnalysisScope $entered) => $entered->enterMethod(new ReflectionMethod(Post::class, 'publishable'), []),
            function () use ($scope, &$inside): never {
                $inside = $scope->typedKeys;

                throw new RuntimeException('The read failed.');
            },
        );
    } catch (RuntimeException) {
    }

    expect($inside)->toBe([])
        ->and($scope->typedKeys)->toBe(['title']);
})->group('gap-mode');

// C7b (NH2): each value read of a template holding a seal carries its own fresh id, in any sealing mode.
it('re-mints a template\'s seal on each value read, and leaves a walk\'s start the template', function () {
    $seen = SealLedger::publishing(fn () => SealLedger::unit('test', function (): array {
        $scope = new AnalysisScope(new ReflectionClass(stdClass::class));
        $template = SealLedger::seal();
        SealLedger::register([$template]);
        $marked = KeyMarks::onValue(['type' => '{ a: number }', 'optional' => false], true, [$template]);
        $scope->bindValue('row', $marked, template: true);
        $reads = [$scope->boundValue('row'), SealLedger::suspended(fn (): ?array => $scope->boundValue('row'))];

        return [...$reads, $scope->seedValue('row')];
    }, KeyMarks::sealsIn(...), static fn (): array => []));

    expect(array_map(KeyMarks::sealsIn(...), $seen))->toBe([[2], [3], [1]])
        ->and(array_map(KeyMarks::complete(...), $seen))->toBe([true, true, true]);
});

// Re-mint, then strip (C-A): the fresh id stands with no carrier, so the unit cannot pass with the argument's claim.
it('re-mints a written name\'s template as it strips the mark, so the unit around the read falls back', function () {
    $result = SealLedger::publishing(fn () => SealLedger::unit('test', function (): array {
        $scope = new AnalysisScope(new ReflectionClass(stdClass::class));
        $marked = KeyMarks::onValue(['type' => '{ a: number }', 'optional' => false], true, [SealLedger::seal()]);
        $scope->bindValue('row', $marked, template: true);
        $scope->writtenTemplates['row'] = true;

        return [$scope->boundValue('row')];
    }, KeyMarks::sealsIn(...), static fn (): string => 'develop'));

    // Each of the three sealed reads, with joins, with none and at the floor, registers its own re-mint.
    expect($result)->toBe('develop')
        ->and(SealLedger::stats())->toMatchArray(['registered' => 3, 'fallbacks' => ['test' => 1], 'joinless' => []]);
});

// PR #192 round 2, T6: visibility hides only a numeric key, and a constant that names no key, or throws, reads as none.
// Fix round 3: a key constant() hides is one no read with constant() names, so what stands on it rests.
it('reads the int or string a class constant keys an array by, and whether visibility hides it', function (
    string $class,
    string $constant,
    int|string|null $key,
    bool $hidden = false,
) {
    $scope = new AnalysisScope(new ReflectionClass(JoinArmFormsResource::class));
    $fetch = new ClassConstFetch(new Name($class), new Identifier($constant));

    expect([$scope->constantKeyValue($fetch), $scope->hidesKey($fetch)])->toBe([$key, $hidden]);
})->with([
    'a public one' => ['self', 'BY', 'by'],
    'a private one' => ['self', 'OWN', 'by', true],
    'a protected one' => ['static', 'HELD', 'by', true],
    'a public int' => ['self', 'FIVE', 5],
    'a private int' => ['self', 'OWN_INT', null, true],
    'a protected int' => [AbstractVersionedResource::class, 'BASE_VERSION', null, true],
    'a private string PHP stores as an int' => ['self', 'OWN_NUMERIC', null, true],
    'a private numeric string PHP stores as it is' => ['self', 'OWN_FLOAT', null, true],
    'another class\'s' => [ChannelDefaults::class, 'MAX_RETRIES', 3],
    'one whose initializer throws' => [ChannelDefaults::class, 'BROKEN', null],
    'a bool' => [MergeClosureReturnedThereResource::class, 'SWITCH', null],
    'an enum case' => [Priority::class, 'High', null],
    'a missing constant' => ['self', 'NOWHERE', null],
    'a missing class' => ['Missing\\Nowhere', 'BY', null],
]);
