<?php

declare(strict_types=1);

use AbeTwoThree\LaravelTsPublish\Analyzers\Inertia\InertiaSharedDataAnalyzer;
use AbeTwoThree\LaravelTsPublish\Analyzers\ResourceAnalysis;
use AbeTwoThree\LaravelTsPublish\Analyzers\ResourceAstAnalyzer;
use AbeTwoThree\LaravelTsPublish\Ast\Analysis\AnalysisMemo;
use AbeTwoThree\LaravelTsPublish\Ast\Analysis\DroppedUnionArms;
use AbeTwoThree\LaravelTsPublish\Ast\Analysis\SealLedger;
use AbeTwoThree\LaravelTsPublish\Ast\Arrays\Read\KeyMarks;
use AbeTwoThree\LaravelTsPublish\Ast\Arrays\Shape\MergeHold;
use AbeTwoThree\LaravelTsPublish\Ast\AstEngine;
use AbeTwoThree\LaravelTsPublish\Ast\Members\MethodReturnTypeResolver;
use AbeTwoThree\LaravelTsPublish\Ast\Parsing\AstParser;
use AbeTwoThree\LaravelTsPublish\Support\AnalysisWarnings;
use AbeTwoThree\LaravelTsPublish\Tests\Fixtures\Http\Resources\CoalesceJoins\CoalesceBoundArgumentResource;
use AbeTwoThree\LaravelTsPublish\Tests\Fixtures\Http\Resources\CoalesceJoins\CoalesceDeclareGuardResource;
use AbeTwoThree\LaravelTsPublish\Tests\Fixtures\Http\Resources\CoalesceJoins\CoalesceFilledLocalOverKeyResource;
use AbeTwoThree\LaravelTsPublish\Tests\Fixtures\Http\Resources\CoalesceJoins\CoalesceGuardedClosureResource;
use AbeTwoThree\LaravelTsPublish\Tests\Fixtures\Http\Resources\CoalesceJoins\CoalesceGuardHelperRoadResource;
use AbeTwoThree\LaravelTsPublish\Tests\Fixtures\Http\Resources\CoalesceJoins\CoalesceGuardLiteralResource;
use AbeTwoThree\LaravelTsPublish\Tests\Fixtures\Http\Resources\CoalesceJoins\CoalesceGuardParentResource;
use AbeTwoThree\LaravelTsPublish\Tests\Fixtures\Http\Resources\CoalesceJoins\CoalesceGuardPropertyResource;
use AbeTwoThree\LaravelTsPublish\Tests\Fixtures\Http\Resources\CoalesceJoins\CoalesceGuardSpreadRoadResource;
use AbeTwoThree\LaravelTsPublish\Tests\Fixtures\Http\Resources\CoalesceJoins\CoalesceHelperMergeSpreadResource;
use AbeTwoThree\LaravelTsPublish\Tests\Fixtures\Http\Resources\CoalesceJoins\CoalesceJoinsHelpersResource;
use AbeTwoThree\LaravelTsPublish\Tests\Fixtures\Http\Resources\CoalesceJoins\CoalesceKeyBeforeHelperSpreadResource;
use AbeTwoThree\LaravelTsPublish\Tests\Fixtures\Http\Resources\CoalesceJoins\CoalesceKeyBeforeLocalMergeResource;
use AbeTwoThree\LaravelTsPublish\Tests\Fixtures\Http\Resources\CoalesceJoins\CoalesceKeyBeforeParentMergeResource;
use AbeTwoThree\LaravelTsPublish\Tests\Fixtures\Http\Resources\CoalesceJoins\CoalesceLocalSpreadResource;
use AbeTwoThree\LaravelTsPublish\Tests\Fixtures\Http\Resources\CoalesceJoins\CoalesceLoopClosureResource;
use AbeTwoThree\LaravelTsPublish\Tests\Fixtures\Http\Resources\CoalesceJoins\CoalesceMarkCarryResource;
use AbeTwoThree\LaravelTsPublish\Tests\Fixtures\Http\Resources\CoalesceJoins\CoalesceNestedSpreadResource;
use AbeTwoThree\LaravelTsPublish\Tests\Fixtures\Http\Resources\CoalesceJoins\CoalesceNullClosureResource;
use AbeTwoThree\LaravelTsPublish\Tests\Fixtures\Http\Resources\CoalesceJoins\CoalesceParentLiteralMergeSpreadResource;
use AbeTwoThree\LaravelTsPublish\Tests\Fixtures\Http\Resources\CoalesceJoins\CoalesceParentMergeSpreadResource;
use AbeTwoThree\LaravelTsPublish\Tests\Fixtures\Http\Resources\CoalesceJoins\CoalesceSpreadMergingOtherResource;
use AbeTwoThree\LaravelTsPublish\Tests\Fixtures\Http\Resources\CoalesceJoins\CoalesceSpreadRequestResource;
use AbeTwoThree\LaravelTsPublish\Tests\Fixtures\Http\Resources\EmptyBranchBlockReadResource;
use AbeTwoThree\LaravelTsPublish\Tests\Fixtures\Http\Resources\ExitingBlockReadResource;
use AbeTwoThree\LaravelTsPublish\Tests\Fixtures\Http\Resources\JoinedWhenLooseDefaultResource;
use AbeTwoThree\LaravelTsPublish\Tests\Fixtures\Http\Resources\KeyBuiltLocalBlockPathResource;
use AbeTwoThree\LaravelTsPublish\Tests\Fixtures\Http\Resources\KeyBuiltLocalGapResource;
use AbeTwoThree\LaravelTsPublish\Tests\Fixtures\Http\Resources\KeyBuiltLocalScopesResource;
use AbeTwoThree\LaravelTsPublish\Tests\Fixtures\Http\Resources\KeyBuiltLocalValueResource;
use AbeTwoThree\LaravelTsPublish\Tests\Fixtures\Http\Resources\MergeClosureGuardResource;
use AbeTwoThree\LaravelTsPublish\Tests\Fixtures\Http\Resources\MergeClosureHelperLocalsResource;
use AbeTwoThree\LaravelTsPublish\Tests\Fixtures\Http\Resources\MergeClosureIntKeyResource;
use AbeTwoThree\LaravelTsPublish\Tests\Fixtures\Http\Resources\MergeClosureLocalKeyUnsetResource;
use AbeTwoThree\LaravelTsPublish\Tests\Fixtures\Http\Resources\MergeClosureLocalPlusResource;
use AbeTwoThree\LaravelTsPublish\Tests\Fixtures\Http\Resources\MergeClosureOverriddenKeysResource;
use AbeTwoThree\LaravelTsPublish\Tests\Fixtures\Http\Resources\MergeClosureReturnedThereResource;
use AbeTwoThree\LaravelTsPublish\Tests\Fixtures\Http\Resources\MergeClosureShadowedValueResource;
use AbeTwoThree\LaravelTsPublish\Tests\Fixtures\Http\Resources\MergeClosureUnimportedLocalResource;
use AbeTwoThree\LaravelTsPublish\Tests\Fixtures\Http\Resources\MergedLocalResource;
use AbeTwoThree\LaravelTsPublish\Tests\Fixtures\Http\Resources\MergeLift\AppendedMergeBeforeFillResource;
use AbeTwoThree\LaravelTsPublish\Tests\Fixtures\Http\Resources\MergeLift\FilledThenAppendedMergeResource;
use AbeTwoThree\LaravelTsPublish\Tests\Fixtures\Http\Resources\MergeLift\ShortCircuitAppendedMergeResource;
use AbeTwoThree\LaravelTsPublish\Tests\Fixtures\Http\Resources\PlusThenCoalesceResource;
use AbeTwoThree\LaravelTsPublish\Tests\Fixtures\Http\Resources\ReadLocalHelperLocalsResource;
use AbeTwoThree\LaravelTsPublish\Tests\Fixtures\Http\Resources\ReturnedBodylessParentChildResource;
use AbeTwoThree\LaravelTsPublish\Tests\Fixtures\Http\Resources\ReturnedBranchLocalKeyUnsetResource;
use AbeTwoThree\LaravelTsPublish\Tests\Fixtures\Http\Resources\ReturnedBranchReplacedResource;
use AbeTwoThree\LaravelTsPublish\Tests\Fixtures\Http\Resources\ReturnedCastLoneVariableResource;
use AbeTwoThree\LaravelTsPublish\Tests\Fixtures\Http\Resources\ReturnedCastPartialHelperResource;
use AbeTwoThree\LaravelTsPublish\Tests\Fixtures\Http\Resources\ReturnedClassBranchesResource;
use AbeTwoThree\LaravelTsPublish\Tests\Fixtures\Http\Resources\ReturnedClassResetResource;
use AbeTwoThree\LaravelTsPublish\Tests\Fixtures\Http\Resources\ReturnedCoalesceBranchWhenResource;
use AbeTwoThree\LaravelTsPublish\Tests\Fixtures\Http\Resources\ReturnedCoalesceKeyResource;
use AbeTwoThree\LaravelTsPublish\Tests\Fixtures\Http\Resources\ReturnedCoalesceMergeWhenResource;
use AbeTwoThree\LaravelTsPublish\Tests\Fixtures\Http\Resources\ReturnedCoalesceNullableWhenResource;
use AbeTwoThree\LaravelTsPublish\Tests\Fixtures\Http\Resources\ReturnedCoalescePlusWhenResource;
use AbeTwoThree\LaravelTsPublish\Tests\Fixtures\Http\Resources\ReturnedCoalesceReplacedWhenResource;
use AbeTwoThree\LaravelTsPublish\Tests\Fixtures\Http\Resources\ReturnedCoalesceSeedWhenResource;
use AbeTwoThree\LaravelTsPublish\Tests\Fixtures\Http\Resources\ReturnedCoalesceSpreadWhenResource;
use AbeTwoThree\LaravelTsPublish\Tests\Fixtures\Http\Resources\ReturnedCoalesceSwitchWhenResource;
use AbeTwoThree\LaravelTsPublish\Tests\Fixtures\Http\Resources\ReturnedCoalesceUnheldSeedResource;
use AbeTwoThree\LaravelTsPublish\Tests\Fixtures\Http\Resources\ReturnedCoalesceUnsetWhenResource;
use AbeTwoThree\LaravelTsPublish\Tests\Fixtures\Http\Resources\ReturnedCoalesceWhenBranchSetResource;
use AbeTwoThree\LaravelTsPublish\Tests\Fixtures\Http\Resources\ReturnedCoalesceWhenClosureResource;
use AbeTwoThree\LaravelTsPublish\Tests\Fixtures\Http\Resources\ReturnedCoalesceWhenLoadedResource;
use AbeTwoThree\LaravelTsPublish\Tests\Fixtures\Http\Resources\ReturnedCoalesceWhenLocalResource;
use AbeTwoThree\LaravelTsPublish\Tests\Fixtures\Http\Resources\ReturnedCoalesceWhenNullResource;
use AbeTwoThree\LaravelTsPublish\Tests\Fixtures\Http\Resources\ReturnedCoalesceWhenResource;
use AbeTwoThree\LaravelTsPublish\Tests\Fixtures\Http\Resources\ReturnedCoalesceWhenRewrittenResource;
use AbeTwoThree\LaravelTsPublish\Tests\Fixtures\Http\Resources\ReturnedConditionalUnsetKeyResource;
use AbeTwoThree\LaravelTsPublish\Tests\Fixtures\Http\Resources\ReturnedDeclinedBareSpreadResource;
use AbeTwoThree\LaravelTsPublish\Tests\Fixtures\Http\Resources\ReturnedDeclinedSpreadResource;
use AbeTwoThree\LaravelTsPublish\Tests\Fixtures\Http\Resources\ReturnedDeclinedStaticSpreadResource;
use AbeTwoThree\LaravelTsPublish\Tests\Fixtures\Http\Resources\ReturnedDecliningParentChildResource;
use AbeTwoThree\LaravelTsPublish\Tests\Fixtures\Http\Resources\ReturnedDecliningParentResource;
use AbeTwoThree\LaravelTsPublish\Tests\Fixtures\Http\Resources\ReturnedDynamicKeyAloneResource;
use AbeTwoThree\LaravelTsPublish\Tests\Fixtures\Http\Resources\ReturnedDynamicKeyResource;
use AbeTwoThree\LaravelTsPublish\Tests\Fixtures\Http\Resources\ReturnedDynamicUnsetKeyResource;
use AbeTwoThree\LaravelTsPublish\Tests\Fixtures\Http\Resources\ReturnedElseifChainResource;
use AbeTwoThree\LaravelTsPublish\Tests\Fixtures\Http\Resources\ReturnedEnumKeyResetResource;
use AbeTwoThree\LaravelTsPublish\Tests\Fixtures\Http\Resources\ReturnedEnumResourceBranchesResource;
use AbeTwoThree\LaravelTsPublish\Tests\Fixtures\Http\Resources\ReturnedEnumResourceResetResource;
use AbeTwoThree\LaravelTsPublish\Tests\Fixtures\Http\Resources\ReturnedEnumSpreadResetResource;
use AbeTwoThree\LaravelTsPublish\Tests\Fixtures\Http\Resources\ReturnedFilterThenAppendedResource;
use AbeTwoThree\LaravelTsPublish\Tests\Fixtures\Http\Resources\ReturnedFilterThenOpaqueResource;
use AbeTwoThree\LaravelTsPublish\Tests\Fixtures\Http\Resources\ReturnedForLoopResetResource;
use AbeTwoThree\LaravelTsPublish\Tests\Fixtures\Http\Resources\ReturnedGuardedVariableResource;
use AbeTwoThree\LaravelTsPublish\Tests\Fixtures\Http\Resources\ReturnedGuardOnlyVariableResource;
use AbeTwoThree\LaravelTsPublish\Tests\Fixtures\Http\Resources\ReturnedHelperParameterKeyUnsetResource;
use AbeTwoThree\LaravelTsPublish\Tests\Fixtures\Http\Resources\ReturnedHelperVariableResource;
use AbeTwoThree\LaravelTsPublish\Tests\Fixtures\Http\Resources\ReturnedInterpolatedUnsetKeyResource;
use AbeTwoThree\LaravelTsPublish\Tests\Fixtures\Http\Resources\ReturnedJoinedKeyUnsetResource;
use AbeTwoThree\LaravelTsPublish\Tests\Fixtures\Http\Resources\ReturnedLocalKeyUnsetResource;
use AbeTwoThree\LaravelTsPublish\Tests\Fixtures\Http\Resources\ReturnedLocalOperandsResource;
use AbeTwoThree\LaravelTsPublish\Tests\Fixtures\Http\Resources\ReturnedLoopResetResource;
use AbeTwoThree\LaravelTsPublish\Tests\Fixtures\Http\Resources\ReturnedMergeClosureVariableResource;
use AbeTwoThree\LaravelTsPublish\Tests\Fixtures\Http\Resources\ReturnedMergeVariableResource;
use AbeTwoThree\LaravelTsPublish\Tests\Fixtures\Http\Resources\ReturnedMixedUnsetKeyResource;
use AbeTwoThree\LaravelTsPublish\Tests\Fixtures\Http\Resources\ReturnedNestedKeyResource;
use AbeTwoThree\LaravelTsPublish\Tests\Fixtures\Http\Resources\ReturnedNestedLoopResetResource;
use AbeTwoThree\LaravelTsPublish\Tests\Fixtures\Http\Resources\ReturnedNestedUnsetKeyResource;
use AbeTwoThree\LaravelTsPublish\Tests\Fixtures\Http\Resources\ReturnedNumericKeyResource;
use AbeTwoThree\LaravelTsPublish\Tests\Fixtures\Http\Resources\ReturnedOnlyVariableResource;
use AbeTwoThree\LaravelTsPublish\Tests\Fixtures\Http\Resources\ReturnedOpaqueBesideReadableResource;
use AbeTwoThree\LaravelTsPublish\Tests\Fixtures\Http\Resources\ReturnedOpaqueHelperResource;
use AbeTwoThree\LaravelTsPublish\Tests\Fixtures\Http\Resources\ReturnedOpaqueParentChildResource;
use AbeTwoThree\LaravelTsPublish\Tests\Fixtures\Http\Resources\ReturnedOpaqueVariableResource;
use AbeTwoThree\LaravelTsPublish\Tests\Fixtures\Http\Resources\ReturnedOptionalResetResource;
use AbeTwoThree\LaravelTsPublish\Tests\Fixtures\Http\Resources\ReturnedParameterKeyUnsetResource;
use AbeTwoThree\LaravelTsPublish\Tests\Fixtures\Http\Resources\ReturnedParentWithResource;
use AbeTwoThree\LaravelTsPublish\Tests\Fixtures\Http\Resources\ReturnedPartialHelperResource;
use AbeTwoThree\LaravelTsPublish\Tests\Fixtures\Http\Resources\ReturnedPartialValueResource;
use AbeTwoThree\LaravelTsPublish\Tests\Fixtures\Http\Resources\ReturnedPartlyReadSpreadResource;
use AbeTwoThree\LaravelTsPublish\Tests\Fixtures\Http\Resources\ReturnedPushedKeyResource;
use AbeTwoThree\LaravelTsPublish\Tests\Fixtures\Http\Resources\ReturnedReadableHelperResource;
use AbeTwoThree\LaravelTsPublish\Tests\Fixtures\Http\Resources\ReturnedReadableHelperVariableResource;
use AbeTwoThree\LaravelTsPublish\Tests\Fixtures\Http\Resources\ReturnedReferenceKeyUnsetResource;
use AbeTwoThree\LaravelTsPublish\Tests\Fixtures\Http\Resources\ReturnedRejectedHelperResource;
use AbeTwoThree\LaravelTsPublish\Tests\Fixtures\Http\Resources\ReturnedReplacedVariableResource;
use AbeTwoThree\LaravelTsPublish\Tests\Fixtures\Http\Resources\ReturnedRequiredResetResource;
use AbeTwoThree\LaravelTsPublish\Tests\Fixtures\Http\Resources\ReturnedSeedItemsResource;
use AbeTwoThree\LaravelTsPublish\Tests\Fixtures\Http\Resources\ReturnedSelfReadConfigResource;
use AbeTwoThree\LaravelTsPublish\Tests\Fixtures\Http\Resources\ReturnedSelfReadHelperResource;
use AbeTwoThree\LaravelTsPublish\Tests\Fixtures\Http\Resources\ReturnedSelfReadUnknownResource;
use AbeTwoThree\LaravelTsPublish\Tests\Fixtures\Http\Resources\ReturnedSelfReplaceAppendResource;
use AbeTwoThree\LaravelTsPublish\Tests\Fixtures\Http\Resources\ReturnedSelfReplaceDynamicResource;
use AbeTwoThree\LaravelTsPublish\Tests\Fixtures\Http\Resources\ReturnedSelfSpreadGuardResource;
use AbeTwoThree\LaravelTsPublish\Tests\Fixtures\Http\Resources\ReturnedSelfSpreadResource;
use AbeTwoThree\LaravelTsPublish\Tests\Fixtures\Http\Resources\ReturnedShapedLoneVariableResource;
use AbeTwoThree\LaravelTsPublish\Tests\Fixtures\Http\Resources\ReturnedSignatureUnsetResource;
use AbeTwoThree\LaravelTsPublish\Tests\Fixtures\Http\Resources\ReturnedSkippingParentChildResource;
use AbeTwoThree\LaravelTsPublish\Tests\Fixtures\Http\Resources\ReturnedSkippingParentResource;
use AbeTwoThree\LaravelTsPublish\Tests\Fixtures\Http\Resources\ReturnedThrowingBranchResource;
use AbeTwoThree\LaravelTsPublish\Tests\Fixtures\Http\Resources\ReturnedTryLiteralThenOpaqueResource;
use AbeTwoThree\LaravelTsPublish\Tests\Fixtures\Http\Resources\ReturnedUnionAssignResource;
use AbeTwoThree\LaravelTsPublish\Tests\Fixtures\Http\Resources\ReturnedUnmodeledOnlyResource;
use AbeTwoThree\LaravelTsPublish\Tests\Fixtures\Http\Resources\ReturnedUnmodeledParentResource;
use AbeTwoThree\LaravelTsPublish\Tests\Fixtures\Http\Resources\ReturnedUnsetKeyResource;
use AbeTwoThree\LaravelTsPublish\Tests\Fixtures\Http\Resources\ReturnedUnsetLiteralKeyResource;
use AbeTwoThree\LaravelTsPublish\Tests\Fixtures\Http\Resources\ReturnedUnsetParentKeyResource;
use AbeTwoThree\LaravelTsPublish\Tests\Fixtures\Http\Resources\ReturnedUnsetWithKeyResource;
use AbeTwoThree\LaravelTsPublish\Tests\Fixtures\Http\Resources\ReturnedVanishingKeyResource;
use AbeTwoThree\LaravelTsPublish\Tests\Fixtures\Http\Resources\ReturnedVanishingSpreadResource;
use AbeTwoThree\LaravelTsPublish\Tests\Fixtures\Http\Resources\ReturnedWhileLoopResetResource;
use AbeTwoThree\LaravelTsPublish\Tests\Fixtures\Http\Resources\WalkReadsEveryResource;
use AbeTwoThree\LaravelTsPublish\Tests\Fixtures\Services\ReturnedVariableLinesService;
use AbeTwoThree\LaravelTsPublish\Tests\Unit\Analyzers\Inertia\Fixtures\MiddlewareWithReturnedVariable;
use AbeTwoThree\LaravelTsPublish\Transformers\BroadcastEventTransformer;
use AbeTwoThree\LaravelTsPublish\Transformers\ResourceTransformer;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use PhpParser\Node;
use PhpParser\NodeFinder;
use Workbench\App\Enums\Status;
use Workbench\App\Events\ManifestAssembled;
use Workbench\App\Http\Resources\CategoryBranchesResource;
use Workbench\App\Http\Resources\PostBuiltValuesResource;
use Workbench\App\Http\Resources\ReturnedParentVariableResource;
use Workbench\App\Http\Resources\ReturnedVariableBranchesResource;
use Workbench\App\Http\Resources\ReturnedVariableResource;
use Workbench\App\Http\Resources\Spreads\BaseFormsSpreadResource;
use Workbench\App\Http\Resources\Spreads\BranchedBaseFallbackResource;
use Workbench\App\Http\Resources\Spreads\ClosureCollectReadsResource;
use Workbench\App\Http\Resources\TagDefaultsResource;
use Workbench\App\Http\Resources\TagParentDefaultsResource;
use Workbench\App\Models\Category;
use Workbench\App\Models\Image;
use Workbench\App\Models\Post;
use Workbench\App\Models\Tag;
use Workbench\App\Models\User;
use Workbench\App\Services\QuoteLinesService;
use Workbench\App\ValueObjects\CreditLine;
use Workbench\App\ValueObjects\MailRecipient;
use Workbench\App\ValueObjects\Spreads\OptionsHolder;

/**
 * The members a resource publishes, one `name: type` or `name?: type` per key, in order.
 *
 * @param  class-string  $class
 */
function returnedVariableMembers(string $class): string
{
    return collect((new ResourceTransformer($class))->properties)
        ->map(fn (array $p, string $name): string => $name.($p['optional'] ? '?' : '').': '.$p['type'])
        ->implode('; ');
}

/**
 * The members a resource publishes for the named keys, one `name: type` or `name?: type` per key, in order.
 *
 * @param  class-string  $class
 * @param  list<string>  $keys
 */
function returnedVariableMembersOf(string $class, array $keys): string
{
    return collect((new ResourceTransformer($class))->properties)
        ->only($keys)
        ->map(fn (array $p, string $name): string => $name.($p['optional'] ? '?' : '').': '.$p['type'])
        ->implode('; ');
}

/**
 * What Laravel sends for a post with the given attributes, under a request with the given query.
 *
 * @param  array<string, mixed>  $attributes
 * @param  array<string, string>  $query
 * @return array<array-key, mixed>
 */
function sentPostBuiltValues(array $attributes, array $query = []): array
{
    $post = new Post;
    $post->forceFill(['id' => 4, 'title' => 'Hello', ...$attributes]);

    return new PostBuiltValuesResource($post)->resolve(Request::create('/', 'GET', $query));
}

/**
 * The walk of `$d` over a method body given as source, read on a resource over Post.
 *
 * @param  class-string  $subject  the resource whose methods the body calls
 */
function walkedVariable(string $body, string $subject = ReturnedHelperVariableResource::class): ResourceAnalysis
{
    $analyzer = new class(new ReflectionClass($subject), Post::class) extends ResourceAstAnalyzer
    {
        /**
         * The walk of `$d` over a body.
         *
         * @param  array<Node\Stmt>  $stmts
         */
        public function walkD(array $stmts): ResourceAnalysis
        {
            return $this->resolveVariableReturnAnalysis($stmts, 'd');
        }
    };

    return $analyzer->walkD(resolve(AstParser::class)->parseSource('<?php '.$body));
}

/**
 * The members the walk of `$d` publishes over a method body given as source, one `name: type` per key, in order.
 *
 * @param  class-string  $subject  the resource whose methods the body calls
 */
function walkedMembers(string $body, string $subject = ReturnedHelperVariableResource::class): string
{
    return implode('; ', array_map(
        fn (array $p): string => $p['name'].($p['optional'] ? '?' : '').': '.$p['type'],
        walkedVariable($body, $subject)->properties,
    ));
}

/**
 * The members the walk of `$d` publishes over a method body given as source, read as a sealed subject unit reads it,
 * so a `??=` of a key the walk proves the variable lacks writes its default.
 *
 * @param  class-string  $subject  the resource whose methods the body calls
 */
function sealedWalkedMembers(string $body, string $subject = ReturnedHelperVariableResource::class): string
{
    $walk = fn (): ResourceAnalysis => walkedVariable($body, $subject);
    $analysis = SealLedger::publishing(fn (): ResourceAnalysis => SealLedger::unit('subject', $walk, KeyMarks::deliveredIn(...), $walk));

    return implode('; ', array_map(
        fn (array $p): string => $p['name'].($p['optional'] ? '?' : '').': '.$p['type'],
        $analysis->properties,
    ));
}

test('a toArray() that returns a variable publishes the keys its writes set', function () {
    expect(returnedVariableMembers(ReturnedVariableResource::class))
        ->toBe('id: number; name: string; slug?: string; posts_count?: number; quote: { unit: string; tax: number }');
});

test('a returned variable starts from any whole array the first-return fallback reads', function (string $class, string $expected) {
    expect(returnedVariableMembers($class))->toBe($expected);
})->with([
    'parent::toArray()' => [
        ReturnedParentVariableResource::class,
        'id: number; name: string; created_at: string | null; updated_at: string | null; display_name: string',
    ],
    '$this->only()' => [ReturnedOnlyVariableResource::class, 'id: number; name: string; label: string'],
    'array_merge()' => [ReturnedMergeVariableResource::class, 'id: number; name: string; label: string'],
    '$this->method()' => [ReturnedHelperVariableResource::class, 'id: number; name: string; label: string'],
    '+= keeps the key already set' => [ReturnedUnionAssignResource::class, 'id: number; name: string'],
    'a spread of itself, the later key winning' => [ReturnedSelfSpreadResource::class, 'id: number; name: number'],
    'a whole re-assignment, which drops the earlier keys' => [ReturnedReplacedVariableResource::class, 'name: string'],
]);

test('a returned variable is a branch beside a literal and a return [] guard', function () {
    expect(returnedVariableMembers(ReturnedVariableBranchesResource::class))->toBe('id?: number; name?: string');
});

test('a self-spread variable beside a return [] guard publishes its keys optional', function () {
    expect(returnedVariableMembers(ReturnedSelfSpreadGuardResource::class))->toBe('id?: string');
});

test('a key re-set to a value that can vanish publishes optional', function (string $class) {
    expect(returnedVariableMembers($class))->toBe('id: number; a?: Post[]');
})->with([
    'a merged whole-array write' => [ReturnedVanishingSpreadResource::class],
    'a key write' => [ReturnedVanishingKeyResource::class],
]);

test('a key re-set unconditionally to a value that cannot vanish stays required', function () {
    expect(returnedVariableMembers(ReturnedRequiredResetResource::class))->toBe('a: string');
});

test('a key re-set conditionally keeps an optional old value optional, beside the new one', function () {
    expect(returnedVariableMembers(ReturnedOptionalResetResource::class))->toBe('a?: Post[] | number');
});

test('a re-set key keeps only the last write\'s channel', function (string $class) {
    // The transformer imports only the tokens a type spells, so the enum channel itself is what a stale entry shows in.
    $analysis = (new ResourceAstAnalyzer(new ReflectionClass($class), Post::class))->analyze();
    $transformer = new ResourceTransformer($class);

    expect($analysis->hasFqcnChannel('status'))->toBeFalse()
        ->and(returnedVariableMembers($class))->toBe('id: number; status: string')
        ->and([...$transformer->typeImports, ...$transformer->valueImports])->toBe([]);
})->with([
    'a merged whole-array write' => [ReturnedEnumSpreadResetResource::class],
    'a key write' => [ReturnedEnumKeyResetResource::class],
]);

test('a variable the walk cannot read is skipped, so the literal branch keeps its keys required', function () {
    expect(returnedVariableMembers(ReturnedOpaqueVariableResource::class))->toBe('id: number; name: string');
});

test('a base read as nothing never turns a literal\'s keys optional, and adds the variable\'s own keys optional', function (string $class) {
    expect(returnedVariableMembers($class))->toBe('id: number; x?: number');
})->with([
    'parent::toArray() with no model' => [ReturnedUnmodeledParentResource::class],
    'only() with no model' => [ReturnedUnmodeledOnlyResource::class],
]);

test('a base not read completely never turns a literal\'s keys optional, and adds the variable\'s own keys optional', function (string $class, string $members) {
    expect(returnedVariableMembers($class))->toBe($members);
})->with([
    'a helper returning the model\'s toArray()' => [ReturnedOpaqueHelperResource::class, 'id: number; name: string; extra?: boolean'],
    'a helper building on the model\'s toArray()' => [
        ReturnedPartialHelperResource::class, 'id: number; name: string; kind?: string; extra?: boolean',
    ],
    'a parent whose own toArray() it cannot read' => [ReturnedOpaqueParentChildResource::class, 'id: number; name: string; extra?: boolean'],
    'a helper whose own variable the gate rejects' => [ReturnedRejectedHelperResource::class, 'id: number; name: string; extra?: boolean'],
]);

test('a helper base read completely still makes the variable a branch', function (string $class) {
    expect(returnedVariableMembers($class))->toBe('id: number; name: string; extra?: boolean');
})->with([
    'a helper returning a literal' => [ReturnedReadableHelperResource::class],
    'a helper returning a readable variable' => [ReturnedReadableHelperVariableResource::class],
]);

test('a value read only partly still leaves the variable a branch', function () {
    expect(returnedVariableMembers(ReturnedPartialValueResource::class))
        ->toBe('id: number; name: string; meta?: { kind: string }');
});

test('a variable with a write the walk does not read never turns a literal\'s keys optional', function (string $class) {
    expect(returnedVariableMembers($class))->toBe('id: number; name: string');
})->with([
    'a dynamic key' => [ReturnedDynamicKeyResource::class],
    'an appended key' => [ReturnedPushedKeyResource::class],
    'a nested key' => [ReturnedNestedKeyResource::class],
    'a ??= of a key it lacks, which the walk now writes as the default, beside a literal holding that key' => [ReturnedCoalesceKeyResource::class],
]);

// A written int key is read as resolveKeyName() reads a literal's; beside a named key, a resource keeps it.
test('a variable write to an int or int-constant key publishes that key', function () {
    expect(array_map(fn (array $property): string => $property['type'], new ResourceTransformer(ReturnedNumericKeyResource::class)->properties))
        ->toBe(['id' => 'number', 42 => 'string', 3 => 'boolean']);
});

test('a variable with an unset() key is a branch beside the literal, so a key either one lacks publishes optional', function () {
    expect(returnedVariableMembers(ReturnedUnsetKeyResource::class))->toBe('id: number; name?: string; slug?: string');
});

test('an unset() on a parent::toArray() base drops the key and its import channel', function () {
    $analysis = (new ResourceAstAnalyzer(new ReflectionClass(ReturnedUnsetParentKeyResource::class), Tag::class))->analyze();

    expect(returnedVariableMembers(ReturnedUnsetParentKeyResource::class))
        ->toBe('id: number; name: string; slug: string; created_at: string | null; updated_at: string | null; products?: Product[]')
        ->and($analysis->hasFqcnChannel('posts'))->toBeFalse();
});

test('an unset() on a literal base drops the key', function () {
    expect(returnedVariableMembers(ReturnedUnsetLiteralKeyResource::class))->toBe('id: number; name: string');
});

test('an unset() on a parent::with() base drops the key', function () {
    $published = array_map(
        fn (array $p): string => $p['name'].($p['optional'] ? '?' : '').': '.$p['type'],
        resolve(AstEngine::class)->analyze(ReturnedUnsetWithKeyResource::class, 'with')->properties,
    );

    expect($published)->toBe(['version: string']);
});

test('an unset() inside an if makes the key optional', function () {
    expect(returnedVariableMembers(ReturnedConditionalUnsetKeyResource::class))->toBe('id: number; name?: string');
});

test('an unset() of a dynamic or nested key keeps the variable skipped', function (string $class, string $expected) {
    expect(returnedVariableMembers($class))->toBe($expected);
})->with([
    'a dynamic key' => [ReturnedDynamicUnsetKeyResource::class, 'id: number; name: string; slug?: string'],
    'an interpolated key, which can name any key' => [ReturnedInterpolatedUnsetKeyResource::class, 'id: number; name: string; slug?: string'],
    'a nested key' => [ReturnedNestedUnsetKeyResource::class, 'id: number; meta: { name: string }'],
]);

test('a variable with a write the walk cannot name still publishes what the walk reads when returned alone', function () {
    expect(returnedVariableMembers(ReturnedDynamicKeyAloneResource::class))->toBe('id: number');
});

test('a lone variable read leniently keeps the method\'s casts and @return shape', function (string $class, string $expected) {
    expect(returnedVariableMembers($class))->toBe($expected);
})->with([
    'method-level #[TsCasts]' => [
        ReturnedCastLoneVariableResource::class,
        'id: number; meta: Record<string, string>; injected: number',
    ],
    'the method\'s @return shape' => [ReturnedShapedLoneVariableResource::class, 'id: number; meta: string'],
    'a cast over a helper base not read completely' => [ReturnedCastPartialHelperResource::class, 'meta: Record<string, string>'],
]);

test('a variable beside only a return [] guard is read leniently as a branch', function () {
    expect(returnedVariableMembers(ReturnedGuardOnlyVariableResource::class))->toBe('id?: number');
});

test('a skipped variable beside a return the sweep does not take leaves the first return read', function (string $class) {
    expect(returnedVariableMembers($class))->toBe('id: number; name: string');
})->with([
    'a filter, then a variable on an unreadable base' => [ReturnedFilterThenOpaqueResource::class],
    'a filter, then a variable with an appended key' => [ReturnedFilterThenAppendedResource::class],
    'a literal inside try, then a variable on an unreadable base' => [ReturnedTryLiteralThenOpaqueResource::class],
]);

test('a skipped variable beside one read completely leaves that one its required keys', function () {
    expect(returnedVariableMembers(ReturnedOpaqueBesideReadableResource::class))->toBe('id: number; name: string; y: number; x?: number');
});

test('a return a parent\'s sweep skips makes a child variable built on it skip, and leaves the parent\'s own shape', function (string $parent, string $parentShape, string $child) {
    expect(returnedVariableMembers($parent))->toBe($parentShape)
        ->and(returnedVariableMembers($child))->toBe('id: number; name: string; extra?: boolean');
})->with([
    'a return beside its literal' => [
        ReturnedSkippingParentResource::class, 'id: number', ReturnedSkippingParentChildResource::class,
    ],
    'a return the first-return fallback leaves unread' => [
        ReturnedDecliningParentResource::class, '', ReturnedDecliningParentChildResource::class,
    ],
]);

test('a parent delegating to no model makes a child variable built on it skip', function () {
    expect(returnedVariableMembers(ReturnedBodylessParentChildResource::class))->toBe('id: number; name: string; extra?: boolean');
});

// At a JsonResource, parent::with() is the `$with` default and parent::jsonSerialize() the subject's toArray().
test('a parent call to a method other than toArray() over a JsonResource publishes none of the model\'s keys', function (string $method, array $members) {
    $published = array_map(
        fn (array $p): string => $p['name'].($p['optional'] ? '?' : '').': '.$p['type'],
        resolve(AstEngine::class)->analyze(ReturnedParentWithResource::class, $method)->properties,
    );

    expect($published)->toBe($members);
})->with([
    'a variable built on parent::with()' => ['with', ['extra: string']],
    'a return of parent::jsonSerialize()' => ['jsonSerialize', ['id: number']],
]);

test('the body fallback types a with() built on parent::with() by the keys it writes', function () {
    expect(resolve(MethodReturnTypeResolver::class)->resolve(ReturnedParentWithResource::class, 'with')['type'] ?? null)
        ->toBe('{ extra: string }');
});

test('a returned variable is a branch only when the walk reads every whole write to it', function (string $body, bool $reads) {
    $analyzer = new class(new ReflectionClass(ReturnedHelperVariableResource::class), Tag::class) extends ResourceAstAnalyzer
    {
        /**
         * Whether the branch gate reads `$d` in a body that seeds it with nothing.
         *
         * @param  array<Node>  $stmts
         */
        public function readsD(array $stmts): bool
        {
            return $this->readsVariableArray($stmts, 'd', null);
        }
    };

    expect($analyzer->readsD(resolve(AstParser::class)->parseSource('<?php '.$body)))->toBe($reads);
})->with([
    'a literal base, whose key writes never count against it' => ['$d = ["a" => 1]; $d["b"] = 2; $d["n"] += 1; $d["n"]++;', true],
    'a += of an array the walk reads' => ['$d = ["a" => 1]; $d += ["b" => 2];', true],
    'the own model only() with literal keys' => ['$d = $this->only(["id"]);', true],
    'the subject\'s own helper' => ['$d = $this->basics();', true],
    'a += and no assignment' => ['$d += ["b" => 2];', false],
    'an opaque base' => ['$d = $this->resource->toArray();', false],
    'only() with runtime keys' => ['$d = $this->only($keys);', false],
    'a helper the subject lacks' => ['$d = $this->noSuchHelper();', false],
    'a .= write' => ['$d = ["a" => 1]; $d .= "x";', false],
    'a foreach target' => ['$d = ["a" => 1]; foreach ($rows as $d) {}', false],
    'a reference' => ['$d = ["a" => 1]; $e = &$d;', false],
    'a closure that uses it by reference' => ['$d = ["a" => 1]; $f = function () use (&$d) {};', false],
]);

test('a key written in a try, catch or switch body publishes optional', function () {
    expect(returnedVariableMembers(ReturnedGuardedVariableResource::class))
        ->toBe('id: number; slug?: string; failed?: boolean; color?: string | null');
});

test('a broadcastWith() that returns a variable publishes its keys', function () {
    $properties = (new BroadcastEventTransformer(ManifestAssembled::class))->properties;

    expect(array_map(fn (array $p): string => ($p['optional'] ? '?' : '').$p['type'], $properties))
        ->toBe(['parcelId' => 'number', 'carrier' => 'string', 'priority' => '?string']);
});

test('a share() that returns a variable publishes its keys', function () {
    $analyzer = Mockery::mock(InertiaSharedDataAnalyzer::class)
        ->makePartial()
        ->shouldAllowMockingProtectedMethods();

    $analyzer->shouldReceive('discoverMiddlewareClass')->andReturn(MiddlewareWithReturnedVariable::class);

    expect($analyzer->analyze()['sharedPageProps'] ?? null)->toBe('{ appName: string, userId?: number }');
});

test('the body fallback reads a vague helper that returns a variable, and reads a mixed one as a value', function (string $class, string $method, string $expected) {
    expect(resolve(MethodReturnTypeResolver::class)->resolve($class, $method)['type'] ?? null)->toBe($expected);
})->with([
    'a static helper' => [ReturnedVariableLinesService::class, 'lines', '{ unit: string; tax: number }'],
    'a container instance' => [QuoteLinesService::class, 'lines', '{ unit: string; tax: number }'],
    'a literal beside a variable' => [ReturnedVariableLinesService::class, 'mixedLines', '{ unit: string } | { unit: string; tax: number }'],
]);

test('a spread the analyzer declines leaves the variable not read completely, so the literal keeps its keys', function (string $class) {
    $tag = new Tag;
    $tag->forceFill(['id' => 9, 'name' => 'php']);
    $sent = fn (bool $compact): array => new $class($tag)
        ->resolve(Request::create('/', 'GET', ['compact' => $compact ? '1' : '0']));

    expect(returnedVariableMembers($class))->toBe('id: number; name: string')
        ->and($sent(true))->toBe(['id' => 9, 'name' => 'php'])
        ->and($sent(false))->toBe(['id' => 9, 'name' => 'php']);
})->with([
    'a $this-> spread' => [ReturnedDeclinedSpreadResource::class],
    'a self:: spread' => [ReturnedDeclinedStaticSpreadResource::class],
    'a bare call spread' => [ReturnedDeclinedBareSpreadResource::class],
]);

test('a spread resource read only partly leaves a variable built on it a branch, so a key only the literal sets is optional', function () {
    $tag = new Tag;
    $tag->forceFill(['id' => 9, 'name' => 'php']);
    $sent = fn (bool $compact): array => new ReturnedPartlyReadSpreadResource($tag)
        ->resolve(Request::create('/', 'GET', ['compact' => $compact ? '1' : '0']));

    expect(returnedVariableMembers(ReturnedPartlyReadSpreadResource::class))->toBe('id: number; extra?: number')
        ->and($sent(true))->toBe(['id' => 9, 'extra' => 1])
        ->and($sent(false))->toBe(['id' => 9, 'name' => 'php']);
});

test('a key the branches of an if chain write holds each branch\'s value, required when every branch writes it', function () {
    expect(returnedVariableMembers(CategoryBranchesResource::class))->toBe(
        'id: number; label: number | string; mode: number | string; top: CategoryResource | null; '
        .'tier: string | number | boolean; first_only?: boolean; described?: boolean',
    );
});

test('Laravel sends each required key of an if chain on every path, with a value its type admits', function () {
    $parent = new Category;
    $parent->forceFill(['id' => 1, 'name' => 'Root', 'slug' => 'root', 'is_active' => true, 'sort_order' => 1, 'description' => 'd']);
    $parent->setRelation('parent', null);
    $second = new Category;
    $second->forceFill(['id' => 2, 'name' => 'A', 'slug' => 'a', 'is_active' => false, 'sort_order' => 2]);
    $second->setRelation('parent', $parent);
    $third = new Category;
    $third->forceFill(['id' => 3, 'name' => 'B', 'slug' => 'b', 'is_active' => false, 'sort_order' => 3]);
    $third->setRelation('parent', null);

    $sent = array_map(
        fn (Category $category): array => json_decode(json_encode(new CategoryBranchesResource($category)->resolve(Request::create('/'))), true),
        [$parent, $second, $third],
    );

    expect(array_column($sent, 'mode'))->toBe([1, 'off', 'off'])
        ->and(array_map(fn (array $row): bool => $row['top'] === null, $sent))->toBe([true, false, true])
        ->and(array_column($sent, 'tier'))->toBe(['first', 2, false])
        ->and(array_column($sent, 'label'))->toBe(['Root', 2, 3])
        ->and(array_map(fn (array $row): array => array_keys($row), $sent))->toBe([
            ['id', 'label', 'mode', 'top', 'tier', 'first_only', 'described'],
            ['id', 'label', 'mode', 'top', 'tier'],
            ['id', 'label', 'mode', 'top', 'tier'],
        ]);
});

test('a whole write in one branch of an if chain replaces the keys there', function () {
    $tag = new Tag;
    $tag->forceFill(['id' => 9, 'name' => 'php', 'slug' => 'php-slug']);
    $sent = fn (bool $slim): array => new ReturnedBranchReplacedResource($tag)
        ->resolve(Request::create('/', 'GET', ['slim' => $slim ? '1' : '0']));

    expect(returnedVariableMembers(ReturnedBranchReplacedResource::class))->toBe('id?: number; name?: string; slug?: string')
        ->and($sent(false))->toBe(['id' => 9, 'name' => 'php'])
        ->and($sent(true))->toBe(['slug' => 'php-slug']);
});

test('a key a loop re-sets keeps the value it held before as one more arm', function () {
    $child = new Category;
    $child->forceFill(['id' => 5]);
    $sent = function (array $children): array {
        $category = new Category;
        $category->forceFill(['id' => 4]);
        $category->setRelation('children', $category->newCollection($children));

        return new ReturnedLoopResetResource($category)->resolve(Request::create('/'));
    };

    expect(returnedVariableMembers(ReturnedLoopResetResource::class))->toBe('id: number; mode: number | string; child?: number')
        ->and($sent([]))->toBe(['id' => 4, 'mode' => 1])
        ->and($sent([$child]))->toBe(['id' => 4, 'mode' => 'nested', 'child' => 5]);
});

test('a value a branch cannot type drops beside a typed one, and a lone null stays, as a ternary\'s arms do', function (string $body, string $members) {
    expect(walkedMembers($body))->toBe($members);
})->with([
    'beside a value held before' => ['$d = ["a" => 1]; if ($x) { $d["a"] = $nowhere; }', 'a: number'],
    'beside a lone null' => ['$d = []; if ($x) { $d["b"] = null; } else { $d["b"] = $nowhere; }', 'b: null'],
    'in every branch' => ['$d = []; if ($x) { $d["c"] = $nowhere; } else { $d["c"] = $nowhere; }', 'c: unknown'],
]);

// PHP's `+` keeps a key that exists, a held null included, and `??` reads past an unset or null one, so a default lands
// where a branch skipped the key; a when() value is set and stays.
test('a + or ?? lays its default on a key the walk may lack, and leaves a key it always holds', function (string $body, string $members) {
    expect(walkedMembers($body))->toBe($members);
})->with([
    'a ?? self-read over an if-built base' => [
        '$d = ["id" => 0]; if ($x) { $d["by"] = $this->resource->title; } $d["by"] = $d["by"] ?? "z";',
        'id: number; by: string',
    ],
    'a ?? self-read over an empty base' => [
        '$d = []; if ($x) { $d["by"] = $this->resource->title; } $d["by"] = $d["by"] ?? "z";',
        'by: string',
    ],
    'a += over a branch-set key' => ['$d = ["id" => 0]; if ($x) { $d["k"] = 1; } $d += ["k" => "z"];', 'id: number; k: number | string'],
    'a += of an untypable value, which drops beside the typed one' => [
        '$d = ["id" => 0]; if ($x) { $d["k"] = 1; } $d += ["k" => $this->resource->nowhere];',
        'id: number; k: number',
    ],
    'a += over an untypable value a branch set' => [
        '$d = ["id" => 0]; if ($x) { $d["k"] = $this->resource->nowhere; } $d += ["k" => "none"];',
        'id: number; k: unknown',
    ],
    'a += over an untypable value a loop set' => [
        '$d = ["id" => 0]; foreach ($rows as $i) { if ($i > 1) { $d["k"] = $i; } } $d += ["k" => "none"];',
        'id: number; k: unknown',
    ],
    'a + base over an untypable value a mergeWhen() sets' => [
        '$d = ["id" => 0, $this->mergeWhen($x, ["k" => $this->resource->nowhere])] + ["k" => "z"];',
        'id: number; k: unknown',
    ],
    'a += that may not run' => [
        '$d = ["id" => 0]; if ($x) { $d["k"] = 1; } if ($y) { $d += ["k" => "z"]; }',
        'id: number; k?: number | string',
    ],
    'a ??= past a += that laid a when() value where a branch skipped the key' => [
        '$d = ["id" => 0]; if ($x) { $d["k"] = 1; } $d += ["k" => $this->when($y, 2)]; $d["k"] ??= "z";',
        'id: number; k?: number',
    ],
    'a ??= past a += over a when() value a branch set' => [
        '$d = ["id" => 0]; if ($x) { $d["k"] = $this->when($y, 1); } $d += ["k" => 2]; $d["k"] ??= "z";',
        'id: number; k?: number',
    ],
    'a ??= past a += that may not run' => [
        '$d = ["id" => 0]; if ($x) { $d["k"] = 1; } if ($y) { $d += ["k" => $this->when($z, 2)]; } $d["k"] ??= "z";',
        'id: number; k?: number | string',
    ],
    'a + over a when() key' => ['$d = ["by" => $this->when($x, 1)] + ["by" => "z"];', 'by?: number'],
    'a += over a when() key' => ['$d = ["by" => $this->when($x, 1)]; $d += ["by" => "z"];', 'by?: number'],
    'a ?? self-read over a when() key' => ['$d = ["by" => $this->when($x, "a")]; $d["by"] = $d["by"] ?? "z";', 'by?: string'],
    'a ?? self-read whose default a when() may remove, over an if-built base' => [
        '$d = ["id" => 0]; if ($x) { $d["k"] = 1; } $d["k"] = $d["k"] ?? $this->when($y, 2);',
        'id: number; k?: number',
    ],
    'a ?? self-read whose default a when() may remove, over an empty base' => [
        '$d = []; if ($x) { $d["k"] = 1; } $d["k"] = $d["k"] ?? $this->when($y, 2);',
        'k?: number',
    ],
    'a ?? self-read over a ternary base' => [
        '$d = $x ? ["by" => $this->resource->title] : []; $d["by"] = $d["by"] ?? "z";',
        'by: string',
    ],
    'a + over a local the read sees two writes of' => ['$a = []; if ($x) { $a["k"] = 1; } $d = $a + ["k" => "x"];', ''],
]);

// A `+=` that always runs sets the key where the branch skipped it, unless its right may lack the key too, so the `??=`
// default lands only past a right that may.
test('a ??= past a += lands its default only where the += may leave the key unset', function () {
    $sent = [];

    foreach ([0, 1, 2, 3, 4, 5] as $id) {
        $post = new Post;
        $post->forceFill(['id' => $id]);
        $payload = new PlusThenCoalesceResource($post)->resolve(Request::create('/'));
        $sent[] = [$payload['laid']['k'] ?? null, $payload['maybe_laid']['k'] ?? null];
    }

    expect(returnedVariableMembers(PlusThenCoalesceResource::class))
        ->toBe('laid: { id: number; k?: number }; maybe_laid: { id: number; k?: number | string }')
        ->and($sent)->toBe([[2, 'z'], [2, 'z'], [null, null], [1, 1], [1, 1], [1, 1]]);
});

/**
 * The warning that a `+` on line 1 left out an untypable value its right laid beside a typed one.
 */
function plusLeftOutMessage(string $value): string
{
    return "The value on line 1 leaves out `{$value}`, which could not be typed beside the typed values it joins, so its "
        .'published type may not admit every value it sends. Give what it reads a return type or a `@return` docblock.';
}

// The union keeps the left's typed value alone, so the run names the untypable value the right laid there.
test('a + or += that leaves out the untypable value its right lays beside a typed one warns, naming it', function (string $body, string $members, array $warned) {
    AnalysisWarnings::reset();
    DroppedUnionArms::start();

    try {
        $published = walkedMembers($body);
    } finally {
        $recorded = DroppedUnionArms::stop();
    }

    expect($published)->toBe($members)
        ->and(array_column(AnalysisWarnings::all(), 'message'))->toBe(array_column($warned, 0))
        ->and(array_map(fn (array $arm): string => $arm['expression'].' '.$arm['site'], $recorded))->toBe(array_column($warned, 1));
})->with([
    'a += of a literal' => [
        '$d = ["id" => 0]; if ($x) { $d["k"] = 1; } $d += ["k" => cache("k")];',
        'id: number; k: number',
        [[plusLeftOutMessage('\\cache("k")'), '\\cache("k") plus-union']],
    ],
    'a + base' => [
        '$d = ["id" => 0, $this->mergeWhen($x, ["k" => 1])] + ["k" => cache("k")];',
        'id: number; k: number',
        [[plusLeftOutMessage('\\cache("k")'), '\\cache("k") plus-union']],
    ],
    'a += over a key a branch sets only to null, which the default leaves the placeholder' => [
        '$d = ["id" => 0]; if ($x) { $d["k"] = null; } $d += ["k" => cache("k")];',
        'id: number; k: null',
        [[
            'The value on line 1 publishes `null`, as if it were always null, because `\\cache("k")` could not be typed and '
                .'was left out of its union. Give what it reads a return type or a `@return` docblock.',
            '\\cache("k") plus-union',
        ]],
    ],
    'a += over a when() key, which the left holds on every path' => [
        '$d = ["by" => $this->when($x, 1)]; $d += ["by" => cache("k")];',
        'by?: number',
        [],
    ],
    'a += whose left holds the key on every path' => [
        '$d = ["id" => 0, "k" => 1]; $d += ["k" => cache("k")];',
        'id: number; k: number',
        [],
    ],
    'a += over an untypable value a branch set' => [
        '$d = ["id" => 0]; if ($x) { $d["k"] = cache("k"); } $d += ["k" => cache("j")];',
        'id: number; k: unknown',
        [],
    ],
]);

// The walk first reads the default against what it holds, and throws that read away where it drops an arm.
test('a ?? self-read whose default no rule types publishes unknown and warns of nothing', function (string $body, string $members) {
    AnalysisWarnings::reset();

    expect(walkedMembers($body))->toBe($members)
        ->and(AnalysisWarnings::all())->toBe([]);
})->with([
    'over a key a branch sets' => [
        '$d = ["id" => 0]; if ($x) { $d["k"] = 1; } $d["k"] = $d["k"] ?? cache("k");',
        'id: number; k: unknown',
    ],
    'over a typed key' => ['$d = ["k" => $this->resource->title]; $d["k"] = $d["k"] ?? cache("k");', 'k: unknown'],
]);

test('a ??= of a key a sealed walk lacks writes its default, and one it cannot rule out stays unread', function (string $body, string $members) {
    expect(sealedWalkedMembers($body))->toBe($members);
})->with([
    'a literal base' => ['$d = ["a" => 1]; $d["b"] ??= "z";', 'a: number; b: string'],
    'a literal base holding null' => ['$d = ["a" => null]; $d["b"] ??= "z"; $d["a"] ??= "y";', 'a: string; b: string'],
    'inside an if' => ['$d = ["a" => 1]; if ($x) { $d["b"] ??= "z"; }', 'a: number; b?: string'],
    'inside a loop' => ['$d = ["a" => 1]; foreach ($rows as $row) { $d["b"] ??= "z"; }', 'a: number; b?: string'],
    'inside a try' => ['$d = ["a" => 1]; try { $d["b"] ??= "z"; } catch (Exception $e) {}', 'a: number; b?: string'],
    'inside a switch case' => ['$d = ["a" => 1]; switch ($x) { case 1: $d["b"] ??= "z"; }', 'a: number; b?: string'],
    'past a named unset()' => ['$d = ["a" => 1, "b" => 2]; unset($d["b"]); $d["b"] ??= "z";', 'a: number; b: string'],
    'past an unset() naming no key, which brings none' => [
        '$d = ["id" => 0, "x" => 1]; unset($d[$k]); $d["by"] ??= "z";',
        'id: number; x: number',
    ],
    'past a += it reads' => ['$d = ["a" => 1]; $d += ["c" => 2]; $d["b"] ??= "z";', 'a: number; c: number; b: string'],
    'past a whole write in every branch' => [
        'if ($x) { $d = ["a" => 1]; } else { $d = ["a" => "y"]; } $d["b"] ??= "z";',
        'a: number | string; b: string',
    ],
    'a when() default' => ['$d = ["a" => 1]; $d["b"] ??= $this->when($x, "z");', 'a: number; b?: string'],
    'a null default' => ['$d = ["a" => 1]; $d["b"] ??= null;', 'a: number; b: null'],
    'a default the engine cannot type, which could stand over a typed key' => [
        '$d = ["a" => 1]; $d["b"] ??= $this->resource->nowhere;',
        'a: number',
    ],
    'a default holding a value the engine cannot type' => [
        '$d = ["a" => 1]; $d["b"] ??= ["x" => $this->resource->nowhere, "y" => 1];',
        'a: number',
    ],
    'a default reading the variable' => ['$d = ["a" => 1]; $d["b"] ??= $d["a"];', 'a: number; b: number'],
    'a literal default the body spells whole' => [
        '$d = ["a" => 1]; $d["b"] ??= ["c" => 1, "e" => ["f" => "x"]];',
        'a: number; b: { c: number; e: { f: string } }',
    ],
    'an object default a declaration types, which may hold more keys' => [
        '/** @var array{c: int} $c */ $c = $this->resource->meta; $d = ["a" => 1]; $d["b"] ??= $c;',
        'a: number',
    ],
    'a literal default holding a value a declaration types' => [
        '/** @var array{c: int} $c */ $c = $this->resource->meta; $d = ["a" => 1]; $d["b"] ??= ["c" => $c];',
        'a: number',
    ],
    'with no whole write, where a caller may have set it' => ['$d["a"] = 1; $d["b"] ??= "z";', 'a: number'],
    'past a whole write only a branch makes' => ['if ($x) { $d = ["a" => 1]; } $d["b"] ??= "z";', 'a?: number'],
    'past Arr::set(), which may set it' => ['$d = ["id" => 0]; \Illuminate\Support\Arr::set($d, "by", 1); $d["by"] ??= "z";', 'id: number'],
    'past a key write the walk cannot name' => ['$d = ["a" => 1]; $d[$k] = 2; $d["b"] ??= "z";', 'a: number'],
    'past a whole write the walk cannot read' => ['$d = ["a" => 1]; parse_str($q, $d); $d["b"] ??= "z";', 'a: number'],
    'past a reference to it' => ['$d = ["a" => 1]; $e = &$d; $d["b"] ??= "z";', 'a: number'],
    'past a whole write read only partly' => ['$d = $this->resource->toArray(); $d["b"] ??= "z";', ''],
    'a nested key' => ['$d = ["a" => ["c" => 1]]; $d["a"]["b"] ??= "z";', 'a: { c: number }'],
    'a key built around a variable' => ['$d = ["a" => 1]; $d["k_{$x}"] ??= "z";', 'a: number'],
    'an int key, which a keyless item may number' => ['$d = ["a" => 1]; $d[0] ??= "z";', 'a: number'],
    'an int key a merge() item numbers' => ['$d = ["a" => 1, $this->merge(["b" => 2])]; $d[0] ??= "z";', 'a: number; b: number'],
    'a literal base spreading a literal' => ['$d = ["b" => 1, ...["c" => 2]]; $d["k"] ??= "z";', 'b: number; c: number; k: string'],
    'a + base of literals' => ['$d = ["b" => 1] + ["c" => 2]; $d["k"] ??= "z";', 'b: number; c: number'],
    'a key a later write goes under' => ['$d = ["a" => 1]; $d["k"] ??= []; $d["k"]["x"] = 1;', 'a: number'],
    'a key a later ??= goes under' => ['$d = ["a" => 1]; $d["k"] ??= ["c" => 1]; $d["k"]["d"] ??= 2;', 'a: number'],
    'a key a later by-reference call takes' => ['$d = ["a" => 1]; $d["k"] ??= []; array_push($d["k"], 5);', 'a: number'],
    'a key a later += adds to' => ['$d = ["a" => 1]; $d["k"] ??= []; $d["k"] += ["x" => 1];', 'a: number'],
    'a key a later write it cannot name may go under' => ['$d = ["a" => 1]; $d["k"] ??= []; $d[$j]["x"] = 1;', 'a: number'],
    'a key past an earlier return of the variable' => ['$d = ["a" => 1]; if ($x) { return $d; } $d["k"] ??= "z";', 'a: number'],
    'a key before a later return of the variable' => [
        '$d = ["a" => 1]; $d["k"] ??= "z"; if ($x) { return $d; }',
        'a: number; k: string',
    ],
    'a key beside a later write under another key, which the read does not allow' => [
        '$d = ["a" => 1]; $d["k"] ??= "z"; $d["m"]["x"] = 1;',
        'a: number',
    ],
    'a number default a later .= rewrites' => ['$d = ["a" => 1]; $d["k"] ??= 0; $d["k"] .= "x";', 'a: number; k: string'],
    'a null default a later .= rewrites' => ['$d = ["a" => 1]; $d["k"] ??= null; $d["k"] .= "x";', 'a: number; k: string'],
    'a null default a later ++ rewrites' => ['$d = ["a" => 1]; $d["k"] ??= null; $d["k"]++;', 'a: number; k: number'],
    'a number default a later ++ rewrites' => ['$d = ["a" => 1]; $d["k"] ??= 0; $d["k"]++;', 'a: number; k: number'],
    'a string default a later .= rewrites' => ['$d = ["a" => 1]; $d["k"] ??= ""; $d["k"] .= "x";', 'a: number; k: string'],
]);

// The walk reads a `??=` only where every other write to the variable is one it reads beside it; any other leaves the
// default unread, as develop reads it.
test('a ??= of a key a sealed walk lacks writes its default only beside the writes the read allows', function (string $body, string $members) {
    expect(sealedWalkedMembers($body))->toBe($members);
})->with([
    'a plain = of another key' => ['$d = ["a" => 1]; $d["k"] ??= "z"; $d["m"] = 2;', 'a: number; k: string; m: number'],
    'a plain = of the key itself' => ['$d = ["a" => 1]; $d["k"] ??= 0; $d["k"] = "x";', 'a: number; k: string'],
    'a plain = of the variable' => [
        '$d = ["a" => 1]; $d["k"] ??= "z"; if ($x) { $d = ["a" => 2]; }',
        'a: number; k?: string',
    ],
    'a += of the variable before' => ['$d = ["a" => 1]; $d += ["c" => 2]; $d["k"] ??= "z";', 'a: number; c: number; k: string'],
    'a += of the variable after' => ['$d = ["a" => 1]; $d["k"] ??= "z"; $d += ["k" => 5];', 'a: number; k: string'],
    'another ??=' => ['$d = ["a" => 1]; $d["k"] ??= "z"; $d["j"] ??= 1;', 'a: number; k: string; j: number'],
    'an unset() of a key it names' => ['$d = ["a" => 1]; $d["k"] ??= "z"; unset($d["a"]);', 'k: string'],
    'a pure read' => ['$d = ["a" => 1]; $d["k"] ??= "z"; $n = count($d); $d["m"] = $d["a"];', 'a: number; k: string; m: number'],
    'a call that takes it by value' => ['$d = ["a" => 1]; $d["k"] ??= "z"; $s = json_encode($d);', 'a: number; k: string'],
    'a facade call, which __callStatic() takes by value' => [
        '$d = ["a" => 1]; $d["k"] ??= "z"; \\Illuminate\\Support\\Facades\\Log::debug("x", $d);',
        'a: number; k: string',
    ],
    'a write the read does not allow, before the last whole write' => [
        '$d = ["m" => 1]; $d["m"] .= "x"; $d = ["a" => 1]; $d["k"] ??= "z";',
        'a: number; k: string',
    ],
    'a ++ of the key after a null default' => ['$d = ["a" => 1]; $d["k"] ??= null; ++$d["k"];', 'a: number; k: number'],
    'a -- of the key after a number default' => ['$d = ["a" => 1]; $d["k"] ??= 0; $d["k"]--;', 'a: number; k: number'],
    'a compound write to another key' => ['$d = ["a" => 1, "m" => 1]; $d["k"] ??= 0; $d["m"] .= "x";', 'a: number; m: string; k: number'],
    'an unset() naming no key after it' => ['$d = ["a" => 1]; $d["k"] ??= "z"; unset($d[$j]);', 'a: number'],
    'a nested unset()' => ['$d = ["a" => ["c" => 1]]; $d["k"] ??= "z"; unset($d["a"]["c"]);', 'a: { c: number }'],
    'an append' => ['$d = ["a" => 1]; $d["k"] ??= "z"; $d[] = 1;', 'a: number'],
    'a by-reference foreach' => ['$d = ["a" => 1]; $d["k"] ??= "z"; foreach ($d as &$v) { $v = 2; } unset($v);', 'a: number'],
    'a destructuring write' => ['$d = ["a" => 1]; $d["k"] ??= "z"; [$d["m"]] = [2];', 'a: number'],
    'a data_set() of another key' => ['$d = ["a" => 1]; $d["k"] ??= "z"; data_set($d, "m", 2);', 'a: number'],
    'an array_push()' => ['$d = ["a" => 1]; $d["k"] ??= "z"; array_push($d, 2);', 'a: number'],
    'a call this cannot name' => ['$d = ["a" => 1]; $d["k"] ??= "z"; $other->fill($d);', 'a: number'],
    'a closure writing it by reference' => ['$d = ["a" => 1]; $d["k"] ??= "z"; $f = function () use (&$d) { $d["m"] = 2; };', 'a: number'],
]);

// The walk reads a write only as its own statement, never through a reference an array item holds, and a whole write
// as the keys it may bring only where the body spells them, so a `??=` beside any other stays unread.
test('a ??= of a key a sealed walk lacks stays unread beside a write the walk may not read as it runs', function (string $body, string $members) {
    expect(sealedWalkedMembers($body))->toBe($members);
})->with([
    'an & item of a literal after it' => [
        '$d = ["a" => 1]; $d["k"] ??= "z"; $refs = [&$d]; $refs[0]["k"] = 5;',
        'a: number',
    ],
    'an & item of a literal before the last whole write' => [
        '$refs = [&$d]; $d = ["a" => 1]; $d["k"] ??= "z"; $refs[0]["k"] = 5;',
        'a: number',
    ],
    'an & item of a call_user_func_array() argument' => [
        '$d = ["a" => 1]; $d["k"] ??= "z"; call_user_func_array([$this, "fill"], [&$d]);',
        'a: number',
    ],
    'an unpacked & item' => ['$d = ["a" => 1]; $d["k"] ??= "z"; $this->fill(...[&$d]);', 'a: number'],
    'a by-reference destructuring of it' => [
        '$d = ["a" => 1]; $d["k"] ??= "z"; ["k" => &$r] = $d; $r = 5;',
        'a: number',
    ],
    'a chained key write' => ['$d = ["a" => 1]; $d["k"] ??= "z"; $d["m"] = $d["k"] = 5;', 'a: number; m: unknown'],
    'a key write inside a condition' => ['$d = ["a" => 1]; $d["k"] ??= "z"; $x && ($d["k"] = 5);', 'a: number'],
    'a key write as an if condition' => [
        '$d = ["a" => 1]; $d["k"] ??= "z"; if ($d["k"] = 5) { $d["m"] = 1; }',
        'a: number; m?: number',
    ],
    'a key write inside a call argument' => ['$d = ["a" => 1]; $d["k"] ??= "z"; count([$d["k"] = 5]);', 'a: number'],
    'a whole = spreading a value the body does not spell' => [
        '$d = ["a" => 1]; $d["k"] ??= "z"; $d = [...$d, ...$more];',
        'a: number',
    ],
    'a whole = in a branch of a value the body does not spell' => [
        '$d = ["a" => 1]; $d["k"] ??= "z"; if ($x) { $d = $this->only(["id"]); }',
        'a?: number; id?: number',
    ],
    'a += of a value the body does not spell after a default in a branch' => [
        '$d = ["a" => 1]; if ($x) { $d["k"] ??= "z"; } $d += $this->only(["id"]);',
        'a: number; id: number',
    ],
    'an extract()' => ['$d = ["a" => 1]; $d["k"] ??= "z"; extract(["d" => ["k" => 5]]);', 'a: number'],
    'a call this cannot name before the last whole write, which may keep a reference' => [
        '$o->bind($d); $d = ["a" => 1]; $d["k"] ??= "z"; $o->poke();',
        'a: number',
    ],
    'a reference taken before the last whole write' => [
        '$e = &$d; $d = ["a" => 1]; $d["k"] ??= "z"; $e["k"] = 5;',
        'a: number',
    ],
    'a closure importing it by reference before the last whole write' => [
        '$f = function () use (&$d) { $d["k"] = 5; }; $d = ["a" => 1]; $d["k"] ??= "z"; $f();',
        'a: number',
    ],
    'a key a template names, written after it' => [
        '$d = ["a" => 1]; $d["k_a"] ??= "z"; $d["k_{$x}"] = 5;',
        'a: number; [key: `k_${string}`]: number | undefined',
    ],
    'an unset() of a key a template names, after it' => [
        '$d = ["a" => 1]; $d["k_a"] ??= "z"; unset($d["k_{$x}"]);',
        'a: number',
    ],
    'a return of it before the last whole write' => [
        '$d = ["a" => 1]; if ($x) { return $d; } $d = ["a" => 2]; $d["k"] ??= "z";',
        'a: number',
    ],
    'a variable variable' => ['$d = ["a" => 1]; $d["k"] ??= "z"; $n = "d"; $$n["k"] = 5;', 'a: number'],
    'an eval' => ['$d = ["a" => 1]; $d["k"] ??= "z"; eval("\$d[\"k\"] = 5;");', 'a: number'],
    'an include' => ['$d = ["a" => 1]; $d["k"] ??= "z"; include "fill.php";', 'a: number'],
]);

// A whole write reads the variable again, so the default is the walk's to keep only where no later write re-reads it;
// a `+=` of a literal lays its keys under the default.
test('a ??= of a key a sealed walk lacks reads as before past a whole write, and stands under a += of a literal', function (string $body, string $members) {
    expect(sealedWalkedMembers($body))->toBe($members);
})->with([
    'a whole = spreading itself and a literal' => [
        '$d = ["a" => 1]; $d["k"] ??= "z"; $d = [...$d, "m" => 2];',
        'a: number; m: number',
    ],
    'a whole = of a helper returning a literal' => [
        '$d = ["a" => 1]; $d["k"] ??= "z"; if ($x) { $d = $this->basics(); }',
        'a?: number; id?: number; name?: unknown',
    ],
    'a += of a literal after a default in a branch' => [
        '$d = ["a" => 1]; if ($x) { $d["k"] ??= "z"; } $d += ["k" => 5];',
        'a: number; k: string | number',
    ],
    'an & item in a closure that imports nothing, whose locals are its own' => [
        '$d = ["a" => 1]; $d["k"] ??= "z"; $f = function () { $r = [&$d]; $r[0]["k"] = 5; };',
        'a: number',
    ],
]);

// PHP sends a method a class lacks to __call() or __callStatic(), which take their arguments by value; a class that
// does not load, or a parent:: in a class with none, names no callee.
test('a ??= of a key a sealed walk lacks reads past a call only where the engine names its callee', function (string $body, string $class, string $members) {
    expect(sealedWalkedMembers($body, $class))->toBe($members);
})->with([
    'a $this-> method the class lacks' => [
        '$d = ["a" => 1]; $d["k"] ??= "z"; $this->undeclared($d);',
        ReturnedHelperVariableResource::class,
        'a: number; k: string',
    ],
    'a nullsafe $this?-> method the class lacks' => [
        '$d = ["a" => 1]; $d["k"] ??= "z"; $this?->undeclared($d);',
        ReturnedHelperVariableResource::class,
        'a: number; k: string',
    ],
    'a static:: method the class lacks' => [
        '$d = ["a" => 1]; $d["k"] ??= "z"; static::undeclared($d);',
        ReturnedHelperVariableResource::class,
        'a: number; k: string',
    ],
    'a parent:: method the parent lacks' => [
        '$d = ["a" => 1]; $d["k"] ??= "z"; parent::undeclared($d);',
        ReturnedHelperVariableResource::class,
        'a: number; k: string',
    ],
    'a parent:: call in a class with no parent' => [
        '$d = ["a" => 1]; $d["k"] ??= "z"; parent::undeclared($d);',
        stdClass::class,
        'a: number',
    ],
    'a static call on a class that does not load' => [
        '$d = ["a" => 1]; $d["k"] ??= "z"; \\Missing\\Nowhere::fill($d);',
        ReturnedHelperVariableResource::class,
        'a: number',
    ],
]);

// §5.7: a default with an arm the engine cannot type is not written, so the key and the warnings read as before.
test('a ??= default with a value it cannot type reads as before and warns of nothing', function () {
    AnalysisWarnings::reset();

    expect(sealedWalkedMembers('$d = ["a" => 1]; $d["k"] ??= $x ? "z" : $this->resource->nowhere;'))->toBe('a: number')
        ->and(AnalysisWarnings::all())->toBe([]);
});

// A declaration names the keys a value must hold, never one more it may, so only a value the caller's body spells
// proves a key the helper's argument lacks unset.
test('a helper\'s ??= of a key its argument lacks writes the default only where the caller\'s body proves the argument\'s keys', function () {
    $tag = new Tag;
    $tag->forceFill(['id' => 9, 'name' => 'php']);
    $open = '{ id: number; [key: string]: unknown }';

    expect(returnedVariableMembers(ReturnedCoalesceUnheldSeedResource::class))->toBe(
        "passed: { id: number; href: string }; spread: {$open}; local: { id: number; href: string }; "
        ."built: { id: number; n: number; href: string }; set: Record<string, unknown>; returned: {$open}; "
        ."property: {$open}; from_row: Record<string, unknown>; documented: { id: number; href: number }; "
        ."early: {$open}; spread_base: {$open}; host_base: {$open}; "
        .'local_spread: { id: number; n: number; [key: string]: unknown }; '
        ."nested: {$open}; returned_early: { id: number }; concatenated: { id: number; href: string }; merged: {$open}; "
        ."merged_local: {$open}; merged_literal: { id: number; a: number; [key: string]: unknown }; declared: {$open}; "
        ."merged_built: {$open}; keyless: {$open}; constant_key: { id: number; href: number }; computed_key: {$open}; "
        ."variable_key: {$open}; merged_constant_key: { id: number; href: number }; overlaid: {$open}; "
        .'replaced: { id?: number; [key: string]: unknown }; '
        ."plus_after_branch: {$open}; aliased_local: {$open}; handed_local: {$open}; "
        ."chained_local: { id: number; n: unknown; [key: string]: unknown }; extracted_local: {$open}; "
        ."handed_base: {$open}; captured_local?: {$open}; "
        .'captured_built?: { id: number; n: number; [key: string]: unknown }; '
        .'captured_written?: { id: number }; looped_copy: { [key: `r${string}`]: unknown | undefined }',
    )->and(new ReturnedCoalesceUnheldSeedResource($tag)->resolve(Request::create('/')))->toBe([
        'passed' => ['id' => 9, 'href' => '/'],
        'spread' => ['id' => 1, 'href' => 5],
        'local' => ['id' => 9, 'href' => '/'],
        'built' => ['id' => 9, 'n' => 2, 'href' => '/'],
        'set' => ['id' => 9, 'href' => 5],
        'returned' => ['id' => 9, 'href' => 5],
        'property' => ['id' => 1, 'href' => 5],
        'from_row' => ['id' => 1, 'href' => 5, 'n' => 2],
        'documented' => ['id' => 9, 'href' => 5],
        'early' => ['id' => 9, 'href' => 5],
        'spread_base' => ['id' => 1, 'href' => 5],
        'host_base' => ['id' => 1, 'href' => 5],
        'local_spread' => ['id' => 1, 'href' => 5, 'n' => 2],
        'nested' => ['id' => 9, 'meta' => ['v' => 2]],
        'returned_early' => ['id' => 9],
        'concatenated' => ['id' => 9, 'href' => '0x'],
        'merged' => ['id' => 9, 'href' => 5],
        'merged_local' => ['id' => 9, 'href' => 5],
        'merged_literal' => ['id' => 9, 'a' => 1, 'href' => '/'],
        'declared' => ['id' => 9, 'href' => 5],
        'merged_built' => ['id' => 9, 'a' => 1, 'href' => 5],
        'keyless' => ['id' => 9, 0 => 7, 'href' => '/'],
        'constant_key' => ['id' => 9, 'href' => 5],
        'computed_key' => ['id' => 9, 'href' => 5],
        'variable_key' => ['id' => 9, 'href' => 5],
        'merged_constant_key' => ['id' => 9, 'href' => 5],
        'overlaid' => ['id' => 1, 'href' => 5],
        'replaced' => ['id' => 1, 'href' => 5],
        'plus_after_branch' => ['id' => 9, 'href' => 5],
        'aliased_local' => ['id' => 9, 'href' => 5],
        'handed_local' => ['id' => 9, 'href' => 5],
        'chained_local' => ['id' => 9, 'href' => 5, 'n' => 5],
        'extracted_local' => ['id' => 1, 'href' => 5],
        'handed_base' => ['id' => 9, 'href' => 5],
        'captured_local' => ['id' => 9, 'href' => 5],
        'captured_built' => ['id' => 9, 'n' => 2, 'href' => 5],
        'captured_written' => ['id' => 9, 'href' => 5],
        'looped_copy' => ['r1' => ['id' => 9, 'href' => '/'], 'r2' => ['id' => 9, 'href' => 5]],
    ]);
});

// A sealed `??=` stands only where each return its value reaches is one the join reads whole; past a helper, property,
// merge, `+` or ternary return, or one inside `declare`, the key reads as before; a literal guard keeps the gain.
test('a helper\'s sealed ??= reads as before beside a return its value union does not read whole', function () {
    $sent = array_map(function (int $id): array {
        $tag = new Tag;
        $tag->forceFill(['id' => $id, 'name' => 'php']);

        return new CoalesceJoinsHelpersResource($tag)->resolve(Request::create('/'));
    }, [1, 9]);

    expect(returnedVariableMembers(CoalesceJoinsHelpersResource::class))->toBe(
        'property_guard: { id: number }; helper_guard: { id: number }; merge_guard: Record<string, unknown>; '
        .'plus_guard: { id: number }; ternary_guard: { id: number }; declare_guard: Record<string, unknown>; '
        .'declare_helper_base: { id: number; [key: string]: unknown }; '
        .'helper_road_guard: { id: number } | { id: number; [key: string]: unknown }; '
        .'literal_guard: { id: number; href: number } | { id: number; href: string }; '
        .'returned_twice: { id: number; href: string } | { id: number; href: string; n: number }',
    )->and($sent)->toBe([
        [
            'property_guard' => ['id' => 1, 'href' => '/'], 'helper_guard' => ['id' => 1, 'href' => '/'],
            'merge_guard' => ['id' => 1, 'href' => '/'], 'plus_guard' => ['id' => 1, 'href' => '/'],
            'ternary_guard' => ['id' => 2, 'href' => '/'], 'declare_guard' => ['id' => 2, 'href' => '/'],
            'declare_helper_base' => ['id' => 1, 'href' => '/'], 'helper_road_guard' => ['id' => 1, 'href' => '/'],
            'literal_guard' => ['id' => 1, 'href' => '/'], 'returned_twice' => ['id' => 1, 'href' => '/', 'n' => 1],
        ],
        [
            'property_guard' => ['id' => 1, 'href' => 5], 'helper_guard' => ['id' => 1, 'href' => 5],
            'merge_guard' => ['id' => 1, 'href' => 5], 'plus_guard' => ['id' => 9, 'href' => 5],
            'ternary_guard' => ['id' => 9], 'declare_guard' => ['id' => 9],
            'declare_helper_base' => ['id' => 1, 'href' => 5], 'helper_road_guard' => ['id' => 1, 'href' => 5],
            'literal_guard' => ['id' => 1, 'href' => 5], 'returned_twice' => ['id' => 9, 'href' => '/'],
        ],
    ]);
});

test('a sealed ??= reads as before beside a toArray() return its join does not read whole', function (string $class, string $members, array $sent) {
    $payloads = array_map(function (array $query) use ($class): array {
        $tag = new Tag;
        $tag->forceFill(['id' => 9, 'name' => 'php']);

        return new $class($tag)->resolve(Request::create('/', 'GET', $query));
    }, [[], ['guard' => 1]]);

    expect(returnedVariableMembers($class))->toBe($members)
        ->and($payloads)->toBe($sent);
})->with([
    'a property guard' => [CoalesceGuardPropertyResource::class, '', [['id' => 9, 'href' => '/'], ['id' => 1, 'href' => 5]]],
    'a parent toArray() guard' => [
        CoalesceGuardParentResource::class,
        'id: number; name: string; slug: string; color: string | null; created_at: string | null; '
            .'updated_at: string | null; posts?: Post[]; products?: Product[]',
        [['id' => 9, 'href' => '/'], ['id' => 9, 'name' => 'php']],
    ],
    'a property guard beside a helper base the helper fills' => [
        CoalesceGuardHelperRoadResource::class,
        '',
        [['id' => 9, 'href' => '/'], ['id' => 1, 'href' => 5]],
    ],
    'a property guard beside a spread of a helper the helper fills' => [
        CoalesceGuardSpreadRoadResource::class,
        '',
        [['n' => 1, 'id' => 9, 'href' => '/'], ['id' => 1, 'href' => 5]],
    ],
    'a return of the local inside declare' => [CoalesceDeclareGuardResource::class, 'id: number', [['id' => 9, 'href' => '/'], ['id' => 9]]],
    'a literal guard, which the join reads whole' => [
        CoalesceGuardLiteralResource::class,
        'id: number; href: number | string',
        [['id' => 9, 'href' => '/'], ['id' => 1, 'href' => 5]],
    ],
]);

// A filled key keeps its default only where no later item may set the key again, as a spread no read reaches may, and
// a closure's only where it returns on every path, as one that runs past its last return sends null.
test('a ??= default stands past no unread spread and no closure that may end without a return', function (string $class, string $members, array $sent) {
    $payloads = array_map(function (array $visit) use ($class): array {
        $tag = new Tag;
        $tag->forceFill(['id' => $visit[0], 'name' => 'php']);

        return new $class($tag)->resolve(Request::create('/', 'GET', $visit[1]));
    }, [[1, []], [9, ['x' => ['a' => 1, 'k' => 5]]]]);

    expect(returnedVariableMembers($class))->toBe($members)->and($payloads)->toBe($sent);
})->with([
    'a spread of the request after the key' => [
        CoalesceSpreadRequestResource::class,
        'x: { a: number; [key: string]: unknown }',
        [['x' => ['a' => 1, 'k' => 'z']], ['x' => ['a' => 1, 'k' => 5]]],
    ],
    'a spread of stored overrides after the key, in a nested value' => [
        CoalesceNestedSpreadResource::class,
        'row: { x: { a: number; [key: string]: unknown } }',
        [['row' => ['x' => ['a' => 1, 'k' => 5]]], ['row' => ['x' => ['a' => 1, 'k' => 5]]]],
    ],
    'a spread of stored overrides after a filled local' => [
        CoalesceLocalSpreadResource::class,
        'x: unknown',
        [['x' => ['a' => 1, 'k' => 5]], ['x' => ['a' => 1, 'k' => 5]]],
    ],
    'a when() closure whose only return is guarded' => [
        CoalesceGuardedClosureResource::class,
        'f?: unknown',
        [['f' => null], ['f' => ['a' => 1, 'k' => 'z']]],
    ],
    'a when() closure whose only return is in a loop' => [
        CoalesceLoopClosureResource::class,
        'f?: unknown',
        [['f' => null], ['f' => ['a' => 1, 'k' => 'z']]],
    ],
    'a when() closure that returns null past its guarded return' => [
        CoalesceNullClosureResource::class,
        'f?: { a: number; k: string } | null',
        [['f' => null], ['f' => ['a' => 1, 'k' => 'z']]],
    ],
]);

// A resource's filter() lifts the merge() items a spread may hold: they win over every key after the spread and lose to
// every key before it, though the spread's read shows their keys as its own.
test('a ??= default stands on neither side of a spread that may hold a merge()', function (string $class, string $members, array $sent) {
    $tag = new Tag;
    $tag->forceFill(['id' => 1, 'name' => 'php']);

    expect(returnedVariableMembers($class))->toBe($members)
        ->and(new $class($tag)->resolve(Request::create('/', 'GET')))->toBe($sent);
})->with([
    'a later key past another resource\'s array, which merges' => [
        CoalesceSpreadMergingOtherResource::class,
        'x: { a: number; [key: string]: unknown }',
        ['x' => ['a' => 1, 'k' => 5]],
    ],
    'a later key past the parent\'s array, which merges stored overrides' => [
        CoalesceParentMergeSpreadResource::class,
        'p: number; x: { a: number; [key: string]: unknown }',
        ['x' => ['a' => 1, 'k' => 5], 'p' => 1],
    ],
    'a later key past an own helper\'s array, which merges stored overrides' => [
        CoalesceHelperMergeSpreadResource::class,
        'x: { a: number; [key: string]: unknown }',
        ['x' => ['a' => 1, 'k' => 5]],
    ],
    'a later key past the parent\'s array, which merges a literal x' => [
        CoalesceParentLiteralMergeSpreadResource::class,
        'x: { a: number; [key: string]: unknown }; p: number',
        ['x' => ['a' => 1, 'k' => 5], 'p' => 1],
    ],
    'an earlier key that beats the filled x the parent\'s array merges' => [
        CoalesceKeyBeforeParentMergeResource::class,
        'x: { a: number; [key: string]: unknown }; p: number',
        ['x' => ['a' => 1, 'k' => 5], 'p' => 1],
    ],
    'an earlier key that beats the filled x a local\'s merge() lays' => [
        CoalesceKeyBeforeLocalMergeResource::class,
        'x: { a: number; [key: string]: unknown }',
        ['x' => ['a' => 1, 'k' => 5]],
    ],
    'an earlier key the spread helper does not hold' => [
        CoalesceKeyBeforeHelperSpreadResource::class,
        'id: number; a: number; k: string',
        ['id' => 1, 'a' => 1, 'k' => 'z'],
    ],
    'an earlier key a filled local spreads over' => [
        CoalesceFilledLocalOverKeyResource::class,
        'k: string; a: number',
        ['k' => 'z', 'a' => 1],
    ],
]);

test('a spread helper\'s ??= of a key its base lacks lays the default over the earlier key', function () {
    expect(returnedVariableMembersOf(BaseFormsSpreadResource::class, [
        'literal_base_unheld_coalesce', 'helper_base_unheld_coalesce', 'unheld_coalesce',
    ]))->toBe(
        'literal_base_unheld_coalesce: { id: number; by: string; n: number }; '
        .'helper_base_unheld_coalesce: { id: number; by: string; n: number }; unheld_coalesce: { a: number; b: string }',
    );
});

// A key's default carries past a later write, a join, a literal, a union or a copy only where each keeps every key the
// variable holds; a key a write may set, a spread or merge it cannot read, or a return the join does not read loses it.
// filled_then_branch_declared reads as develop, which types the key from the declaration alone.
test('a helper\'s ??= default carries past the writes and joins that keep the variable\'s keys, and no other', function () {
    $sent = array_map(function (int $id): array {
        $tag = new Tag;
        $tag->forceFill(['id' => $id, 'name' => 'php']);

        return new CoalesceMarkCarryResource($tag)->resolve(Request::create('/'));
    }, [1, 9]);

    expect(returnedVariableMembers(CoalesceMarkCarryResource::class))->toBe(
        'filled: { a: number; k: string }; held_key: { a: number; k: string }; past_return: { a: number }; '
        .'untyped_default: { a: number; [key: string]: unknown }; '
        .'chained_key: { a: number; [key: string]: unknown }; '
        .'matched_key: { a: number; [key: string]: unknown }; '
        .'filled_then_matched: { a: number; [key: string]: unknown }; '
        .'filled_then_branch_spread: { a: number; [key: string]: unknown }; '
        .'filled_then_branch_declared: { a: number; k?: { a: number }; [key: string]: unknown }; '
        .'held_plus: { a: number; n: number; j: string }; '
        .'overwrite_reads_key: { a: number; k: unknown[]; [key: string]: unknown }; '
        .'whole_declared: { a: number; [key: string]: unknown }; plain_overwrite: { a: number; k: string }; '
        .'keyed_then_spread: { x: { a: number; [key: string]: unknown } }; '
        .'keyed_then_merge: { x: { a: number; k: string } }; '
        .'merge_then_keyed: { x: { a: number; [key: string]: unknown } }; '
        .'spread_last: { id: number; a: number; k: string }; '
        .'spread_then_unread: { a: number; [key: string]: unknown }; '
        .'spread_then_computed: { a: number; [key: string]: unknown }; '
        .'same_text_union: { a: number; k: string }; '
        .'other_text_union: { a: number; [key: string]: unknown } | { a: number; k: number }; '
        .'copied: { id: number; k: string }; handed_copy: { id: number; [key: string]: unknown }; '
        .'bare_return: unknown; declare_guard: Record<string, unknown>; '
        .'declare_guard_spread: { q: number; a: number }; mapped_declare_guard: unknown',
    )->and($sent)->toBe([
        [
            'filled' => ['a' => 1, 'k' => 'z'],
            'held_key' => ['a' => 1, 'k' => 'z'],
            'past_return' => ['a' => 1, 'k' => 'z'],
            'untyped_default' => ['a' => 1, 'k' => null],
            'chained_key' => ['a' => 1, 'k' => 5],
            'matched_key' => ['a' => 1, 'k' => ['h']],
            'filled_then_matched' => ['a' => 1, 'k' => ['h']],
            'filled_then_branch_spread' => ['a' => 1, 'k' => 'z'],
            'filled_then_branch_declared' => ['a' => 1, 'k' => 'z'],
            'held_plus' => ['a' => 1, 'n' => 1, 'j' => 'z'],
            'overwrite_reads_key' => ['a' => 1, 'k' => ['z']],
            'whole_declared' => ['a' => 2, 'k' => 5],
            'plain_overwrite' => ['a' => 1, 'k' => 'y'],
            'keyed_then_spread' => ['x' => ['a' => 2], 'k' => 5],
            'keyed_then_merge' => ['x' => ['a' => 1, 'k' => 'z'], 'k' => 5],
            'merge_then_keyed' => ['x' => ['a' => 2], 'k' => 5],
            'spread_last' => ['id' => 0, 'a' => 1, 'k' => 'z'],
            'spread_then_unread' => ['a' => 1, 'k' => 5, 'x' => ['a' => 2]],
            'spread_then_computed' => ['a' => 1, 'k' => 'z', 'php' => 1],
            'same_text_union' => ['a' => 2, 'k' => 'y'],
            'other_text_union' => ['a' => 2, 'k' => 5],
            'copied' => ['id' => 1, 'k' => 'z'],
            'handed_copy' => ['id' => 1, 'k' => 5],
            'bare_return' => ['a' => 1, 'k' => 'z'],
            'declare_guard' => ['a' => 1, 'k' => 'z'],
            'declare_guard_spread' => ['q' => 0, 'a' => 1, 'k' => 'z'],
            'mapped_declare_guard' => [['a' => 1, 'k' => 'z']],
        ],
        [
            'filled' => ['a' => 1, 'k' => 'z'],
            'held_key' => ['a' => 1, 'k' => 'z'],
            'past_return' => ['a' => 1],
            'untyped_default' => ['a' => 1, 'k' => null],
            'chained_key' => ['a' => 1, 'k' => 5],
            'matched_key' => ['a' => 1, 'k' => ['h']],
            'filled_then_matched' => ['a' => 1, 'k' => ['h']],
            'filled_then_branch_spread' => ['a' => 2, 'k' => 5],
            'filled_then_branch_declared' => ['a' => 1, 'k' => ['a' => 2, 'k' => 5]],
            'held_plus' => ['a' => 1, 'n' => 1, 'j' => 'z'],
            'overwrite_reads_key' => ['a' => 1, 'k' => ['z']],
            'whole_declared' => ['a' => 2, 'k' => 5],
            'plain_overwrite' => ['a' => 1, 'k' => 'y'],
            'keyed_then_spread' => ['x' => ['a' => 2], 'k' => 5],
            'keyed_then_merge' => ['x' => ['a' => 1, 'k' => 'z'], 'k' => 5],
            'merge_then_keyed' => ['x' => ['a' => 2], 'k' => 5],
            'spread_last' => ['id' => 0, 'a' => 1, 'k' => 'z'],
            'spread_then_unread' => ['a' => 1, 'k' => 5, 'x' => ['a' => 2]],
            'spread_then_computed' => ['a' => 1, 'k' => 'z', 'php' => 1],
            'same_text_union' => ['a' => 1, 'k' => 'z'],
            'other_text_union' => ['a' => 1, 'k' => 'z'],
            'copied' => ['id' => 9, 'k' => 'z'],
            'handed_copy' => ['id' => 9, 'k' => 5],
            'bare_return' => null,
            'declare_guard' => ['a' => 1],
            'declare_guard_spread' => ['q' => 0, 'a' => 1],
            'mapped_declare_guard' => [['a' => 1]],
        ],
    ]);
});

// A filled local passed to a helper keeps its default there only while the helper reads it as passed; a closure that
// captures it keeps it only where the body leaves the capture unwritten.
test('a helper\'s ??= default reaches a helper or closure the local is passed to only where its keys stay as filled', function () {
    $tag = new Tag;
    $tag->forceFill(['id' => 9, 'name' => 'php']);

    expect(returnedVariableMembers(CoalesceBoundArgumentResource::class))->toBe(
        'passed: { row: { a: number; k: string } }; read_twice: { row: { c: unknown } }; '
        .'transformed: { row: unknown }; unless_null: { row?: { a: number; k: string } }; '
        .'returned_and_passed: { row: { a: number; k: string }; m: { a: number; k: string } }; '
        .'stored_and_passed: { r: { a: number; k: string }; s: { a: number; k: string } }; '
        .'key_rewritten: { data: unknown }; key_kept: { data: { a: number; k: string } }; '
        .'helper_twice: { row: { a: number; [key: string]: unknown }; u: unknown }; '
        .'captured_whole: { f?: { a: number; k: string } }; captured_body: { f?: { a: number; k: string } }; '
        .'captured_written: { label?: unknown }; captured_written_set: { label?: unknown }; '
        .'captured_offset: { label?: unknown }',
    )->and(new CoalesceBoundArgumentResource($tag)->resolve(Request::create('/')))->toBe([
        'passed' => ['row' => ['a' => 1, 'k' => 'z']],
        'read_twice' => ['row' => ['c' => 'z', 'a' => 1, 'k' => 'z']],
        'transformed' => ['row' => ['a' => 1, 'k' => 'z']],
        'unless_null' => ['row' => ['a' => 1, 'k' => 'z']],
        'returned_and_passed' => ['row' => ['a' => 1, 'k' => 'z'], 'm' => ['a' => 1, 'k' => 'z']],
        'stored_and_passed' => ['r' => ['a' => 1, 'k' => 'z'], 's' => ['a' => 1, 'k' => 'z']],
        'key_rewritten' => ['data' => ['a' => 1, 'k' => 5]],
        'key_kept' => ['data' => ['a' => 1, 'k' => 'z']],
        'helper_twice' => ['row' => ['a' => 1, 'k' => 'z'], 'u' => 'z'],
        'captured_whole' => ['f' => ['a' => 1, 'k' => 'z']],
        'captured_body' => ['f' => ['a' => 1, 'k' => 'z']],
        'captured_written' => ['label' => 3],
        'captured_written_set' => ['label' => 3],
        'captured_offset' => ['label' => 'z'],
    ]);
});

// The arm left out is the last write of its key in the branch, or before the branches for the keys held before them.
test('the join records each branch value it leaves out, a value held before the branches included', function (string $body, array $dropped) {
    DroppedUnionArms::start();

    try {
        walkedVariable($body);
    } finally {
        $recorded = DroppedUnionArms::stop();
    }

    expect(array_map(fn (array $arm): string => $arm['expression'].' '.$arm['site'], $recorded))->toBe($dropped);
})->with([
    'a branch' => ['$d = ["a" => 1]; if ($x) { $d["a"] = $nowhere; }', ['$nowhere walk-branch-join']],
    'a key held before' => ['$d = []; $d["a"] = $nowhere; if ($x) { $d["a"] = 1; }', ['$nowhere walk-branch-join']],
    'an item held before' => ['$d = ["a" => $nowhere]; foreach ($rows as $row) { $d["a"] = 1; }', ['$nowhere walk-branch-join']],
    'the last write in a branch' => [
        '$d = []; if ($x) { $d["a"] = $first; $d["a"] = $last; } else { $d["a"] = 1; }',
        ['$last walk-branch-join'],
    ],
    'every branch' => ['$d = []; if ($x) { $d["c"] = $nowhere; } else { $d["c"] = $nowhere; }', []],
    'never a sibling branch\'s write' => [
        '$d = []; $d["a"] = $first; if ($x) { $d["a"] = $other; } else { if ($y) { $d["a"] = null; } }',
        ['$first walk-branch-join', '$other walk-branch-join'],
    ],
]);

test('a branch that throws leaves the join, so Laravel sends the key only as the other branch writes it', function () {
    $tag = new Tag;
    $tag->forceFill(['id' => 9]);
    $sent = fn (bool $fail): array => new ReturnedThrowingBranchResource($tag)
        ->resolve(Request::create('/', 'GET', ['fail' => $fail ? '1' : '0']));

    expect(returnedVariableMembers(ReturnedThrowingBranchResource::class))->toBe('id: number; a: string')
        ->and($sent(false))->toBe(['id' => 9, 'a' => 'x'])
        ->and(fn () => $sent(true))->toThrow(RuntimeException::class, 'Unavailable.');
});

test('a body that ends in a throw or a return of another value leaves the join, and one returning the variable stays', function (string $body, string $members) {
    expect(walkedMembers($body))->toBe($members);
})->with([
    'a throw' => ['$d = ["id" => 1]; if ($x) { $d["a"] = 1; throw new RuntimeException(); } else { $d["a"] = "x"; }', 'id: number; a: string'],
    'a return of another value' => ['$d = ["id" => 1]; if ($x) { $d["a"] = 1; return []; } else { $d["a"] = "x"; }', 'id: number; a: string'],
    'a throw with no else' => ['$d = ["id" => 1]; if ($x) { $d["a"] = 1; throw new RuntimeException(); }', 'id: number'],
    'a loop body that throws' => ['$d = ["id" => 1]; foreach ($rows as $row) { $d["a"] = 1; throw new RuntimeException(); }', 'id: number'],
    'every body' => ['$d = ["id" => 1]; if ($x) { $d["a"] = 1; throw new RuntimeException(); } else { return []; }', 'id: number'],
    'a return of the variable' => ['$d = ["id" => 1]; if ($x) { $d["a"] = 1; return $d; } else { $d["a"] = "x"; }', 'id: number; a: number | string'],
]);

test('each branch keeps the class it types a key with, so every class a merged key spells is imported', function (string $class, string $members) {
    $imports = collect(new ResourceTransformer($class)->typeImports)->flatten()->sort()->values()->all();

    expect(returnedVariableMembers($class))->toBe($members)
        ->and($imports)->toBe(['Category', 'CategoryResource', 'PriorityType', 'StatusType', 'User', 'UserResource']);
})->with([
    'a variable a branch re-sets' => [
        ReturnedClassResetResource::class,
        'id: number; x: UserResource | CategoryResource | null; s: StatusType | PriorityType | null; who: User | Category | null',
    ],
    'two returned literals' => [
        ReturnedClassBranchesResource::class,
        'id: number; x: CategoryResource | UserResource | null; s: PriorityType | StatusType | null; who: Category | User | null',
    ],
]);

test('a body that may not run keeps the value a key held before as one more arm, as Laravel sends it', function (string $class, string $members, array $paths) {
    $tag = new Tag;
    $tag->forceFill(['id' => 9]);
    $sent = fn (array $query): array => new $class($tag)->resolve(Request::create('/', 'GET', $query));

    expect(returnedVariableMembers($class))->toBe($members)
        ->and(array_map($sent, array_column($paths, 0)))->toBe(array_column($paths, 1));
})->with([
    'a for loop' => [ReturnedForLoopResetResource::class, 'id: number; mode: number | string; seen?: boolean', [
        [['n' => '0'], ['id' => 9, 'mode' => 1]],
        [['n' => '2'], ['id' => 9, 'mode' => 'many', 'seen' => true]],
    ]],
    'a while loop' => [ReturnedWhileLoopResetResource::class, 'id: number; mode: number | string; seen?: boolean', [
        [['n' => '0'], ['id' => 9, 'mode' => 1]],
        [['n' => '2'], ['id' => 9, 'mode' => 'many', 'seen' => true]],
    ]],
    'a loop inside a loop' => [ReturnedNestedLoopResetResource::class, 'id: number; mode: number | string; seen?: boolean', [
        [['n' => '0', 'm' => '1'], ['id' => 9, 'mode' => 1]],
        [['n' => '2', 'm' => '0'], ['id' => 9, 'mode' => 1]],
        [['n' => '1', 'm' => '1'], ['id' => 9, 'mode' => 'deep', 'seen' => true]],
    ]],
    'an if/elseif chain with no else' => [ReturnedElseifChainResource::class, 'id: number; tier: number | string | boolean; first_only?: boolean', [
        [['tier' => 'a'], ['id' => 9, 'tier' => 'first', 'first_only' => true]],
        [['tier' => 'b'], ['id' => 9, 'tier' => false]],
        [[], ['id' => 9, 'tier' => 0]],
    ]],
]);

test('each branch keeps the enum it wraps a key in, so the merged key wraps each enum and imports it', function (string $class, string $type) {
    $transformer = new ResourceTransformer($class);

    expect($transformer->properties['s']['type'])->toBe($type)
        ->and(collect($transformer->valueImports)->flatten()->sort()->values()->all())->toBe(['Priority', 'Status'])
        ->and($transformer->typeImports)->toBe([]);
})->with([
    'a variable a branch re-sets' => [ReturnedEnumResourceResetResource::class, 'AsEnum<typeof Status> | AsEnum<typeof Priority> | null'],
    'two returned literals' => [ReturnedEnumResourceBranchesResource::class, 'AsEnum<typeof Priority> | AsEnum<typeof Status> | null'],
]);

test('a key\'s queued classes hold one copy per write of it, however many joins it passes', function (string $body, int $writes, bool $author) {
    $walk = walkedVariable($body);

    expect($walk->inlineEnumFqcns['meta'] ?? null)->toBe(array_fill(0, $writes, Status::class))
        ->and($walk->inlineModelFqcns['meta'] ?? null)->toBe($author ? [User::class] : null);
})->with([
    'no branch rewrites it' => [
        '$d = ["meta" => ["status" => $this->status, "author" => $this->author]]; '.implode(' ', array_map(
            fn (int $i): string => "if (\$x{$i}) { \$d['k{$i}'] = {$i}; } else { \$d['k{$i}'] = 'v'; }",
            range(1, 4),
        )).' foreach ($rows as $row) { $d["n"] = 1; }',
        1,
        true,
    ],
    'the first body of each chain rewrites it, and the later ones keep it' => [
        '$d = ["meta" => ["status" => $this->status]]; '.implode(' ', array_map(
            fn (int $i): string => "if (\$x{$i}) { \$d['meta'] = ['status' => \$this->status, 'k' => {$i}]; } "
                ."elseif (\$y{$i}) { \$d['p{$i}'] = 1; } else { \$d['q{$i}'] = 1; }",
            range(1, 4),
        )),
        5,
        false,
    ],
]);

test('a whole write that always runs in a branch replaces an unread write before it', function (string $body, string $keys, bool $complete) {
    $walk = walkedVariable($body);

    expect(implode(', ', array_map(fn (array $p): string => $p['name'].($p['optional'] ? '?' : ''), $walk->properties)))->toBe($keys)
        ->and($walk->readsCompletely)->toBe($complete);
})->with([
    'every branch replaces it' => ['$d = ["a" => 1]; $d[$k] = 2; if ($x) { $d = ["b" => 1]; } else { $d = ["c" => 1]; }', 'b?, c?', true],
    'one branch keeps it' => ['$d = ["a" => 1]; $d[$k] = 2; if ($x) { $d = ["b" => 1]; }', 'a?, b?', false],
    'a write that may not run merges into it' => ['$d = ["a" => 1]; $d[$k] = 2; try { $d = ["b" => 1]; } catch (Throwable) {}', 'a, b?', false],
]);

test('a whole return of + with a local operand publishes both sides\' keys', function (string $class, string $members, array $sent) {
    $tag = new Tag;
    $tag->forceFill(['id' => 9, 'name' => 'php']);

    expect(returnedVariableMembers($class))->toBe($members)
        ->and(new $class($tag)->resolve(Request::create('/')))->toBe($sent);
})->with([
    'a literal + a local, the left id winning' => [
        TagDefaultsResource::class, 'id: number; note: string', ['id' => 9, 'note' => 'none'],
    ],
    'parent::toArray() + a local' => [
        TagParentDefaultsResource::class,
        'id: number; name: string; slug: string; color: string | null; created_at: string | null; '
        .'updated_at: string | null; posts?: Post[]; products?: Product[]; note: string',
        ['id' => 9, 'name' => 'php', 'note' => 'none'],
    ],
]);

test('a local written once reads as its array where a variable starts from it or adds it, and where a merge reads it', function (string $class, string $members, array $sent) {
    $tag = new Tag;
    $tag->forceFill(['id' => 9]);

    expect(returnedVariableMembers($class))->toBe($members)
        ->and(new $class($tag)->resolve(Request::create('/')))->toBe($sent);
})->with([
    'a variable\'s base and its +=' => [
        ReturnedLocalOperandsResource::class, 'note: string; id: number; flag: boolean', ['note' => 'none', 'id' => 9, 'flag' => true],
    ],
    'merge()' => [MergedLocalResource::class, 'id: number; note: string', ['id' => 9, 'note' => 'none']],
]);

// A closure sees an outer local only through `use`, and a write of its own replaces it. The engine still reads one a
// merge closure neither imports nor writes, through AnalysisScope::writesSeenBy(), but Laravel throws `Undefined
// variable` there.
test('a merge closure adds with + a local it imports, and its own local in place of the method\'s of that name', function () {
    $tag = new Tag;
    $tag->forceFill(['id' => 9, 'name' => 'php', 'slug' => 'php-slug']);

    expect(returnedVariableMembers(MergeClosureLocalPlusResource::class))
        ->toBe('id: number; name: string; note: string; slug: string; flag: boolean')
        ->and(new MergeClosureLocalPlusResource($tag)->resolve(Request::create('/')))
        ->toBe(['id' => 9, 'name' => 'php', 'note' => 'none', 'slug' => 'php-slug', 'flag' => true]);
});

test('a merge closure adds with + an outer local it neither imports nor writes, where Laravel throws', function () {
    $tag = new Tag;
    $tag->forceFill(['id' => 9, 'name' => 'php']);

    expect(returnedVariableMembers(MergeClosureUnimportedLocalResource::class))->toBe('id: number; name: string; note: string')
        ->and(fn () => new MergeClosureUnimportedLocalResource($tag)->resolve(Request::create('/')))
        ->toThrow(ErrorException::class, 'Undefined variable $extra');
});

test('a spread helper reads its own locals inside a merge closure, and while its caller reads a local of the same name', function (string $class, string $members, array $sent) {
    $tag = new Tag;
    $tag->forceFill(['id' => 9, 'name' => 'php', 'slug' => 'php']);

    expect(returnedVariableMembers($class))->toBe($members)
        ->and(new $class($tag)->resolve(Request::create('/')))->toBe($sent);
})->with([
    'inside a merge closure' => [
        MergeClosureHelperLocalsResource::class, 'id: number; note: string; name: string', ['id' => 9, 'note' => 'none', 'name' => 'php'],
    ],
    'while its caller reads $defaults' => [
        ReadLocalHelperLocalsResource::class, 'id: number; note: string; x: number', ['id' => 9, 'note' => 'none', 'x' => 1],
    ],
]);

test('a mixed unset() removes each literal key and leaves only the unnamed one unread', function () {
    $mixed = walkedVariable('$d = ["a" => 1, "b" => 2, "c" => 3]; unset($d["a"], $d[$k]);');
    $named = walkedVariable('$d = ["a" => 1, "b" => 2, "c" => 3]; unset($d["a"], $d["b"]);');

    expect(returnedVariableMembers(ReturnedMixedUnsetKeyResource::class))->toBe('id: number; slug: string')
        ->and(array_column($mixed->properties, 'name'))->toBe(['b', 'c'])
        ->and($mixed->readsCompletely)->toBeFalse()
        ->and(array_column($named->properties, 'name'))->toBe(['c'])
        ->and($named->readsCompletely)->toBeTrue();
});

test('an unset() of a key a literal local holds removes that key', function (string $class, string $members, array $paths) {
    $tag = new Tag;
    $tag->forceFill(['id' => 9, 'name' => 'php', 'slug' => 'php']);
    $sent = fn (array $query): array => new $class($tag)->resolve(Request::create('/', 'GET', $query));

    expect(returnedVariableMembers($class))->toBe($members)
        ->and(array_map($sent, array_column($paths, 0)))->toBe(array_column($paths, 1));
})->with([
    'beside a literal' => [ReturnedLocalKeyUnsetResource::class, 'id: number; name?: string', [
        [['compact' => '1'], ['id' => 9, 'name' => 'php']],
        [['compact' => '0'], ['id' => 9]],
    ]],
    'inside an if branch' => [ReturnedBranchLocalKeyUnsetResource::class, 'id: number; name?: string; slug?: string', [
        [['slim' => '0'], ['id' => 9, 'name' => 'php', 'slug' => 'php']],
        [['slim' => '1'], ['id' => 9]],
    ]],
    // The second closure returns alone a variable an unset() it cannot name may shrink, so it merges each key optional.
    'in a merge closure that imports it, beside one whose own local shadows it' => [MergeClosureLocalKeyUnsetResource::class, 'id: number; name: string; color?: string | null; label?: string', [
        [['hide' => ''], ['id' => 9, 'name' => 'php', 'color' => null, 'label' => 'php']],
        [['hide' => 'color'], ['id' => 9, 'name' => 'php', 'label' => 'php']],
    ]],
    // A local that may hold another value at the unset() names no key, so the variable stays skipped.
    'a local an if may rewrite names no key' => [ReturnedJoinedKeyUnsetResource::class, 'id: number; name: string; slug?: string', [
        [['compact' => '1'], ['id' => 9, 'name' => 'php']],
        [['n' => '0'], ['id' => 9]],
        [['n' => '1'], ['id' => 9, 'slug' => 'php']],
    ]],
    'a local a reference rewrites names no key' => [ReturnedReferenceKeyUnsetResource::class, 'id: number; name: string; slug?: string', [
        [['compact' => '1'], ['id' => 9, 'name' => 'php']],
        [['compact' => '0'], ['id' => 9, 'slug' => 'php']],
    ]],
    'a parameter names no key' => [ReturnedParameterKeyUnsetResource::class, 'id: number; name: string; slug?: string', [
        [['compact' => '1'], ['id' => 9, 'name' => 'php']],
        [['compact' => '0'], ['id' => 9]],
    ]],
    'a parameter written once only after the unset() names no key' => [
        ReturnedHelperParameterKeyUnsetResource::class, 'id: number; name: string; slug: string', [[[], ['id' => 9, 'slug' => 'php']]],
    ],
]);

// Every signature entry admits `undefined`, so the entry that can still name the unset key stays sound.
test('an unset() of a literal key keeps a signature entry that can name it, which admits undefined', function () {
    $tag = new Tag;
    $tag->forceFill(['id' => 9, 'name' => 'php', 'slug' => 'php']);
    $sent = fn (string $suffix): array => new ReturnedSignatureUnsetResource($tag)
        ->resolve(Request::create('/', 'GET', ['suffix' => $suffix]));

    expect(returnedVariableMembers(ReturnedSignatureUnsetResource::class))
        ->toBe('id: number; [key: `slug${string}`]: string | undefined')
        ->and($sent(''))->toBe(['id' => 9])
        ->and($sent('_x'))->toBe(['id' => 9, 'slug_x' => 'php']);
});

test('a closure in value position that builds a variable by key writes publishes the keys', function () {
    $published = ['published_at' => now()];

    expect(returnedVariableMembersOf(PostBuiltValuesResource::class, ['built', 'branched']))
        ->toBe('built?: { id: number; title: string }; branched?: { id: number; flag: string | number }')
        ->and(sentPostBuiltValues([...$published, 'is_pinned' => true]))->toMatchArray([
            'built' => ['id' => 4, 'title' => 'Hello'],
            'branched' => ['id' => 4, 'flag' => 'pinned'],
        ])
        ->and(sentPostBuiltValues([...$published, 'is_pinned' => false])['branched'])->toBe(['id' => 4, 'flag' => 0])
        ->and(array_keys(sentPostBuiltValues(['published_at' => null])))->toBe(['key_written', 'unset_beside']);
});

test('a helper read as a value with a multi-write returned variable beside literal returns publishes each shape', function () {
    expect(returnedVariableMembersOf(PostBuiltValuesResource::class, ['key_written', 'unset_beside']))
        ->toBe('key_written: { id: number } | { id: number; title: string }; unset_beside: { id: number }')
        ->and(sentPostBuiltValues(['published_at' => null]))
        ->toBe(['key_written' => ['id' => 4, 'title' => 'Hello'], 'unset_beside' => ['id' => 4]])
        ->and(sentPostBuiltValues(['published_at' => null], ['short' => '1']))
        ->toBe(['key_written' => ['id' => 4], 'unset_beside' => ['id' => 4]]);
});

test('a merge closure\'s lone returned variable merges the keys the walk reads', function () {
    $tag = new Tag;
    $tag->forceFill(['id' => 9]);

    expect(returnedVariableMembers(ReturnedMergeClosureVariableResource::class))->toBe('id: number; x21_a?: number')
        ->and(new ReturnedMergeClosureVariableResource($tag)->resolve(Request::create('/', 'GET', ['key' => 'extra'])))
        ->toBe(['id' => 9, 'x21_a' => 9, 'extra' => 1]);
});

/**
 * What a literal of merge items publishes, read as a resource's publish reads it, with the units that fell back. Each
 * body reads its flags and keys from `$this->resource`, and MergeClosureReturnedThereResource's helpers.
 *
 * @return array{string, array<string, int>}
 */
function publishedMergeItems(string $literal): array
{
    return publishedValueType($literal, MergeClosureReturnedThereResource::class);
}

/**
 * A literal of `id` and one merge of a closure with the body given.
 */
function mergedClosureBody(string $body, string $call = 'merge'): string
{
    return "['id' => 1, \$this->{$call}(function () { {$body} })]";
}

/**
 * A body that returns `$m` where a flag holds, else once `$m['t']` is written: past the statements given.
 */
function returnedEarly(string $statements, string $value = "'x'"): string
{
    return "{$statements} if (\$this->resource->flag) { return \$m; } \$m['t'] = {$value}; return \$m;";
}

// Beside a literal, a partly read variable is a skipped read, whose keys merge optional.
const MERGE_LITERAL_FIRST = "if (\$this->resource->lit) { return ['lit' => 1]; } ";

// §6.2: each return is read where it sends the variable, as the walk's record there allows; a publish alone reads so.
test('a merge closure reads a partly read variable where each return sends it, as the record there allows', function (string $body, string $published, string $develop) {
    expect(publishedMergeItems(mergedClosureBody($body)))->toBe([$published, []])
        ->and(gappedValue(mergedClosureBody($body), MergeClosureReturnedThereResource::class)['type'])->toBe($develop);
})->with([
    'no doubt on one path, an append on the other' => [
        MERGE_LITERAL_FIRST."\$m = ['v' => 1]; if (\$this->resource->flag) { return \$m; } \$m[] = 2; return \$m;",
        '{ id: number; lit: number; v?: number }',
        '{ id: number; lit: number }',
    ],
    'an append, which writes no key a literal names' => [
        returnedEarly("\$m = ['v' => 1, 'w' => 2]; \$m[] = 3;"),
        '{ id: number; v: number; w: number; t?: string }',
        '{ id: number }',
    ],
    'Adds whose spares hold every key either read names' => [
        "\$m = ['v' => 1]; \$m += \$this->loose(); \$m['t'] = 'x'; if (\$this->resource->flag) { return \$m; } \$m['t'] = 'y'; return \$m;",
        '{ id: number; v: number; t: string }',
        '{ id: number }',
    ],
    'a typed store under a key no literal names, which may be any named key' => [
        returnedEarly("\$m = ['v' => 1]; \$m[\$this->resource->pick] = 'x';", 'true'),
        '{ id: number; v: number | string; t?: boolean | string }',
        '{ id: number }',
    ],
    'a removal, which a branch declines and a skipped read takes optional' => [
        returnedEarly("\$m = ['v' => 1, 'w' => 2]; unset(\$m[\$this->resource->pick]);"),
        '{ id: number; v?: number; w?: number; t?: string }',
        '{ id: number }',
    ],
    'a removal beside a literal' => [
        MERGE_LITERAL_FIRST.returnedEarly("\$m = ['v' => 1, 'w' => 2]; unset(\$m[\$this->resource->pick]);"),
        '{ id: number; lit: number; v?: number; w?: number; t?: string }',
        '{ id: number; lit: number }',
    ],
    'a return inside a loop body' => [
        "\$m = ['v' => 1]; \$m[] = 2; foreach ([1] as \$i) { if (\$this->resource->flag) { return \$m; } } \$m['t'] = 'x'; return \$m;",
        '{ id: number; v: number; t?: string }',
        '{ id: number }',
    ],
    'a whole write the walk cannot read' => [returnedEarly("\$m = ['v' => 1, 'w' => 2]; sort(\$m);"), '{ id: number }', '{ id: number }'],
    'an untyped store under a key no literal names' => [
        returnedEarly("\$m = ['v' => 1]; \$m[\$this->resource->pick] = \$this->loose();"),
        '{ id: number }',
        '{ id: number }',
    ],
    'Adds that may touch a key a read names' => [returnedEarly("\$m = ['v' => 1]; \$m += \$this->loose();"), '{ id: number }', '{ id: number }'],
    'an int key beside an append' => [
        "\$m = ['v' => 1]; \$m[] = 5; if (\$this->resource->flag) { return \$m; } \$m = ['v' => 1]; \$m[0] = 'y'; \$m[] = 2; return \$m;",
        '{ id: number }',
        '{ id: number }',
    ],
]);

// §6.3: a merge call's per-return reads, on either side, stand together or not at all.
test('a merge call publishes its per-return reads together, or none of them', function (string $literal, string $published) {
    expect(publishedMergeItems($literal))->toBe([$published, []]);
})->with([
    'each read complete, its keys optional past a removal' => [
        mergedClosureBody(MERGE_LITERAL_FIRST.returnedEarly("\$m = ['v' => 0, 'w' => 2]; \$m = array_filter(\$m);")),
        '{ id: number; lit: number; v?: number; w?: number; t?: string }',
    ],
    'a literal-named key beside Adds, as the bases publish it' => [
        mergedClosureBody("if (\$this->resource->lit) { return ['v' => 'lit']; } \$m = ['v' => 1]; \$m += \$this->loose(); \$m['t'] = 'x'; if (\$this->resource->flag) { return \$m; } \$m['t'] = 'y'; return \$m;"),
        '{ id: number; v: string; t?: string }',
    ],
    'a typed store on one path, which may be a key only the other path sends' => [
        mergedClosureBody("\$m = ['v' => 1]; if (\$this->resource->flag) { \$m[\$this->resource->pick] = 'x'; return \$m; } \$m['t'] = true; return \$m;"),
        '{ id: number; v: number | string; t?: boolean | string }',
    ],
    'reads on both sides of mergeWhen()' => [
        "['id' => 1, \$this->mergeWhen(\$this->resource->flag, function () { ".returnedEarly("\$m = ['v' => 1]; \$m[] = 2;")
            ." }, function () { \$d = ['d' => true]; if (\$this->resource->e) { return \$d; } \$d[] = 1; return \$d; })]",
        '{ id: number; v?: number; t?: string; d?: boolean }',
    ],
    'a read beside a default that merges nothing' => [
        "['id' => 1, \$this->mergeWhen(\$this->resource->flag, function () { ".returnedEarly("\$m = ['v' => 1]; \$m[] = 2;")
            .' }, function () { return []; })]',
        '{ id: number; v?: number; t?: string }',
    ],
    'Adds that may touch a key the other read names' => [mergedClosureBody(returnedEarly("\$m = ['v' => 1]; \$m += \$this->loose();")), '{ id: number }'],
    'a branch not read whole beside them' => [
        mergedClosureBody('if ($this->resource->lit) { return $this->loose(); } '.returnedEarly("\$m = ['v' => 1]; \$m[] = 2;")),
        '{ id: number }',
    ],
    'a mergeWhen() side read as no array' => [
        "['id' => 1, \$this->mergeWhen(\$this->resource->flag, function () { ".returnedEarly("\$m = ['v' => 1]; \$m[] = 2;")
            .' }, function () { $d = $this->loose(); $d[] = 1; return $d; })]',
        '{ id: number }',
    ],
]);

// Laravel lays a resource's array out as `before + merge + after`: a key before the merge wins over it, the merge wins
// over every key after it, and a merge whose keys were not all read may win over any key a later merge sends.
test('a merge call\'s per-return reads follow Laravel\'s merge order', function (string $literal, string $published) {
    expect(publishedMergeItems($literal))->toBe([$published, []]);
})->with([
    'a key before the merge' => [
        "['v' => 'x', \$this->merge(function () { ".returnedEarly("\$m = ['v' => 1, 'w' => 2]; unset(\$m[\$this->resource->pick]);").' })]',
        '{ v: string; w?: number; t?: string }',
    ],
    'a key after the merge' => [
        '[$this->merge(function () { '.returnedEarly("\$m = ['v' => 1, 'w' => 2]; unset(\$m[\$this->resource->pick]);")." }), 'v' => 'x']",
        '{ v: number | string; w?: number; t?: string }',
    ],
    'past a merge open only to a typed store, each key widened by it' => [
        "[\$this->merge(function () { \$o = ['o' => 1]; \$o[\$this->resource->pick] = 2; return \$o; }), \$this->merge(function () { "
            .returnedEarly("\$m = ['v' => 1]; \$m[] = 3;").' })]',
        '{ o: number; v: number; t?: string | number }',
    ],
    'past a merge whose keys were not all read' => [
        "[\$this->merge(function () { \$o = ['o' => 1]; \$o[\$this->resource->pick] = \$this->loose(); return \$o; }), \$this->merge(function () { "
            .returnedEarly("\$m = ['v' => 1]; \$m[] = 3;").' })]',
        '{ o: number }',
    ],
]);

/**
 * A literal of `id`, a mergeWhen() of a closure storing a value under a key no literal names, and the item given.
 */
function pastTypedStore(string $item, string $stored = "'x'"): string
{
    return "['id' => 1, \$this->mergeWhen(\$this->resource->flag, function () { \$o = ['o' => 1]; "
        ."\$o[\$this->resource->pick] = {$stored}; return \$o; }), {$item}]";
}

// An earlier merge wins over a later one's key. Open only to typed stores, it may send one of those types under any key
// a later read names, which keeps its presence; open only to int keys, it sends no string key at all.
test('a merge closure past a merge open only to typed stores reads per return, each key widened by them', function (string $literal, string $published) {
    expect(publishedMergeItems($literal))->toBe([$published, []]);
})->with([
    'a read whose keys are required' => [
        pastTypedStore('$this->merge(function () { '.returnedEarly("\$m = ['v' => 1, 'w' => 2]; \$m[] = 3;", 'true').' })'),
        '{ id: number; o?: number; v: number | string; w: number | string; t?: boolean | string }',
    ],
    'a skipped read, whose keys are optional' => [
        pastTypedStore('$this->merge(function () { '.MERGE_LITERAL_FIRST.returnedEarly("\$m = ['v' => 1, 'w' => 2]; \$m[] = 3;", 'true').' })'),
        '{ id: number; o?: number; lit: number | string; v?: number | string; w?: number | string; t?: boolean | string }',
    ],
    'reads on both sides of each mergeWhen()' => [
        "['id' => 1, \$this->mergeWhen(\$this->resource->flag, function () { \$o = ['o' => 1]; \$o[\$this->resource->pick] = 'x'; return \$o; }, "
            ."function () { \$p = ['p' => true]; \$p[\$this->resource->pick] = 5; return \$p; }), \$this->mergeWhen(\$this->resource->e, function () { "
            .returnedEarly("\$m = ['v' => 1]; \$m[] = 2;", 'true')
            ." }, function () { \$d = ['d' => true]; if (\$this->resource->lit) { return \$d; } \$d[] = 1; return \$d; })]",
        '{ id: number; o?: number; p?: boolean; v?: number | string; t?: boolean | string | number; d?: boolean | string | number }',
    ],
    'past a merge open only to int keys, as it reads alone' => [
        "['id' => 1, \$this->merge(function () { \$o = ['o' => 1]; \$o[] = 2; return \$o; }), \$this->merge(function () { "
            .returnedEarly("\$m = ['v' => 1, 'w' => 2]; \$m[] = 3;", 'true').' })]',
        '{ id: number; o: number; v: number; w: number; t?: boolean }',
    ],
    'past a merge storing an untyped value, as the bases read it' => [
        pastTypedStore('$this->merge(function () { '.returnedEarly("\$m = ['v' => 1, 'w' => 2]; \$m[] = 3;", 'true').' })', '$this->loose()'),
        '{ id: number; o?: number }',
    ],
]);

// A plain key after a merge loses to it, as T3 rules, so a claim under it never stands past a merge read in part.
test('a keyed item past a merge open only to typed stores carries no claim, and the subject falls back', function () {
    $nested = "'k' => ['n' => 1, \$this->merge(function () { ".returnedEarly("\$m = ['v' => 1]; \$m[] = 2;").' })]';

    expect(publishedMergeItems("['id' => 1, {$nested}]"))->toBe(['{ id: number; k: { n: number; v: number; t?: string } }', []])
        ->and(publishedMergeItems(pastTypedStore($nested)))->toBe(['{ id: number; o?: number; k: { n: number } }', ['subject' => 1]]);
});

/**
 * A literal of `id`, a merge closure whose read stands with `t` optional, and the later items given.
 */
function pastClaimedMerge(string $items): string
{
    return "['id' => 1, \$this->merge(function () { ".returnedEarly("\$m = ['v' => 1, 'w' => 2]; \$m[] = 3;", 'true')." }), {$items}]";
}

/**
 * A mergeWhen() of a closure storing a value under a key no literal names, beside the literal keys given.
 */
function storedUnderAnyKey(string $stored = "'x'", string $keys = "'o' => 1"): string
{
    return "\$this->mergeWhen(\$this->resource->e, function () { \$o = [{$keys}]; \$o[\$this->resource->pick] = {$stored}; return \$o; })";
}

// Laravel sends an earlier merge's key over a later merge's, so a later one open only to typed stores or int keys may
// fill only a key the earlier read may leave out: that key widens by what it may send there, and the claims stand.
test('a merge past a merge closure read per return keeps its claims where only typed stores or int keys open it', function (string $literal, string $published, array $fallbacks) {
    expect(publishedMergeItems($literal))->toBe([$published, $fallbacks]);
})->with([
    'a typed store, which may fill the optional key and never a required one' => [
        pastClaimedMerge(storedUnderAnyKey()),
        '{ id: number; v: number; w: number; t?: boolean | string; o?: number }',
        [],
    ],
    'a typed store beside a literal key of the same name' => [
        pastClaimedMerge(storedUnderAnyKey("'x'", "'t' => 5")),
        '{ id: number; v: number; w: number; t?: boolean | string | number }',
        [],
    ],
    'an append only, which fills no string key' => [
        pastClaimedMerge("\$this->merge(function () { \$o = ['o' => 1]; \$o[] = 2; return \$o; })"),
        '{ id: number; v: number; w: number; t?: boolean; o: number }',
        [],
    ],
    'past an empty merge, which Laravel merges as a list' => [
        pastClaimedMerge('$this->merge([]), '.storedUnderAnyKey()),
        '{ id: number; v: number; w: number; t?: boolean | string; o?: number }',
        [],
    ],
    'an untyped store, which drops the claims before it' => [
        pastClaimedMerge(storedUnderAnyKey('$this->loose()')),
        '{ id: number; o?: number }',
        ['subject' => 1],
    ],
    'a `??=` fill under a condition, which a typed store may fill where it leaves the key out' => [
        "['id' => 1, \$this->merge(function () { \$d = ['a' => 1]; if (\$this->resource->lit) { \$d['x'] ??= 'z'; } return \$d; }), "
            ."\$this->merge(function () { \$o = ['o' => 1]; \$o[\$this->resource->pick] = 5; return \$o; })]",
        '{ id: number; a: number; x?: string | number; o: number }',
        [],
    ],
]);

// A merge closure storing an int under a key no literal names, beside `o`.
const STORED_INT_UNDER_ANY_KEY = "\$this->merge(function () { \$o = ['o' => 1]; \$o[\$this->resource->pick] = 5; return \$o; })";

// An earlier merge's key wins over a later merge's, whatever reads the later one: each key that one sends may carry a
// type the earlier one stores under a key it does not name.
test('a merge past a merge open only to typed stores widens every key it sends by them', function (string $literal, string $published) {
    expect(publishedMergeItems($literal))->toBe([$published, []]);
})->with([
    'a `??=` fill' => [
        "['id' => 1, ".STORED_INT_UNDER_ANY_KEY.", \$this->merge(function () { \$d = ['a' => 1]; \$d['x'] ??= 'z'; return \$d; })]",
        '{ id: number; o: number; a: number; x: string | number }',
    ],
    'a `??=` fill past a mergeWhen()' => [
        pastTypedStore("\$this->merge(function () { \$d = ['a' => 1]; \$d['b'] ??= 'z'; return \$d; })", '5'),
        '{ id: number; o?: number; a: number; b: string | number }',
    ],
    'a `??=` fill past two' => [
        "['id' => 1, ".STORED_INT_UNDER_ANY_KEY.', '.storedUnderAnyKey("'y'", "'q' => 1")
            .", \$this->merge(function () { \$d = ['a' => 1]; \$d['x'] ??= 'z'; return \$d; })]",
        '{ id: number; o: number; q?: number; a: number | string; x: string | number }',
    ],
    'a variable read whole' => [
        pastTypedStore("\$this->merge(function () { \$d = ['a' => 1, 'b' => 'z']; return \$d; })", '5'),
        '{ id: number; o?: number; a: number; b: string | number }',
    ],
    'a literal' => [
        pastTypedStore("\$this->merge(['b' => 'z', 'a' => 1])", '5'),
        '{ id: number; o?: number; b: string | number; a: number }',
    ],
]);

// Laravel drops a merge's missing values before the next merge lays its keys, so a later merge open only to typed
// stores may fill a key an earlier merge leaves out, however that one is read.
test('a merge open only to typed stores widens each key an earlier merge may leave out', function (string $earlier, string $published) {
    expect(publishedMergeItems("['id' => 1, {$earlier}, ".storedUnderAnyKey().']'))->toBe([$published, []]);
})->with([
    'a `when()` value' => ["\$this->merge(['t' => \$this->when(\$this->resource->lit, 5), 'u' => 1])", '{ id: number; t?: number | string; u: number; o?: number }'],
    'a mergeWhen() of a literal' => ["\$this->mergeWhen(\$this->resource->lit, ['t' => 5])", '{ id: number; t?: number | string; o?: number }'],
]);

// A merge closure appending `true` past `o`.
const APPENDS_TRUE = "\$this->merge(function () { \$o = ['o' => 1]; \$o[] = true; return \$o; })";

// A merge closure pushing a value of no known type past `o`.
const PUSHES_UNTYPED = "\$this->merge(function () { \$o = ['o' => 1]; array_push(\$o, \$this->loose()); return \$o; })";

/**
 * A merge closure whose read per return names `v` and the int-like key given, which array_filter() may take, beside a
 * literal branch.
 */
function mergedIntKey(string $key = '0'): string
{
    return '$this->merge(function () { '.MERGE_LITERAL_FIRST.returnedEarly("\$m = ['v' => 1, {$key} => 5]; \$m = array_filter(\$m);").' })';
}

// A merge open to appends sends values under int keys, and Laravel sends an earlier merge's key over a later one's, so
// an int-named key a merge on either side sends may hold an appended value.
test('a merge open to appends widens each int-named key a merge on either side sends by the appended types', function (string $literal, string $published, array $fallbacks) {
    expect(publishedMergeItems($literal))->toBe([$published, $fallbacks]);
})->with([
    'a later read per return' => [
        "['id' => 1, ".APPENDS_TRUE.', '.mergedIntKey().']',
        '{ id: number; o: number; lit: number; v?: number; "0"?: number | boolean; t?: string }',
        [],
    ],
    'an earlier read per return' => [
        "['id' => 1, ".mergedIntKey().', '.APPENDS_TRUE.']',
        '{ id: number; lit: number; v?: number; "0"?: number | boolean; t?: string; o: number }',
        [],
    ],
    'a later numeric-string key past two appends' => [
        "['id' => 1, \$this->merge(function () { \$o = ['o' => 1]; \$o[] = true; \$o[] = 'x'; return \$o; }), ".mergedIntKey("'1'").']',
        '{ id: number; o: number; lit: number; v?: number; "1"?: number | boolean | string; t?: string }',
        [],
    ],
    'a later literal' => [
        "['id' => 1, ".APPENDS_TRUE.", \$this->merge([0 => 5, 'v' => 1])]",
        '{ id: number; o: number; "0": number | boolean; v: number }',
        [],
    ],
    'a later read per return past values of no known type, which drops its int-named key' => [
        "['id' => 1, ".PUSHES_UNTYPED.', '.mergedIntKey().']',
        '{ id: number; o: number; lit: number; v?: number; t?: string }',
        [],
    ],
    'an earlier read per return before values of no known type, which drops the claims before them' => [
        "['id' => 1, ".mergedIntKey().', '.PUSHES_UNTYPED.']',
        '{ id: number; lit: number; o: number }',
        ['subject' => 1],
    ],
    'a later read per return naming no int key' => [
        "['id' => 1, ".PUSHES_UNTYPED.', $this->merge(function () { '.returnedEarly("\$m = ['v' => 1, 'w' => 2]; \$m[] = 3;").' })]',
        '{ id: number; o: number; v: number; w: number; t?: string }',
        [],
    ],
]);

// A merge closure whose `??=` fills `t`, beside `a`.
const MERGED_FILL = "\$this->merge(function () { \$d = ['a' => 1]; \$d['t'] ??= 'z'; return \$d; })";

// A class constant the analysis reads names its key as a literal does, so it beats a later merge only under that name.
test('a merge past a class-constant key the analysis reads keeps its claims', function (string $key, string $merge, string $published) {
    expect(publishedMergeItems("['id' => 1, {$key} => 5, {$merge}]"))->toBe([$published, []]);
})->with([
    'self::, then a `??=` fill' => ['self::KQ', MERGED_FILL, '{ id: number; q: number; a: number; t: string }'],
    'static::, then a `??=` fill' => ['static::KQ', MERGED_FILL, '{ id: number; q: number; a: number; t: string }'],
    'a constant that is not public, then a `??=` fill' => ['self::HIDDEN', MERGED_FILL, '{ id: number; q: number; a: number; t: string }'],
    'another class\'s constant, then a `??=` fill' => ['\Illuminate\Http\Request::METHOD_GET', MERGED_FILL, '{ id: number; GET: number; a: number; t: string }'],
    'self::, then a variable read per return' => [
        'self::KQ',
        '$this->merge(function () { '.returnedEarly("\$m = ['v' => 1, 'w' => 2]; \$m[] = 3;").' })',
        '{ id: number; q: number; v: number; w: number; t?: string }',
    ],
]);

// A key the analysis cannot name may be one a later merge names, and Laravel sends it over the merge's, so no claim of
// that merge stands.
test('a merge past a key the analysis cannot name reads as the bases do', function (string $key, string $merge, string $published, array $fallbacks) {
    expect(publishedMergeItems("['id' => 1, {$key} => 5, {$merge}]"))->toBe([$published, $fallbacks]);
})->with([
    'a computed key, then a variable read per return' => [
        '$this->resource->pick',
        '$this->merge(function () { '.returnedEarly("\$m = ['v' => 1, 'w' => 2]; \$m[] = 3;").' })',
        '{ id: number }',
        [],
    ],
    'a computed key, then a `??=` fill' => ['$this->resource->pick', MERGED_FILL, '{ id: number; a: number }', ['subject' => 1]],
    'a local, then a `??=` fill' => ['$k', MERGED_FILL, '{ id: number; a: number }', ['subject' => 1]],
    'a constant that holds a bool, then a `??=` fill' => ['self::SWITCH', MERGED_FILL, '{ id: number; a: number }', ['subject' => 1]],
    'an enum case\'s value, then a `??=` fill' => ['\Workbench\App\Enums\PaymentMethod::CreditCard->value', MERGED_FILL, '{ id: number; a: number }', ['subject' => 1]],
    'a global constant, then a `??=` fill' => ['PHP_EOL', MERGED_FILL, '{ id: number; a: number }', ['subject' => 1]],
]);

// Neither path's write leaves the walk's record able to name what the variable holds, so both read as the bases do.
test('a merge closure reads no variable past a write that may touch a key it names', function (string $body) {
    expect(publishedMergeItems(mergedClosureBody($body)))->toBe(['{ id: number }', []]);
})->with([
    // The open cells of B7's fifth review, past a `+` or an unknown start.
    'L_J_compound_built_all' => [returnedEarly("\$m = ['v' => 1]; \$m[] = 2; \$m = \$m + ['ka' => 'z']; \$m += \$this->built();")],
    'L_J_compound_built_untyped_all' => [returnedEarly("\$m = ['v' => 1]; \$m[] = 2; \$m = \$m + ['ka' => 'z']; \$m += \$this->builtUntyped();")],
    'L_J_compound_unnamed_item_all' => [returnedEarly("\$m = ['v' => 1]; \$m[] = 2; \$m = \$m + ['w' => 'z']; \$m += ['w' => 1, \$this->resource->k => 2];")],
    'L_J_compound_open_spread_all' => [returnedEarly("\$m = ['v' => 1]; \$m[] = 2; \$m = \$m + ['w' => 'z']; \$m += ['w' => 1, ...\$this->loose()];")],
    'L_J_open_compound_built_all' => [returnedEarly("\$m = \$this->loose(); \$m['v'] = 1; \$m[] = 2; \$m += \$this->built();")],
    'L_J_open_compound_unnamed_item_all' => [returnedEarly("\$m = \$this->loose(); \$m['v'] = 1; \$m[] = 2; \$m += ['w' => 1, \$this->resource->k => 2];")],
    'L_K_local_coalesce_opt' => [returnedEarly("\$kw = 'w'; \$m = ['v' => 1]; \$m[] = 2; if (\$this->resource->e) { \$m['w'] = 2; } \$m = \$m + ['w' => 'z']; \$m[\$kw] ??= 1;")],
    'L_K_local_coalesce_opt_all' => [
        "\$kw = 'w'; \$m = ['v' => 1]; \$m[] = 2; if (\$this->resource->e) { \$m['w'] = 2; } \$m = \$m + ['w' => 'z']; \$m[\$kw] ??= 1; if (\$this->resource->flag) { \$m['x'] = 1; return \$m; } \$m['x'] = 2; return \$m;",
    ],
    'L_K_local_coalesce_opt_open_all' => [
        "\$kw = 'w'; \$m = \$this->loose(); \$m['v'] = 1; \$m[] = 2; if (\$this->resource->e) { \$m['w'] = 2; } \$m[\$kw] ??= 1; if (\$this->resource->flag) { \$m['x'] = 1; return \$m; } \$m['x'] = 2; return \$m;",
    ],
    // The design review's DR20 to DR25: a write PHP makes by reference, of the variable or of one of its keys.
    'DR20 array_pop()' => [returnedEarly("\$m = ['v' => 0, 'w' => 2]; array_pop(\$m);")],
    'DR21 sort()' => [returnedEarly("\$m = ['v' => 0, 'w' => 2]; sort(\$m);")],
    'DR22 parse_str()' => [returnedEarly("parse_str('v=1', \$m);")],
    'DR23 preg_match() into a key' => [returnedEarly("\$m = ['v' => 0]; preg_match('/h/', 'hi', \$m['v']);")],
    'DR24 a destructured key' => [returnedEarly("\$m = ['v' => 0]; [\$m['v']] = [[1]];")],
    'DR25 array_shift()' => [returnedEarly("\$m = ['v' => 0, 'w' => 2]; array_shift(\$m);")],
    // A removal past a write that may add or retype a key gives Whole (M5).
    'a removal past a store under a key no literal names' => [returnedEarly("\$m = ['v' => 0, 'w' => 2]; \$m[\$this->resource->pick] = 1; \$m = array_filter(\$m);")],
    'a removal past an append' => [returnedEarly("\$m = ['v' => \$this->resource->label, 'w' => 2]; \$m[] = 3; \$m = array_filter(\$m);")],
    'array_filter() of a literal' => [returnedEarly("\$m = array_filter(['v' => \$this->resource->label, 'w' => 2]);")],
]);

// A removal past removals only removes (M5), so a branch read declines it and a skipped read takes its keys optional.
test('a merge closure takes the keys of a variable past removals only optional, on a branch and beside a literal', function (string $removals) {
    $body = returnedEarly("\$m = ['v' => 0, 'w' => 2]; {$removals}");

    expect(publishedMergeItems(mergedClosureBody($body)))->toBe(['{ id: number; v?: number; w?: number; t?: string }', []])
        ->and(publishedMergeItems(mergedClosureBody(MERGE_LITERAL_FIRST.$body)))
        ->toBe(['{ id: number; lit: number; v?: number; w?: number; t?: string }', []]);
})->with([
    'array_filter()' => ['$m = array_filter($m);'],
    'Arr::except()' => ["\$m = \\Illuminate\\Support\\Arr::except(\$m, ['v']);"],
    'collect()->except()->all()' => ["\$m = collect(\$m)->except('v')->all();"],
    'array_filter() twice' => ['$m = array_filter($m); $m = array_filter($m);'],
    'array_filter(), then Arr::except()' => ["\$m = array_filter(\$m); \$m = \\Illuminate\\Support\\Arr::except(\$m, ['v']);"],
    'array_filter() in a loop' => ['foreach ([1, 2] as $i) { $m = array_filter($m); }'],
]);

// Each return is read on its own path, and the paths share what each kept-keys call answers, so the work grows with the
// returns rather than with the returns times the removals before them.
test('a merge closure returning its variable past each of several removals asks each removal once', function (int $returns, int $computed) {
    $body = "\$m = ['v' => 0, 'w' => 2, 'u' => 3]; ";

    foreach (range(0, $returns - 1) as $index) {
        $body .= ($index % 2 === 0 ? '$m = array_filter($m); ' : "\$m = \\Illuminate\\Support\\Arr::except(\$m, ['u']); ")
            ."if (\$this->resource->id === {$index}) { return \$m; } ";
    }

    $memo = resolve(AnalysisMemo::class);
    $memo->reset();

    expect(publishedMergeItems(mergedClosureBody($body."\$m['t'] = 'x'; return \$m;")))
        ->toBe(['{ id: number; v?: number; w?: number; u?: number; t?: string }', []])
        ->and($memo->computations())->toBe($computed);
})->with([
    'two' => [2, 6],
    'four' => [4, 16],
    'eight' => [8, 40],
]);

// A merge laid past one not read whole may lose any key to it, as Laravel's merge order goes, so its reads stand down;
// a read that stood is lost when a later merge not read whole drops what came before it, and the subject falls back.
test('a resource of several merge closures reads those past the first not read whole as the bases do', function (string $class, string $members, array $fallbacks) {
    expect(returnedVariableMembers($class))->toBe($members)
        ->and(SealLedger::stats()['fallbacks'])->toBe($fallbacks);
})->with([
    'every closure past the first, whose own read stood' => [
        MergeClosureReturnedThereResource::class,
        'id: number; skip_lit: number; skip_two_lit: number; dyn_skip_lit: number; side_lit?: number; side_default_lit?: number; sibling_lit: number',
        ['subject' => 1],
    ],
    'every closure past the first' => [
        MergeClosureOverriddenKeysResource::class,
        'id: number; lone_ka?: number; lost_bl?: number; walk_ka?: number; lplus_ka?: number',
        [],
    ],
    // Alone, it declines: an int key a literal names beside an append, which may land on it.
    'one closure' => [MergeClosureIntKeyResource::class, 'id: number', []],
]);

// Each merge stores an int under a key no literal names, so each later one reads per return, widened by number, and
// keeps the claims before it: an earlier key wins where sent, and each it may leave out already holds number. A
// request key naming a later merge's key shows what Laravel sends.
test('a resource of merge closures each storing an int under a key no literal names reads each per return', function () {
    $keys = [
        'merged_when_lone_variable', 'merged_literal_beside_variable', 'merged_variable_beside_literal',
        'merged_variable_beside_empty_guard', 'merged_variable_returned_twice', 'merged_literal_beside_appended',
        'merged_appended_beside_literal', 'merged_when_literal_beside_variable', 'merged_when_variable_beside_literal',
        'merged_if_variable', 'merged_else_variable',
    ];
    $sent = static fn (int $id, string $key): array => Arr::only(
        new ClosureCollectReadsResource(new OptionsHolder($id))->resolve(Request::create('/', 'GET', ['key' => $key])),
        $keys,
    );

    expect(returnedVariableMembersOf(ClosureCollectReadsResource::class, $keys))->toBe(
        'merged_when_lone_variable?: number; merged_literal_beside_variable: number; merged_variable_beside_literal?: number; '
        .'merged_variable_beside_empty_guard?: boolean | number; merged_variable_returned_twice: number; '
        .'merged_literal_beside_appended: number; merged_appended_beside_literal?: number; '
        .'merged_when_literal_beside_variable?: number; merged_when_variable_beside_literal?: number; '
        .'merged_if_variable?: number; merged_else_variable?: string | number',
    )
        ->and(SealLedger::stats())->toMatchArray(['registered' => 8, 'delivered' => 8, 'fallbacks' => []])
        ->and($sent(9, 'merged_else_variable'))->toBe([
            'merged_when_lone_variable' => 9, 'merged_else_variable' => 1, 'merged_literal_beside_variable' => 1,
            'merged_variable_beside_empty_guard' => true, 'merged_variable_returned_twice' => 1,
            'merged_literal_beside_appended' => 1, 'merged_when_literal_beside_variable' => 1, 'merged_if_variable' => 1,
        ])
        ->and($sent(0, 'merged_variable_beside_empty_guard'))->toBe([
            'merged_variable_beside_literal' => 2, 'merged_variable_beside_empty_guard' => 3, 'merged_variable_returned_twice' => 1,
            'merged_appended_beside_literal' => 1, 'merged_when_variable_beside_literal' => 2, 'merged_else_variable' => 'x',
        ]);
});

test('a merge closure reads its own local in place of the method\'s local of the same name', function () {
    $tag = new Tag;
    $tag->forceFill(['id' => 9]);

    expect(returnedVariableMembers(MergeClosureShadowedValueResource::class))->toBe('id: number; outer: string; label: number')
        ->and(new MergeClosureShadowedValueResource($tag)->resolve(Request::create('/')))
        ->toBe(['id' => 9, 'outer' => 'x', 'label' => 9]);
});

test('a merge closure narrows its own local by an instanceof guard in its body', function () {
    $post = new Post;
    $post->forceFill(['id' => 7]);
    $user = new User;
    $user->forceFill(['id' => 3]);
    $sent = function (Post|User $owner): array {
        $image = new Image;
        $image->forceFill(['id' => 21]);
        $image->setRelation('imageable', $owner);

        return new MergeClosureGuardResource($image)->resolve(Request::create('/'));
    };

    expect(publishedResourceKeyTypes(MergeClosureGuardResource::class, Image::class))
        ->toBe(['id' => 'number', 'owner_key?' => 'number'])
        ->and($sent($post))->toBe(['id' => 21, 'owner_key' => 7])
        ->and($sent($user))->toBe(['id' => 21]);
});

test('a value-position local built by key writes or += publishes the keys written before the read', function () {
    $tag = new Tag;
    $tag->forceFill(['id' => 9, 'name' => 'php']);

    expect(returnedVariableMembers(KeyBuiltLocalValueResource::class))->toBe(
        'plus: { a: number; b: string }; meta: { id: number; name: string; late: boolean }; '
        .'early: { meta: { id: number; name: string } }',
    )->and(new KeyBuiltLocalValueResource($tag)->resolve(Request::create('/')))->toBe([
        'plus' => ['a' => 1, 'b' => 'x'],
        'meta' => ['id' => 9, 'name' => 'php', 'late' => true],
        'early' => ['meta' => ['id' => 9, 'name' => 'php']],
    ]);
});

// A read inside a block that writes the local sees the writes on its path there, which the statements before miss.
test('a key-built local reads the writes its own body makes before the read, and those on its path inside a block writing it', function () {
    $tag = new Tag;
    $tag->forceFill(['id' => 9]);
    $sent = fn (string $x): array => new KeyBuiltLocalScopesResource($tag)->resolve(Request::create('/', 'GET', ['x' => $x]));

    expect(returnedVariableMembers(KeyBuiltLocalScopesResource::class))->toBe(
        'own?: { m: { inner: string; inner2: boolean } }; own_text?: { m: unknown }; early?: { m: { outer: number } }; '
        .'helper: { m: { inner: string; inner2: boolean } }; outer: { outer: number; outer2: number }; '
        .'nested: { a: number; b: string } | null',
    )->and($sent('0'))->toBe([
        'own' => ['m' => ['inner' => 'x', 'inner2' => true]],
        'own_text' => ['m' => 'xy'],
        'early' => ['m' => ['outer' => 1]],
        'helper' => ['m' => ['inner' => 'x', 'inner2' => true]],
        'outer' => ['outer' => 1, 'outer2' => 2],
        'nested' => null,
    ])->and($sent('1')['nested'])->toBe(['a' => 1, 'b' => 'x']);
});

// The path enters an `if` branch, a `try` body, a loop body or a `switch` case; it declines past an expression that may
// write the local, into a loop body or case with no own whole write that does not read it, and, where its walk holds
// `unknown`, wherever a join may lay that beside a typed value. A read outside such a block keeps its reading, no tail.
test('a key-built local read inside the block that writes it reads the writes on the read\'s path', function () {
    AnalysisWarnings::reset();
    $members = collect((new ResourceTransformer(KeyBuiltLocalBlockPathResource::class))->properties)
        ->map(fn (array $p): string => $p['type'])
        ->all();
    $warnings = implode("\n", array_column(AnalysisWarnings::all(), 'message'));
    $sent = function (bool $flag, string $pick, array $rows = []): array {
        $line = new CreditLine(new MailRecipient('Ada', 'a@x'), 'hi', $flag, $pick);
        $line->rows = $rows;
        $line->counts = ['c' => 1];

        return new KeyBuiltLocalBlockPathResource($line)->resolve(Request::create('/'));
    };

    expect($members)->toMatchArray([
        'in_if' => '{ row?: { a: number; b: string }; n?: number }',
        'in_elseif' => '{ n?: number; row?: { a: number; b: string } }',
        'in_else' => '{ n?: number; row?: { a: number; b: string } }',
        'in_try_body' => '{ row?: { a: number; b: string }; n?: number }',
        'in_loop_body' => '{ row?: { d: unknown; k: string }; n?: number }',
        'in_switch_case' => '{ row?: { a: number; b: string }; n?: number }',
        'in_nested_blocks' => '{ row?: { d: unknown; k: string }; n?: number }',
        'elseif_past_writing_if' => '{ n?: number; row?: unknown }',
        'while_head_writes' => '{ row?: unknown; n?: number }',
        'case_fall_through' => '{ row?: unknown; n?: number }',
        'loop_whole_write_sometimes' => '{ row?: unknown; n?: number }',
        'loop_carries_previous_pass' => '{ row?: unknown; n?: number }',
        'maybe_empty' => '{ row?: { by: string } | never[]; n?: number }',
        'each_branch_holds_a_key' => '{ row?: { a?: number; b?: number }; n?: number }',
        'nested_whole_write' => '{ early?: { a?: number; c?: number; z?: number }; late?: { a: number; c: number } }',
        'conditional_unset' => '{ row?: { id: number; secret?: string }; n?: number }',
        'read_before_holding_write' => '{ row?: { a: number } | never[]; n?: number }',
        'read_after_block' => '{ row: { a?: number } }',
        'reference_item' => '{ row?: unknown; n?: number }',
        'compound_write' => '{ row?: unknown; n?: number }',
        'by_reference_parameter' => '{ row?: unknown; n?: number }',
        'spread_untyped_beside_typed' => '{ k?: number }',
        'conditional_spread_untyped' => '{ k?: number }',
        'nested_untyped_spread' => '{ k?: { q: number } }',
        'whole_return_untyped' => '{ a: number; k: unknown } | { k: number }',
        'key_named_unknown' => '{ a?: number; k: { unknown: number } }',
        'early_return_then_rebuild' => '{ a: number; k: number }',
        'early_return_partly_read' => '{ k: number }',
        'early_return_other_key_untyped' => '{ a: number; k: number; z: unknown }',
        'keyed_beside_typed' => '{ row: { k: number } }',
        'off_path_compound_write' => '{ row?: { a: number; b: string }; n?: number; m?: { a: string } }',
        'declined_read_drops_arm' => '{ row: { k: number } }',
        'early_return_rows' => '{ a: number; k: number }[]',
    ])->and($sent(true, 'x', [['done' => true]]))->toMatchArray([
        'in_if' => ['row' => ['a' => 1, 'b' => 'hi']],
        'in_elseif' => ['row' => ['a' => 1, 'b' => 'hi']],
        'in_else' => ['row' => ['a' => 1, 'b' => 'hi']],
        'in_try_body' => ['row' => ['a' => 1, 'b' => 'hi']],
        'in_loop_body' => ['row' => ['d' => true, 'k' => 'hi']],
        'in_switch_case' => ['row' => ['a' => 1, 'b' => 'hi']],
        'in_nested_blocks' => ['row' => ['d' => true, 'k' => 'hi']],
        'elseif_past_writing_if' => ['row' => ['b' => 2, 'c' => 3]],
        'while_head_writes' => ['row' => ['c' => 1, 'k' => 'x']],
        'case_fall_through' => ['row' => ['x' => 1, 'y' => 2]],
        'loop_whole_write_sometimes' => ['row' => ['n' => 2, 'k' => 'x']],
        'maybe_empty' => ['row' => ['by' => 'hi']],
        'each_branch_holds_a_key' => ['row' => ['a' => 1]],
        'nested_whole_write' => ['early' => ['z' => 1]],
        'conditional_unset' => ['row' => ['id' => 1]],
        'read_before_holding_write' => ['row' => ['a' => 1]],
        'read_after_block' => ['row' => ['a' => 1]],
        'reference_item' => ['row' => ['a' => 1, 'b' => 2, 'k' => 5]],
        'compound_write' => ['row' => ['a' => '1x', 'b' => 2]],
        'by_reference_parameter' => ['row' => ['a' => 1, 'b' => 2, 'c' => 3, 'k' => 5]],
        'spread_untyped_beside_typed' => ['a' => 1, 'k' => 'x'],
        'conditional_spread_untyped' => ['a' => 1, 'k' => 'x'],
        'nested_untyped_spread' => ['a' => 1, 'k' => ['q' => 'x']],
        'whole_return_untyped' => ['a' => 1, 'k' => 'x'],
        'key_named_unknown' => ['a' => 1, 'k' => ['unknown' => 1]],
        'early_return_then_rebuild' => ['a' => 1, 'k' => 'x'],
        'early_return_partly_read' => ['a' => 1, 'k' => 'x'],
        'early_return_other_key_untyped' => ['a' => 1, 'k' => 'x'],
        'keyed_beside_typed' => ['row' => ['a' => 1, 'k' => 'x']],
        'off_path_compound_write' => ['row' => ['a' => 0, 'b' => 'hi']],
        'early_return_rows' => [['a' => 1, 'k' => 'x']],
    ])->and($sent(true, 's'))->toMatchArray([
        'maybe_empty' => ['row' => []],
        'each_branch_holds_a_key' => ['row' => ['b' => 2]],
        'nested_whole_write' => ['early' => ['a' => 1, 'c' => 2]],
        'conditional_unset' => ['row' => ['id' => 1, 'secret' => 'hi']],
        'read_before_holding_write' => ['row' => []],
    ])->and($sent(true, 's', [['done' => true], ['done' => true]])['loop_carries_previous_pass'])
        ->toBe(['row' => ['prev' => 'hi', 'k' => 'hi', 'i' => 1]])
        ->and($warnings)->toContain('The value on line 563 leaves out `$m`, which could not be typed')
        ->and($warnings)->toContain('The value on line 603 leaves out `$m`, which could not be typed')
        ->and($warnings)->toContain('The value on line 648 leaves out `$m`, which could not be typed')
        ->and($warnings)->not->toContain('json_decode(\'"dropped"\')');
});

// PHPStan reads `$m = []; if ($c) { $m['k'] = 1; }` as `array{}|array{k: 1}`, so an in-block value read sends each key
// beside `never[]`. A later write fills the empty path; a `break`, `continue`, later loop pass or `when()` written over
// the key an `if`/`else` proved held may leave keys out.
test('an in-block read of a local a branch may leave empty sends each key every other path holds beside never[]', function () {
    $members = collect((new ResourceTransformer(EmptyBranchBlockReadResource::class))->properties)
        ->map(fn (array $p): string => $p['type'])
        ->all();
    $sent = function (string $pick, array $rows = []): array {
        $line = new CreditLine(new MailRecipient('Ada', 'a@x'), 'hi', true, $pick);
        $line->rows = $rows;

        return new EmptyBranchBlockReadResource($line)->resolve(Request::create('/'));
    };

    expect($members)->toBe([
        'empty_branch' => '{ row?: { k: number } | never[]; n?: number }',
        'then_write' => '{ row?: { x?: number; y: number }; n?: number }',
        'then_plus' => '{ row?: { x?: number; y: number }; n?: number }',
        'then_coalesce' => '{ row?: { k: number | string }; n?: number }',
        'then_unset' => '{ row?: { k?: number } | never[]; n?: number }',
        'nested_branch' => '{ row?: { j: number; k?: number } | never[]; n?: number }',
        'when_beside_sure' => '{ row?: { k: number; w?: number } | never[]; n?: number }',
        'two_branches_one_key' => '{ row?: { k: number | string } | never[]; n?: number }',
        'two_branches_two_keys' => '{ row?: { k?: number; j?: number } | never[]; n?: number }',
        'loop_body' => '{ row?: { k: number } | never[]; n?: number }',
        'loop_break' => '{ row?: { k?: number; j?: number } | never[]; n?: number }',
        'loop_continue' => '{ row?: { k?: number; j?: number } | never[]; n?: number }',
        'loop_else_unset' => '{ row?: { k?: number; j?: number } | never[]; n?: number }',
        'do_else_unset' => '{ row?: { k?: number; j?: number } | never[]; n?: number }',
        'branch_then_loop' => '{ row?: { k: number | string } | never[]; n?: number }',
        'proof_then_when' => '{ row?: { a?: number; b?: number } | never[]; n?: number }',
        'proof_then_one_when' => '{ row?: { a?: number } | never[]; n?: number }',
        'proof_then_coalesce_when' => '{ row?: { a?: number } | never[]; n?: number }',
        'proof_then_new_when' => '{ row?: { a?: number; b?: number; c?: number }; n?: number }',
        'top_level' => '{ k?: number }',
    ])->and($sent('s'))->toMatchArray([
        'empty_branch' => ['row' => []],
        'then_write' => ['row' => ['y' => 2]],
        'then_plus' => ['row' => ['y' => 2]],
        'then_coalesce' => ['row' => ['k' => 'z']],
        'nested_branch' => ['row' => []],
        'loop_body' => ['row' => []],
        'branch_then_loop' => ['row' => []],
        'proof_then_when' => ['row' => []],
        'proof_then_one_when' => ['row' => []],
        'proof_then_coalesce_when' => ['row' => []],
        'proof_then_new_when' => ['row' => ['b' => 2]],
        'top_level' => [],
    ])->and($sent('x', [['done' => true]]))->toMatchArray([
        'empty_branch' => ['row' => ['k' => 1]],
        'nested_branch' => ['row' => ['j' => 0, 'k' => 1]],
        'when_beside_sure' => ['row' => ['k' => 1, 'w' => 2]],
        'loop_break' => ['row' => ['k' => 1]],
        'loop_continue' => ['row' => ['k' => 1]],
        'branch_then_loop' => ['row' => ['k' => 'y']],
    ])->and($sent('x', [['done' => false], ['done' => true]]))->toMatchArray([
        'loop_else_unset' => ['row' => ['j' => 2]],
        'do_else_unset' => ['row' => ['j' => 2]],
    ])->and($sent('x')['nested_branch'])->toBe(['row' => ['j' => 0]])
        ->and($sent('s', [['done' => true]])['two_branches_two_keys'])->toBe(['row' => ['j' => 2]]);
});

/**
 * The published type of each member of ExitingBlockReadResource.
 *
 * @return array<string, string>
 */
function exitingBlockReadMembers(): array
{
    return collect((new ResourceTransformer(ExitingBlockReadResource::class))->properties)
        ->map(fn (array $p): string => $p['type'])
        ->all();
}

/**
 * What ExitingBlockReadResource sends for a line with the given flag, pick and rows.
 *
 * @param  list<array{done: bool}>  $rows
 * @return array<string, mixed>
 */
function exitingBlockReadSent(bool $flag, string $pick = '', array $rows = []): array
{
    $line = new CreditLine(new MailRecipient('Ada', 'a@x'), 'hi', $flag, $pick);
    $line->rows = $rows;

    return new ExitingBlockReadResource($line)->resolve(Request::create('/'));
}

// Past a block that always exits the local holds what it held before the block; inside it, past the block's own write,
// the walk reads the writes on the read's path, a copy's included. Where the walk does not read that path, as in a
// loop, a value read keeps the value from before the block.
test('a local written in a block that always exits is read there with that write, and past it without', function () {
    $members = exitingBlockReadMembers();
    $sent = exitingBlockReadSent(...);

    expect($members)->toMatchArray([
        'key_write' => '{ early?: { a: number; b: number }; late?: { a: number } }',
        'self_read_key_write' => '{ early?: { a: number; b: number }; late?: { a: number } }',
        'key_spread' => '{ by?: string; n?: number }',
        'unset_key' => '{ early?: { b: number }; late?: { a: number; b: number } }',
        'whole_then_key' => '{ early?: { z: number; b: number }; late?: { a: number } }',
        'nested_whole' => '{ early?: { a?: number; z?: number }; late?: { a: number } }',
        'throw_exit' => '{ early?: { a: number; b: number }; late?: { a: number } }',
        'two_exiting_blocks' => '{ first?: { a: number; b: number }; second?: { a: number; c: number }; mid?: { a: number }; late?: { a: number } }',
        'copy_built' => '{ row?: { a: number; b: number; c: number }; late?: { a: number } }',
        'read_before_write' => '{ before?: { a: number } | { b: number }; after?: { a?: number; b?: number; k: number }; late?: { a: number } | { b: number } }',
        'two_blocks_one_statement' => '{ first?: { a: number; b: number }; second?: { a: number; c: number }; third?: { a: number }; late?: { a: number } }',
        'loop_exit' => '{ early?: { a: number }; late?: { a: number } }',
    ])->and($sent(true, 'x'))->toMatchArray([
        'key_write' => ['early' => ['a' => 1, 'b' => 2]],
        'self_read_key_write' => ['early' => ['a' => 1, 'b' => 1]],
        'key_spread' => ['by' => 'hi'],
        'unset_key' => ['early' => ['b' => 2]],
        'whole_then_key' => ['early' => ['z' => 2, 'b' => 3]],
        'nested_whole' => ['early' => ['z' => 1]],
        'throw_exit' => ['early' => ['a' => 1, 'b' => 2]],
        'two_exiting_blocks' => ['first' => ['a' => 1, 'b' => 2]],
        'copy_built' => ['row' => ['a' => 1, 'b' => 2, 'c' => 3]],
        'read_before_write' => ['before' => ['b' => 2], 'after' => ['b' => 2, 'k' => 1]],
        'two_blocks_one_statement' => ['first' => ['a' => 1, 'b' => 2]],
        'loop_exit' => ['late' => ['a' => 1]],
    ])->and($sent(false, 'x', [['done' => true]]))->toMatchArray([
        'key_write' => ['late' => ['a' => 1]],
        'key_spread' => ['n' => 1],
        'unset_key' => ['late' => ['a' => 1, 'b' => 2]],
        'whole_then_key' => ['late' => ['a' => 1]],
        'nested_whole' => ['late' => ['a' => 1]],
        'throw_exit' => ['late' => ['a' => 1]],
        'two_exiting_blocks' => ['second' => ['a' => 1, 'c' => 3], 'mid' => ['a' => 1]],
        'copy_built' => ['late' => ['a' => 1]],
        'read_before_write' => ['late' => ['b' => 2]],
        'two_blocks_one_statement' => ['late' => ['a' => 1]],
        'loop_exit' => ['early' => ['a' => 1, 'b' => 2]],
    ])->and($sent(true, 's'))->toMatchArray([
        'nested_whole' => ['early' => ['a' => 1]],
        'read_before_write' => ['before' => ['a' => 1], 'after' => ['a' => 1, 'k' => 1]],
        'two_blocks_one_statement' => ['third' => ['a' => 1]],
    ])->and($sent(true, 's', [['done' => false]])['two_blocks_one_statement'])->toBe(['second' => ['a' => 1, 'c' => 3]])
        ->and($sent(false, 's')['two_exiting_blocks'])->toBe(['late' => ['a' => 1]]);
});

// A copy, or a key written from the local, takes it only as the walk reads it: past a key the walk cannot name, a fill
// by reference, through an `&` item or a callee the engine cannot name, it reads `unknown`. A whole return keeps the
// whole-body walk's reading, and a fill in another branch, or one that returns first, writes nothing before the copy.
test('a copy built in a block that always exits past a write the walk cannot read declines to unknown', function () {
    expect(exitingBlockReadMembers())->toMatchArray([
        'unnamed_key_copy' => '{ row?: unknown; late?: { a: number } }',
        'spread_copy' => '{ row?: unknown; late?: { a: number } }',
        'nested_copy' => '{ row?: unknown; late?: { a: number } }',
        'filled_copy' => '{ row?: unknown; late?: { a: number } }',
        'unresolved_filled_copy' => '{ row?: unknown; late?: { a: number } }',
        'whole_return_copy' => '{ a?: number; c?: number } | { late: number }',
        'other_branch_fill_copy' => '{ row?: { a: number; c: number }; filled?: number; late?: { a: number } }',
        'exiting_branch_fill_copy' => '{ filled?: number; row?: { a: number; c: number }; late?: { a: number } }',
        'key_read_copy' => '{ row?: unknown; late?: { a: number } }',
        'key_write_value' => '{ row?: unknown; late?: { a: number } }',
        'coalesced_key_read_copy' => '{ row?: unknown; late?: { a: number } }',
        'ternary_key_read_copy' => '{ row?: unknown; late?: { a: number } }',
        'reference_item_copy' => '{ row?: unknown; late?: { a: number } }',
    ])->and(exitingBlockReadSent(true, 'x'))->toMatchArray([
        'unnamed_key_copy' => ['row' => ['a' => 1, 'x' => 2, 'c' => 3]],
        'spread_copy' => ['row' => ['a' => 1, 'x' => 2, 'c' => 3]],
        'nested_copy' => ['row' => ['k' => ['a' => 1, 'x' => 2], 'c' => 3]],
        'filled_copy' => ['row' => ['a' => 1, 'k' => 3, 'c' => 3]],
        'unresolved_filled_copy' => ['row' => ['a' => 1, 'k' => 3, 'c' => 3]],
        'whole_return_copy' => ['a' => 1, 'x' => 2, 'c' => 3],
        'other_branch_fill_copy' => ['filled' => 1],
        'exiting_branch_fill_copy' => ['filled' => 1],
        'reference_item_copy' => ['row' => ['a' => 1, 'k' => 3, 'c' => 3]],
    ])->and(exitingBlockReadSent(true, 'a'))->toMatchArray([
        'exiting_branch_fill_copy' => ['row' => ['a' => 1, 'c' => 3]],
        'key_read_copy' => ['row' => ['k' => 'str', 'c' => 3]],
        'key_write_value' => ['row' => ['z' => 0, 'k' => 'str']],
        'coalesced_key_read_copy' => ['row' => ['k' => 'str', 'c' => 3]],
        'ternary_key_read_copy' => ['row' => ['k' => 'str', 'c' => 3]],
    ])->and(exitingBlockReadSent(true, 's')['other_branch_fill_copy'])->toBe(['row' => ['a' => 1, 'c' => 3]])
        ->and(exitingBlockReadSent(false))->toMatchArray([
            'filled_copy' => ['late' => ['a' => 1]],
            'whole_return_copy' => ['late' => 1],
        ]);
});

// The walk declines `$m` past the key write, so a value naming it in any form, or through a local written from it,
// declines with it.
test('a copy built from any value that mentions a local the walk declines reads unknown', function () {
    $declined = '{ row?: unknown; late?: { a: number } }';

    expect(exitingBlockReadMembers())->toMatchArray([
        'match_key_read_copy' => $declined,
        'cast_key_read_copy' => '{ row?: unknown; late?: { a: { q: number } } }',
        'helper_copy' => $declined,
        'alias_key_read_copy' => $declined,
        'alias_whole_key_read_copy' => $declined,
        'alias_key_write_value' => $declined,
        'rebound_alias_copy' => $declined,
    ])->and(exitingBlockReadSent(true, 'a'))->toMatchArray([
        'match_key_read_copy' => ['row' => ['k' => 'str', 'c' => 3]],
        'cast_key_read_copy' => ['row' => ['k' => ['q' => 'str'], 'c' => 3]],
        'helper_copy' => ['row' => ['k' => 'str', 'c' => 3]],
        'alias_key_read_copy' => ['row' => ['k' => 'str', 'c' => 3]],
        'alias_whole_key_read_copy' => ['row' => ['k' => 'str', 'c' => 3]],
        'alias_key_write_value' => ['row' => ['z' => 0, 'k' => 'str']],
        'rebound_alias_copy' => ['row' => ['k' => [0, 'str'], 'c' => 3]],
    ]);
});

// The value read of `$m` walks it, so the other local's read of `$m['a']` cannot walk again and takes the value from
// before the block: the walk declines to the reading it had. A copy's walk reads that local through a walk of its own.
test('a key written from a local holding a key of the walked local declines a value read, not a copy', function () {
    expect(exitingBlockReadMembers())->toMatchArray([
        'own_alias_key_write' => '{ early?: { a: number }; late?: { a: number } }',
        'own_alias_then_copy' => '{ row?: { a: string; b: string; c: number }; late?: { a: number } }',
    ])->and(exitingBlockReadSent(true))->toMatchArray([
        'own_alias_key_write' => ['early' => ['a' => 'str', 'b' => 'str']],
        'own_alias_then_copy' => ['row' => ['a' => 'str', 'b' => 'str', 'c' => 3]],
    ]);
});

// The value read of `$m` walks it, so another local's walk cannot read `$m['a']` again and holds what it builds from it
// as `unknown`, keeping `a`; a copy's walk reads `$m` through a walk of its own and types it.
test('a key written from another local built from the walked local holds unknown for a value read, not a copy', function () {
    expect(exitingBlockReadMembers())->toMatchArray([
        'nested_key_built' => '{ early?: { a: string; n: unknown }; late?: { a: number } }',
        'nested_key_built_wrapped' => '{ early?: { a: string; o: { n: unknown } }; late?: { a: number } }',
        'nested_key_built_copy' => '{ row?: { a: string; n: { c: number; b: string }; c: number }; late?: { a: number } }',
    ])->and(exitingBlockReadSent(true))->toMatchArray([
        'nested_key_built' => ['early' => ['a' => 'str', 'n' => ['c' => 1, 'b' => 'str']]],
        'nested_key_built_wrapped' => ['early' => ['a' => 'str', 'o' => ['n' => ['c' => 1, 'b' => 'str']]]],
        'nested_key_built_copy' => ['row' => ['a' => 'str', 'n' => ['c' => 1, 'b' => 'str'], 'c' => 3]],
    ]);
});

// A callback's parameter is its own variable, so one named like the walked local reads nothing of it, and another
// local's key written from that callback reads as the walk does; an arrow function that reads the local itself still
// declines, as any read of it past the block's write would.
test('a callback parameter named like a walked local is no read of it', function () {
    expect(exitingBlockReadMembers())->toMatchArray([
        'arrow_parameter_named_like_local' => '{ row?: { z: number; n: number[] }; m?: { a: number; b: number }; late?: { a: number } }',
        'closure_parameter_named_like_local' => '{ row?: { z: number; n: number[] }; m?: { a: number; b: number }; late?: { a: number } }',
        'arrow_capturing_local' => '{ row?: unknown; m?: { a: number; b: number }; late?: { a: number } }',
    ])->and(exitingBlockReadSent(true))->toMatchArray([
        'arrow_parameter_named_like_local' => ['row' => ['z' => 0, 'n' => [2, 4]], 'm' => ['a' => 1, 'b' => 2]],
        'closure_parameter_named_like_local' => ['row' => ['z' => 0, 'n' => [2, 4]], 'm' => ['a' => 1, 'b' => 2]],
        'arrow_capturing_local' => ['row' => ['z' => 0, 'n' => [2, 4]], 'm' => ['a' => 1, 'b' => 2]],
    ]);
});

// The block replaces `a` with a value of no known type, so `unknown` is its true type there (ratified for B5).
test('a key a block that always exits overwrites with an untyped value reads unknown there', function () {
    expect(exitingBlockReadMembers())->toMatchArray([
        'untyped_overwrite' => '{ early?: { a: unknown }; late?: { a: number } }',
        'untyped_overwrite_beside' => '{ early?: { a: unknown; z: string }; late?: { a: number; z: string } }',
    ])->and(exitingBlockReadSent(true))->toMatchArray([
        'untyped_overwrite' => ['early' => ['a' => null]],
        'untyped_overwrite_beside' => ['early' => ['a' => null, 'z' => 'q']],
    ])->and(exitingBlockReadSent(false))->toMatchArray([
        'untyped_overwrite' => ['late' => ['a' => 1]],
        'untyped_overwrite_beside' => ['late' => ['a' => 1, 'z' => 'q']],
    ]);
});

// The join binds the read of `$m` to parent::toArray(), which a value read cannot type, so the walk reads that write.
test('a key-built local read where its join holds a value it cannot type reads the whole write before it', function () {
    $tag = new Tag;
    $tag->forceFill(['id' => 9, 'name' => 'php', 'slug' => 'php', 'color' => null, 'created_at' => null, 'updated_at' => null]);
    $model = 'id: number; name: string; slug: string; color: string | null; created_at: string | null; '
        .'updated_at: string | null; posts?: Post[]; products?: Product[]';
    $attributes = ['id' => 9, 'name' => 'php', 'slug' => 'php', 'color' => null, 'created_at' => null, 'updated_at' => null];

    expect(returnedVariableMembers(KeyBuiltLocalGapResource::class))->toBe("first: { {$model} }; m: { {$model}; extra: number }")
        ->and(new KeyBuiltLocalGapResource($tag)->resolve(Request::create('/')))
        ->toBe(['first' => $attributes, 'm' => [...$attributes, 'extra' => 1]]);
});

// A `when*()` value is set and not null, so a `??=` adds its default only past a null or a path leaving the key unset.
// A value read against keys the walk cannot spell reads as the body's other reads do, so the write and a replacement
// still land.
test('a ??= or a write reading the variable itself publishes what Laravel sends', function (string $class, string $members, array $paths) {
    $tag = new Tag;
    $tag->forceFill(['id' => 9, 'name' => 'php']);
    $sent = fn (array $query): array => new $class($tag)->resolve(Request::create('/', 'GET', $query));

    expect(returnedVariableMembers($class))->toBe($members)
        ->and(array_map($sent, array_column($paths, 0)))->toBe(array_column($paths, 1));
})->with([
    'a ??= beside when() and beside a branch' => [ReturnedCoalesceWhenResource::class, 'id: number; w?: number; a: number | string', [
        [[], ['id' => 9, 'a' => 'none']],
        [['c' => '1'], ['id' => 9, 'w' => 1, 'a' => 1]],
    ]],
    'a ??= beside whenLoaded()' => [ReturnedCoalesceWhenLoadedResource::class, 'id: number; posts?: Post[]', [
        [[], ['id' => 9]],
    ]],
    'a ??= beside a when() holding a nullable value' => [ReturnedCoalesceNullableWhenResource::class, 'id: number; r?: string | number', [
        [[], ['id' => 9]],
        [['c' => '1'], ['id' => 9, 'r' => 0]],
    ]],
    'a ??= beside a when() holding only null' => [ReturnedCoalesceWhenNullResource::class, 'id: number; w?: string', [
        [[], ['id' => 9]],
        [['c' => '1'], ['id' => 9, 'w' => 'x']],
    ]],
    'a ??= beside a when() calling a closure that returns null' => [ReturnedCoalesceWhenClosureResource::class, 'id: number; w?: string', [
        [[], ['id' => 9]],
        [['c' => '1'], ['id' => 9, 'w' => 'x']],
    ]],
    'a ??= beside a when() only a branch writes' => [ReturnedCoalesceBranchWhenResource::class, 'id: number; w?: number | string', [
        [[], ['id' => 9, 'w' => 'none']],
        [['c' => '1'], ['id' => 9]],
        [['c' => '1', 'd' => '1'], ['id' => 9, 'w' => 1]],
    ]],
    'a ??= beside a when() a branch may set again' => [ReturnedCoalesceWhenBranchSetResource::class, 'id: number; w?: number', [
        [[], ['id' => 9]],
        [['c' => '1'], ['id' => 9, 'w' => 1]],
        [['d' => '1'], ['id' => 9, 'w' => 2]],
    ]],
    'a ??= beside a when() every path writes past a branch' => [ReturnedCoalesceWhenRewrittenResource::class, 'id: number; w?: number', [
        [['c' => '1'], ['id' => 9]],
        [['c' => '1', 'd' => '1'], ['id' => 9, 'w' => 2]],
    ]],
    'a ??= beside a when() a += adds' => [ReturnedCoalescePlusWhenResource::class, 'id: number; w?: number', [
        [[], ['id' => 9]],
        [['c' => '1'], ['id' => 9, 'w' => 1]],
    ]],
    'a ??= beside a when() another local holds' => [ReturnedCoalesceWhenLocalResource::class, 'id: number; w?: number', [
        [[], ['id' => 9]],
        [['c' => '1'], ['id' => 9, 'w' => 1]],
    ]],
    'a ??= beside a key mergeWhen() merges in once filtered' => [ReturnedCoalesceMergeWhenResource::class, 'id: number; w: number | string', [
        [[], ['id' => 9, 'w' => 'none']],
        [['c' => '1'], ['id' => 9, 'w' => 1]],
    ]],
    'a ??= beside a when() only a branch writes, past a spread of the variable' => [ReturnedCoalesceSpreadWhenResource::class, 'id: number; w?: number | string; name: string', [
        [[], ['id' => 9, 'name' => 'php', 'w' => 'none']],
        [['c' => '1'], ['id' => 9, 'name' => 'php']],
        [['c' => '1', 'd' => '1'], ['id' => 9, 'w' => 1, 'name' => 'php']],
    ]],
    'a ??= beside a when() and a ??= switch cases may run' => [ReturnedCoalesceSwitchWhenResource::class, 'id: number; w?: number | string | boolean', [
        [[], ['id' => 9, 'w' => false]],
        [['k' => 'w'], ['id' => 9]],
        [['k' => 'w', 'c' => '1'], ['id' => 9, 'w' => 1]],
        [['k' => 'f'], ['id' => 9, 'w' => 'first']],
    ]],
    'a ??= beside a when() a switch case may unset' => [ReturnedCoalesceUnsetWhenResource::class, 'id: number; w?: number | string', [
        [[], ['id' => 9]],
        [['c' => '1'], ['id' => 9, 'w' => 1]],
        [['k' => 'u', 'c' => '1'], ['id' => 9, 'w' => 'none']],
    ]],
    'a ??= beside a when() a branch may replace unread' => [ReturnedCoalesceReplacedWhenResource::class, 'id?: number; w?: number | string', [
        [[], ['id' => 9]],
        [['c' => '1'], ['id' => 9, 'w' => 1]],
        [['d' => '1'], ['id' => 5, 'w' => 'none']],
    ]],
    'a ??= in a helper beside a when() its argument holds' => [ReturnedCoalesceSeedWhenResource::class, 'h: { id: number; w?: number }', [
        [[], ['h' => ['id' => 9]]],
        [['c' => '1'], ['h' => ['id' => 9, 'w' => 1]]],
    ]],
    'a replacement reading the variable past a dynamic key' => [ReturnedSelfReplaceDynamicResource::class, 'x: number; y: string', [
        [[], ['x' => 9, 'y' => 'php']],
    ]],
    'a replacement reading the variable past an appended key' => [ReturnedSelfReplaceAppendResource::class, 'id: unknown; name: string', [
        [[], ['id' => 9, 'name' => 'php']],
    ]],
    'a key read from a key no reading types' => [ReturnedSelfReadUnknownResource::class, 'id: number; q: unknown; v: string', [
        [[], ['id' => 9, 'q' => null, 'v' => 'none']],
        [['q' => 'w'], ['id' => 9, 'q' => 'w', 'v' => 'w']],
    ]],
    'a key read from a missing config value' => [ReturnedSelfReadConfigResource::class, 'id: number; cfg: null; label: string', [
        [[], ['id' => 9, 'cfg' => null, 'label' => 'none']],
    ]],
    'both, built by helpers' => [
        ReturnedSelfReadHelperResource::class,
        'meta: { id: number; q: unknown; v: string }; rep: { x: number; y: string }',
        [
            [[], ['meta' => ['id' => 9, 'q' => null, 'v' => 'none'], 'rep' => ['x' => 9, 'y' => 'php']]],
            [['q' => 'w'], ['meta' => ['id' => 9, 'q' => 'w', 'v' => 'w'], 'rep' => ['x' => 9, 'y' => 'php']]],
        ],
    ],
]);

test('a compound write or an increment of a key the walk holds publishes what the operator leaves it', function (string $body, string $members) {
    AnalysisWarnings::reset();

    expect(walkedMembers($body))->toBe($members)
        ->and(AnalysisWarnings::all())->toBe([]);
})->with([
    'a .= of a number (C02)' => ['$d = ["a" => 1]; $d["k"] = 0; $d["k"] .= "x";', 'a: number; k: string'],
    'a ++ of null (C08)' => ['$d = ["a" => 1]; $d["k"] = null; $d["k"]++;', 'a: number; k: number'],
    'a pre-increment of null' => ['$d = []; $d["k"] = null; ++$d["k"];', 'k: number'],
    'a ++ of a number' => ['$d = []; $d["k"] = 0; $d["k"]++;', 'k: number'],
    'a -- of null, which PHP leaves null' => ['$d = []; $d["k"] = null; $d["k"]--;', 'k: null'],
    'a -- of a number or null' => ['$d = []; $d["k"] = $x ? 2 : null; --$d["k"];', 'k: number | null'],
    'a ++ of a boolean, which PHP leaves as it is' => ['$d = []; $d["k"] = true; $d["k"]++;', 'k: boolean'],
    'a ++ of a string, which PHP may step to a number (G1s)' => ['$d = ["a" => 1]; $d["k"] = "a"; $d["k"]++;', 'a: number; k: number | string'],
    'a -- of a string, which PHP steps to a number or leaves as it is' => ['$d = []; $d["k"] = "a"; $d["k"]--;', 'k: number | string'],
    'a ++ of a string or null' => ['$d = []; $d["k"] = $x ? "a" : null; ++$d["k"];', 'k: number | string'],
    'a -- of a string or null, which PHP leaves null' => ['$d = []; $d["k"] = $x ? "a" : null; $d["k"]--;', 'k: number | string | null'],
    'a ++ of a number or a string' => ['$d = []; $d["k"] = $x ? 0 : "a"; $d["k"]++;', 'k: number | string'],
    'a -= of null' => ['$d = []; $d["k"] = null; $d["k"] -= 1;', 'k: number'],
    'a += of a number to null' => ['$d = []; $d["k"] = null; $d["k"] += 1;', 'k: number'],
    'a shift' => ['$d = []; $d["k"] = 1; $d["k"] <<= 2;', 'k: number'],
    'a bitwise | of numbers' => ['$d = []; $d["k"] = 1; $d["k"] |= 2;', 'k: number'],
    'a .= of a value no rule types' => ['$d = []; $d["k"] = $this->resource->nowhere; $d["k"] .= "x";', 'k: string'],
    'a .= of a key its literal holds' => ['$d = ["a" => 1]; $d["a"] .= "x";', 'a: string'],
    'a .= that reads the variable' => ['$d = ["a" => 1]; $d["k"] = 0; $d["k"] .= $d["a"];', 'a: number; k: string'],
    'a += of an array to an object, as PHP\'s + lays it' => [
        '$d = []; $d["k"] = ["x" => 1]; $d["k"] += ["x" => "no", "y" => 2];',
        'k: { x: number; y: number }',
    ],
    'a .= in a branch' => ['$d = []; $d["k"] = 0; if ($x) { $d["k"] .= "x"; }', 'k: number | string'],
    'a ++ in a loop that may not run' => ['$d = []; $d["k"] = null; foreach ($rows as $r) { $d["k"]++; }', 'k: number | null'],
    'a ++ of a key a path leaves unset, read as null' => ['$d = []; if ($x) { $d["k"] = 2; } $d["k"]++;', 'k: number'],
    'a ++ of a value no rule types, which it leaves unknown' => ['$d = []; $d["k"] = $this->resource->nowhere; $d["k"]++;', 'k: unknown'],
]);

test('a write the walk cannot read keeps the published type, with no warning', function (string $body, string $members) {
    AnalysisWarnings::reset();

    expect(walkedMembers($body, WalkReadsEveryResource::class))->toBe($members)
        ->and(AnalysisWarnings::all())->toBe([]);
})->with([
    'a key write in a chain (E02)' => [
        '$d = ["a" => 1]; $d["k"] = "z"; $d["m"] = $d["k"] = 5;',
        'a: number; k: string; m: unknown',
    ],
    'a key write in a condition (E06)' => [
        '$d = ["a" => 1]; $d["k"] = "z"; $x && ($d["k"] = 5);',
        'a: number; k: string',
    ],
    'a ??= inside an expression' => ['$d = ["a" => 1]; $y = ($d["k"] ??= "z");', 'a: number'],
    'a whole write in a condition' => ['$d = ["a" => 1]; $x && ($d = ["q" => 1]);', 'a: number'],
    'a by-reference array_walk()' => [
        '$d = ["a" => 1]; array_walk($d, function (&$v) { $v = "x"; });',
        'a: number',
    ],
    'a reference a named callee keeps, before the last whole write (R07)' => [
        '$this->bindRef($d); $d = ["a" => 1]; $d["k"] = "z"; $this->poke();',
        'a: number; k: string',
    ],
    'an & item' => ['$d = ["a" => 1]; $refs = [&$d]; $refs[0]["a"] = "x";', 'a: number'],
    'an =&' => ['$d = ["a" => 1]; $r = &$d; $r["a"] = "x";', 'a: number'],
    'a by-reference foreach writing a value a key does not admit' => [
        '$d = ["a" => 1]; foreach ($d as &$v) { $v = "x"; } unset($v);',
        'a: number',
    ],
    'a keyless item beside named keys (K13)' => ['$d = ["b" => 1, 7]; $d["k"] = "z";', 'b: number; k: string'],
    'a computed key' => ['$d = ["b" => 1, $x => 5]; $d["k"] = "z";', 'b: number; k: string'],
]);

test('a write the published type already admits warns of nothing', function (string $body, string $members) {
    AnalysisWarnings::reset();

    expect(walkedMembers($body, WalkReadsEveryResource::class))->toBe($members)
        ->and(AnalysisWarnings::all())->toBe([]);
})->with([
    'a key write in a condition of the type the key holds' => ['$d = []; $d["k"] = 1; $x && ($d["k"] = 5);', 'k: number'],
    'a key write in a condition a later write replaces' => ['$d = []; $d["k"] = "z"; $x && ($d["k"] = 5); $d["k"] = "w";', 'k: string'],
    'a key write in a condition a later whole write replaces' => ['$d = ["a" => 1]; $x && ($d["k"] = 5); $d = ["b" => 2];', 'b: number'],
    'a key write in a condition of a key typed unknown' => [
        '$d = []; $d["k"] = $this->resource->nowhere; $x && ($d["k"] = 5);',
        'k: unknown',
    ],
    'a key-keeping sort' => ['$d = ["a" => 1]; ksort($d);', 'a: number'],
    'an array_walk() whose callback takes no element by reference' => ['$d = ["a" => 1]; array_walk($d, function ($v) {});', 'a: number'],
    'a callee taking it by value' => ['$d = ["a" => 1]; $this->peek($d);', 'a: number'],
    'a by-reference foreach writing a value every key admits' => [
        '$d = ["a" => 1, "k" => 2]; foreach ($d as &$v) { $v = $v + 1; } unset($v);',
        'a: number; k: number',
    ],
    'a keyless merge call' => ['$d = ["b" => 1, $this->merge(["m" => 1])];', 'b: number; m: number'],
    'a list' => ['$d = [1, 2];', ''],
    'a destructuring of a walk naming no key' => ['[$d] = [["a" => 1]];', ''],
]);

test('a seed whose literal holds an item its reader leaves out keeps its keys', function () {
    AnalysisWarnings::reset();
    $published = returnedVariableMembers(ReturnedSeedItemsResource::class);

    expect($published)
        ->toBe('merged: { b: number; n: number }; computed: { b: number; n: number }; read: { b: number; m: number; n: number }')
        ->and(AnalysisWarnings::all())->toBe([]);
});

// A switch case, a try or a catch, or the statements past an early return, may be skipped on a path the walk reads.
test('a compound write the walk reads in sequence publishes the operator\'s result beside the value held', function (string $body, string $members) {
    expect(walkedMembers($body))->toBe($members);
})->with([
    'a .= in a switch case (F01)' => ['$d = ["a" => 1]; $d["k"] = 0; switch ($x) { case "x": $d["k"] .= "x"; break; }', 'a: number; k: number | string'],
    'a ++ of null in a switch case (F03)' => ['$d = ["a" => 1]; $d["k"] = null; switch ($x) { case "x": $d["k"]++; break; }', 'a: number; k: number | null'],
    'a ++ of a string in a switch case' => ['$d = []; $d["k"] = "a"; switch ($x) { case "x": $d["k"]++; break; }', 'k: string | number'],
    'a .= in a try body (F05)' => ['$d = []; $d["k"] = 0; try { $d["k"] .= "x"; } catch (Exception $e) {}', 'k: number | string'],
    'a ++ of null in a catch (F07)' => ['$d = []; $d["k"] = null; try { $y = 1; } catch (Exception $e) { $d["k"]++; }', 'k: number | null'],
    'a ++ of null past an early return (F08)' => ['$d = []; $d["k"] = null; if ($x) { return $d; } $d["k"]++;', 'k: number | null'],
    'a .= past an early return (Y10)' => ['$d = []; $d["k"] = 0; if ($x) { return $d; } $d["k"] .= "x";', 'k: number | string'],
]);

/**
 * The walk of `$d` read as a sealed subject unit reads it, each read on an analyzer of its own.
 *
 * @param  Closure(): ResourceAstAnalyzer  $analyzer  a fresh analyzer for each read, whose walkD() walks `$d`
 * @return array{string, list<array{list<int>, list<int>, bool}>, array<string, int>} the members published, each read's
 *                                                                                    seals, owes and paid bit, and the
 *                                                                                    units that fell back
 */
function sealedWalk(string $body, Closure $analyzer): array
{
    $stmts = resolve(AstParser::class)->parseSource('<?php '.$body);
    $marks = [];
    $walk = static function () use ($analyzer, $stmts, &$marks): ResourceAnalysis {
        $analysis = $analyzer()->walkD($stmts);
        $mark = KeyMarks::ofAnalysis($analysis);
        $marks[] = [$mark->seals ?? [], $mark->owes ?? [], $mark->paid ?? false];

        return $analysis;
    };
    $analysis = SealLedger::publishing(static fn (): ResourceAnalysis => SealLedger::unit('subject', $walk, KeyMarks::deliveredIn(...), $walk));

    return [
        implode('; ', array_map(
            static fn (array $p): string => $p['name'].($p['optional'] ? '?' : '').': '.$p['type'],
            $analysis->properties,
        )),
        $marks,
        SealLedger::stats()['fallbacks'],
    ];
}

/**
 * The sealed walk of `$d`, whose helpers each owe an id: `basics()` as a join that may be empty, `paidBasics()` as one
 * that never is, and `unsureBasics()` as a helper that can end without a value. With $row, the read of the body's first
 * returned literal, which reads `$d` as a value.
 *
 * @return array{string, list<array{list<int>, list<int>, bool}>, array<string, int>}
 */
function owedWalk(string $body, bool $row = false): array
{
    return sealedWalk($body, static fn (): ResourceAstAnalyzer => new class($row, new ReflectionClass(OwedHelpersResource::class), Post::class) extends ResourceAstAnalyzer
    {
        /**
         * Read a body's returned literal where $row says so, and walk `$d` otherwise.
         *
         * @param  ReflectionClass<object>  $class
         * @param  class-string  $model
         */
        public function __construct(private bool $row, ReflectionClass $class, string $model)
        {
            parent::__construct($class, $model);
        }

        /**
         * The walk of `$d` over a body, or the read of its first returned literal.
         *
         * @param  array<Node\Stmt>  $stmts
         */
        public function walkD(array $stmts): ResourceAnalysis
        {
            if (! $this->row) {
                return $this->resolveVariableReturnAnalysis($stmts, 'd');
            }

            $this->seedVarBindings(null, $stmts);
            $return = new NodeFinder()->findFirst($stmts, static fn (Node $node): bool => $node instanceof Node\Stmt\Return_
                && $node->expr instanceof Node\Expr\Array_);
            assert($return instanceof Node\Stmt\Return_ && $return->expr instanceof Node\Expr\Array_);

            return $this->analyzeReturnArray($return->expr);
        }

        /**
         * Read `basics()` as an owing join, `paidBasics()` as one its stamp found never empty and `unsureBasics()` as
         * the read of a helper that can end without a value, and any other method as the resource does.
         *
         * @param  ReflectionClass<object>|null  $on
         */
        protected function analyzeThisMethodSpread(
            string $methodName,
            bool $topLevel = true,
            ?Node\Expr $call = null,
            ?ReflectionClass $on = null,
        ): ?ResourceAnalysis {
            if (! in_array($methodName, ['basics', 'paidBasics', 'unsureBasics'], true)) {
                return parent::analyzeThisMethodSpread($methodName, $topLevel, $call, $on);
            }

            $unsure = $methodName === 'unsureBasics';
            $analysis = new ResourceAnalysis;
            $analysis->addProperty('a', ['type' => 'number', 'optional' => ! $unsure]);
            $owes = SealLedger::sealing() ? [SealLedger::seal()] : [];
            SealLedger::register($owes);
            KeyMarks::onAnalysis($analysis, true, [], owes: $owes, armsPaid: $methodName === 'paidBasics', merges: MergeHold::None, unsure: $unsure);

            return $analysis;
        }
    });
}

/**
 * The sealed walk of `$d` bound on entry to `{ a?: number }` by a template that, while the read seals, holds a seal and
 * an owe the binding took over and retired, as ParameterBinder::bindPassed() binds a parameter.
 *
 * @param  list<int>  $template  set to the template's own ids
 * @param  bool  $sealed  whether the template holds a seal beside its owe
 * @param  bool  $complete  whether the template says every key of the value was read
 * @return array{string, list<array{list<int>, list<int>, bool}>, array<string, int>}
 */
function templatedWalk(string $body, array &$template, bool $sealed = true, bool $complete = true): array
{
    return sealedWalk($body, static function () use (&$template, $sealed, $complete): ResourceAstAnalyzer {
        $analyzer = new class(new ReflectionClass(ReturnedHelperVariableResource::class), Post::class) extends ResourceAstAnalyzer
        {
            /** @var array<string, mixed> the value `$d` is bound to on entry */
            public array $bound = [];

            /**
             * The walk of `$d` over a body, `$d` bound to its template first.
             *
             * @param  array<Node\Stmt>  $stmts
             */
            public function walkD(array $stmts): ResourceAnalysis
            {
                $this->analysisScope()->bindValue('d', $this->bound, template: true);

                return $this->resolveVariableReturnAnalysis($stmts, 'd');
            }
        };
        $ids = SealLedger::sealing() ? array_map(static fn (): int => SealLedger::seal(), range(0, (int) $sealed)) : [];
        SealLedger::register($ids);
        SealLedger::retire($ids, bound: true);
        $template = $ids === [] ? $template : $ids;
        $analyzer->bound = KeyMarks::onValue(
            ['type' => '{ a?: number }', 'optional' => false],
            $complete,
            array_slice($ids, 0, (int) $sealed),
            owes: array_slice($ids, (int) $sealed),
            merges: MergeHold::None,
            unsure: false,
        );

        return $analyzer;
    });
}

// C3 and C4: the helper's fill claims `k`, which the walk carries to its result where it reads every write; where it
// does not, or the value assigned was not read whole, the subject falls back to develop's reading.
test('a sealed walk keeps the claims of a whole write or a += read whole', function (string $body, string $members, array $fallbacks) {
    expect(sealedWalkedMembers($body, CoalesceMarkCarryResource::class))->toBe($members)
        ->and(SealLedger::stats()['fallbacks'])->toBe($fallbacks);
})->with([
    'a whole write' => ['$d = $this->filled();', 'a: number; k: string', []],
    'a whole write, then a key' => ['$d = $this->filled(); $d["n"] = 1;', 'a: number; k: string; n: number', []],
    'a whole write on one path' => ['$d = ["x" => 0]; if ($x) { $d = $this->filled(); }', 'x?: number; a?: number; k?: string', []],
    'a whole write, then a key it cannot name' => ['$d = $this->filled(); $d[$q] = 1;', 'a: number', ['subject' => 1]],
    'a += of new keys' => ['$d = ["x" => 0]; $d += $this->filled();', 'x: number; a: number; k: string', []],
    'a += of a key it holds and one it lays' => ['$d = ["a" => 0]; $d += $this->filled();', 'a: number; k: string', []],
    'a += of keys it holds' => ['$d = ["a" => 0, "k" => "q"]; $d += $this->filled();', 'a: number; k: string', []],
    // P2g: the spread of `$d` reads a value no mark covers, so the spread after it claims nothing: its fill is lost,
    // and it alone reads again unsealed.
    'a whole write spreading itself beside a key it cannot type' => [
        '$d = ["a" => $this->resource->loose]; $d = [...$d, ...$this->filled()];',
        'a: number',
        ['unclaimed' => 1],
    ],
]);

test('a sealed walk exports no seal of a whole write spreading itself beside a key it cannot type (P2g)', function () {
    [, $marks] = sealedWalk(
        '$d = ["a" => $this->resource->loose]; $d = [...$d, ...$this->filled()];',
        static fn (): ResourceAstAnalyzer => new class(new ReflectionClass(CoalesceMarkCarryResource::class), Tag::class) extends ResourceAstAnalyzer
        {
            /**
             * The walk of `$d` over a body.
             *
             * @param  array<Node\Stmt>  $stmts
             */
            public function walkD(array $stmts): ResourceAnalysis
            {
                return $this->resolveVariableReturnAnalysis($stmts, 'd');
            }
        },
    );

    expect($marks[0][0])->toBe([]);
});

// An owe rides the walk unpaid, and only the walk's last stamp pays it: a key the walk later takes away, or overwrites
// with a value Laravel may leave out, pays nothing, so the subject falls back (O1, O3b, O5b).
test('a sealed walk pays an owe it carries only where its result holds a required key', function (string $body, string $members, array $marks, array $fallbacks) {
    expect(owedWalk($body))->toBe([$members, $marks, $fallbacks]);
})->with([
    'a whole write, then a key' => ['$d = $this->basics(); $d["n"] = 2;', 'a?: number; n: number', [[[], [1], true]], []],
    'a += onto a key' => ['$d = ["n" => 1]; $d += $this->basics();', 'n: number; a?: number', [[[], [1], true]], []],
    // T2 review m3: a += that lays no key ties its claims to the whole walk, so they stand only on a complete walk.
    'a += of keys it holds' => ['$d = ["a" => 1]; $d += $this->basics();', 'a: number', [[[], [1], true]], []],
    'a += of keys it holds, then a key it cannot name' => [
        '$d = ["a" => 1]; $d += $this->basics(); $d[$q] = 1;',
        'a: number',
        [[[], [], false], [[], [], false], [[], [], false], [[], [], false]],
        ['subject' => 1],
    ],
    'the paying key unset (O1)' => [
        '$d = ["n" => 2, ...$this->basics()]; unset($d["n"]);',
        'a?: number',
        [[[], [1], false], [[], [2], false], [[], [3], false], [[], [], false]],
        ['subject' => 1],
    ],
    'the paying key unset on a path (O3b)' => [
        '$d = $this->basics(); $d["n"] = 2; if ($x) { unset($d["n"]); }',
        'a?: number; n?: number',
        [[[], [1], false], [[], [2], false], [[], [3], false], [[], [], false]],
        ['subject' => 1],
    ],
    'the paying key overwritten by when() (O5b)' => [
        '$d = $this->basics(); $d["n"] = 2; $d["n"] = $this->when($x, 3);',
        'a?: number; n?: number',
        [[[], [1], false], [[], [2], false], [[], [3], false], [[], [], false]],
        ['subject' => 1],
    ],
    'a key it cannot name' => [
        '$d = $this->basics(); $d["n"] = 2; $d[$q] = 1;',
        'a?: number; n: number',
        [[[], [], false], [[], [], false], [[], [], false], [[], [], false]],
        ['subject' => 1],
    ],
]);

// §14.3 R2: a whole paid value starts the walk's proof, which its last stamp reads, so the owe is paid; a write that
// may leave the value's key unsent, or a branch that lacks the proof, ends it, and the subject falls back.
test('a sealed walk pays a whole paid value\'s owe while the walk keeps its proof', function (string $body, string $members, array $marks, array $fallbacks) {
    expect(owedWalk($body))->toBe([$members, $marks, $fallbacks]);
})->with([
    'the value alone' => ['$d = $this->paidBasics();', 'a?: number', [[[], [1], true]], []],
    'an optional key past it' => ['$d = $this->paidBasics(); $d["b"] = $this->when($x, 1);', 'a?: number; b?: number', [[[], [1], true]], []],
    'an unset() past it' => [
        '$d = $this->paidBasics(); unset($d["a"]);',
        '',
        [[[], [1], false], [[], [2], false], [[], [3], false], [[], [], false]],
        ['subject' => 1],
    ],
    'its key overwritten by when()' => [
        '$d = $this->paidBasics(); $d["a"] = $this->when($x, 3);',
        'a?: number',
        [[[], [1], false], [[], [2], false], [[], [3], false], [[], [], false]],
        ['subject' => 1],
    ],
    'a branch that lacks it' => [
        'if ($x) { $d = $this->paidBasics(); } else { $d = $this->basics(); }',
        'a?: number',
        [[[], [1, 2], false], [[], [3, 4], false], [[], [5, 6], false], [[], [], false]],
        ['subject' => 1],
    ],
    'branches that each hold it' => [
        'if ($x) { $d = $this->paidBasics(); } else { $d = ["n" => 1]; }',
        'a?: number; n?: number',
        [[[], [1], true]],
        [],
    ],
]);

// §14.4 R4: a helper that can end without a value may give `null` in place of its keys, so a walk that took its read
// whole pays no owe, a key written past it included, until a sure value replaces it; a join takes that read's keys as
// optional, and the join itself is sure, so a required key written past the join pays (QH13).
test('a sealed walk of an unsure value pays no owe until a sure value replaces it', function (string $body, string $members, array $marks, array $fallbacks) {
    expect(owedWalk($body))->toBe([$members, $marks, $fallbacks]);
})->with([
    'the value alone' => [
        '$d = $this->unsureBasics();',
        'a: number',
        [[[], [1], false], [[], [2], false], [[], [3], false], [[], [], false]],
        ['subject' => 1],
    ],
    'a required key past it' => [
        '$d = $this->unsureBasics(); $d["n"] = 2;',
        'a: number; n: number',
        [[[], [1], false], [[], [2], false], [[], [3], false], [[], [], false]],
        ['subject' => 1],
    ],
    'a sure value past it' => [
        '$d = $this->unsureBasics(); $d = $this->basics(); $d["n"] = 2;',
        'a?: number; n: number',
        [[[], [1], true]],
        [],
    ],
    'a join with it as an arm, then a required key (QH13)' => [
        '$d = $x ? $this->unsureBasics() : ["b" => 2]; $d["n"] = 1;',
        'a?: number; b?: number; n: number',
        [[[2], [1, 3], true]],
        [],
    ],
]);

// §13 G4: a walked local read as a value carries its owe, paid only where the walk's own rows pay it and no `never[]`
// stands beside it; the keyed item delivers it then, and drops it otherwise, so the subject falls back.
test('a walked local read as a keyed value carries its owe, delivered only where the walk pays it', function (string $body, string $members, array $marks, array $fallbacks) {
    expect(owedWalk($body, row: true))->toBe([$members, $marks, $fallbacks]);
})->with([
    'paid by a later required key' => [
        '$d = $this->basics(); $d["n"] = 2; return ["row" => $d];',
        'row: { a?: number; n: number }',
        [[[1], [], false]],
        [],
    ],
    'paid in a block read' => [
        'if ($x) { $d = $this->basics(); $d["n"] = 2; return ["row" => $d]; } return ["n" => 1];',
        'row: { a?: number; n: number }',
        [[[1], [], false]],
        [],
    ],
    'unpaid, its key written on one path' => [
        '$d = $this->basics(); if ($x) { $d["n"] = 2; } return ["row" => $d];',
        'row: { a?: number; n?: number }',
        [[[], [], false], [[], [], false], [[], [], false], [[], [], false]],
        ['subject' => 1],
    ],
    'unpaid, beside never[]' => [
        'if ($x) { $d = $this->basics(); if ($y) { $d["n"] = 2; } return ["row" => $d]; } return ["n" => 1];',
        'row: { a?: number; n?: number } | never[]',
        [[[], [], false], [[], [], false], [[], [], false], [[], [], false]],
        ['subject' => 1],
    ],
]);

// §6.7 TA1: the appended merge() may lift a `b`, so the spread after it claims no `b` it fills, and alone reads again
// unsealed; without that, `b: string` published while every run sends `b: 5`.
it('passes no claim past a spread a merge() is appended to, so a later fill of its key claims nothing', function () {
    expect(returnedVariableMembers(AppendedMergeBeforeFillResource::class))->toBe('id: number; a: number')
        ->and(SealLedger::stats()['fallbacks'])->toBe(['unclaimed' => 1]);
});

// §13 C-1, fix round 1: an append the walk cannot read is a doubt, which may lift, so the later fill claims nothing and
// the subject reads as develop does; every run where the line is flagged sends `b: 5`.
it('passes no claim past a spread a merge() may be appended to inside an expression, so a later fill claims nothing', function () {
    expect(returnedVariableMembers(ShortCircuitAppendedMergeResource::class))->toBe('id: number; a: number')
        ->and(SealLedger::stats()['fallbacks'])->toBe(['unclaimed' => 1]);
});

// develop's reading, a known gap (§13 M-3): PHP sends `by: "q"`, the merge's `by` losing to the fill before it. See
// docs/known-gaps.md, "A key an array writes twice follows PHP and `filter()`, except where the write is out of the
// literal's sight".
it('publishes develop\'s reading of a spread a key fill and then an appended merge() write', function () {
    expect(returnedVariableMembers(FilledThenAppendedMergeResource::class))
        ->toBe('filled_then_appended_merge: { id: number; by: { name: string | null; email: string | null }; n: number }')
        ->and(SealLedger::stats()['fallbacks'])->toBe(['spread' => 1]);
});

// The binding took the template's ids over, so each walk from it owes and seals afresh, and the template's are never
// delivered (SealLedger::delivers() would throw on one).
// Each sealed re-read of a failed walk binds the template afresh, so its ids and the walk's are the next ones.
test('a sealed walk from a templated seed owes a fresh id of each owe the template holds', function (string $body, string $members, array $marks, array $fallbacks, array $ids) {
    $template = [];

    expect(templatedWalk($body, $template))->toBe([$members, $marks, $fallbacks])
        ->and($template)->toBe($ids);
})->with([
    'a key it pays with' => ['$d["n"] = 1;', 'a?: number; n: number', [[[3], [4], true]], [], [1, 2]],
    'a key on one path' => [
        'if ($x) { $d["n"] = 1; }',
        'a?: number; n?: number',
        [[[3], [4], false], [[7], [8], false], [[11], [12], false], [[], [], false]],
        ['subject' => 1],
        [9, 10],
    ],
]);

// A template of an owe alone is re-minted as any other, so the walk owes afresh and mints no seal; one whose keys were
// not all read starts the walk unknown, which exports nothing, so the subject falls back. Such a start may hold a
// merge(), so the write past it also refuses, which takes the ids before the next template's.
test('a sealed walk from a templated seed of an owe alone owes afresh, and from one not read completely falls back', function (bool $sealed, bool $complete, array $ids, string $members, array $marks, array $fallbacks) {
    $template = [];

    expect(templatedWalk('$d["n"] = 1;', $template, $sealed, $complete))->toBe([$members, $marks, $fallbacks])
        ->and($template)->toBe($ids);
})->with([
    'an owe alone' => [false, true, [1], 'a?: number; n: number', [[[], [2], true]], []],
    'keys not all read' => [true, false, [11, 12], 'a?: number; n: number', [[[], [], false], [[], [], false], [[], [], false], [[], [], false]], ['subject' => 1]],
]);

/**
 * The sealed walk of `$d` over a body on a resource whose helpers join their arms as written, or with $row the read of
 * the body's first returned literal, and the units that fell back.
 *
 * @param  class-string  $subject
 * @param  class-string|null  $model
 * @return array{string, array<string, int>}
 */
function joinedWalk(string $body, string $subject = BaseFormsSpreadResource::class, bool $row = false, ?string $model = null): array
{
    [$members, , $fallbacks] = sealedWalk($body, static fn (): ResourceAstAnalyzer => new class($row, new ReflectionClass($subject), $model) extends ResourceAstAnalyzer
    {
        /**
         * Read a body's returned literal where $row says so, and walk `$d` otherwise.
         *
         * @param  ReflectionClass<object>  $class
         * @param  class-string|null  $model
         */
        public function __construct(private bool $row, ReflectionClass $class, ?string $model)
        {
            parent::__construct($class, $model);
        }

        /**
         * The walk of `$d` over a body, or the read of its first returned literal.
         *
         * @param  array<Node\Stmt>  $stmts
         */
        public function walkD(array $stmts): ResourceAnalysis
        {
            if (! $this->row) {
                return $this->resolveVariableReturnAnalysis($stmts, 'd');
            }

            $this->seedVarBindings(null, $stmts);
            $return = new NodeFinder()->findFirst($stmts, static fn (Node $node): bool => $node instanceof Node\Stmt\Return_
                && $node->expr instanceof Node\Expr\Array_);
            assert($return instanceof Node\Stmt\Return_ && $return->expr instanceof Node\Expr\Array_);

            return $this->analyzeReturnArray($return->expr);
        }
    });

    return [$members, $fallbacks];
}

// §6.4, T2 concern 3: review 1's cells through real joins. A join that may be empty owes; a key the walk takes away
// or a when() overwrites pays nothing, and a keyed value drops an unpaid owe, so each reads as develop does.
test('a join that may be empty reads as develop does where nothing that is always sent pays its owe', function (string $body, string $subject, bool $row, ?string $model, string $members, array $fallbacks) {
    expect(joinedWalk($body, $subject, $row, $model))->toBe([$members, $fallbacks]);
})->with([
    'the paying key unset (O1)' => [
        '$d = ["n" => 2, ...$this->returnedTernary()]; unset($d["n"]); return $d;',
        BaseFormsSpreadResource::class, false, null, '', ['subject' => 1],
    ],
    'the paying key unset, read as a keyed value (O1c)' => [
        '$d = ["n" => 2, ...$this->returnedTernary()]; unset($d["n"]); return ["k" => 1, "row" => $d];',
        BaseFormsSpreadResource::class, true, null, 'k: number; row: unknown', ['subject' => 1],
    ],
    'the paying key unset after a self-spread (O1f)' => [
        '$d = ["n" => 2]; $d = [...$d, ...$this->returnedTernary()]; unset($d["n"]); return $d;',
        BaseFormsSpreadResource::class, false, null, '', [],
    ],
    'the paying key unset on a path (O3b)' => [
        '$d = ["n" => 2, ...$this->returnedTernary()]; if ($this->resource->pick === "x") { unset($d["n"]); } return ["k" => 1, "row" => $d];',
        BaseFormsSpreadResource::class, true, null, 'k: number; row: unknown', ['subject' => 1],
    ],
    'a key always sent unset beside the join (O4h)' => [
        '$d = ["secret" => $this->resource->title, ...$this->returnedTernary()]; unset($d["secret"]); return ["k" => 1, "row" => $d];',
        BaseFormsSpreadResource::class, true, null, 'k: number; row: unknown', ['subject' => 1],
    ],
    'the paying key overwritten by when() (O5)' => [
        '$d = ["n" => 2, ...$this->returnedTernary()]; $d["n"] = $this->when($this->resource->flag, 2); return $d;',
        BaseFormsSpreadResource::class, false, null, 'n?: number', ['subject' => 1],
    ],
    'the same, read as a keyed value (O5b)' => [
        '$d = ["n" => 2, ...$this->returnedTernary()]; $d["n"] = $this->when($this->resource->flag, 2); return ["k" => 1, "row" => $d];',
        BaseFormsSpreadResource::class, true, null, 'k: number; row: unknown', ['subject' => 1],
    ],
    'a spread of a helper keying its argument (O6)' => [
        'return ["k" => 1, ...$this->wrapRow([...$this->ternaryOnly()])];',
        BranchedBaseFallbackResource::class, true, null, 'k: number; template_row: Record<string, unknown>', ['spread' => 1],
    ],
    'a helper passing its argument through, keyed (O6b)' => [
        'return ["k" => 1, "row" => $this->same([...$this->maybeKeyed()])];',
        JoinedWhenLooseDefaultResource::class, true, null, 'k: number; row: Record<string, unknown>', [],
    ],
    'the same, spread (O6c)' => [
        'return [...$this->same([...$this->maybeKeyed()])];',
        JoinedWhenLooseDefaultResource::class, true, null, '', ['spread' => 1],
    ],
    'a self-spread beside a key it cannot type (P2g)' => [
        '$d = ["a" => $loose]; $d = [...$d, ...$this->wholeTernary()]; return $d;',
        BaseFormsSpreadResource::class, false, null, 'a: unknown', [],
    ],
]);

// §6.4 R6 and §13 G4: a ternary local a later key pays for reads as the join of its arms, read as a keyed value too.
test('a ternary local a later required key pays for reads as the join of its arms', function (string $body, string $members) {
    expect(joinedWalk($body, row: true))->toBe([$members, []]);
})->with([
    'R6' => [
        '$d = $this->resource->flag ? ["a" => 1] : ["b" => "x"]; $d["n"] = 1; return ["k" => 1, "row" => $d];',
        'k: number; row: { a?: number; b?: string; n: number }',
    ],
    'G4, an empty arm' => [
        '$d = $this->resource->flag ? ["a" => 1] : []; $d["b"] = 1; return ["row" => $d];',
        'row: { a?: number; b: number }',
    ],
]);

// T2 review m3: a join every key of which `$d` already holds lays no key, so its claims stand on the whole walk.
test('a += of a join whose keys the walk holds keeps its claims only on a complete walk (XB2)', function (string $body, string $members, array $fallbacks) {
    expect(joinedWalk($body))->toBe([$members, $fallbacks]);
})->with([
    'a complete walk' => [
        '$d = ["by" => "q"]; $d += $this->resource->flag ? ["by" => $this->resource->title] : ["by" => "z"]; return $d;',
        'by: string',
        [],
    ],
    'then a key it cannot name' => [
        '$d = ["by" => "q"]; $d += $this->resource->flag ? ["by" => $this->resource->title] : ["by" => "z"]; $d[$q] = 1; return $d;',
        'by: string',
        ['part' => 1],
    ],
]);

// §6.3: a refused join in a helper's local falls back in that local's walk alone (`pastGate()`), so the helper's spread
// passes and a fill beside it keeps its claim. The spread sits under a key of its own: at the top level, an unread
// spread may hold a merge() that beats every key.
test('a refused join in a spread helper\'s local falls back alone, beside a fill that keeps its claim', function () {
    expect(joinedWalk(
        '$d = ["a" => 1]; $d["k"] ??= "z"; return ["row" => $d, "other" => [...$this->looseRow()]];',
        JoinedWhenLooseDefaultResource::class,
        true,
    ))->toBe(['row: { a: number; k: string }; other: Record<string, unknown>', ['part' => 1]]);
});

/**
 * ReturnedHelperVariableResource with two more helpers of the same keys, which owedWalk() reads as joins.
 */
class OwedHelpersResource extends ReturnedHelperVariableResource
{
    /** @return array<string, mixed> */
    protected function paidBasics(): array
    {
        return $this->basics();
    }

    /** @return array<string, mixed> */
    protected function unsureBasics(): array
    {
        return $this->basics();
    }
}
