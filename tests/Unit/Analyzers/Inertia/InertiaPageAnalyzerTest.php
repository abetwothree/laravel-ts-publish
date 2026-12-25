<?php

declare(strict_types=1);

use AbeTwoThree\LaravelTsPublish\Analyzers\Inertia\InertiaPageAnalyzer;
use AbeTwoThree\LaravelTsPublish\Analyzers\ResourceAnalysis;
use AbeTwoThree\LaravelTsPublish\Analyzers\ResourceAstAnalyzer;
use AbeTwoThree\LaravelTsPublish\Ast\Analysis\AnalysisMemo;
use AbeTwoThree\LaravelTsPublish\Ast\Analysis\AnalysisScope;
use AbeTwoThree\LaravelTsPublish\Ast\Analysis\MethodAnalysis;
use AbeTwoThree\LaravelTsPublish\Ast\Analysis\Reading;
use AbeTwoThree\LaravelTsPublish\Ast\Analysis\SealLedger;
use AbeTwoThree\LaravelTsPublish\Ast\AstEngine;
use AbeTwoThree\LaravelTsPublish\Ast\Composition\FileImportNames;
use AbeTwoThree\LaravelTsPublish\Ast\Parsing\InertiaRenderLocator;
use AbeTwoThree\LaravelTsPublish\Ast\Parsing\MethodContext;
use AbeTwoThree\LaravelTsPublish\Ast\Parsing\MethodLocator;
use AbeTwoThree\LaravelTsPublish\Ast\Resources\JsonApiResources;
use AbeTwoThree\LaravelTsPublish\Attributes\TsCasts;
use AbeTwoThree\LaravelTsPublish\Cache\PublishedModelRegistry;
use AbeTwoThree\LaravelTsPublish\EnumResource;
use AbeTwoThree\LaravelTsPublish\Generators\ResourceGenerator;
use AbeTwoThree\LaravelTsPublish\LaravelTsPublish as LaravelTsPublishService;
use AbeTwoThree\LaravelTsPublish\Support\AnalysisWarnings;
use AbeTwoThree\LaravelTsPublish\Support\TsTypeShape;
use AbeTwoThree\LaravelTsPublish\Tests\Fixtures\Http\Controllers\AliasedHelperController;
use AbeTwoThree\LaravelTsPublish\Tests\Fixtures\Http\Controllers\AlikeArmsController;
use AbeTwoThree\LaravelTsPublish\Tests\Fixtures\Http\Controllers\CallableReturnsController;
use AbeTwoThree\LaravelTsPublish\Tests\Fixtures\Http\Controllers\CollaboratorPropsController;
use AbeTwoThree\LaravelTsPublish\Tests\Fixtures\Http\Controllers\ConditionableWrapController;
use AbeTwoThree\LaravelTsPublish\Tests\Fixtures\Http\Controllers\DeclinedGuessController;
use AbeTwoThree\LaravelTsPublish\Tests\Fixtures\Http\Controllers\DocumentedClosurePropsController;
use AbeTwoThree\LaravelTsPublish\Tests\Fixtures\Http\Controllers\EloquentStaticsController;
use AbeTwoThree\LaravelTsPublish\Tests\Fixtures\Http\Controllers\EnumUnionPropsController;
use AbeTwoThree\LaravelTsPublish\Tests\Fixtures\Http\Controllers\FilteredRelationsController;
use AbeTwoThree\LaravelTsPublish\Tests\Fixtures\Http\Controllers\HelperCallablePropsController;
use AbeTwoThree\LaravelTsPublish\Tests\Fixtures\Http\Controllers\ImportlessCastController;
use AbeTwoThree\LaravelTsPublish\Tests\Fixtures\Http\Controllers\InertiaInlineTableController;
use AbeTwoThree\LaravelTsPublish\Tests\Fixtures\Http\Controllers\InertiaResourcePropsController;
use AbeTwoThree\LaravelTsPublish\Tests\Fixtures\Http\Controllers\InertiaServiceTableController;
use AbeTwoThree\LaravelTsPublish\Tests\Fixtures\Http\Controllers\InertiaTableController;
use AbeTwoThree\LaravelTsPublish\Tests\Fixtures\Http\Controllers\KeyKeepingSortController;
use AbeTwoThree\LaravelTsPublish\Tests\Fixtures\Http\Controllers\LoadedRelationsController;
use AbeTwoThree\LaravelTsPublish\Tests\Fixtures\Http\Controllers\MappedPagePropsController;
use AbeTwoThree\LaravelTsPublish\Tests\Fixtures\Http\Controllers\NullableEnumResourceController;
use AbeTwoThree\LaravelTsPublish\Tests\Fixtures\Http\Controllers\PaginatorSourcesController;
use AbeTwoThree\LaravelTsPublish\Tests\Fixtures\Http\Controllers\PropsLocalController;
use AbeTwoThree\LaravelTsPublish\Tests\Fixtures\Http\Controllers\PropsSealedController;
use AbeTwoThree\LaravelTsPublish\Tests\Fixtures\Http\Controllers\ReassignedRouteModelController;
use AbeTwoThree\LaravelTsPublish\Tests\Fixtures\Http\Controllers\RenderJoinDropController;
use AbeTwoThree\LaravelTsPublish\Tests\Fixtures\Http\Controllers\ResolvedApiCardController;
use AbeTwoThree\LaravelTsPublish\Tests\Fixtures\Http\Controllers\ResolvedCardController;
use AbeTwoThree\LaravelTsPublish\Tests\Fixtures\Http\Controllers\ResourceExtrasController;
use AbeTwoThree\LaravelTsPublish\Tests\Fixtures\Http\Controllers\RouteBoundReadsController;
use AbeTwoThree\LaravelTsPublish\Tests\Fixtures\Http\Controllers\SameNamedEnumPairController;
use AbeTwoThree\LaravelTsPublish\Tests\Fixtures\Http\Controllers\SameNamedUntypedPropsController;
use AbeTwoThree\LaravelTsPublish\Tests\Fixtures\Http\Controllers\SignedInUserController;
use AbeTwoThree\LaravelTsPublish\Tests\Fixtures\Http\Controllers\SteppedStringPropsController;
use AbeTwoThree\LaravelTsPublish\Tests\Fixtures\Http\Controllers\TopLevelKeysController;
use AbeTwoThree\LaravelTsPublish\Tests\Fixtures\Http\Controllers\TypedActionParametersController;
use AbeTwoThree\LaravelTsPublish\Tests\Fixtures\Http\Controllers\UnpublishedFinderController;
use AbeTwoThree\LaravelTsPublish\Tests\Fixtures\Http\Controllers\ViewerBadgeController;
use AbeTwoThree\LaravelTsPublish\Tests\Fixtures\Http\Controllers\WrappedEnumBesideModelController;
use AbeTwoThree\LaravelTsPublish\Tests\Fixtures\Http\Resources\CastCardResource;
use AbeTwoThree\LaravelTsPublish\Tests\Fixtures\Http\Resources\KeptMapWrapsResource;
use AbeTwoThree\LaravelTsPublish\Tests\Fixtures\Http\Resources\NoteSignatureCastResource;
use AbeTwoThree\LaravelTsPublish\Tests\Fixtures\Http\Resources\PostCardResource;
use AbeTwoThree\LaravelTsPublish\Tests\Fixtures\Http\Resources\PostVisibilitiesResource;
use AbeTwoThree\LaravelTsPublish\Tests\Fixtures\Http\Resources\SignedInViewerResource;
use AbeTwoThree\LaravelTsPublish\Tests\Fixtures\Http\Resources\ViewerCardResource;
use AbeTwoThree\LaravelTsPublish\Tests\Fixtures\Models\NameLengthMember;
use AbeTwoThree\LaravelTsPublish\Tests\Fixtures\Providers\QueryMacroServiceProvider;
use AbeTwoThree\LaravelTsPublish\Tests\Fixtures\Services\CardPropsBuilder;
use AbeTwoThree\LaravelTsPublish\Tests\Fixtures\Services\PostPages;
use AbeTwoThree\LaravelTsPublish\Tests\Fixtures\Services\QueriedIdStats;
use AbeTwoThree\LaravelTsPublish\Tests\Fixtures\TsPublish\Analyzers\Inertia\SixParameterPageDataAnalyzer;
use AbeTwoThree\LaravelTsPublish\Tests\Unit\Analyzers\Inertia\Fixtures\AlikeWithExtrasController;
use AbeTwoThree\LaravelTsPublish\Tests\Unit\Analyzers\Inertia\Fixtures\ControllerWithAmbiguousCastSpelling;
use AbeTwoThree\LaravelTsPublish\Tests\Unit\Analyzers\Inertia\Fixtures\ControllerWithCastKeyEdges;
use AbeTwoThree\LaravelTsPublish\Tests\Unit\Analyzers\Inertia\Fixtures\ControllerWithDelegatedProps;
use AbeTwoThree\LaravelTsPublish\Tests\Unit\Analyzers\Inertia\Fixtures\ControllerWithSignatureCastSpelling;
use AbeTwoThree\LaravelTsPublish\Tests\Unit\Analyzers\Inertia\Fixtures\ControllerWithSpreadProps;
use AbeTwoThree\LaravelTsPublish\Tests\Unit\Analyzers\Inertia\Fixtures\ControllerWithTagSignatureBranches;
use AbeTwoThree\LaravelTsPublish\Tests\Unit\Analyzers\Inertia\Fixtures\ControllerWithTierProps;
use AbeTwoThree\LaravelTsPublish\Tests\Unit\Analyzers\Inertia\Fixtures\ControllerWithTraitAction;
use AbeTwoThree\LaravelTsPublish\Tests\Unit\Analyzers\Inertia\Fixtures\ControllerWithUnionProps;
use AbeTwoThree\LaravelTsPublish\Tests\Unit\Analyzers\Inertia\Fixtures\ControllerWithValidatedProps;
use AbeTwoThree\LaravelTsPublish\Tests\Unit\Analyzers\Inertia\Fixtures\DeclinedGuessMiddleware;
use AbeTwoThree\LaravelTsPublish\Tests\Unit\Analyzers\Inertia\Fixtures\FinalTierPropsBuilder;
use AbeTwoThree\LaravelTsPublish\Tests\Unit\Analyzers\Inertia\Fixtures\MiddlewareWithSignedInUser;
use AbeTwoThree\LaravelTsPublish\Tests\Unit\Analyzers\Inertia\Fixtures\NinthTierPropsBuilder;
use AbeTwoThree\LaravelTsPublish\Tests\Unit\Analyzers\Inertia\Fixtures\TierPropsBuilder;
use AbeTwoThree\LaravelTsPublish\Transformers\RouteTransformer;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Routing\Router;
use Illuminate\Support\Facades\Auth;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Workbench\App\Enums\Priority;
use Workbench\App\Enums\Role;
use Workbench\App\Enums\Status;
use Workbench\App\Enums\Visibility;
use Workbench\App\Http\Controllers\InertiaEnumCaseController;
use Workbench\App\Http\Controllers\InertiaEnumResourceController;
use Workbench\App\Http\Controllers\InertiaKeyEdgesController;
use Workbench\App\Http\Controllers\InertiaNamedCollectionsController;
use Workbench\App\Http\Controllers\InertiaPaginationsController;
use Workbench\App\Http\Controllers\InertiaPaginatorKindsController;
use Workbench\App\Http\Controllers\InertiaPreserveKeysController;
use Workbench\App\Http\Controllers\InertiaPropsWalkController;
use Workbench\App\Http\Controllers\InertiaRedundantArmsController;
use Workbench\App\Http\Controllers\InertiaResourceSharedTemplate;
use Workbench\App\Http\Controllers\InertiaSingleResourceController;
use Workbench\App\Http\Controllers\InertiaTsCastsController;
use Workbench\App\Http\Controllers\InertiaUserShapesController;
use Workbench\App\Http\Controllers\PostInertiaController;
use Workbench\App\Http\Controllers\UiDashboardController;
use Workbench\App\Http\Resources\PostCollection;
use Workbench\App\Http\Resources\PostStubCollection;
use Workbench\App\Http\Resources\WarehouseResource;
use Workbench\App\Models\Comment;
use Workbench\App\Models\Grade;
use Workbench\App\Models\Handover;
use Workbench\App\Models\Post;
use Workbench\App\Models\Team;
use Workbench\App\Models\User;
use Workbench\App\Models\Warehouse;
use Workbench\Crm\Models\User as CrmUser;
use Workbench\Database\Factories\UserFactory;

afterEach(function () {
    JsonResource::flushState();
});

// ─── componentToFqn() ─────────────────────────────────────────────

test('converts simple component name to FQN', function () {
    expect(new InertiaPageAnalyzer()->componentToFqn('Dashboard'))
        ->toBe('Inertia.Pages.Dashboard');
});

test('converts slash-separated component to dot-separated FQN', function () {
    expect(new InertiaPageAnalyzer()->componentToFqn('Settings/General'))
        ->toBe('Inertia.Pages.Settings.General');
});

test('converts kebab-case component segments to StudlyCase', function () {
    expect(new InertiaPageAnalyzer()->componentToFqn('settings/two-factor'))
        ->toBe('Inertia.Pages.Settings.TwoFactor');
});

test('converts double-colon separator to dots', function () {
    expect(new InertiaPageAnalyzer()->componentToFqn('Admin::Dashboard'))
        ->toBe('Inertia.Pages.Admin.Dashboard');
});

test('treats dots as directory separators like the Inertia view finder', function () {
    expect(new InertiaPageAnalyzer()->componentToFqn('PaymentMethods.ManagePaymentMethods'))
        ->toBe('Inertia.Pages.PaymentMethods.ManagePaymentMethods');
});

test('studly-cases every segment of a kebab-case dotted component', function () {
    expect(new InertiaPageAnalyzer()->componentToFqn('payment-methods.manage-payment-methods'))
        ->toBe('Inertia.Pages.PaymentMethods.ManagePaymentMethods');
});

test('normalizes a component mixing all three separators', function () {
    expect(new InertiaPageAnalyzer()->componentToFqn('Admin::billing.payment-methods/Index'))
        ->toBe('Inertia.Pages.Admin.Billing.PaymentMethods.Index');
});

test('drops empty segments rather than emitting doubled dots', function () {
    expect(new InertiaPageAnalyzer()->componentToFqn('Settings//General'))
        ->toBe('Inertia.Pages.Settings.General')
        ->and(new InertiaPageAnalyzer()->componentToFqn('Settings.'))
        ->toBe('Inertia.Pages.Settings')
        ->and(new InertiaPageAnalyzer()->componentToFqn(''))
        ->toBe('Inertia.Pages');
});

// ─── analyze() prop inference ─────────────────────────────────────

it('types Eloquent finders, collections and paginators from the model their chain is rooted at', function () {
    $show = pageData(InertiaUserShapesController::class.'@show');
    $index = pageData(InertiaUserShapesController::class.'@index');
    $paginated = pageData(PostInertiaController::class.'@index');

    expect($show['pageType'])->toBe('Inertia.SharedData & { post: Post, draft: Post | null }')
        ->and($show['classFqcns'])->toBe([Post::class])
        ->and($index['pageType'])->toBe('Inertia.SharedData & { users: User[], posts: Post[], page: number }')
        ->and($index['classFqcns'])->toBe([User::class, Post::class])
        ->and($paginated['pageType'])->toBe('Inertia.SharedData & { posts: LengthAwarePaginator<Post> }')
        ->and($paginated['externalImports'])->toBe(['@tolki/types' => ['LengthAwarePaginator']]);
});

it('marks the lazy Inertia wrappers optional and keeps the wrapped value type', function () {
    $data = pageData(InertiaUserShapesController::class.'@deferred');

    expect($data['pageType'])->toBe('Inertia.SharedData & { comments?: Comment[], tally?: number }')
        ->and($data['classFqcns'])->toBe([Comment::class]);
});

it('keeps a ternary prop required over plain arms and optional over a lazy one', function () {
    $data = pageData(ControllerWithUnionProps::class.'@index');

    expect($data['pageType'])->toBe('Inertia.SharedData & { y: number | string, z?: number }');
});

// A field absent from the request reads null, which `??` and a short `?:` replace; a direct read, a full ternary and a
// closure keep the field's optional, and so does an optional prop, which `??` never sees as null.
it('drops a form-request field\'s optional across ?? and ?:, and keeps it across a ternary, a closure or an optional prop', function () {
    $data = pageData(ControllerWithValidatedProps::class.'@index');

    expect($data['pageType'])->toBe('Inertia.SharedData & { a: string, b: number, c?: string, d?: string, e: { search: string }, f: string, h: string, i?: string, j?: string }');
});

it('reads compact() keys and array_merge() props as the array literal each is equivalent to', function () {
    $compacted = pageData(InertiaUserShapesController::class.'@compacted');
    $merged = pageData(InertiaUserShapesController::class.'@merged');

    expect($compacted['pageType'])->toBe('Inertia.SharedData & { post: Post, comments: Comment[] }')
        ->and($merged['pageType'])->toBe('Inertia.SharedData & { title: string, extra: boolean }');
});

it('merges a ternary-assigned props array so a key only one arm sets is optional', function () {
    $data = pageData(InertiaUserShapesController::class.'@toggled');

    expect($data['component'])->toBe('UserShapes/Toggled')
        ->and($data['pageType'])->toBe('Inertia.SharedData & { post: Post | null, views?: number }')
        ->and($data['classFqcns'])->toBe([Post::class]);
});

// PHP's `+` keeps each key its left holds, so a spread no reading knows the keys of hides a key only at that level.
it('reads a + past a spread below a key, and none past one beside its keys', function (string $action, string $type, array $sent) {
    session(['filters' => ['k' => 's']]);
    $request = Request::create('/');

    expect(pageData(PropsLocalController::class.'@'.$action)['pageType'])->toBe($type)
        ->and((array) inertiaProps(new PropsLocalController()->{$action}(), $request))->toEqual($sent);
})->with([
    'below a key' => [
        'plusSpreadBelowKey',
        'Inertia.SharedData & { heading: string, filters: { page: number }, k: number }',
        ['heading' => 'x', 'filters' => (object) ['k' => 's', 'page' => 1], 'k' => 1],
    ],
    'below a key an array_merge() lays' => [
        'plusMergedBelowKey',
        'Inertia.SharedData & { heading: string, filters: { page: number }, k: number }',
        ['heading' => 'x', 'filters' => (object) ['k' => 's', 'page' => 1], 'k' => 1],
    ],
    'beside the keys' => ['plusOpenLiteral', 'Inertia.SharedData', ['k' => 's']],
    'in a merge' => ['plusOpenMerge', 'Inertia.SharedData', ['a' => 1, 'k' => 's']],
    'in a helper spread beside them' => ['plusOpenHelper', 'Inertia.SharedData', ['b' => 2, 'a' => 1, 'k' => 's']],
    'in a local' => ['plusOpenLocal', 'Inertia.SharedData', ['a' => 1, 'k' => 's']],
    'in a helper read below a key first' => [
        'plusOpenBelowAndBeside',
        'Inertia.SharedData',
        ['filters' => (object) ['b' => 2, 'k' => 's'], 'b' => 2, 'k' => 's'],
    ],
    'in the value of a key spread beside them' => ['plusOpenKeyValue', 'Inertia.SharedData', ['k' => 's', 'page' => 1, 'a' => 1]],
    'in a literal spread beside them' => [
        'plusOpenSpreadLiteral',
        'Inertia.SharedData',
        ['filters' => (object) ['k' => 's'], 'a' => 1, 'k' => 's'],
    ],
    'in the value of a key the props replace themselves with' => [
        'plusTakenKey',
        'Inertia.SharedData',
        ['k' => 's', 'page' => 1, 'a' => 1],
    ],
    'in the value of a key the props add to themselves' => [
        'plusTakenKeyAdded',
        'Inertia.SharedData',
        ['heading' => 'x', 'filters' => (object) ['k' => 's', 'page' => 1], 'k' => 's', 'page' => 1, 'a' => 1],
    ],
    'in such a value taken through a second key' => [
        'plusTakenSecondKey',
        'Inertia.SharedData',
        ['k' => 's', 'page' => 1, 'a' => 1],
    ],
    'below a key such a value is taken to' => [
        'plusTakenBelowKey',
        'Inertia.SharedData & { query: { page: number }, a: number, k: number }',
        ['query' => (object) ['k' => 's', 'page' => 1], 'a' => 1, 'k' => 1],
    ],
    'where the value the props replace themselves with holds none' => [
        'plusTakenClosedKey',
        'Inertia.SharedData & { page: number, a: number, k: number }',
        ['page' => 1, 'a' => 1, 'k' => 1],
    ],
    'in such a value a later turn of a loop takes' => [
        'plusTakenByLoop',
        'Inertia.SharedData',
        ['k' => 's', 'page' => 1, 'n' => 1, 'filters' => (object) ['k' => 's', 'page' => 1]],
    ],
    'in a parameter a helper spreads into itself' => [
        'plusOpenParameter',
        'Inertia.SharedData',
        ['k' => 's', 'total' => 1, 'per' => 10],
    ],
    'in a parameter whose docblock does not name the key' => [
        'plusOpenTypedParameter',
        'Inertia.SharedData',
        ['k' => 's', 'from' => 1, 'a' => 1],
    ],
    'in such a parameter, spread beside the props themselves' => [
        'plusOpenBesideOwnSpread',
        'Inertia.SharedData',
        ['heading' => 'x', 'k' => 's', 'from' => 1],
    ],
    'where the props spread themselves twice, their keys all read' => [
        'plusSpreadTwice',
        'Inertia.SharedData & { heading: string, n: number, m: number, k: number }',
        ['heading' => 'x', 'n' => 1, 'm' => 1, 'k' => 1],
    ],
    'where the props spread themselves beside a key a local holds' => [
        'plusOwnSpreadLocalKey',
        'Inertia.SharedData',
        ['heading' => 'x', 'k' => 's'],
    ],
    'where the props spread themselves beside a key a call names' => [
        'plusOwnSpreadCallKey',
        'Inertia.SharedData',
        ['heading' => 'x', 'k' => 's'],
    ],
    'where the props spread themselves holding an int key, which PHP renumbers' => [
        'plusOwnSpreadIntKey',
        'Inertia.SharedData',
        ['heading' => 'x', 0 => 1, 1 => 's', 'k' => 1],
    ],
    'below a key of props spread into themselves' => [
        'plusOwnSpreadBelowKey',
        'Inertia.SharedData & { heading: string, filters: { page: number }, n: number, k: number }',
        ['heading' => 'x', 'filters' => (object) ['k' => 's', 'page' => 1], 'n' => 1, 'k' => 1],
    ],
    'below a key of props spread into themselves past a key' => ['plusOwnSpreadPastKey', 'Inertia.SharedData', ['heading' => 'x', 'filters' => (object) ['k' => 's', 'page' => 1], 'n' => 1, 'k' => 1]],
    'below a key of props spread into themselves through a call' => ['plusOwnSpreadFiltered', 'Inertia.SharedData', ['heading' => 'x', 'filters' => (object) ['k' => 's', 'page' => 1], 'n' => 1, 'k' => 1]],
    'past props spread into themselves, both arms of a ternary read' => [
        'plusArmsPastOwnSpread',
        'Inertia.SharedData & { heading: string, n: number, m?: number, guest?: boolean }',
        ['heading' => 'x', 'n' => 1, 'guest' => true],
    ],
    'below a key, beside a ternary arm that throws' => [
        'plusThrowingArm',
        'Inertia.SharedData & { guest: boolean, filters: { page: number }, k: number }',
        ['guest' => true, 'filters' => (object) ['k' => 's', 'page' => 1], 'k' => 1],
    ],
]);

// PR #192 round 6, T3: the literals read for such an operand leave out an arm no literal spells, so an unread spread at
// any depth of the left declines the `+`, which would publish the other arm's keys as always sent.
it('reads no + past an unread spread of the left where an operand leaves out a ternary arm', function (string $action, string $type, array $sent) {
    session(['filters' => ['k' => 's']]);
    $props = array_map(function (array $query) use ($action): array {
        $request = Request::create('/', 'GET', $query);

        return (array) inertiaProps(new PropsLocalController()->{$action}($request), $request);
    }, [['x' => 1], []]);

    expect(pageData(PropsLocalController::class.'@'.$action)['pageType'])->toBe($type)
        ->and($props)->toEqual($sent);
})->with([
    'a helper\'s props, in a local' => [
        'plusHelperArm',
        'Inertia.SharedData',
        [['member' => 1, 'k' => 'member'], ['guest' => true, 'filters' => (object) ['page' => 1], 'k' => 1]],
    ],
    'in place' => [
        'plusHelperArmInline',
        'Inertia.SharedData',
        [['member' => 1, 'k' => 'member'], ['guest' => true, 'filters' => (object) ['page' => 1], 'k' => 1]],
    ],
    'past the session\'s filters' => [
        'plusHelperArmSession',
        'Inertia.SharedData',
        [['member' => 1, 'k' => 'member'], ['guest' => true, 'filters' => (object) ['k' => 's', 'page' => 1], 'k' => 1]],
    ],
    'on the right, past props spread into themselves' => [
        'plusHelperArmPastOwnSpread',
        'Inertia.SharedData',
        [['heading' => 'x', 'n' => 1, 'member' => 1, 'k' => 'member'], ['heading' => 'x', 'n' => 1, 'guest' => true]],
    ],
    'an array_merge(), in a nested ternary' => [
        'plusHelperArmNested',
        'Inertia.SharedData',
        [['member' => 1, 'k' => 'member', 'z' => 1], ['guest' => true, 'filters' => (object) ['k' => 's', 'page' => 1], 'k' => 1]],
    ],
    'the condition of a short ternary' => [
        'plusHelperArmShort',
        'Inertia.SharedData',
        [['member' => 1, 'k' => 'member'], ['guest' => true, 'filters' => (object) ['k' => 's', 'page' => 1], 'k' => 1]],
    ],
    'a literal local, the condition of a short ternary, past props spread into themselves' => [
        'plusLocalShortPastOwnSpread',
        'Inertia.SharedData',
        [['heading' => 'x', 'n' => 1, 'm' => 1], ['heading' => 'x', 'n' => 1, 'guest' => true]],
    ],
    'beside a spread on the other side of a nested +' => [
        'plusHelperArmBesideFilters',
        'Inertia.SharedData',
        [
            ['member' => 1, 'k' => 'member', 'filters' => (object) ['k' => 's']],
            ['guest' => true, 'filters' => (object) ['k' => 's'], 'k' => 1],
        ],
    ],
    'on the right, past the left\'s spread' => [
        'plusHelperArmAdded',
        'Inertia.SharedData',
        [['filters' => (object) ['x' => 1, 'page' => 1], 'member' => 1, 'k' => 'member'], ['filters' => (object) ['page' => 1], 'guest' => true]],
    ],
    'in a local on the right' => [
        'plusHelperArmAddedLocal',
        'Inertia.SharedData',
        [
            ['heading' => 'x', 'filters' => (object) ['k' => 's'], 'member' => 1, 'k' => 'member'],
            ['heading' => 'x', 'filters' => (object) ['k' => 's'], 'guest' => true],
        ],
    ],
    'on the left of a + whose own left holds the spread' => [
        'plusHelperArmBeforeSum',
        'Inertia.SharedData',
        [
            ['member' => 1, 'k' => 'member', 'filters' => (object) ['k' => 's']],
            ['guest' => true, 'filters' => (object) ['k' => 's'], 'k' => 1],
        ],
    ],
    'between two operands' => [
        'plusHelperArmMiddle',
        'Inertia.SharedData',
        [
            ['filters' => (object) ['k' => 's'], 'member' => 1, 'k' => 'member'],
            ['filters' => (object) ['k' => 's'], 'guest' => true, 'k' => 1],
        ],
    ],
    'last of three operands' => [
        'plusHelperArmLast',
        'Inertia.SharedData',
        [['filters' => (object) ['k' => 's'], 'k' => 1, 'member' => 1], ['filters' => (object) ['k' => 's'], 'k' => 1, 'guest' => true]],
    ],
    'no arm, each a literal' => [
        'plusLiteralArms',
        'Inertia.SharedData & { member?: number, guest?: boolean, filters?: { page: number }, k: number }',
        [['member' => 1, 'k' => 1], ['guest' => true, 'filters' => (object) ['k' => 's', 'page' => 1], 'k' => 1]],
    ],
]);

// PR #192 round 6, fix round 3: a block's walk holds each key of a local it replaces whole, so an arm that the value
// before it lost is not left out of the `+`.
it('reads a + of a local its block replaces whole, past a ternary arm the value before it lost', function (string $action, string $type, array $sent) {
    session(['filters' => ['k' => 's']]);
    $request = Request::create('/', 'GET', ['x' => 1]);

    expect(pageData(PropsLocalController::class.'@'.$action)['pageType'])->toBe([$type, 'Inertia.SharedData & { heading: string }'])
        ->and((array) inertiaProps(new PropsLocalController()->{$action}($request), $request))->toEqual($sent);
})->with([
    'on the right, past the left\'s spread' => [
        'plusReplacedOnRight',
        'Inertia.SharedData & { filters: { page: number }, z: number, n: number }',
        ['filters' => (object) ['x' => 1, 'page' => 1], 'z' => 1, 'n' => 1],
    ],
    'on the left' => [
        'plusReplacedOnLeft',
        'Inertia.SharedData & { z: number, n: number, filters: { page: number } }',
        ['z' => 1, 'n' => 1, 'filters' => (object) ['x' => 1, 'page' => 1]],
    ],
    'first of three operands' => [
        'plusReplacedFirst',
        'Inertia.SharedData & { z: number, n: number, filters: { page: number }, k: number }',
        ['z' => 1, 'n' => 1, 'filters' => (object) ['x' => 1, 'page' => 1], 'k' => 1],
    ],
    'on the left, a spread below its own key' => [
        'plusReplacedHolding',
        'Inertia.SharedData & { z: number, own: { page: number }, n: number, m: number }',
        ['z' => 1, 'own' => (object) ['k' => 's', 'page' => 1], 'n' => 1, 'm' => 1],
    ],
    'on the right, a spread below its own key' => [
        'plusReplacedHoldingOnRight',
        'Inertia.SharedData & { m: number, z: number, own: { page: number }, n: number }',
        ['m' => 1, 'z' => 1, 'own' => (object) ['k' => 's', 'page' => 1], 'n' => 1],
    ],
]);

// A claim the declined read left behind would cost the other page its join, and no page publishes what it warned about.
it('keeps the other page\'s joins and warns of nothing where a + declines past its right side', function () {
    AnalysisWarnings::reset();

    expect(pageData(PropsLocalController::class.'@plusDeclinedLate')['pageType'])->toBe([
        'Inertia.SharedData',
        'Inertia.SharedData & { page?: number, search?: string, heading: string }',
    ])->and(AnalysisWarnings::all())->toBe([]);
});

// PR #192 round 7, T1: a sum carries no claim of what it added, so a `+` whose operands claim reads again alone, and
// the action's other page keeps its own. The first page is the `+`; each oracle is what one request gets from a page.
it('reads a + that loses a claim again, and no page beside it', function (string $action, array $types, array $sent) {
    session(['filters' => ['k' => 's']]);
    $props = array_map(function (array $query) use ($action): array {
        $request = Request::create('/', 'GET', $query);

        return (array) inertiaProps(new PropsLocalController()->{$action}($request), $request);
    }, [['x' => 1], []]);

    expect(pageData(PropsLocalController::class.'@'.$action)['pageType'])->toBe(array_map(
        static fn (string $type): string => rtrim('Inertia.SharedData & '.$type, ' &'),
        $types,
    ))->and($props)->toEqual($sent);
})->with([
    'a default, past the left\'s spread' => [
        'plusFillPastSpread',
        [
            '{ heading: string, query: { page: number }, sorting: { by: string; size: number; [key: string]: unknown } }',
            '{ heading: string, sorting: { by: string; size: number; dir: string } }',
        ],
        [
            ['heading' => 'x', 'query' => (object) ['x' => 1, 'page' => 1], 'sorting' => (object) ['by' => 'name', 'size' => 20, 'dir' => 'asc']],
            ['heading' => 'y', 'sorting' => (object) ['by' => 'name', 'size' => 20, 'dir' => 'asc']],
        ],
    ],
    'a default the other page spreads' => [
        'plusFillBesideSpread',
        [
            '{ heading: string, query: { page: number }, sorting: { by: string; size: number; [key: string]: unknown } }',
            '{ heading: string, by: string, size: number, dir: string }',
        ],
        [
            ['heading' => 'x', 'query' => (object) ['x' => 1, 'page' => 1], 'sorting' => (object) ['by' => 'name', 'size' => 20, 'dir' => 'asc']],
            ['heading' => 'y', 'by' => 'name', 'size' => 20, 'dir' => 'asc'],
        ],
    ],
    'a default, before an operand that does not read' => [
        'plusFillThenHelper',
        ['', '{ heading: string, sorting: { by: string; size: number; dir: string } }'],
        [
            [
                'heading' => 'x',
                'query' => (object) ['x' => 1, 'page' => 1],
                'row' => (object) ['by' => 'name', 'size' => 20, 'dir' => 'asc'],
                'member' => 1,
                'k' => 'member',
            ],
            ['heading' => 'y', 'sorting' => (object) ['by' => 'name', 'size' => 20, 'dir' => 'asc']],
        ],
    ],
    'a default, past no spread' => [
        'plusFill',
        [
            '{ heading: string, sorting: { by: string; size: number; [key: string]: unknown } }',
            '{ heading: string, sorting: { by: string; size: number; dir: string } }',
        ],
        [
            ['heading' => 'x', 'sorting' => (object) ['by' => 'name', 'size' => 20, 'dir' => 'asc']],
            ['heading' => 'y', 'sorting' => (object) ['by' => 'name', 'size' => 20, 'dir' => 'asc']],
        ],
    ],
    'a default in a left that declines the +' => [
        'plusFillDeclinedOnLeft',
        ['', '{ heading: string, sorting: { by: string; size: number; dir: string } }'],
        [
            ['x' => 1, 'sorting' => (object) ['by' => 'name', 'size' => 20, 'dir' => 'asc'], 'k' => 1],
            ['heading' => 'y', 'sorting' => (object) ['by' => 'name', 'size' => 20, 'dir' => 'asc']],
        ],
    ],
    'a join' => [
        'plusJoinedProps',
        ['', '{ member?: number, guest?: boolean, id: number }'],
        [['guest' => true, 'id' => 1, 'edit' => true], ['guest' => true, 'id' => 1]],
    ],
    'a join, before an operand that does not read' => [
        'plusJoinedThenHelper',
        ['', '{ filters: { q?: string; page?: number; sort: string }, title: string }'],
        [
            ['filters' => (object) ['page' => 1, 'sort' => 'name'], 'member' => 1, 'k' => 'member'],
            ['filters' => (object) ['page' => 1, 'sort' => 'name'], 'title' => 'Orders'],
        ],
    ],
]);

// Each table is a call to one helper with a default, which a page reads sealed SealLedger::RECOMPUTE_CAP times at most.
// Three tables read again a step down pass that, so a budget the pages shared would leave the other page no default.
it('reads each page on a recompute budget of its own', function (string $action, string $type, array $sent) {
    [$first, $other] = array_map(function (array $query) use ($action): array {
        $request = Request::create('/', 'GET', $query);

        return (array) inertiaProps(new PropsLocalController()->{$action}($request), $request);
    }, [['x' => 1], []]);

    expect(pageData(PropsLocalController::class.'@'.$action)['pageType'])->toBe([
        'Inertia.SharedData & '.$type,
        'Inertia.SharedData & { heading: string, sorting: { name: string; size: number; dir: string } }',
    ])
        ->and($first)->toEqual($sent)
        ->and($other)->toEqual(['heading' => 'y', 'sorting' => (object) ['name' => 'z', 'size' => 20, 'dir' => 'asc']]);
})->with(function (): array {
    $open = '{ name: string; size: number; [key: string]: unknown }';
    $table = static fn (string $name): object => (object) ['name' => $name, 'size' => 20, 'dir' => 'asc'];
    $tables = ['orders' => $table('o'), 'items' => $table('i'), 'users' => $table('u')];
    $queried = ['heading' => 'x', 'query' => (object) ['x' => 1, 'page' => 1]];

    return [
        'three tables a + adds' => [
            'plusTables',
            "{ heading: string, query: { page: number }, orders: {$open}, items: {$open}, users: {$open} }",
            [...$queried, ...$tables, 'search' => null],
        ],
        'eight tables in a literal a + adds' => [
            'plusColumns',
            "{ heading: string, query: { page: number }, columns: {$open}[] }",
            [...$queried, 'columns' => array_map($table, range('a', 'h'))],
        ],
        'three tables in a chain of locals, with no +' => [
            'spreadTables',
            '{ page: number }',
            [
                'tables' => (object) [...$tables, 'filters' => (object) ['search' => null], 'open' => true],
                'heading' => 'x',
                'page' => 1,
            ],
        ],
    ];
});

// A page is a publish root of its own from its props to the rewrites after their join, so what one page loses or spends
// there costs no other page a claim, whichever way it is lost and whichever page comes first.
it('costs no page of an action a claim another page loses', function (string $action, array $lost, ?array $held = null) {
    $data = pageData(PageClaimsController::class.'@'.$action);
    $published = array_combine($data['component'], $data['pageType']);
    $read = static fn (string $component, array $query): array => [
        $published[$component],
        inertiaPropsJson(new PageClaimsController()->{$action}($request = Request::create('/', 'GET', $query)), $request),
    ];
    $held ??= [
        '{ heading: string, sorting: { page: number; dir: string } }',
        '{"heading":"y","sorting":{"page":1,"dir":"asc"}}',
        [],
    ];

    expect($published)->toHaveCount(2)
        ->and($read('Lost', $lost[2] ?? ['x' => 1]))->toBe(["Inertia.SharedData & {$lost[0]}", $lost[1]])
        ->and($read('Held', $held[2]))->toBe(["Inertia.SharedData & {$held[0]}", $held[1]]);
})->with(function (): array {
    $open = '{ name: string; size: number; [key: string]: unknown }';
    $whole = '{ name: string; size: number; dir: string }';
    $sent = static fn (string $name): string => '{"name":"'.$name.'","size":20,"dir":"asc"}';
    $columns = static fn (string $type): string => implode(', ', array_map(static fn (string $key): string => "{$key}: {$type}", range('a', 'h')));
    $sentColumns = implode(',', array_map(static fn (string $key): string => "\"{$key}\":{$sent($key)}", range('a', 'h')));

    return [
        'the cap, in a spread of eight tables' => ['spreadColumns', [
            "{ {$columns($open)}, search: unknown, open: boolean }",
            "{{$sentColumns},\"search\":null,\"open\":true}",
        ]],
        'an arm of a ternary, beside a page of eight tables' => [
            'besideTernary',
            ["{ table: {$open} | null }", "{\"table\":{$sent('z')}}", ['y' => 1]],
            ["{ {$columns($whole)} }", "{{$sentColumns}}", ['x' => 1]],
        ],
        'the cap, in one of two renders of a component, beside a page that reads the same helper' => [
            'renderedTwice',
            ["{ {$columns($open)} }", "{{$sentColumns}}"],
            ["{ heading: string, table: {$whole} }", "{\"heading\":\"y\",\"table\":{$sent('z')}}", []],
        ],
        'a local rendered whole in the block that writes it' => [
            'wholeInBlock',
            ["{ table: {$open} }", "{\"table\":{$sent('a')},\"search\":null}"],
        ],
        'a local written past the block of the other page, spread' => ['spreadPastBlock', [
            "{ table: {$open}, search: unknown, open: boolean }",
            "{\"table\":{$sent('a')},\"search\":null,\"open\":true}",
        ]],
        'such a local as a value' => ['valuePastBlock', [
            "{ row: { table: {$open}; late: number; search: unknown } }",
            "{\"row\":{\"table\":{$sent('a')},\"late\":1,\"search\":null}}",
        ]],
        'a ternary of two renders of a component' => [
            'ternaryOfRenders',
            ["{ table: {$open} | number }", "{\"table\":{$sent('a')}}", ['x' => 1, 'y' => 1]],
        ],
        'the renumbering of an int key' => ['renumbered', ["{ \"0\": {$open}, \"1\": number }", "[{$sent('a')},1]"]],
        'delegated props' => ['delegated', ['{ name: string }', '{"name":"a","dir":"asc"}']],
        'a key read off a table' => ['indexed', ['{ dir: unknown }', '{"dir":"asc"}']],
        'the keys of a table' => ['listed', ['{ keys: unknown }', '{"keys":["name","size","dir"]}']],
        'an arm nothing types' => [
            'besideUntyped',
            ["{ table: {$open} }", "{\"table\":{$sent('a')}}", ['x' => 1, 'y' => 1]],
        ],
    ];
});

// The cap spans every read of a page, so the tables its join loses stop claiming and the last prop keeps its own claim.
it('keeps a claim beside a local of eight tables in the one page of an action', function () {
    $open = '{ name: string; size: number; [key: string]: unknown }';
    $columns = implode('; ', array_map(static fn (string $key): string => "{$key}: {$open}", range('a', 'h')));

    expect(pageData(PageClaimsController::class.'@alone')['pageType'])
        ->toBe("Inertia.SharedData & { columns?: { {$columns} }, empty?: boolean, sorting: { page: number; dir: string } }")
        ->and(inertiaPropsJson(new PageClaimsController()->alone($request = Request::create('/')), $request))
        ->toBe('{"empty":true,"sorting":{"page":1,"dir":"asc"}}');
});

// Each render call of a page may read a helper SealLedger::RECOMPUTE_CAP times: past it, one call's tables would lose
// their default where the other's keep it, and the types the calls then disagree on cost the page every claim.
it('keeps each claim of a page two render calls send, up to the cap a call', function (string $action, int $tables) {
    $names = array_map(static fn (int $table): string => "t{$table}", range(1, $tables));
    $types = array_map(static fn (string $name): string => "{$name}: { name: string; size: number; dir: string }, ", $names);
    $sent = array_map(static fn (string $name): string => "\"{$name}\":{\"name\":\"{$name}\",\"size\":20,\"dir\":\"asc\"},", $names);

    expect(pageData(PageClaimsController::class.'@'.$action)['pageType'])->toBe(
        'Inertia.SharedData & { filters: { q?: string; page?: number; sort: string }, '.implode('', $types).'k?: number }',
    )
        ->and(inertiaPropsJson(new PageClaimsController()->{$action}($request = Request::create('/')), $request))
        ->toBe('{"filters":{"page":1,"sort":"x"},'.implode('', $sent).'"k":1}');
})->with([
    'nine tables a call' => ['nineEach', 9],
    'twelve' => ['twelveEach', 12],
    'as many as the cap' => ['sixteenEach', 16],
]);

// A local a search is written to reads again for a join alone: reading for the claim it loses left the page no prop.
it('keeps the keys of a literal a + adds one of two rows to, beside a local a search is written to', function () {
    $data = pageData(PageClaimsController::class.'@addedToRow');

    expect($data['pageType'][0])->toBe('Inertia.SharedData & { total: number, row: unknown, h: number }')
        ->and(inertiaPropsJson(new PageClaimsController()->addedToRow($request = Request::create('/', 'GET', ['x' => 1])), $request))
        ->toBe('{"total":5,"row":{"a":1,"page":1,"dir":"asc","late":1,"search":null},"h":1}');
});

// The search leaves both locals untyped whatever is read. Meeting no join, neither is read again for one, so their
// reads leave the last prop a claim within the cap.
it('keeps a claim beside a local that nests one a search is written to', function () {
    $data = pageData(PageClaimsController::class.'@besideNested');
    $props = inertiaProps(new PageClaimsController()->besideNested($request = Request::create('/', 'GET', ['x' => 1])), $request);

    expect($data['pageType'][0])
        ->toBe('Inertia.SharedData & { view: unknown, table: { name: string; size: number; dir: string } }')
        ->and($props->view)->toHaveKeys(['tables', 'open'])
        ->and($props->table)->toEqual((object) ['name' => 'z', 'size' => 20, 'dir' => 'asc']);
});

// A write that spreads the left local into itself first lands on keys its walk holds. A spread after a key hides which
// value stands, so the `+` takes no such local; but where a ternary set it first, which is a join, develop reads the
// last literal written whole, and its keys stand, though PHP sends `late` and `size` too.
it('reads the left local of a + that a write spread into itself', function (string $action, string $type, string $sent) {
    expect(pageData(PageClaimsController::class.'@'.$action)['pageType'][0])->toBe("Inertia.SharedData & {$type}")
        ->and(inertiaPropsJson(new PageClaimsController()->{$action}($request = Request::create('/', 'GET', ['x' => 1])), $request))
        ->toBe($sent);
})->with([
    'spread first' => [
        'addedToSpread',
        '{ sort: string, late: number, size: number, embed: boolean }',
        '{"sort":"x","late":1,"size":3,"embed":true}',
    ],
    'spread first, past a ternary' => [
        'addedToRewritten',
        '{ sort: string, late: number, size: number, embed: boolean }',
        '{"sort":"x","late":1,"size":3,"embed":true}',
    ],
    'spread after a key, past a ternary' => [
        'addedToPrepended',
        '{ sort: string, embed: boolean }',
        '{"late":1,"sort":"x","size":3,"embed":true}',
    ],
]);

// Only the join reads the spread the `+` declines for, so the read without it stands, as on develop.
it('reads a + declined for what only a join read again without the join', function (string $action) {
    expect(pageData(PropsLocalController::class.'@'.$action)['pageType'])
        ->toBe('Inertia.SharedData & { filters: unknown, guest: boolean }');
})->with([
    'a spread one of its arms holds' => ['plusJoinHoldingSpread'],
    'a walk that leaves the join behind, so no claim is lost with it' => ['plusReplacedJoinBesideArm'],
]);

// The page publishes no prop of its own, yet its arm was dropped, as on develop: only a `+` declined for an arm left
// out takes its warnings back.
it('keeps the warning of a + it cannot read whole', function () {
    AnalysisWarnings::reset();

    expect(pageData(PropsLocalController::class.'@plusHelperPastDrop')['pageType'])->toBe('Inertia.SharedData')
        ->and(AnalysisWarnings::all())->toHaveCount(1);
});

// Each oracle is what Inertia sends for one request; the render call copies the array, so a later write never lands.
it('reads a props local through its writes', function (string $action, string $type, array $queries, array $sent) {
    $props = array_map(function (array $query) use ($action): array {
        $request = Request::create('/', 'GET', $query);

        return (array) inertiaProps(new PropsLocalController()->{$action}($request), $request);
    }, $queries);

    expect(pageData(PropsLocalController::class.'@'.$action)['pageType'])->toBe('Inertia.SharedData & '.$type)
        ->and($props)->toEqual($sent);
})->with([
    'grown' => ['grown', '{ heading: string, total: number }', [[]], [['heading' => 'x', 'total' => 5]]],
    'in a block' => ['inBlock', '{ heading: string, n: number }', [['x' => 1]], [['heading' => 'x', 'n' => 1]]],
    'in a block giving a key no reading types, spread through a ternary' => [
        'conditionalSpreadInBlock',
        '{ heading: string, n?: number }',
        [['x' => 1, 'y' => 1, 'u' => 'w'], ['x' => 1], []],
        [['heading' => 'x', 'n' => 'w'], ['heading' => 'x'], ['heading' => 'y', 'n' => 1]],
    ],
    'in a block giving a key no reading types, beside a render that sends it as null' => [
        'untypedBesideNull',
        '{ heading?: string, n?: null }',
        [['x' => 1, 'u' => 'w'], []],
        [['heading' => 'x', 'n' => 'w'], ['heading' => 'y', 'n' => null]],
    ],
    'in a block giving a key no reading types, beside a render that holds it untyped too' => [
        'untypedInEachRender',
        '{ heading: string, total: number, filters: unknown, late?: number, k?: number }',
        [['x' => 1, 'u' => 'w'], ['u' => 'w']],
        [
            ['heading' => 'x', 'total' => 1, 'filters' => 'w', 'late' => 1],
            ['heading' => 'x', 'total' => 1, 'filters' => 'w', 'k' => 1],
        ],
    ],
    'in a block giving a key no reading types, beside one render that holds it untyped too and one that sends null' => [
        'untypedInTwoBesideNull',
        '{ heading?: string, filters?: unknown, total?: number, k?: number }',
        [['y' => 1], ['x' => 1, 'u' => 'w'], ['u' => 'w']],
        [
            ['heading' => 'y', 'filters' => null],
            ['heading' => 'x', 'total' => 1, 'filters' => 'w', 'late' => 1],
            ['heading' => 'x', 'total' => 1, 'filters' => 'w', 'k' => 1],
        ],
    ],
    // Laravel renumbers a page's int keys, so `42` and `7` are both sent as `0`.
    'in a block giving an int key no reading types, beside a render that sends another int key as null' => [
        'intKeyBesideNull',
        '{ heading?: string, "0"?: null }',
        [['x' => 1, 'u' => 'w'], []],
        [['heading' => 'x', 0 => 'w'], ['heading' => 'y', 0 => null]],
    ],
    'in a block giving an int key no reading types, beside a render that types another int key' => [
        'intKeyBesideTyped',
        '{ heading: string, "0": number }',
        [['x' => 1, 'u' => 'w'], []],
        [['heading' => 'x', 0 => 'w'], ['heading' => 'y', 0 => 1]],
    ],
    'in a block giving the search the request holds, beside a render that sends none' => [
        'searchInBlock',
        '{ heading?: string, search?: null }',
        [['search' => 'tea'], []],
        [['heading' => 'Results', 'search' => 'tea'], ['heading' => 'All', 'search' => null]],
    ],
    'in a block giving two added locals keys no reading types, beside a render that sends one as null' => [
        'plusUntypedBesideNull',
        '{ heading?: string, n?: number, m?: number, m2?: null }',
        [['x' => 1, 'u' => 'w', 'v' => 'z'], []],
        [['heading' => 'x', 'n' => 'w', 'm' => 1, 'm2' => 'z'], ['heading' => 'y', 'n' => 1, 'm' => 2, 'm2' => null]],
    ],
    'in a block giving a dotted key no reading types, beside a render that sends it as null' => [
        'dottedUntypedBesideNull',
        '{ heading?: string, filters?: { search: null } }',
        [['x' => 1, 'u' => 'w'], []],
        [['heading' => 'x', 'filters' => (object) ['search' => 'w']], ['heading' => 'y', 'filters' => (object) ['search' => null]]],
    ],
    'in a block giving a nested key no reading types, beside a render that types it' => [
        'filtersInBlock',
        '{ heading?: string, filters?: { search: string; page: number } }',
        [['x' => 1, 'search' => 's'], ['x' => 1], []],
        [
            ['heading' => 'x', 'filters' => (object) ['search' => 's', 'page' => 1]],
            ['heading' => 'x', 'filters' => (object) ['search' => null, 'page' => 1]],
            ['heading' => 'y', 'filters' => (object) ['search' => 'a', 'page' => 2]],
        ],
    ],
    'joined' => [
        'joined',
        '{ heading: string, n?: number }',
        [['full' => 1], []],
        [['heading' => 'full', 'n' => 1], ['heading' => 'short']],
    ],
    'plus' => ['plus', '{ a: number, k: number }', [['x' => 1], []], [['a' => 1, 'k' => 1], ['a' => 2, 'k' => 1]]],
    // ip9: the ternary's join owes for its empty arm, which the required `n` pays.
    'a ternary with an empty arm, then a key' => [
        'ternaryThenKey',
        '{ a?: number, n: number }',
        [['x' => 1], []],
        [['a' => 1, 'n' => 1], ['n' => 1]],
    ],
    // §14.1 pgK1: only the ternary's local reads again with joins refused, so the fill beside it keeps its claim.
    'a fill beside a ternary one arm of which no join reads' => [
        'refusedJoinBesideFill',
        '{ m: { a: number; k: string }, x: unknown }',
        [['x' => 1], []],
        [['m' => (object) ['a' => 1, 'k' => 'z'], 'x' => (object) ['b' => 1, 'n' => 1]], ['m' => (object) ['a' => 1, 'k' => 'z'], 'x' => (object) ['o' => 'v', 'n' => 1]]],
    ],
    // §15 jp3: the copy reads the local's two writes as their join, where develop read no props at all.
    'a copy of a local each branch writes, then a key' => [
        'joinedThenKey',
        '{ a: number | string, c: number }',
        [['x' => 1], []],
        [['a' => 1, 'c' => 1], ['a' => 's', 'c' => 1]],
    ],
    // PR #192 round 5: a filter's join fails, and what that read missed or left unread counts for no prop beside it.
    'a prop that reads itself past a ternary one arm of which no join reads' => [
        'savedFilters',
        '{ heading: string, total: number, filters: unknown }',
        [['saved' => 1], []],
        [
            ['heading' => 'x', 'total' => 1, 'filters' => (object) ['page' => 1, 'search' => '']],
            ['heading' => 'x', 'total' => 1, 'filters' => (object) ['search' => 'a', 'page' => 1]],
        ],
    ],
    'a prop that reads itself past an array_merge() no join reads' => [
        'mergedDefaults',
        '{ heading: string, total: number, filters: unknown }',
        [[]],
        [['heading' => 'x', 'total' => 1, 'filters' => (object) ['search' => 'a', 'page' => 1]]],
    ],
    'plus over a prop one arm of which holds an unread spread' => [
        'plusUnread',
        '{ heading: string, total: number, filters: unknown, k: number }',
        [['saved' => 1], []],
        [
            ['heading' => 'x', 'total' => 1, 'filters' => (object) ['b' => 2, 'page' => 1], 'k' => 1],
            ['heading' => 'x', 'total' => 1, 'filters' => (object) ['search' => 'a', 'page' => 1], 'k' => 1],
        ],
    ],
    'a prop that reads itself past a helper a join reads' => [
        'rememberedFilters',
        '{ heading: string, total: number, filters: unknown }',
        [['saved' => 1], []],
        [
            ['heading' => 'x', 'total' => 1, 'filters' => (object) ['page' => 2, 'sort' => 'name']],
            ['heading' => 'x', 'total' => 1, 'filters' => (object) ['search' => 'a', 'sort' => 'name']],
        ],
    ],
    'in a block, a prop a join reads down to a key no reading types' => [
        'filtersInExitingBlock',
        '{ heading: string, total: number, filters?: unknown, late?: number }',
        [['x' => 1], []],
        [
            ['heading' => 'x', 'total' => 1, 'filters' => (object) ['search' => 'a', 'page' => 1, 'saved' => []], 'late' => 1],
            ['heading' => 'y', 'total' => 2],
        ],
    ],
    'plus on props holding a local whose walk only a join admits' => [
        'plusReplacedFilters',
        '{ heading: string, total: number, filters: { page: number; sort: number; per: number }, k: number }',
        [[]],
        [['heading' => 'x', 'total' => 1, 'filters' => (object) ['page' => 1, 'sort' => 3, 'per' => 10], 'k' => 1]],
    ],
    'plus inside a prop' => [
        'plusProp',
        '{ merged: { a: number; k: number } }',
        [['x' => 1], []],
        [['merged' => (object) ['a' => 1, 'k' => 1]], ['merged' => (object) ['a' => 2, 'k' => 1]]],
    ],
    'plus over a parameter\'s write that reads it' => [
        'plusParamSelf',
        '{ m: { a: number; k: number } }',
        [[]],
        [['m' => (object) ['a' => 1, 'k' => 1]]],
    ],
    'plus over a key the left side may lack' => [
        'plusOptional',
        '{ a: number | string }',
        [['x' => 1], []],
        [['a' => 1], ['a' => 'x']],
    ],
    'a ??= over a key a block may set' => [
        'coalesceAssigned',
        '{ heading: string, a: number | string }',
        [['x' => 1], []],
        [['heading' => 'x', 'a' => 1], ['heading' => 'x', 'a' => 'none']],
    ],
    'a ??= over an optional prop' => [
        'coalesceOptionalProp',
        '{ heading: string, a?: number }',
        [[]],
        [['heading' => 'x']],
    ],
    'a ??= over a deferred prop' => [
        'coalesceDeferProp',
        '{ heading: string, a?: number }',
        [[]],
        [['heading' => 'x']],
    ],
    'a ??= over a closure resolving to null' => [
        'coalesceClosureNull',
        '{ heading: string, a: null }',
        [[]],
        [['heading' => 'x', 'a' => null]],
    ],
    'a ??= over a closure that may resolve to null' => [
        'coalesceClosureNullable',
        '{ heading: string, a: number | null }',
        [['x' => 1], []],
        [['heading' => 'x', 'a' => 1], ['heading' => 'x', 'a' => null]],
    ],
    'a ??= over an optional prop that may resolve to null' => [
        'coalesceOptionalNullable',
        '{ heading: string, a?: number | null }',
        [[]],
        [['heading' => 'x']],
    ],
    'a ??= over a deferred prop that may resolve to null' => [
        'coalesceDeferNullable',
        '{ heading: string, a?: number | null }',
        [[]],
        [['heading' => 'x']],
    ],
    'a ??= over an optional prop resolving to null' => [
        'coalesceOptionalOnlyNull',
        '{ heading: string, a?: null }',
        [[]],
        [['heading' => 'x']],
    ],
    'a ??= over a closure a block may set' => [
        'coalesceClosureInBlock',
        '{ heading: string, a: string | null }',
        [['x' => 1], []],
        [['heading' => 'x', 'a' => null], ['heading' => 'x', 'a' => 'none']],
    ],
    'a ??= over a closure or a null' => [
        'coalesceClosureOrNull',
        '{ heading: string, a: number | string }',
        [['x' => 1], []],
        [['heading' => 'x', 'a' => 1], ['heading' => 'x', 'a' => 'none']],
    ],
    'repeated ??= over a closure a block may set' => [
        'coalesceClosureRepeated',
        '{ heading: string, a: string | null }',
        [['x' => 1], []],
        [['heading' => 'x', 'a' => null], ['heading' => 'x', 'a' => 'none']],
    ],
    'a ??= over a local holding a closure that may resolve to null' => [
        'coalesceClosureLocal',
        '{ heading: string, a: number | null }',
        [['x' => 1], []],
        [['heading' => 'x', 'a' => 1], ['heading' => 'x', 'a' => null]],
    ],
    'a ??= over a new optional prop that may resolve to null' => [
        'newOptionalProp',
        '{ heading: string, a?: number | null }',
        [['x' => 1], []],
        [['heading' => 'x'], ['heading' => 'x']],
    ],
    'a new optional prop that may resolve to null' => [
        'newOptionalPropPlain',
        '{ heading: string, a?: number | null }',
        [['x' => 1], []],
        [['heading' => 'x'], ['heading' => 'x']],
    ],
    'the literal of that local' => [
        'newOptionalLiteral',
        '{ heading: string, a?: number | null }',
        [['x' => 1], []],
        [['heading' => 'x'], ['heading' => 'x']],
    ],
    'a ??= over ?? over a local holding a closure that may resolve to null' => [
        'coalesceObjectLeft',
        '{ heading: string, a: number | null }',
        [['x' => 1], []],
        [['heading' => 'x', 'a' => 1], ['heading' => 'x', 'a' => null]],
    ],
    '?? over a local holding a closure that may resolve to null' => [
        'coalesceObjectLeftPlain',
        '{ heading: string, a: number | null }',
        [['x' => 1], []],
        [['heading' => 'x', 'a' => 1], ['heading' => 'x', 'a' => null]],
    ],
    'a ??= over a first-class callable resolving to null' => [
        'coalesceFirstClassNullable',
        '{ heading: string, a: string | null }',
        [[]],
        [['heading' => 'x', 'a' => null]],
    ],
    'a ??= over an always prop over a value that may be null' => [
        'coalesceAlwaysNullable',
        '{ heading: string, a: string | null }',
        [[]],
        [['heading' => 'x', 'a' => null]],
    ],
    'a ??= over a closure on either arm of a ternary' => [
        'coalesceTernaryClosures',
        '{ heading: string, a: number | null }',
        [['x' => 1], []],
        [['heading' => 'x', 'a' => null], ['heading' => 'x', 'a' => 1]],
    ],
    'a ??= over a closure or null from a ternary' => [
        'coalesceTernaryClosureOrNull',
        '{ heading: string, a: string | null }',
        [['x' => 1], []],
        [['heading' => 'x', 'a' => null], ['heading' => 'x', 'a' => 'none']],
    ],
    'a ??= over a closure that never resolves to null or null from a ternary' => [
        'coalesceTernaryIntClosureOrNull',
        '{ heading: string, a: number | string }',
        [['x' => 1], []],
        [['heading' => 'x', 'a' => 1], ['heading' => 'x', 'a' => 'none']],
    ],
    'a ??= over a local holding a closure or null from a ternary' => [
        'coalesceLocalTernary',
        '{ heading: string, a: string | null }',
        [['x' => 1], []],
        [['heading' => 'x', 'a' => null], ['heading' => 'x', 'a' => 'none']],
    ],
    'a ??= over a request field or a closure past ??' => [
        'coalesceFieldOrClosure',
        '{ heading: string, a: string | null }',
        [['q' => 'w'], []],
        [['heading' => 'x', 'a' => 'w'], ['heading' => 'x', 'a' => null]],
    ],
    'a ??= over a closure on every arm of a match' => [
        'coalesceMatchClosures',
        '{ heading: string, a: number | null }',
        [['k' => 'a'], []],
        [['heading' => 'x', 'a' => null], ['heading' => 'x', 'a' => 1]],
    ],
    'a ??= over true or a closure past ?:' => [
        'coalesceTrueOrClosure',
        '{ heading: string, a: boolean | null }',
        [['x' => 1], []],
        [['heading' => 'x', 'a' => true], ['heading' => 'x', 'a' => null]],
    ],
    'a write reading the local itself' => [
        'coalesceSelfRead',
        '{ heading: string, a: number | string }',
        [['x' => 1], []],
        [['heading' => 'x', 'a' => 1], ['heading' => 'x', 'a' => 'none']],
    ],
    'a whole write reading the local it replaces' => [
        'selfReplaced',
        '{ a: number | string }',
        [['x' => 1], []],
        [['a' => 1], ['a' => 'none']],
    ],
    'a ??= over a key a loop may set to a value no reading types' => [
        'loopedCoalesce',
        '{ heading: string, a: unknown }',
        [['x' => 1], []],
        [['heading' => 'x', 'a' => 1], ['heading' => 'x', 'a' => 'none']],
    ],
    'written after the render call' => ['late', '{ heading: string }', [[]], [['heading' => 'x']]],
    'written in a loop' => [
        'looped',
        '{ heading: string, [key: `k${string}`]: unknown | undefined }',
        [[]],
        [['heading' => 'x', 'k1' => 1, 'k2' => 2]],
    ],
    'a ??= of a key a literal local lacks' => ['coalesceUnheld', '{ heading: string, a: string }', [[]], [['heading' => 'x', 'a' => 'none']]],
    'a ??= a later .= rewrites' => ['coalesceThenConcat', '{ heading: string, a: string }', [[]], [['heading' => 'x', 'a' => '0x']]],
    'a ??= beside a later .= of another key' => [
        'coalesceThenSiblingConcat',
        '{ heading: string, count: string, a: number }',
        [[]],
        [['heading' => 'x', 'count' => '1x', 'a' => 0]],
    ],
    'a ??= beside a guard rendering a literal, which the render join reads whole' => [
        'coalesceGuardLiteralRender',
        '{ heading: string, k: number | string }',
        [[], ['x' => 1]],
        [['heading' => 'x', 'k' => 'none'], ['heading' => 'y', 'k' => 5]],
    ],
]);

// The render call inside the block reads the writes on its path there, so the key every render sends is required.
it('reads a props local a block builds and renders there', function () {
    $sent = function (array $query): array {
        $request = Request::create('/', 'GET', $query);

        return (array) inertiaProps(new InertiaPropsWalkController()->blockBuilt($request), $request);
    };

    expect(pageData(InertiaPropsWalkController::class.'@blockBuilt')['pageType'])
        ->toBe('Inertia.SharedData & { heading: string, total?: number }')
        ->and($sent(['x' => 1]))->toEqual(['heading' => 'x', 'total' => 5])
        ->and($sent([]))->toEqual(['heading' => 'y']);
});

// A block that exits renders the local with its own write; past the block a render reads the local as it was. A whole
// write nested in the block may replace the key the other render sends.
it('reads a props local written in a block that renders it and exits', function (string $action, string $type, array $paths) {
    $sent = function (array $query) use ($action): array {
        $request = Request::create('/', 'GET', $query);

        return (array) inertiaProps(new InertiaPropsWalkController()->{$action}($request), $request);
    };

    expect(pageData(InertiaPropsWalkController::class.'@'.$action)['pageType'])->toBe($type)
        ->and(array_map($sent, array_column($paths, 0)))->toBe(array_column($paths, 1));
})->with([
    'a key write' => ['exitingKeyWrite', 'Inertia.SharedData & { heading: string, total?: number }', [
        [['x' => 1], ['heading' => 'x', 'total' => 5]],
        [[], ['heading' => 'x']],
    ]],
    'a whole write nested in the block' => ['exitingNestedWhole', 'Inertia.SharedData & { heading?: string, total?: number }', [
        [['x' => 1, 'y' => 1], ['total' => 5]],
        [['x' => 1], ['heading' => 'x']],
        [[], ['heading' => 'x']],
    ]],
]);

// Only the props local reads again with joins refused, so the other page keeps the row a join reads.
it('reads a props local set aside for a join\'s keys again, and no page beside it', function () {
    expect(pageData(PropsLocalController::class.'@filtersBesideRow')['pageType'])->toBe([
        'Inertia.SharedData & { row: { page?: number; search?: string; id: number } }',
        'Inertia.SharedData & { heading: string, filters: unknown }',
    ]);
});

// The spread's value is read in the block too, where the filters a join reads hold a key no reading types.
it('keeps a prop written in the block that renders it, off a local a join reads', function () {
    expect(pageData(PropsLocalController::class.'@filtersWrittenInBlock')['pageType'])->toBe([
        'Inertia.SharedData & { heading: string, total: number, filters: { per: number }, k: number }',
        'Inertia.SharedData & { heading: string }',
    ]);
});

// A `+` declined for its left's spread is read again without joins alone, so the other render keeps the join's keys.
it('keeps the filters a join reads in a render beside a + it reads no props of', function () {
    expect(pageData(PropsLocalController::class.'@plusSelfSpreadBesideRows')['pageType'])->toBe([
        'Inertia.SharedData & { heading: string, row: { page?: number; search?: string; n: number } }',
        'Inertia.SharedData',
    ]);
});

// A default types the filters, which then hold an `unknown` a block's walk is set aside for; the one without it stands.
it('reads a props local set aside past a default again without it, whatever the page beside it', function () {
    expect(pageData(PropsLocalController::class.'@previewedFilters')['pageType'])->toBe([
        'Inertia.SharedData & { heading: string, total: number, filters: unknown, late: number }',
        'Inertia.SharedData & { heading: string, total: number, filters: unknown, k: number }',
    ])->and(pageData(PropsLocalController::class.'@previewedAlone')['pageType'])->toBe([
        'Inertia.SharedData & { heading: string, filters: unknown, late: number }',
        'Inertia.SharedData & { heading: string }',
    ]);
});

// A copy built past a key the walk cannot name declines with the walk, so its render publishes no props of its own.
it('reads no props for a copy an exiting block builds past a key the walk cannot name', function () {
    expect(pageData(PropsLocalController::class.'@exitingCopyRender')['pageType'])
        ->toBe('Inertia.SharedData & { heading?: string }');
});

// The walk does not read a block in a loop body, so that render keeps the local's literal from before the block.
it('reads a props local a loop\'s exiting block gives a key as the literal written before it', function () {
    expect(pageData(PropsLocalController::class.'@exitingLoopRender')['pageType'])
        ->toBe('Inertia.SharedData & { heading: string }');
});

// The block's render sends a key no reading types; the join leaves it out beside the other render's typed one, and
// warns.
it('reads a props local a block gives an untyped key, beside a render that types it', function () {
    AnalysisWarnings::reset();
    $type = pageData(PropsLocalController::class.'@untypedInBlock')['pageType'];
    $warnings = implode("\n", array_column(AnalysisWarnings::all(), 'message'));
    $sent = function (array $query): array {
        $request = Request::create('/', 'GET', $query);

        return (array) inertiaProps(new PropsLocalController()->untypedInBlock($request), $request);
    };

    expect($type)->toBe('Inertia.SharedData & { heading: string, n: number }')
        ->and($warnings)->toContain("leaves out `\$request->input('u')`, which could not be typed")
        ->and($sent(['x' => 1, 'u' => 'w']))->toEqual(['heading' => 'x', 'n' => 'w'])
        ->and($sent([]))->toEqual(['heading' => 'y', 'n' => 1]);

    AnalysisWarnings::reset();
});

// The `+` declines on its right operand, so the page publishes no props from this render, nor warns of its left one's.
it('warns of nothing a block render declined on its later operand leaves out', function () {
    AnalysisWarnings::reset();

    expect(pageData(PropsLocalController::class.'@plusWarnedBesideNull')['pageType'])
        ->toBe('Inertia.SharedData & { heading?: string, n?: number, g?: number, m?: number, m2?: null }')
        ->and(AnalysisWarnings::all())->toBe([]);

    AnalysisWarnings::reset();
});

// The loop body is walked once, from `[]`; a later pass that unsets `k` sends `j` alone, so neither key is required.
it('reads a value prop a later loop pass takes a key from as sending neither key on every path', function () {
    $sent = static function (array $query): string {
        $request = Request::create('/', 'GET', $query);

        return inertiaPropsJson(new PropsLocalController()->loopElseUnset($request), $request);
    };

    expect(pageData(PropsLocalController::class.'@loopElseUnset')['pageType'])
        ->toBe('Inertia.SharedData & { heading: string, row?: { k?: number; j?: number } | never[] }')
        ->and($sent(['x' => 1]))->toBe('{"heading":"x","row":{"j":2}}')
        ->and($sent(['x' => 1, 'y' => 1]))->toBe('{"heading":"x","row":{"k":1,"j":2}}')
        ->and($sent([]))->toBe('{"heading":"y"}');
});

it('throws for the request the in-block props local is never assigned on', function () {
    expect(fn () => new PropsLocalController()->inBlock(Request::create('/')))->toThrow(NotFoundHttpException::class);
});

// The props hold the lazy prop or the closure, which is not null, so `??=` lands its default only past a plain null.
it('sends what a ??= over a lazy prop or callable leaves on the partial reload that asks for it', function (string $action, array $query, array $sent) {
    $request = partialReload('PropsLocal/'.ucfirst($action), 'a');
    $request->query->add($query);

    expect((array) inertiaProps(new PropsLocalController()->{$action}($request), $request))->toBe($sent);
})->with([
    'optional' => ['coalesceOptionalProp', [], ['a' => 1]],
    'deferred' => ['coalesceDeferProp', [], ['a' => 1]],
    'optional, resolving to a number' => ['coalesceOptionalNullable', ['x' => 1], ['a' => 1]],
    'optional, resolving to null' => ['coalesceOptionalNullable', [], ['a' => null]],
    'deferred, resolving to a number' => ['coalesceDeferNullable', ['x' => 1], ['a' => 1]],
    'deferred, resolving to null' => ['coalesceDeferNullable', [], ['a' => null]],
    'optional, only null' => ['coalesceOptionalOnlyNull', [], ['a' => null]],
    'a local closure, resolving to a number' => ['coalesceClosureLocal', ['x' => 1], ['a' => 1]],
    'a local closure, resolving to null' => ['coalesceClosureLocal', [], ['a' => null]],
    'a new optional prop, resolving to a number' => ['newOptionalProp', ['x' => 1], ['a' => 1]],
    'a new optional prop, resolving to null' => ['newOptionalProp', [], ['a' => null]],
    'a new optional prop with no ??=, resolving to null' => ['newOptionalPropPlain', [], ['a' => null]],
    'a new optional prop in a literal, resolving to null' => ['newOptionalLiteral', [], ['a' => null]],
    'a closure past ?? on a local, resolving to a number' => ['coalesceObjectLeft', ['x' => 1], ['a' => 1]],
    'a closure past ?? on a local, resolving to null' => ['coalesceObjectLeft', [], ['a' => null]],
    'a closure past ?? on a local with no ??=, resolving to null' => ['coalesceObjectLeftPlain', [], ['a' => null]],
    'a first-class callable, resolving to null' => ['coalesceFirstClassNullable', [], ['a' => null]],
    'an always prop, resolving to null' => ['coalesceAlwaysNullable', [], ['a' => null]],
    'a ternary of closures, resolving to null' => ['coalesceTernaryClosures', ['x' => 1], ['a' => null]],
    'a ternary of closures, resolving to a number' => ['coalesceTernaryClosures', [], ['a' => 1]],
    'a ternary of a closure, resolving to null' => ['coalesceTernaryClosureOrNull', ['x' => 1], ['a' => null]],
    'a ternary of null, filled' => ['coalesceTernaryClosureOrNull', [], ['a' => 'none']],
    'a ternary of a closure, resolving to a number' => ['coalesceTernaryIntClosureOrNull', ['x' => 1], ['a' => 1]],
    'a ternary of null beside that closure, filled' => ['coalesceTernaryIntClosureOrNull', [], ['a' => 'none']],
    'a local ternary of a closure, resolving to null' => ['coalesceLocalTernary', ['x' => 1], ['a' => null]],
    'a local ternary of null, filled' => ['coalesceLocalTernary', [], ['a' => 'none']],
    'a request field past ??' => ['coalesceFieldOrClosure', ['q' => 'w'], ['a' => 'w']],
    'a closure past ??, resolving to null' => ['coalesceFieldOrClosure', [], ['a' => null]],
    'a match of closures, resolving to null' => ['coalesceMatchClosures', ['k' => 'a'], ['a' => null]],
    'a match of closures, resolving to a number' => ['coalesceMatchClosures', [], ['a' => 1]],
    'true past ?:' => ['coalesceTrueOrClosure', ['x' => 1], ['a' => true]],
    'a closure past ?:, resolving to null' => ['coalesceTrueOrClosure', [], ['a' => null]],
]);

// Inertia calls a closure prop once: it sends a callable that call returns as `{}`, which only `unknown` admits, so
// `??` there reads as it always has (the closure known gap), while a prop object it returns, or an array's callable,
// Inertia resolves too. A `new` of a prop over such a closure keeps the `unknown` it always had.
it('reads ?? over a held callable a called closure returns as before, and a held prop as Inertia resolves it', function (string $action, string $type, array $visits, array $reloads) {
    $send = function (array $query, bool $reload) use ($action): string {
        $request = $reload ? partialReload('CallableReturns/'.ucfirst($action), 'a') : Request::create('/');
        $request->query->add($query);

        return (string) json_encode(inertiaProps(new CallableReturnsController()->{$action}($request), $request));
    };

    expect(pageData(CallableReturnsController::class.'@'.$action)['pageType'])->toBe('Inertia.SharedData & '.$type)
        ->and(array_map(fn (array $query): string => $send($query, false), [['x' => 1], []]))->toBe($visits)
        ->and(array_map(fn (array $query): string => $send($query, true), [['x' => 1], []]))->toBe($reloads);
})->with([
    'an arrow function' => ['arrow', '{ a: number }', ['{"a":{}}', '{"a":{}}'], ['{"a":{}}', '{"a":{}}']],
    'a closure' => ['closure', '{ a: number }', ['{"a":{}}', '{"a":{}}'], ['{"a":{}}', '{"a":{}}']],
    'an always prop over one' => ['always', '{ a: number }', ['{"a":{}}', '{"a":{}}'], ['{"a":{}}', '{"a":{}}']],
    'an optional prop over one' => ['optional', '{ h: string, a?: number }', ['{"h":"x"}', '{"h":"x"}'], ['{"a":{}}', '{"a":{}}']],
    'a local holding one' => ['local', '{ a: number }', ['{"a":{}}', '{"a":{}}'], ['{"a":{}}', '{"a":{}}']],
    'one over a local closure or null' => ['joined', '{ a: number }', ['{"a":5}', '{"a":5}'], ['{"a":5}', '{"a":5}']],
    'one over a first-class callable' => ['firstClass', '{ a: string }', ['{"a":{}}', '{"a":{}}'], ['{"a":{}}', '{"a":{}}']],
    'a props local holding one' => ['propsLocal', '{ h: string, a: number }', ['{"h":"x","a":{}}', '{"h":"x","a":{}}'], ['{"a":{}}', '{"a":{}}']],
    'one over a held prop' => ['heldProp', '{ a: number | null }', ['{"a":1}', '{"a":null}'], ['{"a":1}', '{"a":null}']],
    'one returning an array' => ['inArray', '{ a: { k: number | null } }', ['{"a":{"k":1}}', '{"a":{"k":null}}'], ['{"a":{"k":1}}', '{"a":{"k":null}}']],
    'a new always prop over one' => ['newAlways', '{ a: unknown }', ['{"a":{}}', '{"a":{}}'], ['{"a":{}}', '{"a":{}}']],
    'a new optional prop over one' => ['newOptional', '{ h: string, a?: unknown }', ['{"h":"x"}', '{"h":"x"}'], ['{"a":{}}', '{"a":{}}']],
    'a new always prop over one returning a closure' => ['newAlwaysClosure', '{ a: unknown }', ['{"a":{}}', '{"a":{}}'], ['{"a":{}}', '{"a":{}}']],
]);

// Each published type would reject a value the oracle shows: the left side of `+` may hold the right side's key unread,
// a `+=`, a loop's `continue` or a `try` or `switch` keeps a value the walk reads past, and `??` drops an untyped key.
it('reads no props from a local the walk cannot follow', function (string $action, array $queries, array $sent) {
    $props = array_map(function (array $query) use ($action): array {
        $request = Request::create('/', 'GET', $query);

        return (array) inertiaProps(new PropsLocalController()->{$action}($request), $request);
    }, $queries);

    expect(pageData(PropsLocalController::class.'@'.$action)['pageType'])->toBe('Inertia.SharedData')
        ->and($props)->toEqual($sent);
})->with([
    'a callback\'s own local' => ['shadowed', [[]], [['own' => 1]]],
    'a + over a spread it cannot read' => ['opaquePlus', [['k' => 'x']], [['k' => 'x', 'a' => 1]]],
    'a ??= over a key a declared spread may hold' => ['coalesceDeclaredSpread', [[]], [['heading' => 'x', 'a' => 1, 'k' => 5]]],
    'a ??= a reference an array item holds rewrites' => ['coalesceThenRefItem', [[]], [['heading' => 'x', 'a' => 'x']]],
    'a ??= a by-reference callee call_user_func_array() passes rewrites' => [
        'coalesceThenCallUserFuncArray',
        [[]],
        [['heading' => 'x', 'a' => 'x']],
    ],
    'a ??= a chained write rewrites' => ['coalesceThenChainedWrite', [[]], [['heading' => 'x', 'a' => 'x', 'm' => 'x']]],
    'a ??= extract() overwrites' => ['coalesceThenExtract', [[]], [['heading' => 'x', 'a' => 'x']]],
    'a ??= over a copy of a local a by-reference method sets' => ['coalesceHandedLocal', [[]], [['heading' => 'x', 'a' => 'x']]],
    'a ??= a render\'s chained with() sets again' => ['coalesceThenWith', [[]], [['heading' => 'x', 'a' => 5]]],
    'a ??= a stored response\'s with() sets again' => ['coalesceThenStoredWith', [[]], [['heading' => 'x', 'a' => 5]]],
    'a ??= beside a guard rendering a declared property' => [
        'coalesceGuardDeclaredRender',
        [[], ['x' => 1]],
        [['heading' => 'x', 'k' => 'none'], ['a' => 1, 'k' => 5]],
    ],
    'a + over an index signature' => ['loopedPlus', [[]], [['heading' => 'x', 'k1' => 1, 'k2' => 2]]],
    'a +=' => [
        'plusAssigned',
        [['x' => 1], []],
        [['heading' => 'x', 'a' => 1], ['heading' => 'x', 'a' => 'none']],
    ],
    'a continue in a loop' => ['continued', [['x' => 1], []], [['a' => 1], ['a' => 'x']]],
    'a try' => ['tried', [['x' => 1], []], [['a' => 1], ['a' => 'x']]],
    'a switch' => ['switched', [['x' => 1], []], [['heading' => 'x', 'n' => 1], ['heading' => 'x', 'n' => 'two']]],
    'a write reading a key of the local no reading types' => [
        'loopedSelfRead',
        [['x' => 1], []],
        [['heading' => 'x', 'a' => 1, 'b' => 1], ['heading' => 'x', 'b' => 'none']],
    ],
]);

// A render's props keep a default only where the render is an own return the page reads; a stored response or a later
// with() may set the key again, so the page reads as before.
it('reads a filled render prop only where the render is returned as it is built', function (string $action, string $type, array $sent) {
    $props = array_map(function (array $query) use ($action): array {
        $request = Request::create('/', 'GET', $query);

        return (array) inertiaProps(new PropsSealedController()->{$action}($request), $request);
    }, [[], ['x' => 1]]);

    expect(pageData(PropsSealedController::class.'@'.$action)['pageType'])->toBe($type)
        ->and($props)->toEqual($sent);
})->with([
    'a filled local' => ['filled', 'Inertia.SharedData & { a: number, k: string }', [['a' => 1, 'k' => 'z'], ['a' => 1, 'k' => 'z']]],
    'a filled local over a declared base' => ['declaredFilled', 'Inertia.SharedData', [['a' => 1, 'k' => 5], ['a' => 1, 'k' => 5]]],
    'two renders of one component' => [
        'twoRenders',
        'Inertia.SharedData & { a: number, k?: string }',
        [['a' => 2], ['a' => 1, 'k' => 'z']],
    ],
    'a stored response' => ['stored', 'Inertia.SharedData', [['a' => 1, 'k' => 'z'], ['a' => 1, 'k' => 'z']]],
    'a render returned inside a try' => ['tried', 'Inertia.SharedData', [['a' => 1, 'k' => 'z'], ['a' => 1, 'k' => 'z']]],
    'a with() of the same key' => ['withSameKey', 'Inertia.SharedData', [['a' => 1, 'k' => 5], ['a' => 1, 'k' => 5]]],
    'a with() of an array' => ['withArray', 'Inertia.SharedData', [['a' => 1, 'k' => 5], ['a' => 1, 'k' => 5]]],
    'a with() of another key' => [
        'withOtherKey',
        'Inertia.SharedData',
        [['a' => 1, 'k' => 'z', 'extra' => 1], ['a' => 1, 'k' => 'z', 'extra' => 1]],
    ],
    'a later spread of stored overrides' => [
        'spreadStored',
        'Inertia.SharedData & { x: { a: number; [key: string]: unknown } }',
        [['x' => (object) ['a' => 1, 'k' => 5]], ['x' => (object) ['a' => 1, 'k' => 5]]],
    ],
    'a filled prop after stored overrides, which a page does not lift' => [
        'storedThenFilled',
        'Inertia.SharedData & { x: { a: number; k: string } }',
        [['x' => (object) ['a' => 1, 'k' => 'z']], ['x' => (object) ['a' => 1, 'k' => 'z']]],
    ],
    'a closure prop whose only return is guarded' => [
        'guardedClosure',
        'Inertia.SharedData & { f: unknown }',
        [['f' => null], ['f' => (object) ['a' => 1, 'k' => 'z']]],
    ],
]);

it('reads a props local\'s values as Inertia sends them, as the same literal reads', function () {
    app(Router::class)->get('/props-local/{post}/stamped', [PropsLocalController::class, 'stamped']);
    $user = User::create(['name' => 'Ada', 'email' => 'ada@example.com', 'password' => 'secret']);
    $post = Post::create(['title' => 'First', 'content' => 'Body', 'user_id' => $user->id]);
    $card = (object) ['id' => $user->id, 'name' => 'Ada'];
    $sent = inertiaProps(new PropsLocalController()->stamped($post));
    $type = '{ stamp: string, card: { data: UserCardResource }, extra: { data: UserCardResource; meta: number } }';

    expect(pageData(PropsLocalController::class.'@stamped')['pageType'])->toBe('Inertia.SharedData & '.$type)
        ->and(pageData(PropsLocalController::class.'@stampedLiteral')['pageType'])->toBe('Inertia.SharedData & '.$type)
        ->and(new RouteTransformer(PropsLocalController::class)->typeImports)->toBe(['../resources' => ['UserCardResource']])
        ->and($sent->stamp)->toMatch('/^\d{4}-\d{2}-\d{2}T/')
        ->and([$sent->card, $sent->extra])->toEqual([(object) ['data' => $card], (object) ['data' => $card, 'meta' => 1]]);
});

// Both branches name Post, so a merge that appended per occurrence instead of per key would emit
// the FQCN twice and the transformer would import it twice.
it('merges two renders of one component into a single page type and one import per class', function () {
    $data = pageData(InertiaUserShapesController::class.'@branched');

    expect($data['component'])->toBe('UserShapes/Branched')
        ->and($data['pageType'])->toBe('Inertia.SharedData & { post: Post | null, detail?: string }')
        ->and($data['classFqcns'])->toBe([Post::class]);
});

// A page's type names a class, an enum const or a cast's type only where the action's data brings its import, whichever
// of its pages names it. PHP holds the name `404` as an int key.
it('keeps what each page of an action imports, once', function () {
    expect(pageData(PageImportsController::class.'@show'))->toBe([
        'component' => ['404', 'Second'],
        'pageType' => [
            'Inertia.SharedData & { status: AsEnum<typeof Status>, role: RoleType, a: A }',
            'Inertia.SharedData & { status: AsEnum<typeof Status>, priority: AsEnum<typeof Priority>, role: RoleType, tone: VisibilityType, b: B }',
        ],
        'classFqcns' => [Role::class, Visibility::class],
        'pageQueues' => [[Role::class], [Role::class, Visibility::class]],
        'pageConstQueues' => [[Status::class], [Status::class, Priority::class]],
        'enumConstFqcns' => [Status::class, Priority::class],
        'externalImports' => ['@js/types/a' => ['A'], '@js/types/b' => ['B']],
    ]);
});

it('publishes the lone page of an action by the name it renders, a number too', function () {
    $data = pageData(PageImportsController::class.'@missing');

    expect($data['component'])->toBe('404')
        ->and($data['pageType'])->toBe('Inertia.SharedData & { a: A }');
});

it('falls back to bare SharedData for a render with no props', function () {
    $data = pageData(PostInertiaController::class.'@show');
    $none = pageData(PostInertiaController::class.'@create');

    expect($data['pageType'])->toBe('Inertia.SharedData & { post: Post }')
        ->and($none['pageType'])->toBe('Inertia.SharedData')
        ->and($none['classFqcns'])->toBe([]);
});

it('types the route-bound model parameter and the injected service call', function () {
    $data = pageData(InertiaUserShapesController::class.'@bound');

    expect($data['pageType'])->toBe('Inertia.SharedData & { post: Post, post_id: number, stats: { views: number; likes: number } }');
});

it('types a route-bound model\'s relation reads by the models they load', function () {
    expect(pageData(TypedActionParametersController::class.'@relations')['pageType'] ?? null)
        ->toBe('Inertia.SharedData & { author: User, comments: Comment[] }');
});

// `$post->author` reads as the relation's model through a model-bound variable, so `bare` follows it there; a copy of
// the same model, in a branch or not, keeps the parameter's binding.
it('reads a route-bound parameter past its reassignment through what the action assigned', function () {
    expect(pageData(ReassignedRouteModelController::class.'@show')['pageType'] ?? null)
        ->toBe('Inertia.SharedData & { title: unknown, name: string, bare: User }')
        ->and(pageData(ReassignedRouteModelController::class.'@branch')['pageType'] ?? null)
        ->toBe('Inertia.SharedData & { title: string }')
        ->and(pageData(ReassignedRouteModelController::class.'@fresh')['pageType'] ?? null)
        ->toBe('Inertia.SharedData & { title: string }')
        ->and(pageData(ReassignedRouteModelController::class.'@coalesceAssign')['pageType'] ?? null)
        ->toBe('Inertia.SharedData & { title: string }')
        ->and(pageData(ReassignedRouteModelController::class.'@compacted')['pageType'] ?? null)
        ->toBe('Inertia.SharedData & { post: User }')
        ->and(pageData(ReassignedRouteModelController::class.'@capturedByValue')['pageType'] ?? null)
        ->toBe('Inertia.SharedData & { title: string }')
        ->and(pageData(ReassignedRouteModelController::class.'@capturedByReference')['pageType'] ?? null)
        ->toBe('Inertia.SharedData & { title: unknown }');
});

// Inertia sends what json_encode() writes, so a list asort() keys out of order arrives as an object.
it('types a list a key-keeping sort leaves out of order as an object of its elements', function () {
    expect(pageData(KeyKeepingSortController::class.'@show')['pageType'] ?? null)
        ->toBe('Inertia.SharedData & { tags: Record<number, string>, sorted: string[], member: { x: Record<number, string> } }');
});

// PHP steps a numeric string to a number, and a non-numeric one up to another string or, down, leaves it as it is.
it('types a string key a page steps up or down as a number or a string', function () {
    AnalysisWarnings::reset();

    expect(pageData(SteppedStringPropsController::class.'@show')['pageType'] ?? null)
        ->toBe('Inertia.SharedData & { a: number, k: number | string, m: number | string }')
        ->and(AnalysisWarnings::all())->toBe([]);
});

// keyBy() keys the rows by id, so Inertia sends an object unless the ids run 0..n-1.
it('a keyed map and an offset read type in a page\'s props', function () {
    expect(pageData(MappedPagePropsController::class.'@show')['pageType'] ?? null)
        ->toBe('Inertia.SharedData & { rows: { id: number }[] | Record<string, { id: number }>, a: number }');
});

// Laravel passes null for an optional route model left out of the URL, so a bare read keeps the null arm. An abstract
// `Model` names no class a published file exports, so its bare read publishes unknown, importing nothing.
it('types the props an action reads from its scalar, enum, union and nullable model parameters', function () {
    $show = pageData(TypedActionParametersController::class.'@show');
    $abstract = pageData(TypedActionParametersController::class.'@abstractModel');

    expect($show['pageType'] ?? null)
        ->toBe('Inertia.SharedData & { id: number, status: StatusType, title: string | null, post: Post | null }')
        ->and($show['classFqcns'] ?? null)->toBe([Status::class, Post::class])
        ->and($abstract['pageType'] ?? null)->toBe('Inertia.SharedData & { model: unknown }')
        ->and($abstract['classFqcns'] ?? null)->toBe([])
        ->and(pageData(TypedActionParametersController::class.'@filter')['pageType'] ?? null)
        ->toBe('Inertia.SharedData & { term: string | null, key: string | number }');
});

it('types a resource collection from what it wraps', function () {
    $paginated = pageData(InertiaSingleResourceController::class.'@resourcePaginatedCollection');
    $anonymous = pageData(InertiaSingleResourceController::class.'@resourceAnonymousCollection');

    expect($paginated['pageType'])->toBe('Inertia.SharedData & { warehouses: JsonResourcePaginator<WarehouseResource> }')
        ->and($paginated['classFqcns'])->toBe([WarehouseResource::class])
        ->and($paginated['externalImports'])->toBe(['@tolki/types' => ['JsonResourcePaginator']])
        ->and($anonymous['pageType'])->toBe(
            'Inertia.SharedData & { warehouse_get: AnonymousResourceCollection<WarehouseResource>, warehouse_all: AnonymousResourceCollection<WarehouseResource> }'
        );
});

// Inertia sends a resource prop as its toResponse() data, at any depth, so a single resource arrives in its wrap key.
it('types a single resource page prop as what Inertia sends', function () {
    $wrapped = pageData(InertiaSingleResourceController::class.'@resource');
    $shared = pageData(InertiaResourceSharedTemplate::class.'@resource');

    JsonResource::withoutWrapping();

    expect($wrapped['pageType'] ?? null)
        ->toBe('Inertia.SharedData & { warehouse_first: { data: WarehouseResource }, warehouse_find: { data: WarehouseResource } }')
        ->and($wrapped['classFqcns'] ?? null)->toBe([WarehouseResource::class])
        ->and($shared['pageType'] ?? null)
        ->toBe('Inertia.SharedData & { warehouse_first: { data: WarehouseResource }, warehouse_find: { data: WarehouseResource } }')
        ->and(pageData(InertiaSingleResourceController::class.'@resource')['pageType'] ?? null)
        ->toBe('Inertia.SharedData & { warehouse_first: WarehouseResource, warehouse_find: WarehouseResource }');
});

it('wraps a resource nested in a prop array, a toResource() call, an enum list and a body without its wrap key', function () {
    $data = pageData(InertiaResourcePropsController::class.'@show');

    expect($data['pageType'] ?? null)->toBe('Inertia.SharedData & { '
        .'built: { data: WarehouseResource }, made: { data: WarehouseResource }, guessed: { data: WarehouseResource }, '
        .'named: { data: WarehouseResource }, nested: { inner: { data: WarehouseResource } }, statuses: { data: AsEnum<typeof Status>[] }, '
        .'custom: { data: ItemsKeyPostCollection }, custom_page: { data: ItemsKeyPostCollection } & ResourcePagination, '
        .'held: DataKeyPostResource }')
        ->and($data['externalImports'] ?? null)->toBe(['@tolki/types' => ['ResourcePagination']]);
});

// Inertia sends each API resource still inside what resolve() returns as its response, in each item of a list too.
// The workbench CommentResource throws once its user is loaded (a closure typed Status returns null), so none renders.
it('keeps the body resolve() returns, and the response a fluent call on a resource hands back', function () {
    $user = User::create(['name' => 'Ada', 'email' => 'ada@example.com', 'password' => 'secret']);
    Post::create(['title' => 'First', 'content' => 'Body', 'user_id' => $user->id]);
    $item = inertiaProps(Inertia::render('Resources/Chained', ['list' => (new PostCollection(Post::all()))->resolve()]))->list[0];
    $added = WarehouseResource::make(Warehouse::create(['name' => 'Main']))->additional(['meta' => 1]);
    $comment = "Omit<CommentResource, 'author' | 'author_new' | 'author_direct' | 'post' | 'post_new' | 'post_direct'> & { "
        .'author?: { data: UserResource }; author_new?: { data: UserResource }; author_direct: { data: UserResource }; '
        .'post?: { data: PostResource }; post_new?: { data: PostResource }; post_direct: { data: PostResource } }';

    expect(pageData(InertiaResourcePropsController::class.'@chained')['pageType'] ?? null)->toBe('Inertia.SharedData & { '
        .'resolved: WarehouseResource, made_resolved: WarehouseResource, additional: { data: WarehouseResource; meta: number }, '
        ."list: (Omit<PostResource, 'comments_resolved'> & { comments_resolved?: ({$comment})[] })[], body: ItemsKeyPostCollection }")
        ->and([$item->title, $item->comments_resolved])->toBe(['First', []])
        ->and(inertiaProps(Inertia::render('Resources/Chained', ['additional' => $added]))->additional->meta)->toBe(1);
});

it('types props delegated to a collaborator, and reads both inertia() helper forms', function () {
    $delegated = pageData(ControllerWithDelegatedProps::class.'@index');
    $helper = pageData(ControllerWithDelegatedProps::class.'@helper');
    $chain = pageData(ControllerWithDelegatedProps::class.'@helperChain');

    expect($delegated['component'])->toBe('Dashboard/Delegated')
        ->and($delegated['pageType'])->toBe('Inertia.SharedData & { heading: string, total: number }')
        ->and($helper['component'])->toBe('Dashboard/Helper')
        ->and($helper['pageType'])->toBe('Inertia.SharedData & { label: string }')
        ->and($chain['component'])->toBe('Dashboard/HelperChain')
        ->and($chain['pageType'])->toBe('Inertia.SharedData & { label: string }');
});

it('reads a delegated props body as the collaborator\'s class only where that class is final', function () {
    app()->bind(TierPropsBuilder::class, NinthTierPropsBuilder::class);

    // The container may inject a subclass of a class that is not final, whose `static::` write the body only assumes.
    expect(pageData(ControllerWithTierProps::class.'@index')['pageType'])->toBe('Inertia.SharedData & { tier: unknown }')
        ->and(app(TierPropsBuilder::class)->build())->toBe(['tier' => 9])
        ->and(pageData(ControllerWithTierProps::class.'@exact')['pageType'])->toBe('Inertia.SharedData & { tier: string | number }')
        ->and(app(FinalTierPropsBuilder::class)->build())->toBe(['tier' => 9]);
});

it('types an action a trait in another file supplies', function () {
    $data = pageData(ControllerWithTraitAction::class.'@helper');

    expect($data)->not->toBeNull()
        ->and($data['component'])->toBe('Dashboard/Helper')
        ->and($data['pageType'])->toBe('Inertia.SharedData & { label: string }');
});

// Task 32 review, fix round 2: the props array literal passed to Inertia::render() is a whole
// return shape in its own right, so a top-level resource spread inside it must flatten too. Inertia then sends each
// resource still inside what resolve() returned as its response.
it('flattens a top-level resource spread inside the render props array', function () {
    $data = pageData(ControllerWithSpreadProps::class.'@index');
    $user = User::create(['name' => 'Ada', 'email' => 'ada@example.com', 'password' => 'secret']);
    Post::create(['title' => 'First', 'content' => 'Body', 'user_id' => $user->id]);

    expect($data['component'])->toBe('Dashboard/Spread')
        ->and($data['pageType'])->toBe(
            'Inertia.SharedData & { id: number, name: string, email: string, role: AsEnum<typeof Role> | null, '.
            'profile?: Profile | null, posts?: AnonymousResourceCollection<PostResource>, phone?: string | null, '.
            'avatar?: string, posts_count?: number, comments_count?: number, flag: boolean }'
        )
        ->and(inertiaProps(new ControllerWithSpreadProps()->index($user->load('posts')))->posts->data[0]->title)->toBe('First')
        ->and(inertiaProps(new ControllerWithSpreadProps()->index($user->fresh() ?? $user)))->not->toHaveProperty('posts');
});

it('returns null for an action that renders no Inertia response', function () {
    expect(pageData(PostInertiaController::class.'@destroy'))->toBeNull()
        ->and(pageData(PostInertiaController::class.'@missingMethod'))->toBeNull()
        ->and(pageData('NonExistent\\Controller@index'))->toBeNull()
        ->and(pageData('Closure'))->toBeNull();
});

// A class basename colliding with a TypeScript utility head must not be kept alive by the
// `Record<string, X>` a preserve-keys collection renders — that would import a type the page
// never names, which is the TS2304 shape the token gate exists to catch.
it('does not treat a TypeScript utility head as a class the page type names', function () {
    $analyzer = new class extends InertiaPageAnalyzer
    {
        public function expose(string $pageType, string $name): bool
        {
            return $this->typeSpells($pageType, $name);
        }
    };

    $preserveKeys = "Inertia.SharedData & { teams: Omit<JsonResourcePaginator<TeamResource>, 'data'> & { data: Record<string, TeamResource> } }";

    expect($analyzer->expose($preserveKeys, 'Record'))->toBeFalse()
        ->and($analyzer->expose($preserveKeys, 'Omit'))->toBeFalse()
        ->and($analyzer->expose($preserveKeys, 'TeamResource'))->toBeTrue()
        ->and($analyzer->expose('Inertia.SharedData & { audit: Record }', 'Record'))->toBeTrue();
});

// ─── analyze() exception boundary ─────────────────────────────────

test('analyze() degrades to null and records a warning when analysis throws', function () {
    $analyzer = new class extends InertiaPageAnalyzer
    {
        protected function analyzerFor(MethodContext $context, AnalysisScope $scope): never
        {
            throw new TypeError('addComponent(): Argument #2 must be of type ArrayType');
        }
    };

    $result = $analyzer->analyze(['uses' => PostInertiaController::class.'@index']);

    expect($result)->toBeNull();

    $warnings = AnalysisWarnings::all();

    expect($warnings)->toHaveCount(1)
        ->and($warnings[0]['subject'])->toBe(PostInertiaController::class.'@index')
        ->and($warnings[0]['message'])->toContain('TypeError');
});

// ─── An app's subclass ────────────────────────────────────────────

// An app may bind its own subclass, so an override written against the released signature must still load.
it('publishes through a buildPageData() override with the six parameters it was released with', function () {
    $uses = InertiaPropsWalkController::class.'@plusOperator';
    $pages = new SixParameterPageDataAnalyzer;

    expect(SealLedger::publishing(fn (): ?array => $pages->analyze(['uses' => $uses])))->toBe(pageData($uses))
        ->and($pages->built)->toBe([$uses])
        ->and(AnalysisWarnings::all())->toBe([]);
});

// Both were released as called once an action, with every component in sight, so an override of either has the action
// read as one. One that collects without the parent proves no render returned, so it loses its claims and reads again.
it('calls an override of collectComponentBranches() or buildPageData() for every page of an action at once', function (InertiaPageAnalyzer $pages, array $published, int $calls = 1) {
    $uses = ['uses' => PageClaimsController::class.'@versioned'];
    $data = SealLedger::publishing(fn (): ?array => $pages->analyze($uses));

    expect(array_replace($published, array_intersect_key($data, $published)))->toBe($published)
        ->and($pages->calls)->toBe($calls);
})->with(function (): array {
    $index = 'Inertia.SharedData & { total: number, sorting: { page: number; dir: string } }';
    $second = 'Inertia.SharedData & { heading: string, sorting: { page: number; dir: string } }';

    return [
        'an extra component' => [new class extends InertiaPageAnalyzer
        {
            public int $calls = 0;

            /** @return array<string, list<ResourceAnalysis>> */
            #[Override]
            protected function collectComponentBranches(MethodContext $context, ResourceAstAnalyzer $analyzer, AnalysisScope $scope): array
            {
                $this->calls++;
                $branches = parent::collectComponentBranches($context, $analyzer, $scope);

                return [...$branches, 'Added' => [new ResourceAnalysis]];
            }
        }, [
            'component' => ['Users/Index', 'Users/Index@v2', 'Added'],
            'pageType' => [$index, $second, 'Inertia.SharedData'],
        ]],
        'two names folded onto one page' => [new class extends InertiaPageAnalyzer
        {
            public int $calls = 0;

            /** @return array<string, list<ResourceAnalysis>> */
            #[Override]
            protected function collectComponentBranches(MethodContext $context, ResourceAstAnalyzer $analyzer, AnalysisScope $scope): array
            {
                $this->calls++;
                $pages = [];

                foreach (parent::collectComponentBranches($context, $analyzer, $scope) as $name => $branches) {
                    $page = explode('@', $name)[0];
                    $pages[$page] = [...$pages[$page] ?? [], ...$branches];
                }

                return $pages;
            }
        }, [
            'component' => 'Users/Index',
            'pageType' => 'Inertia.SharedData & { total?: number, sorting: { page: number; dir: string }, heading?: string }',
        ]],
        'every page collected without the parent' => [new class extends InertiaPageAnalyzer
        {
            public int $calls = 0;

            /** @return array<string, list<ResourceAnalysis>> */
            #[Override]
            protected function collectComponentBranches(MethodContext $context, ResourceAstAnalyzer $analyzer, AnalysisScope $scope): array
            {
                $this->calls++;
                $pages = [];

                foreach (resolve(InertiaRenderLocator::class)->findRenderCalls($context->method) as $call) {
                    $pages[$call->nameArg->value] = $this->analyzeProps($call->propsArg, $context, $analyzer, $scope);
                }

                return $pages;
            }
        }, [
            'component' => ['Users/Index', 'Users/Index@v2'],
            'pageType' => str_replace('dir: string', '[key: string]: unknown', [$index, $second]),
        ], 4],
        'one page given no type' => [new class extends InertiaPageAnalyzer
        {
            public int $calls = 0;

            /** @return InertiaPageData */
            #[Override]
            protected function buildPageData(
                array $branches,
                ResourceAstAnalyzer $analyzer,
                array $overrides,
                array $importPaths,
                array $optionalOverrides = [],
                string $subject = '',
            ): array {
                $this->calls++;
                $page = parent::buildPageData($branches, $analyzer, $overrides, $importPaths, $optionalOverrides, $subject);

                return ['pageType' => [null, $page['pageType'][1]]] + $page;
            }
        }, [
            'component' => ['Users/Index', 'Users/Index@v2'],
            'pageType' => [null, $second],
        ]],
        'a key the override adds' => [new class extends InertiaPageAnalyzer
        {
            public int $calls = 0;

            /** @return InertiaPageData */
            #[Override]
            protected function buildPageData(
                array $branches,
                ResourceAstAnalyzer $analyzer,
                array $overrides,
                array $importPaths,
                array $optionalOverrides = [],
                string $subject = '',
            ): array {
                $this->calls++;
                $page = parent::buildPageData($branches, $analyzer, $overrides, $importPaths, $optionalOverrides, $subject);

                return $page + ['names' => array_keys($branches)];
            }
        }, [
            'component' => ['Users/Index', 'Users/Index@v2'],
            'pageType' => [$index, $second],
            'names' => ['Users/Index', 'Users/Index@v2'],
        ]],
    ];
});

// Read as one, an action's pages share a unit, so the claim one of them loses costs the other its own.
it('publishes no claim of an action read as one where one of its pages loses a claim', function () {
    $pages = new SixParameterPageDataAnalyzer;
    $uses = PageClaimsController::class.'@listed';

    expect(SealLedger::publishing(fn (): ?array => $pages->analyze(['uses' => $uses]))['pageType'])->toBe([
        'Inertia.SharedData & { keys: unknown }',
        'Inertia.SharedData & { heading: string, sorting: { page: number; [key: string]: unknown } }',
    ])->and($pages->built)->toHaveCount(4);
});

it('collects every page for an analyzeAction() override that asks outside a page', function () {
    $pages = new class extends InertiaPageAnalyzer
    {
        /** @var list<string> */
        public array $collected = [];

        #[Override]
        protected function analyzeAction(string $controllerClass, string $methodName): ?array
        {
            $page = parent::analyzeAction($controllerClass, $methodName);
            $context = resolve(MethodLocator::class)->locateDeclared($controllerClass, $methodName);
            $scope = resolve(AstEngine::class)->bindingsFor($context);
            $this->collected = array_keys($this->collectComponentBranches($context, $this->analyzerFor($context, $scope), $scope));

            return $page;
        }
    };
    $pages->analyze(['uses' => PageClaimsController::class.'@indexed']);

    expect($pages->collected)->toBe(['Lost', 'Held']);
});

// ─── #[TsCasts] overrides ─────────────────────────────────────────

it('applies #[TsCasts] overrides and their imports', function () {
    $data = pageData(InertiaTsCastsController::class.'@index');

    expect($data['pageType'])->toBe('Inertia.SharedData & { count: string, meta: PageMeta }')
        ->and($data['externalImports'])->toBe(['@workbench/types' => ['PageMeta']]);
});

test('parseTsCastsFromMethod returns empty arrays for a non-existent class', function () {
    $analyzer = new class extends InertiaPageAnalyzer
    {
        /** @return array{overrides: array<string, string>, importPaths: array<string, string>} */
        public function expose(string $class, string $method): array
        {
            return $this->parseTsCastsFromMethod($class, $method);
        }
    };

    $result = $analyzer->expose('NonExistent\\Controller', 'index');

    expect($result['overrides'])->toBeEmpty()
        ->and($result['importPaths'])->toBeEmpty();
});

test('parseTsCastsFromMethod returns empty arrays when the method has no TsCasts attribute', function () {
    $analyzer = new class extends InertiaPageAnalyzer
    {
        /** @return array{overrides: array<string, string>, importPaths: array<string, string>} */
        public function expose(string $class, string $method): array
        {
            return $this->parseTsCastsFromMethod($class, $method);
        }
    };

    $result = $analyzer->expose(InertiaPageAnalyzer::class, '__construct');

    expect($result['overrides'])->toBeEmpty()
        ->and($result['importPaths'])->toBeEmpty();
});

test('parseTsCastsFromMethod extracts both the overrides and each one\'s import path', function () {
    $analyzer = new class extends InertiaPageAnalyzer
    {
        /** @return array{overrides: array<string, string>, importPaths: array<string, string>} */
        public function expose(string $class, string $method): array
        {
            return $this->parseTsCastsFromMethod($class, $method);
        }
    };

    $result = $analyzer->expose(InertiaTsCastsController::class, 'index');

    expect($result['overrides'])->toHaveKey('count', 'string')
        ->and($result['overrides'])->toHaveKey('meta', 'PageMeta')
        ->and($result['importPaths'])->toBe(['meta' => '@workbench/types']);
});

// ─── analyze() paginated Resource::collection() ───────────────────

test('analyze() types Resource::collection($paginator) as JsonResourcePaginator for InertiaNamedCollectionsController@resourceAnonymousPaginated', function () {
    $result = pageData(InertiaNamedCollectionsController::class.'@resourceAnonymousPaginated');

    expect($result)->not->toBeNull()
        ->and($result['pageType'])->toContain('JsonResourcePaginator<PostResource>')
        ->and($result['pageType'])->not->toContain('AnonymousResourceCollection<unknown>');
});

test('analyze() types Resource::collection($paginator) as JsonResourcePaginator for InertiaSingleResourceController@resourcePaginatedCollection', function () {
    $result = pageData(InertiaSingleResourceController::class.'@resourcePaginatedCollection');

    expect($result)->not->toBeNull()
        ->and($result['pageType'])->toContain('JsonResourcePaginator<WarehouseResource>')
        ->and($result['pageType'])->not->toContain('AnonymousResourceCollection<unknown>');
});

test('analyze() types Resource::collection($paginator) as JsonResourcePaginator for InertiaResourceSharedTemplate@resourcePaginatedCollection', function () {
    $result = pageData(InertiaResourceSharedTemplate::class.'@resourcePaginatedCollection');

    expect($result)->not->toBeNull()
        ->and($result['pageType'])->toContain('JsonResourcePaginator<WarehouseResource>')
        ->and($result['pageType'])->not->toContain('AnonymousResourceCollection<unknown>');
});

// ─── analyze() paginator generics ─────────────────────────────────

test('analyze() types the LengthAwarePaginator generic as the model for InertiaPaginationsController@lengthAware', function () {
    $result = pageData(InertiaPaginationsController::class.'@lengthAware');

    expect($result)->not->toBeNull()
        ->and($result['pageType'])->toContain('LengthAwarePaginator<Post>')
        ->and($result['pageType'])->not->toContain('<number, string>');
});

test('analyze() types the SimplePaginator generic as the model for InertiaPaginationsController@simple', function () {
    $result = pageData(InertiaPaginationsController::class.'@simple');

    expect($result)->not->toBeNull()
        ->and($result['pageType'])->toContain('SimplePaginator<Post>')
        ->and($result['pageType'])->not->toContain('<number, string>');
});

test('analyze() types the CursorPaginator generic as the model for InertiaPaginationsController@cursor', function () {
    $result = pageData(InertiaPaginationsController::class.'@cursor');

    expect($result)->not->toBeNull()
        ->and($result['pageType'])->toContain('CursorPaginator<Post>')
        ->and($result['pageType'])->not->toContain('<number, string>');
});

// ─── analyze() paginated resource collections ─────────────────────

test('analyze() intersects a wrapped paginated collection with ResourcePagination', function () {
    $named = pageData(InertiaPreserveKeysController::class.'@namedPaginated');
    $inline = pageData(InertiaPreserveKeysController::class.'@inlinePaginated');

    expect($named['pageType'])->toBe('Inertia.SharedData & { teams: PreserveKeysCollection & ResourcePagination }')
        ->and($named['externalImports'])->toBe(['@tolki/types' => ['ResourcePagination']])
        ->and($inline['pageType'])->toBe('Inertia.SharedData & { teams: PreserveKeysCollection & ResourcePagination }');
});

test('analyze() emits the keyed record shape for a preserve-keys paginated collection', function () {
    $flat = pageData(InertiaPreserveKeysController::class.'@flatPaginated');
    $anonymous = pageData(InertiaPreserveKeysController::class.'@anonymousPaginated');

    expect($flat['pageType'])->toBe(
        "Inertia.SharedData & { teams: Omit<JsonResourcePaginator<TeamResource>, 'data'> & { data: Record<string, TeamResource> } }"
    )
        ->and($anonymous['pageType'])->toBe(
            "Inertia.SharedData & { teams: Omit<JsonResourcePaginator<PreserveKeysTeamResource>, 'data'> & { data: Record<string, PreserveKeysTeamResource> } }"
        );
});

test('analyze() types a resource collection over each paginator kind with what that kind sends', function () {
    $named = pageData(InertiaPaginatorKindsController::class.'@named');
    $anonymous = pageData(InertiaPaginatorKindsController::class.'@anonymous');

    expect($named['pageType'] ?? null)->toBe(
        'Inertia.SharedData & { simple: PostCollection & ResourceSimplePagination, cursor: PostCollection & ResourceCursorPagination, '
        .'either: PostCollection & (ResourceSimplePagination | ResourcePagination), sometimes: PostCollection | (PostCollection & ResourcePagination) }'
    )
        ->and($named['externalImports'] ?? null)->toBe(['@tolki/types' => ['ResourceSimplePagination', 'ResourceCursorPagination', 'ResourcePagination']])
        ->and($anonymous['pageType'] ?? null)->toBe(
            'Inertia.SharedData & { simple: JsonResourceSimplePaginator<PostResource>, cursor: JsonResourceCursorPaginator<PostResource>, '
            .'sometimes: AnonymousResourceCollection<PostResource> | JsonResourceSimplePaginator<PostResource> }'
        )
        ->and($anonymous['externalImports'] ?? null)
        ->toBe(['@tolki/types' => ['JsonResourceSimplePaginator', 'JsonResourceCursorPaginator', 'AnonymousResourceCollection']]);
});

test('analyze() types a flat collection over a simple or cursor paginator as that paginator\'s response, keyed when it keeps keys', function () {
    $flat = pageData(InertiaPaginatorKindsController::class.'@flat');

    expect($flat['pageType'] ?? null)->toBe(
        'Inertia.SharedData & { simple: JsonResourceSimplePaginator<PostResource>, cursor: JsonResourceCursorPaginator<PostResource>, '
        ."keyed: Omit<JsonResourceCursorPaginator<TeamResource>, 'data'> & { data: Record<string, TeamResource> } }"
    );
})->skip(fn () => ! version_compare(app()->version(), '13', '>='));

test('analyze() types toResourceCollection() as the response of the collection Laravel guesses or is given', function () {
    $guessed = pageData(InertiaPaginatorKindsController::class.'@guessed');

    expect($guessed['pageType'] ?? null)->toBe(
        'Inertia.SharedData & { named: PostCollection & ResourceSimplePagination, anonymous: JsonResourceCursorPaginator<WarehouseResource>, '
        .'explicit: JsonResourcePaginator<WarehouseResource>, unpaged: PostCollection }'
    );
});

// No oracle: over model items Laravel throws, as the guess wraps each model in the collection #[UseResource] names.
it('publishes a declined collection guess on a page as shared data publishes it', function () {
    expect(pageData(DeclinedGuessController::class.'@index')['pageType'])
        ->toBe('Inertia.SharedData & { cogs: '.sharedProps(DeclinedGuessMiddleware::class)['cogs'].' }')
        ->and(sharedProps(DeclinedGuessMiddleware::class)['cogs'])->toBe('InheritedBodyParentCollection[]');
})->skip(
    ! class_exists('Illuminate\Database\Eloquent\Attributes\UseResource'),
    'UseResource attribute requires Laravel 12.29+',
);

// Review Focus 2: the intersection is what Laravel sends only while the stub's own interface carries the `data` key.
test('the stub collection over simplePaginate() publishes its data beside the simple pagination block', function () {
    config()->set('ts-publish.output_to_files', false);

    expect(pageData(InertiaPaginatorKindsController::class.'@stubPage')['pageType'] ?? null)
        ->toBe('Inertia.SharedData & { posts: PostStubCollection & ResourceSimplePagination }')
        ->and(resolve(ResourceGenerator::class, ['findable' => PostStubCollection::class])->content)
        ->toContain('data: PostResource[];');
});

// ─── analyze() shared-template isolation ──────────────────────────

test('analyze() isolates props when different methods share the same component name - paginated collection method', function () {
    $result = pageData(InertiaResourceSharedTemplate::class.'@resourcePaginatedCollection');

    // Must only contain the prop declared in this method
    expect($result)->not->toBeNull()
        ->and($result['pageType'])->toContain('warehouses');
});

test('analyze() isolates props when different methods share the same component name - anon collection method', function () {
    $result = pageData(InertiaResourceSharedTemplate::class.'@resourceAnonymousCollection');

    // Must only contain props declared in this method
    expect($result)->not->toBeNull()
        ->and($result['pageType'])->toContain('warehouse_get')
        ->and($result['pageType'])->toContain('warehouse_all')
        ->and($result['pageType'])->not->toContain('warehouses')
        ->and($result['pageType'])->not->toContain('warehouse_first')
        ->and($result['pageType'])->not->toContain('warehouse_find');
});

test('analyze() isolates props when different methods share the same component name - resource method', function () {
    $result = pageData(InertiaResourceSharedTemplate::class.'@resource');

    // Must only contain props declared in this method
    expect($result)->not->toBeNull()
        ->and($result['pageType'])->toContain('warehouse_first')
        ->and($result['pageType'])->toContain('warehouse_find')
        ->and($result['pageType'])->not->toContain('warehouses')
        ->and($result['pageType'])->not->toContain('warehouse_get')
        ->and($result['pageType'])->not->toContain('warehouse_all');
});

// ─── Inertia UI Table props ───────────────────────────────────────

test('analyze() types an Inertia UI Table prop as its TableResource', function () {
    $result = pageData(InertiaTableController::class.'@direct');

    expect($result)->not->toBeNull()
        ->and($result['component'])->toBe('Tables/Index')
        ->and($result['pageType'])->toBe('Inertia.SharedData & { posts: TableResource<Post> }')
        ->and($result['classFqcns'])->toBe([Post::class])
        ->and($result['externalImports'])->toBe(['@inertiaui/table-vue' => ['TableResource']]);
});

test('analyze() types a service-layer Inertia UI Table prop as its TableResource', function () {
    $result = pageData(InertiaTableController::class.'@service');

    expect($result)->not->toBeNull()
        ->and($result['component'])->toBe('Tables/Index')
        ->and($result['pageType'])->toBe('Inertia.SharedData & { posts: TableResource<Post> }')
        ->and($result['classFqcns'])->toBe([Post::class])
        ->and($result['externalImports'])->toBe(['@inertiaui/table-vue' => ['TableResource']]);
});

test('analyze() resolves the table model from a query() method rather than a $resource property', function () {
    $result = pageData(InertiaTableController::class.'@queryBased');

    expect($result)->not->toBeNull()
        ->and($result['pageType'])->toBe('Inertia.SharedData & { posts: TableResource<Post> }');
});

test('analyze() types the table a service-backed table controller\'s index action renders', function () {
    $result = pageData(InertiaServiceTableController::class.'@index');

    expect($result)->not->toBeNull()
        ->and($result['pageType'])->toBe('Inertia.SharedData & { posts: TableResource<Post> }');
});

// ─── Sibling actions of a table-bearing controller ────────────────

// These used to lose their page type: the whole file was treated as unanalyzable because deep
// analysis of a table risked autoloading its optional export dependencies. The engine reads the
// props expression instead, so a table-free sibling action is typed like any other.
test('analyze() types a table-free sibling action on a table-bearing controller', function () {
    $service = pageData(InertiaTableController::class.'@serviceCreate');
    $inline = pageData(InertiaInlineTableController::class.'@form');

    expect($service['component'])->toBe('Tables/Create')
        ->and($service['pageType'])->toBe('Inertia.SharedData & { mode: string }')
        ->and($inline['component'])->toBe('Tables/Form')
        ->and($inline['pageType'])->toBe('Inertia.SharedData & { mode: string }');
});

// The literal 'create' the props expression carries infers as `string`, so the narrowed union is
// only reachable through the attribute — the sibling at @serviceCreate above pins the inferred half.
test('analyze() applies the #[TsCasts] override on a sibling of a table action', function () {
    $result = pageData(InertiaTableController::class.'@castedCreate');

    expect($result)->not->toBeNull()
        ->and($result['pageType'])->toBe("Inertia.SharedData & { mode: 'create' | 'edit' }");
});

test('analyze() returns null for a non-Inertia action on a table-bearing controller', function () {
    expect(pageData(InertiaServiceTableController::class.'@store'))->toBeNull();
});

describe('a docblock-filled index signature in page props merged from several branches', function () {
    test('keys from another render call join the union', function () {
        expect(pageData(ControllerWithTagSignatureBranches::class.'@show')['pageType'])->toBe(
            'Inertia.SharedData & { [key: `${string}_tag`]: string | number | undefined, id: number, price_tag?: number }',
        );
    });

    test('a resource-typed key from the other ternary arm joins the union', function () {
        expect(pageData(ControllerWithTagSignatureBranches::class.'@ternary')['pageType'])->toBe(
            'Inertia.SharedData & { [key: `${string}_tag`]: string | { data: PostResource } | undefined, price_tag?: { data: PostResource } }',
        );
    });

    test('a key the controller method\'s #[TsCasts] adds joins the union', function () {
        expect(pageData(ControllerWithTagSignatureBranches::class.'@cast')['pageType'])->toBe(
            'Inertia.SharedData & { [key: `${string}_tag`]: string | boolean | undefined, extra_tag: boolean }',
        );
    });

    // The cast says nothing about optional, so the key only one arm sets keeps its `?`.
    test('a ternary arm\'s key the controller method\'s #[TsCasts] retypes joins with its cast type', function () {
        expect(pageData(ControllerWithTagSignatureBranches::class.'@ternaryCast')['pageType'])->toBe(
            'Inertia.SharedData & { [key: `${string}_tag`]: string | number | undefined, price_tag?: number }',
        );
    });

    test('the union keeps its undefined arm beside a cast that names undefined only in a literal', function () {
        expect(pageData(ControllerWithTagSignatureBranches::class.'@undefinedLiteral')['pageType'])->toBe(
            'Inertia.SharedData & { [key: `${string}_tag`]: string | number | \'undefined\' | undefined, '
            .'price_tag?: number, state_tag: \'undefined\' }',
        );
    });
});

test('a controller method\'s #[TsCasts] key with the backslashes a single-quoted PHP string leaves retypes the signature', function () {
    expect(pageData(ControllerWithSignatureCastSpelling::class.'@show')['pageType'])
        ->toBe('Inertia.SharedData & { [key: `${string}\\\\_cast`]: number, id: number }');
});

test('a controller method\'s cast key that spells more than one signature warns', function () {
    AnalysisWarnings::reset();

    pageData(ControllerWithAmbiguousCastSpelling::class.'@show');

    expect(AnalysisWarnings::all())->toBe([
        [
            'subject' => ControllerWithAmbiguousCastSpelling::class.'@show',
            'message' => 'The #[TsCasts] key "[key: `${string}\\\\r`]" spells more than one index signature, so it retypes none; cast each by its exact name.',
        ],
        [
            'subject' => ControllerWithAmbiguousCastSpelling::class.'@show',
            'message' => 'The key "[key: `${string}\\\\\\\\r`]" does not fit the type a #[TsCasts] gives the index signature "[key: `${string}\\\\r`]" it matches; widen that cast to admit the key, or rename the key out of the pattern.',
        ],
    ]);

    AnalysisWarnings::reset();
});

test('a parser override returning the 2.7 shape builds the page and applies its overrides', function () {
    $analyzer = new class extends InertiaPageAnalyzer
    {
        /** @return array{overrides: array<string, string>, importMap: array<string, string>} */
        protected function parseTsCastsFromMethod(string $controllerClass, string $methodName): array
        {
            return ['overrides' => ['heading' => 'Headline'], 'importMap' => ['Headline' => '@/types/headline']];
        }
    };

    $data = $analyzer->analyze(['uses' => ControllerWithCastKeyEdges::class.'@numeric']);

    expect($data['pageType'])->toContain('heading: Headline');
});

test('a controller method\'s cast key holding a raw CR retypes the CR signature', function () {
    expect(pageData(ControllerWithSignatureCastSpelling::class.'@rawCr')['pageType'])
        ->toBe('Inertia.SharedData & { [key: `${string}\r`]: number, id: number }');
});

// ─── #[TsCasts] key edges ────────────────────────────────────────

// PropsResolver::resolve() array_merge()s the props over shared data, which renumbers their int keys from 0.
test('a page cast on a numeric key lands on the key Laravel renumbers it to, and warns', function () {
    expect(pageData(ControllerWithCastKeyEdges::class.'@numeric')['pageType'])
        ->toBe('Inertia.SharedData & { heading: string, "0": boolean }')
        ->and(AnalysisWarnings::all())->toBe([[
            'subject' => ControllerWithCastKeyEdges::class.'@numeric',
            'message' => 'The key "42" is renumbered to "0" by Laravel at the top level of a page; use a string key.',
        ]]);
});

test('a top-level int key of a page publishes on the key Laravel renumbers it to, and a nested one keeps its own', function () {
    expect(pageData(ControllerWithCastKeyEdges::class.'@numericBody')['pageType'])
        ->toBe('Inertia.SharedData & { heading: string, "0": boolean, codes: { "7": string } }')
        ->and(AnalysisWarnings::all())->toBe([[
            'subject' => ControllerWithCastKeyEdges::class.'@numericBody',
            'message' => 'The key "42" is renumbered to "0" by Laravel at the top level of a page; use a string key.',
        ]]);
});

test('a collection keyed by numbers keeps its keys in a page prop', function () {
    expect(pageData(ControllerWithCastKeyEdges::class.'@collectedCodes')['pageType'])
        ->toBe('Inertia.SharedData & { codes: { "200": string; "404": string } }');
});

test('an int key a page cast adds renumbers after the props\' own', function () {
    expect(pageData(ControllerWithCastKeyEdges::class.'@numericCastAdded')['pageType'])
        ->toBe('Inertia.SharedData & { heading: string, "0": boolean, "1": string }')
        ->and(array_column(AnalysisWarnings::all(), 'message'))->toBe([
            'The key "42" is renumbered to "0" by Laravel at the top level of a page; use a string key.',
            'The key "7" is renumbered to "1" by Laravel at the top level of a page; use a string key.',
        ]);
});

test('a losing page cast spelling brings no import', function () {
    $data = pageData(ControllerWithCastKeyEdges::class.'@losing');

    expect($data['pageType'])->toBe('Inertia.SharedData & { [key: `${string}\\\\_cast`]: number, id: number }')
        ->and($data['externalImports'])->toBe([]);
});

it('keeps a page cast\'s import once when only one rendered component returns its key', function () {
    $data = pageData(ControllerWithCastKeyEdges::class.'@twoComponents');

    expect($data['component'])->toBe(['Edges/WithMeta', 'Edges/WithoutMeta'])
        ->and($data['pageType'][0])->toBe('Inertia.SharedData & { meta: PageMeta, id: number }')
        ->and($data['externalImports'])->toBe(['@/types/meta' => ['PageMeta']]);
});

it('honors a page cast\'s optional flag, and keeps a prop\'s own ? under a type-only cast', function () {
    expect(pageData(ControllerWithCastKeyEdges::class.'@optionalCast')['pageType'])
        ->toBe('Inertia.SharedData & { heading?: Heading, id: number, [key: `${string}_note`]: number | undefined }')
        ->and(pageData(ControllerWithCastKeyEdges::class.'@typeOnlyCast')['pageType'])
        ->toBe('Inertia.SharedData & { meta?: PageMeta, note: Note, id: number }');
});

test('a prop typed from a request\'s import-aware cast carries the import', function () {
    $data = pageData(ControllerWithCastKeyEdges::class.'@validated');

    expect($data['pageType'])->toBe('Inertia.SharedData & { attributes?: PostAttributes }')
        ->and($data['externalImports'])->toBe(['@js/types/posts' => ['PostAttributes']]);
});

it('quotes a page prop key that is not an identifier', function () {
    expect(pageData(InertiaKeyEdgesController::class.'@show')['pageType'])
        ->toBe('Inertia.SharedData & { "can-edit": boolean, ok: number }');
});

it('types a bare enum case prop as its enum, and imports it once, beside a case name and a new value', function () {
    $data = pageData(InertiaEnumCaseController::class.'@show');

    expect($data['pageType'])
        ->toBe('Inertia.SharedData & { status: StatusType, kept: StatusType, status_name: StatusKind, nested: { status: StatusType }, cases: StatusType[], reading: '.LaravelTsPublishService::DATE_TIME_OBJECT_TYPE.' }')
        ->and($data['classFqcns'])->toBe([Status::class]);
});

test('the page type prints no ? after a signature, whatever flag reaches it', function () {
    $analyzer = new class extends InertiaPageAnalyzer
    {
        /**
         * The type string joined from the members the builder prints.
         *
         * @param  array<string, array{type: string, optional: bool}>  $props
         * @param  array<string, string>  $overrides
         */
        public function build(array $props, array $overrides): string
        {
            return FileImportNames::objectMember(new MethodAnalysis, $this->buildMembersWithOverrides($props, $overrides))['type'];
        }
    };

    expect($analyzer->build(
        ['[key: `${string}_flag`]' => ['type' => 'boolean', 'optional' => true], 'id' => ['type' => 'number', 'optional' => true]],
        ['a-b' => 'string'],
    ))->toBe('{ [key: `${string}_flag`]: boolean, id?: number, "a-b": string }');
});

it("imports a docblock-typed accessor's class and override on a page", function () {
    $data = pageData(UiDashboardController::class.'@index');
    $sent = inertiaProps(new UiDashboardController()->index(request()));

    expect($data['pageType'])->toContain('uploader: User | null, gauge_from_docblock: UiGauge }')
        ->and($data['externalImports']['@js/types/ui'])->toContain('UiGauge')
        ->and($data['externalImports']['@js/types/ui'])->toBe(['UiNode', 'UiGauge', 'UiAmount'])
        ->and(new RouteTransformer(UiDashboardController::class)->typeImports['../../models'])->toBe(['User'])
        ->and($sent->uploader)->toBeNull()
        ->and($sent->gauge_from_docblock)->toBeObject()->kind->toBe('node')
        ->and(AnalysisWarnings::all())->toBe([]);
});

it('types the route-bound reads #86 lists, as Inertia sends them', function () {
    $author = User::create(['name' => 'Ada', 'email' => 'ada@example.com', 'password' => 'secret']);
    $post = Post::create(['title' => 'First', 'content' => 'Body', 'user_id' => $author->id])->fresh();
    Comment::create(['content' => 'alpha', 'post_id' => $post->id, 'user_id' => $author->id]);

    expect(pageData(RouteBoundReadsController::class.'@show')['pageType'])
        ->toBe('Inertia.SharedData & { status: AsEnum<typeof Status>, authorPosts: number, comments: number, fresh: Post | null }')
        ->and($sent = inertiaProps(new RouteBoundReadsController()->show($post)))
        ->and([$sent->status->name, $sent->authorPosts, $sent->comments, $sent->fresh->id])
        ->toBe([$post->status->name, 1, 1, $post->id]);
});

// No JsonResource::filter() runs over a page prop, so Inertia sends the wrap around null as the `[]` resolve() returns.
it('admits the empty list Inertia sends for an EnumResource over a null enum', function () {
    $author = User::create(['name' => 'Ada', 'email' => 'ada@example.com', 'password' => 'secret']);
    $hidden = Post::create(['title' => 'First', 'content' => 'Body', 'user_id' => $author->id])->fresh();
    $shown = Post::create(['title' => 'Second', 'content' => 'Body', 'user_id' => $author->id, 'visibility' => Visibility::Public])->fresh();

    expect(pageData(NullableEnumResourceController::class.'@show')['pageType'])
        ->toBe('Inertia.SharedData & { visibility: AsEnum<typeof Visibility> | never[] }')
        ->and(inertiaProps(new NullableEnumResourceController()->show($hidden))->visibility)->toBe([])
        ->and(inertiaProps(new NullableEnumResourceController()->show($shown))->visibility->name)->toBe(Visibility::Public->name);
});

// filter() sends a resolved body's own wrap around null as null, but never enters a map() kept as a Collection.
it('admits the empty list a resolved body sends for an EnumResource over a null enum in a map kept as a Collection', function () {
    $author = User::create(['name' => 'Ada', 'email' => 'ada@example.com', 'password' => 'secret']);
    $hidden = Post::create(['title' => 'First', 'content' => 'Body', 'user_id' => $author->id])->fresh();
    $shown = Post::create(['title' => 'Second', 'content' => 'Body', 'user_id' => $author->id, 'visibility' => Visibility::Public])->fresh();
    $card = fn (Post $post): array => json_decode((string) json_encode(inertiaProps(new NullableEnumResourceController()->resolved($post))->card), true);

    expect(pageData(NullableEnumResourceController::class.'@resolved')['pageType'])
        ->toBe('Inertia.SharedData & { card: PostVisibilitiesResource }')
        ->and($card($hidden))->toBe(['visibility' => null, 'visibilities' => [[]]])
        ->and([$card($shown)['visibility']['name'], $card($shown)['visibilities'][0]['name']])
        ->toBe([Visibility::Public->name, Visibility::Public->name]);
});

// tryFrom() finds no case for an unknown value, and no filter() runs over a page prop, so the page sends `[]`.
it('admits the empty list a page sends for an EnumResource over a tryFrom() that finds no case', function () {
    $sent = fn (string $query): mixed => inertiaProps(
        new NullableEnumResourceController()->tried(Request::create('/'.$query)),
        Request::create('/'.$query),
    )->status;

    expect(pageData(NullableEnumResourceController::class.'@tried')['pageType'])
        ->toBe('Inertia.SharedData & { status: AsEnum<typeof Status> | never[] }')
        ->and($sent('?status=7'))->toBe([])
        ->and($sent('?status=1')->name)->toBe(Status::Published->name);
});

// The workbench's own wrap of a nullable enum, so the golden tree and the token gate compile its `never[]` arm.
it('types the workbench enum resource over a nullable enum as Inertia sends it', function () {
    $author = User::create(['name' => 'Ada', 'email' => 'ada@example.com', 'password' => 'secret']);
    $hidden = Post::create(['title' => 'First', 'content' => 'Body', 'user_id' => $author->id])->fresh();
    $shown = Post::create(['title' => 'Second', 'content' => 'Body', 'user_id' => $author->id, 'visibility' => Visibility::Private])->fresh();

    expect(pageData(InertiaEnumResourceController::class.'@visibility')['pageType'])
        ->toBe('Inertia.SharedData & { visibility: AsEnum<typeof Visibility> | never[] }')
        ->and(inertiaProps(new InertiaEnumResourceController()->visibility($hidden))->visibility)->toBe([])
        ->and(inertiaProps(new InertiaEnumResourceController()->visibility($shown))->visibility->name)->toBe(Visibility::Private->name);
});

// A response passes with() and additional() to wrap() unfiltered, so a wrap around null among them sends `[]`.
it('admits the empty list a resource response sends for an EnumResource over a null enum in with() and additional()', function () {
    $author = User::create(['name' => 'Ada', 'email' => 'ada@example.com', 'password' => 'secret']);
    $hidden = Post::create(['title' => 'First', 'content' => 'Body', 'user_id' => $author->id])->fresh();
    $shown = Post::create(['title' => 'Second', 'content' => 'Body', 'user_id' => $author->id, 'visibility' => Visibility::Public])->fresh();
    $sent = fn (Post $post): array => json_decode((string) json_encode(inertiaProps(new NullableEnumResourceController()->extras($post))), true);
    $extras = fn (array $props): array => [
        $props['response']['meta'], $props['added']['meta'], $props['added']['extra'], $props['listed']['extra'],
    ];

    expect(pageData(NullableEnumResourceController::class.'@extras')['pageType'])
        ->toBe('Inertia.SharedData & { response: { data: PostVisibilitiesResource; meta: AsEnum<typeof Visibility> | never[] }, '
            .'added: { data: PostVisibilitiesResource; meta: AsEnum<typeof Visibility> | never[]; extra: AsEnum<typeof Visibility> | never[] }, '
            .'listed: AnonymousResourceCollection<PostVisibilitiesResource> & { extra: AsEnum<typeof Visibility> | never[] } }')
        ->and($extras($sent($hidden)))->toBe([[], [], [], []])
        ->and(array_column($extras($sent($shown)), 'name'))->toBe(array_fill(0, 4, Visibility::Public->name))
        ->and($sent($hidden)['response']['data'])->toBe(['visibility' => null, 'visibilities' => [[]]]);
});

// The `[]` a wrap around null sends is no list, and holds none of the enums a union's wraps take in turn.
it('keeps the empty list of an EnumResource over a null enum beside a bare read of it and beside another wrap', function () {
    $author = User::create(['name' => 'Ada', 'email' => 'ada@example.com', 'password' => 'secret']);
    $hidden = Post::create(['title' => 'First', 'content' => 'Body', 'user_id' => $author->id])->fresh();
    $shown = Post::create([
        'title' => 'Second', 'content' => 'Body', 'user_id' => $author->id,
        'priority' => Priority::High, 'visibility' => Visibility::Public,
    ])->fresh();
    $sent = fn (string $action, Post $post, array $query): array => json_decode((string) json_encode(inertiaProps(
        new NullableEnumResourceController()->{$action}(Request::create('/', 'GET', $query), $post),
    )), true);
    $names = fn (array $props): array => array_map(fn (mixed $value): mixed => $value['name'] ?? $value, $props);

    expect(pageData(NullableEnumResourceController::class.'@ternaries')['pageType'])
        ->toBe('Inertia.SharedData & { mixed: AsEnum<typeof Priority> | never[] | PriorityType | null, '
            .'nested: AsEnum<typeof Priority> | never[] | PriorityType | null, '
            .'either: AsEnum<typeof Visibility> | never[] | AsEnum<typeof Status> }')
        ->and(pageData(NullableEnumResourceController::class.'@branches')['pageType'])
        ->toBe('Inertia.SharedData & { either: AsEnum<typeof Visibility> | never[] | AsEnum<typeof Status> }')
        ->and($names($sent('ternaries', $hidden, ['c' => '1', 'd' => '1'])))->toBe(['mixed' => [], 'nested' => [], 'either' => []])
        ->and($names($sent('ternaries', $hidden, ['c' => '0'])))->toBe(['mixed' => null, 'nested' => null, 'either' => 'Draft'])
        ->and($names($sent('ternaries', $shown, ['c' => '1', 'd' => '1'])))->toBe(['mixed' => 'High', 'nested' => 'High', 'either' => 'Public'])
        ->and($names($sent('ternaries', $shown, ['c' => '1', 'd' => '0'])))->toBe(['mixed' => 'High', 'nested' => 2, 'either' => 'Public'])
        ->and([$names($sent('branches', $hidden, ['c' => '1'])), $names($sent('branches', $shown, ['c' => '0']))])
        ->toBe([['either' => []], ['either' => 'Draft']]);
});

// A page runs RelationFilterHandler, as shared data does, so a `map` proxy's filter types as the rows it keeps.
it('types the relation filters a page reads, as Inertia sends them', function () {
    $author = User::create(['name' => 'Ada', 'email' => 'ada@example.com', 'password' => 'secret']);
    $post = Post::create(['title' => 'First', 'content' => 'Body', 'user_id' => $author->id])->fresh();
    $comment = Comment::create(['content' => 'alpha', 'post_id' => $post->id, 'user_id' => $author->id]);
    $page = pageData(FilteredRelationsController::class.'@show');
    $sent = inertiaProps(new FilteredRelationsController($post)->show($post));
    $kept = ['id', 'title', 'user_id', 'status', 'published_at', 'metadata', 'rating', 'category', 'options', 'deleted_at',
        'category_id', 'visibility', 'priority', 'word_count', 'reading_time_minutes', 'featured_image_url', 'is_pinned'];

    expect($page['pageType'])->toBe('Inertia.SharedData & { posts: { id: number; title: string }[], '
        .'trimmed: { id: number; title: string; user_id: number; status: StatusType; published_at: string | null; '
        .'metadata: unknown[] | null; rating: string | null; category: string; options: Record<string, string> | null; '
        .'deleted_at: string | null; category_id: number | null; visibility: VisibilityType | null; '
        .'priority: PriorityType | null; word_count: number | null; reading_time_minutes: number | null; '
        .'featured_image_url: string | null; is_pinned: boolean }[], '
        .'comments: { id: number; content: string }[], held: { id: number }[] }')
        ->and($page['classFqcns'])->toBe([Status::class, Visibility::class, Priority::class])
        ->and($sent->posts)->toEqual([(object) ['id' => $post->id, 'title' => 'First']])
        ->and(array_keys((array) $sent->trimmed[0]))->toBe($kept)
        ->and($sent->trimmed[0]->status)->toBe(0)
        ->and($sent->comments)->toEqual([(object) ['id' => $comment->id, 'content' => 'alpha']])
        ->and($sent->held)->toEqual([(object) ['id' => $comment->id]]);
});

it('imports a class an import-less page cast spells', function () {
    app(Router::class)->get('/importless-cast/{post}', [ImportlessCastController::class, 'show']);
    $page = pageData(ImportlessCastController::class.'@show');
    $post = (new Post)->forceFill(['title' => 'First']);

    expect($page['pageType'])->toContain('post: Post | null')
        ->and($page['classFqcns'])->toContain(Post::class)
        ->and(new RouteTransformer(ImportlessCastController::class)->typeImports)
        ->toBe(['../../../../../../workbench/app/models' => ['Post']])
        ->and(inertiaProps(new ImportlessCastController()->show($post))->post->title)->toBe('First');
});

it('publishes a props helper\'s own casts inside its prop as the engine publishes them for an API resource', function () {
    $page = pageData(ImportlessCastController::class.'@notes');
    $prop = TsTypeShape::members(substr($page['pageType'], strlen('Inertia.SharedData & ')))[0] ?? null;
    $resource = resolve(AstEngine::class)->analyze(NoteSignatureCastResource::class)->properties;

    expect($prop[1] ?? null)->toBe('{ x_note: string; n: number; [key: `${string}_note`]: number | string | undefined }')
        ->and(TsTypeShape::members($prop[1] ?? ''))
        ->toBe(array_map(fn (array $property): array => [$property['name'], $property['type']], $resource))
        ->and(inertiaProps(new ImportlessCastController()->notes())->notes)->toEqual((object) ['x_note' => 'y', 'n' => 1]);
});

it('imports a class one page cast displaced for another import-less cast that spells it', function () {
    app(Router::class)->get('/importless-cast/{post}/carried', [ImportlessCastController::class, 'carried']);
    $author = (new User)->forceFill(['name' => 'Ada']);
    $request = bindRequestUser($author);
    $sent = inertiaProps(new ImportlessCastController()->carried((new Post)->setRelation('author', $author)), $request);

    expect(pageData(ImportlessCastController::class.'@carried')['classFqcns'])->toBe([User::class])
        ->and(new RouteTransformer(ImportlessCastController::class)->typeImports)
        ->toBe(['../../../../../../workbench/app/models' => ['User']])
        ->and([$sent->meta->author->name, $sent->owner->name])->toBe(['Ada', 'Ada']);
});

it('aliases an import-less page cast\'s class as the key beside it, where another page imports its name', function () {
    app(Router::class)->get('/importless-cast/{post}/module', [ImportlessCastController::class, 'castFromModule']);
    app(Router::class)->get('/importless-cast/{post}/beside', [ImportlessCastController::class, 'castBesideModel']);
    $author = (new User)->forceFill(['name' => 'Ada']);
    $request = bindRequestUser($author);
    $post = (new Post)->setRelation('author', $author);
    $transformer = new RouteTransformer(ImportlessCastController::class);
    $sent = inertiaProps(new ImportlessCastController()->castBesideModel($post), $request);

    expect(array_column($transformer->actions, 'pageType', 'originalMethodName'))->toBe([
        'castFromModule' => 'Inertia.SharedData & { author: User }',
        'castBesideModel' => 'Inertia.SharedData & { owner: WorkbenchUser | null, author: WorkbenchUser }',
    ])->and($transformer->typeImports)->toBe([
        '@js/types/ui' => ['User'],
        '../../../../../../workbench/app/models' => ['User as WorkbenchUser'],
    ])->and([$sent->owner->name, $sent->author->name])->toBe(['Ada', 'Ada'])
        ->and(inertiaProps(new ImportlessCastController()->castFromModule($post))->author->name)->toBe('Ada');
});

it('imports a model one page cast displaced whole for another import-less cast that spells it', function () {
    app(Router::class)->get('/importless-cast/{post}/carried-direct', [ImportlessCastController::class, 'carriedDirect']);
    $author = (new User)->forceFill(['name' => 'Ada']);
    $request = bindRequestUser($author);
    $page = pageData(ImportlessCastController::class.'@carriedDirect');
    $sent = inertiaProps(new ImportlessCastController()->carriedDirect((new Post)->setRelation('author', $author)), $request);

    expect($page['pageType'])->toBe('Inertia.SharedData & { author: Record<string, unknown>, owner: User | null }')
        ->and($page['classFqcns'])->toBe([User::class])
        ->and(new RouteTransformer(ImportlessCastController::class)->typeImports)
        ->toBe(['../../../../../../workbench/app/models' => ['User']])
        ->and([$sent->author->name, $sent->owner->name])->toBe(['Ada', 'Ada']);
});

it('binds a spread helper\'s own cast to the module it imports from, not to the same-named model beside it', function () {
    app(Router::class)->get('/importless-cast/{post}/spread', [ImportlessCastController::class, 'spreadCastFromModule']);
    $post = (new Post)->setRelation('author', (new User)->forceFill(['name' => 'Ada']));
    $transformer = new RouteTransformer(ImportlessCastController::class);
    $sent = inertiaProps(new ImportlessCastController()->spreadCastFromModule($post));

    expect($transformer->actions[0]['pageType'] ?? null)->toBe('Inertia.SharedData & { owner: User, writer: WorkbenchUser }')
        ->and($transformer->typeImports)->toBe([
            '@js/types/ui' => ['User'],
            '../../../../../../workbench/app/models' => ['User as WorkbenchUser'],
        ])
        ->and([$sent->owner->name, $sent->writer->name])->toBe(['Ada', 'Ada']);
});

it('aliases a cast\'s class beside the model in one component branch, whichever branch imports its name first', function () {
    app(Router::class)->get('/importless-cast/{post}/module-first', [ImportlessCastController::class, 'moduleBranchFirst']);
    app(Router::class)->get('/importless-cast/{post}/model-first', [ImportlessCastController::class, 'modelBranchFirst']);
    $author = (new User)->forceFill(['name' => 'Ada']);
    $post = (new Post)->setRelation('author', $author);
    $transformer = new RouteTransformer(ImportlessCastController::class);
    $pages = array_map(
        fn (array $action): array => array_combine((array) $action['component'], (array) $action['pageType']),
        $transformer->actions,
    );
    $request = bindRequestUser($author);
    $model = inertiaProps(new ImportlessCastController()->moduleBranchFirst($post), $request);
    app()->instance('request', $request = Request::create('/', 'GET', ['module' => '1']));
    $module = inertiaProps(new ImportlessCastController()->moduleBranchFirst($post), $request);

    expect(array_column($pages, 'ImportlessCast/ModelBranch'))
        ->toBe(array_fill(0, 2, 'Inertia.SharedData & { writer: WorkbenchUser, note: WorkbenchUser | null }'))
        ->and(array_column($pages, 'ImportlessCast/ModuleBranch'))
        ->toBe(array_fill(0, 2, 'Inertia.SharedData & { owner: User, note: User | null }'))
        ->and($transformer->typeImports)->toBe([
            '@js/types/ui' => ['User'],
            '../../../../../../workbench/app/models' => ['User as WorkbenchUser'],
        ])
        ->and([$model->writer->name, $model->note->name, $module->owner->name, $module->note])
        ->toBe(['Ada', 'Ada', 'Ada', null]);
});

it('spells a wrapped enum\'s const after typeof beside the same-named model, where another page imports that name', function () {
    app(Router::class)->get('/wrapped-enum/module', [WrappedEnumBesideModelController::class, 'module']);
    app(Router::class)->get('/wrapped-enum/{grade}', [WrappedEnumBesideModelController::class, 'page']);
    $transformer = new RouteTransformer(WrappedEnumBesideModelController::class);
    $sent = inertiaProps(new WrappedEnumBesideModelController()->page((new Grade)->forceFill(['subject' => 'Math'])));

    expect(array_column($transformer->actions, 'pageType', 'originalMethodName'))->toBe([
        'module' => 'Inertia.SharedData & { ui: Grade }',
        'page' => 'Inertia.SharedData & { grade: WorkbenchGrade, badge: AsEnum<typeof WorkbenchGrade2> }',
    ])->and($transformer->typeImports)->toBe([
        '@js/types/ui' => ['Grade'],
        '@tolki/ts' => ['AsEnum'],
        '../../../../../../workbench/app/enums' => ['Grade as WorkbenchGrade2'],
        '../../../../../../workbench/app/models' => ['Grade as WorkbenchGrade'],
    ])->and([$sent->grade->subject, $sent->badge->name, $sent->badge->value])->toBe(['Math', 'Pass', 'pass']);
});

// GH-76: render branches holding the app's and the CRM's User keep both, each aliased; an untyped render is left out
// beside them and warned of.
it('keeps two same-named models apart across render branches, and leaves an untyped render out with a warning', function () {
    AnalysisWarnings::reset();
    app(Router::class)->get('/same-named/returns', [SameNamedUntypedPropsController::class, 'returns']);
    app(Router::class)->get('/same-named/literals', [SameNamedUntypedPropsController::class, 'literals']);
    $transformer = new RouteTransformer(SameNamedUntypedPropsController::class);

    expect(array_column($transformer->actions, 'pageType'))->toBe([
        'Inertia.SharedData & { user: WorkbenchUser | CrmUser | null }',
        'Inertia.SharedData & { user: WorkbenchUser | CrmUser | null }',
    ])->and($transformer->typeImports)->toBe([
        '../../../../../../workbench/app/models' => ['User as WorkbenchUser'],
        '../../../../../../workbench/crm/models' => ['User as CrmUser'],
    ])->and(array_column(AnalysisWarnings::all(), 'message'))->toBe([
        "The value on line 28 leaves out `json_decode((string) \$request->input('x'))`, which could not be typed, so its "
            .'published type may not admit every value it sends. Give what it reads a return type or a `@return` docblock.',
    ]);
});

// A render's prop no rule types is left out beside a typed render, whole or one level down where a typed value names
// each of its keys and admits each typed leaf, and warned of by the value it reads; a lone `null` stays `unknown`, and
// an empty list covers no element.
it('leaves an untyped or covered render prop out beside a typed one and warns, naming the value', function (string $action, string $pageType, array $warnings) {
    AnalysisWarnings::reset();
    resolve(AnalysisMemo::class)->reset();

    expect(pageData(RenderJoinDropController::class.'@'.$action)['pageType'] ?? null)->toBe($pageType)
        ->and(array_column(AnalysisWarnings::all(), 'message'))->toBe($warnings);
})->with([
    'a walked local\'s key' => ['walked', 'Inertia.SharedData & { heading: string, n: number }', [
        "The value on line 24 leaves out `\$request->input('u')`, which could not be typed, so its published type may not "
            .'admit every value it sends. Give what it reads a return type or a `@return` docblock.',
    ]],
    'a covered row, and one no typed row covers' => ['nested', 'Inertia.SharedData & { row: { a: number; k: number }, kept: { a: number; k: unknown } | { k: number } }', [
        'The value on line 42 leaves out `$row`, whose `k` could not be typed, so its published type may not admit every '
            .'value it sends. Give what it reads a return type or a `@return` docblock.',
    ]],
    'a lone null' => ['lone', 'Inertia.SharedData & { n: unknown }', []],
    'a typed leaf the other render types otherwise' => [
        'nullableLeaf',
        'Inertia.SharedData & { row: { a: number | null; k: unknown } | { a: number; k: number } }',
        [],
    ],
    'a list beside an empty one' => ['emptyRows', 'Inertia.SharedData & { rows: unknown[] }', []],
    'a local spread into itself beside a helper\'s covered row' => ['selfSpread', 'Inertia.SharedData & { heading: string, row: { k: number } }', [
        'The value on line 101 leaves out `$row`, whose `k` could not be typed, so its published type may not admit every '
            .'value it sends. Give what it reads a return type or a `@return` docblock.',
    ]],
]);

// GH-76: a resource's `with()` keys join its response with the record of which `Address` token is the model's.
it('keeps a model and a resource of one name apart in the keys a resource\'s with() sends', function () {
    app(Router::class)->get('/extras/alike', [AlikeWithExtrasController::class, 'show']);
    $transformer = new RouteTransformer(AlikeWithExtrasController::class);

    expect($transformer->actions[0]['pageType'] ?? null)->toBe(
        'Inertia.SharedData & { item: { data: AlikeWithExtrasResource; meta: { a: WorkbenchAddress2 | null; '
            .'both: (WorkbenchAddress | WorkbenchAddress2 | null)[] } } }',
    );
});

it('binds each same-named enum token to its own class on either side of a key the printer renumbers or marks optional', function () {
    app(Router::class)->get('/pair/around', [SameNamedEnumPairController::class, 'aroundPrintedKeys']);
    $transformer = new RouteTransformer(SameNamedEnumPairController::class);

    expect($transformer->actions[0]['pageType'] ?? null)
        ->toBe('Inertia.SharedData & { a: WorkbenchStatusType, "0": string, note?: string, b: CrmStatusType }')
        ->and($transformer->typeImports)->toBe([
            '../../../../../../workbench/app/enums' => ['StatusType as WorkbenchStatusType'],
            '../../../../../../workbench/crm/enums' => ['StatusType as CrmStatusType'],
        ])
        ->and(inertiaProps(new SameNamedEnumPairController()->aroundPrintedKeys()))
        ->toEqual((object) ['a' => 0, '0' => 'seven', 'note' => 'x', 'b' => 'lead']);
});

it('types each arm of an enum-resource ternary as Inertia sends it', function () {
    app(Router::class)->get('/enum-unions', [EnumUnionPropsController::class, 'show']);
    [$picked, $other] = array_map(function (int $c): stdClass {
        $request = Request::create('/', 'GET', ['c' => $c]);

        return inertiaProps(new EnumUnionPropsController()->show($request), $request);
    }, [1, 0]);

    expect(pageData(EnumUnionPropsController::class.'@show')['pageType'] ?? null)
        ->toBe('Inertia.SharedData & { either: AsEnum<typeof Role> | AsEnum<typeof Status>, mixed: AsEnum<typeof Status> | StatusType }')
        ->and(new RouteTransformer(EnumUnionPropsController::class)->typeImports)->toBe([
            '@tolki/ts' => ['AsEnum'],
            '../../../../../../workbench/app/enums' => ['Role', 'Status', 'StatusType'],
        ])
        ->and([$picked->either->name, $picked->mixed->name, $other->either->name, $other->mixed])
        ->toBe([Role::Admin->name, Status::Draft->name, Status::Draft->name, Status::Published->value]);
});

// Each arm publishes as it does alone, so `mixed` is the collection's wrap key beside the case it may send instead.
it('keeps the wrap key of each enum-resource collection arm of a ternary', function () {
    [$picked, $other] = array_map(function (int $c): stdClass {
        $request = Request::create('/', 'GET', ['c' => $c]);

        return inertiaProps(new EnumUnionPropsController()->collections($request), $request);
    }, [1, 0]);

    expect(pageData(EnumUnionPropsController::class.'@collections')['pageType'] ?? null)->toBe('Inertia.SharedData & { '
        .'either: { data: AsEnum<typeof Role>[] } | { data: AsEnum<typeof Status>[] }, '
        .'mixed: { data: AsEnum<typeof Status>[] } | StatusType }')
        ->and([$picked->either->data[0]->name, $picked->mixed->data[0]->name, $other->either->data[0]->name, $other->mixed])
        ->toBe([Role::Admin->name, Status::Draft->name, Status::Draft->name, Status::Published->value]);
});

it('keeps a wrapped case beside an enum-resource collection and a bare case of its enum', function () {
    [$made, $collected, $bare] = array_map(function (int $n): stdClass {
        $request = Request::create('/', 'GET', ['n' => $n]);

        return inertiaProps(new EnumUnionPropsController()->threeArms($request), $request);
    }, [1, 2, 3]);

    expect(pageData(EnumUnionPropsController::class.'@threeArms')['pageType'] ?? null)
        ->toBe('Inertia.SharedData & { status: AsEnum<typeof Status> | { data: AsEnum<typeof Status>[] } | StatusType }')
        ->and([$made->status->name, $collected->status->data[0]->name, $bare->status])
        ->toBe([Status::Draft->name, Status::Draft->name, Status::Published->value]);
});

it('types a short ternary that checks an enum resource as that resource alone', function () {
    expect(pageData(EnumUnionPropsController::class.'@elvis')['pageType'] ?? null)
        ->toBe('Inertia.SharedData & { status: AsEnum<typeof Status> }')
        ->and(inertiaProps(new EnumUnionPropsController()->elvis())->status->name)->toBe(Status::Draft->name);
});

// The engine cannot type `$request->enum()`, so that arm drops as any untypable union arm does (see the known gaps).
it('keeps a short ternary\'s other arm where the enum resource it checks cannot be typed', function () {
    [$picked, $absent] = array_map(function (array $query): stdClass {
        $request = Request::create('/', 'GET', $query);

        return inertiaProps(new EnumUnionPropsController()->untypedElvis($request), $request);
    }, [['s' => 1], []]);

    expect(pageData(EnumUnionPropsController::class.'@untypedElvis')['pageType'] ?? null)
        ->toBe('Inertia.SharedData & { orNull: null, orCase: StatusType }')
        ->and([$picked->orNull->name, $picked->orCase->name, $absent->orNull, $absent->orCase])
        ->toBe([Status::Published->name, Status::Published->name, [], []]);
});

// A helper's body is read as Inertia sends it, unfiltered, so the other arm never runs, and its wrap around the null
// tryFrom() may return sends `[]`.
it('types a short ternary a props helper returns over an enum resource as that resource alone', function () {
    [$picked, $absent] = array_map(function (array $query): stdClass {
        $request = Request::create('/', 'GET', $query);

        return inertiaProps(new EnumUnionPropsController()->helperElvis($request), $request);
    }, [['s' => 1], []]);

    expect(pageData(EnumUnionPropsController::class.'@helperElvis')['pageType'] ?? null)
        ->toBe('Inertia.SharedData & { status: AsEnum<typeof Status> | never[] }')
        ->and([$picked->status->name, $absent->status])->toBe([Status::Published->name, []]);
});

// The helper's own reading and its reading under the resource's filter() are two memo entries, so neither order of the
// two reads lends the other its answer.
it('reads a helper beside a resolved resource whose body reads it, each as Inertia sends it', function (string $action) {
    [$picked, $absent] = array_map(function (array $query) use ($action): stdClass {
        $request = Request::create('/', 'GET', $query);
        app()->instance('request', $request);

        return inertiaProps(new EnumUnionPropsController()->{$action}($request), $request);
    }, [['s' => 1], []]);
    $page = pageData(EnumUnionPropsController::class.'@'.$action)['pageType'] ?? '';
    $types = array_column(TsTypeShape::members(substr($page, strlen('Inertia.SharedData & '))) ?? [], 1, 0);

    expect([$types['a'] ?? null, $types['helperTryFrom'] ?? null])->toBe(['AsEnum<typeof Status> | never[]', 'AsEnum<typeof Status> | null'])
        ->and([$picked->a->name, $picked->helperTryFrom->name])->toBe([Status::Published->name, Status::Published->name])
        ->and([$absent->a, $absent->helperTryFrom])->toBe([[], null]);
})->with(['helperBesideSpread', 'spreadBesideHelper']);

it('reads a props helper a trait supplies under an alias, called or spread, as under its own name', function () {
    $sent = inertiaProps(new AliasedHelperController()->index());
    $shape = '{ tk: number; tn: string }';

    expect(pageData(AliasedHelperController::class.'@index')['pageType'] ?? null)
        ->toBe("Inertia.SharedData & { meta: {$shape}, spread: {$shape}, guarded: {$shape}, base: {$shape} }")
        ->and(json_decode((string) json_encode($sent), true))->toBe(array_fill_keys(
            ['meta', 'spread', 'guarded', 'base'],
            ['tk' => 1, 'tn' => 'x'],
        ));
});

it('types a closure prop whose body types nothing by the @return written before it', function () {
    expect(pageData(DocumentedClosurePropsController::class.'@show')['pageType'] ?? null)
        ->toBe('Inertia.SharedData & { label: string, count?: number }')
        ->and(json_encode(inertiaProps(new DocumentedClosurePropsController()->show())))->toBe('{"label":"x"}');
});

it('reads a first-class callable in props a helper builds as Inertia calls it', function () {
    expect(pageData(HelperCallablePropsController::class.'@show')['pageType'] ?? null)
        ->toBe('Inertia.SharedData & { meta: { stamp: string } }')
        ->and(AnalysisWarnings::all())->toBe([])
        ->and(inertiaProps(new HelperCallablePropsController()->show())->meta->stamp)->toMatch('/^\d{4}-\d{2}-\d{2}T/');
});

it('reads props a collaborator builds as Inertia sends them', function () {
    $user = User::create(['name' => 'Ada', 'email' => 'ada@example.com', 'password' => 'secret']);
    $sent = inertiaProps(new CollaboratorPropsController(new CardPropsBuilder)->show($user));

    expect(pageData(CollaboratorPropsController::class.'@show')['pageType'] ?? null)
        ->toBe('Inertia.SharedData & { stamp: string, card: { data: UserCardResource } }')
        ->and(AnalysisWarnings::all())->toBe([])
        ->and($sent->stamp)->toMatch('/^\d{4}-\d{2}-\d{2}T/')
        ->and([$sent->card->data->id, $sent->card->data->name])->toBe([$user->id, 'Ada']);
});

// The same helper read for anything but Inertia keeps the Closure json_encode() writes as `{}`.
it('keeps a helper read outside Inertia as it was', function () {
    expect(array_column(resolve(AstEngine::class)->analyzeMethod(HelperCallablePropsController::class, 'meta')->properties, 'type', 'name'))
        ->toBe(['stamp' => 'Record<string, never>']);
});

// Inertia sends each API resource still inside the keys resolve() returns as its response.
it('sends the resources a resolved resource prop holds as their responses', function () {
    $user = User::create(['name' => 'Ada', 'email' => 'ada@example.com', 'password' => 'secret']);
    $post = Post::create(['title' => 'First', 'content' => 'Body', 'user_id' => $user->id]);
    $sent = inertiaProps(new ResolvedCardController()->show($post));

    expect(pageData(ResolvedCardController::class.'@show')['pageType'])
        ->toBe("Inertia.SharedData & { card: Omit<PostCardResource, 'author'> & { author: { data: UserCardResource } } }")
        ->and(resourceProps(PostCardResource::class)['author'])->toBe('UserCardResource')
        ->and([$sent->card->title, $sent->card->author->data->id])->toBe(['First', $user->id])
        ->and(pageData(ResolvedCardController::class.'@plain')['pageType'])->toBe('Inertia.SharedData & { card: UserCardResource }')
        ->and(inertiaProps(new ResolvedCardController()->plain($user))->card)->toEqual((object) ['id' => $user->id, 'name' => 'Ada']);
});

it('sends a resource built by new and resolved as one built by make()', function () {
    $user = User::create(['name' => 'Ada', 'email' => 'ada@example.com', 'password' => 'secret']);
    $post = Post::create(['title' => 'First', 'content' => 'Body', 'user_id' => $user->id]);

    expect(pageData(ResolvedCardController::class.'@built')['pageType'])
        ->toBe("Inertia.SharedData & { card: Omit<PostCardResource, 'author'> & { author: { data: UserCardResource } } }")
        ->and(inertiaProps(new ResolvedCardController()->built($post))->card->author->data->name)->toBe('Ada');
});

it('sends the resources each item of a resolved resource collection holds as their responses', function () {
    $user = User::create(['name' => 'Ada', 'email' => 'ada@example.com', 'password' => 'secret']);
    Post::create(['title' => 'First', 'content' => 'Body', 'user_id' => $user->id]);

    expect(pageData(ResolvedCardController::class.'@index')['pageType'])
        ->toBe("Inertia.SharedData & { cards: (Omit<PostCardResource, 'author'> & { author: { data: UserCardResource } })[] }")
        ->and(inertiaProps(new ResolvedCardController()->index())->cards[0]->author->data->name)->toBe('Ada');
});

it('sends the resources each item of a resolved key-preserving collection holds as their responses', function () {
    $user = User::create(['name' => 'Ada', 'email' => 'ada@example.com', 'password' => 'secret']);
    (new Team)->forceFill(['name' => 'Core', 'slug' => 'core', 'owner_id' => $user->id])->save();
    $sent = inertiaProps(new ResolvedCardController()->teams())->teams;
    $team = "Omit<TeamResource, 'owner' | 'members'> & { owner?: { data: UserResource }; members?: AnonymousResourceCollection<TeamMemberResource> }";

    expect(pageData(ResolvedCardController::class.'@teams')['pageType'])
        ->toBe("Inertia.SharedData & { teams: Record<string, {$team}> }")
        ->and([$sent->core->name, $sent->core->owner->data->name])->toBe(['Core', 'Ada']);
});

// resolve() runs the resource's filter(), which sends a nested resource built around null as null.
it('keeps the null a resolved resource sends for a nested resource around null', function () {
    $user = User::create(['name' => 'Ada', 'email' => 'ada@example.com', 'password' => 'secret']);
    $post = Post::create(['title' => 'First', 'content' => 'Body', 'user_id' => $user->id]);
    $guest = inertiaProps(new ResolvedCardController()->viewer($post));
    auth()->setUser($user);
    $member = inertiaProps(new ResolvedCardController()->viewer($post));

    expect(pageData(ResolvedCardController::class.'@viewer')['pageType'])
        ->toBe("Inertia.SharedData & { card: Omit<ViewerCardResource, 'viewer'> & { viewer: { data: UserCardResource } | null } }")
        ->and(resourceProps(ViewerCardResource::class)['viewer'])->toBe('UserCardResource | null')
        ->and([$guest->card->viewer, $member->card->viewer->data->name])->toBe([null, 'Ada']);
});

// The resource's filter() reaches what a service it calls returns, so the card built there around a guest is null too,
// but never enters a map() kept as a Collection, whose cards Inertia sends as their responses.
it('keeps the null a resolved resource sends for a nested resource a service builds around null', function () {
    $user = User::create(['name' => 'Ada', 'email' => 'ada@example.com', 'password' => 'secret']);
    $post = Post::create(['title' => 'First', 'content' => 'Body', 'user_id' => $user->id]);
    $guest = inertiaProps(new ResolvedCardController()->helperViewer($post));
    auth()->setUser($user);
    $member = inertiaProps(new ResolvedCardController()->helperViewer($post));
    $sent = '{ viewer: { data: UserCardResource } | null; authors: { data: UserCardResource }[] }';

    expect(pageData(ResolvedCardController::class.'@helperViewer')['pageType'])
        ->toBe("Inertia.SharedData & { card: Omit<HelperViewerCardResource, 'viewer' | 'authors'> & {$sent} }")
        ->and([$guest->card->viewer, $member->card->viewer->data->name])->toBe([null, 'Ada'])
        ->and([$guest->card->authors[0]->data->name, $member->card->authors[0]->data->name])->toBe(['Ada', 'Ada']);
});

// make() is `new static`, so a factory's self::make() and static::make() are sent as the response a named make() is.
it('sends a resource a self::make() or static::make() factory builds as its response', function () {
    $user = User::create(['name' => 'Ada', 'email' => 'ada@example.com', 'password' => 'secret']);
    $guest = inertiaProps(new ViewerBadgeController()->page());
    auth()->setUser($user);
    $member = inertiaProps(new ViewerBadgeController()->page());

    expect(pageData(ViewerBadgeController::class.'@page')['pageType'])
        ->toBe('Inertia.SharedData & { selfMake: { data: ViewerBadgeResource }, staticMake: { data: ViewerBadgeResource } }')
        ->and([$guest->selfMake->data->id, $guest->staticMake->data->id])->toBe([null, null])
        ->and([$member->selfMake->data->id, $member->staticMake->data->id])->toBe([$user->id, $user->id]);
});

// filter() sends the factory's badge around a guest as null, but never enters the map() kept as a Collection.
it('sends a factory-built resource in a resolved body as filter() and Inertia send it', function () {
    $user = User::create(['name' => 'Ada', 'email' => 'ada@example.com', 'password' => 'secret']);
    $post = Post::create(['title' => 'First', 'content' => 'Body', 'user_id' => $user->id]);
    $guest = inertiaProps(new ViewerBadgeController()->resolved($post))->card;
    auth()->setUser($user);
    $member = inertiaProps(new ViewerBadgeController()->resolved($post))->card;
    $sent = '{ badges: { data: ViewerBadgeResource }[]; badge: { data: ViewerBadgeResource } | null }';

    expect(pageData(ViewerBadgeController::class.'@resolved')['pageType'])
        ->toBe("Inertia.SharedData & { card: Omit<ViewerBadgeListResource, 'badges' | 'badge'> & {$sent} }")
        ->and([$guest->badges[0]->data->id, $guest->badge])->toBe([null, null])
        ->and([$member->badges[0]->data->id, $member->badge->data->id])->toBe([$user->id, $user->id]);
});

it('keeps the null a spread resolved resource sends for a nested resource around null', function () {
    $post = Post::create(['title' => 'First', 'content' => 'Body', 'user_id' => User::create(['name' => 'Ada', 'email' => 'ada@example.com', 'password' => 'secret'])->id]);

    expect(pageData(ResolvedCardController::class.'@viewerSpread')['pageType'])
        ->toBe('Inertia.SharedData & { id: number, viewer: { data: UserCardResource } | null }')
        ->and(inertiaProps(new ResolvedCardController()->viewerSpread($post))->viewer)->toBeNull();
});

// A JSON:API resource object's attributes reach Inertia as a stdClass its PropsResolver does not walk, so json_encode()
// sends the API resources in them bare.
it('keeps a resolved JSON:API resource collection as its resource objects', function () {
    $user = User::create(['name' => 'Ada', 'email' => 'ada@example.com', 'password' => 'secret']);
    Post::create(['title' => 'First', 'content' => 'Body', 'user_id' => $user->id]);

    expect(pageData(ResolvedApiCardController::class.'@index')['pageType'])
        ->toBe('Inertia.SharedData & { cards: CardAttributesApiResource[] }')
        ->and(inertiaProps(new ResolvedApiCardController()->index())->cards[0]->attributes->author)
        ->toEqual((object) ['id' => $user->id, 'name' => 'Ada']);
})->skip(fn (): bool => ! JsonApiResources::shipped(), 'JsonApiResource ships from Laravel 12.45.');

// A cast is the type its key publishes wherever the resource is read, and the resource's own file imports its names.
it('keeps the keys a resolved resource\'s casts retype as the resource publishes them', function () {
    $user = User::create(['name' => 'Ada', 'email' => 'ada@example.com', 'password' => 'secret']);
    $card = inertiaProps(new ResolvedCardController()->cast(Post::create(['title' => 'First', 'content' => 'Body', 'user_id' => $user->id])))->card;
    $page = pageData(ResolvedCardController::class.'@cast');

    expect([$page['pageType'], $page['externalImports']])
        ->toBe(["Inertia.SharedData & { card: Omit<CastCardResource, 'writer'> & { writer: { data: UserCardResource } } }", []])
        ->and(resourceProps(CastCardResource::class))
        ->toBe(['author' => 'Record<string, unknown>', 'editor' => 'EditorCard', 'writer' => 'UserCardResource'])
        ->and([$card->author->data->name, $card->editor->data->name, $card->writer->data->name])->toBe(['Ada', 'Ada', 'Ada']);
});

// The guard: under resolve()'s filter() a short ternary keeps its null arm, so only the keys holding a resource move.
it('keeps a resolved resource\'s short ternaries over a resource around null', function () {
    $user = (new User)->forceFill(['id' => 7, 'name' => 'Ada', 'email' => 'ada@example.com']);
    $filled = Request::create('/', 'GET', ['s' => 1]);
    $filled->merge(['u' => $user]);
    app()->instance('request', $filled);
    $full = inertiaProps(new ResolvedCardController()->elvis(), $filled)->card;
    app()->instance('request', $empty = Request::create('/'));
    $none = inertiaProps(new ResolvedCardController()->elvis(), $empty)->card;
    $sent = '{ data: UserResource } | null';

    expect(pageData(ResolvedCardController::class.'@elvis')['pageType'])->toBe('Inertia.SharedData & { card: '
        ."Omit<CheckedResourceElvisResource, 'user' | 'helperUser' | 'mwUser'> & { user: {$sent}; helperUser: {$sent}; mwUser: {$sent} } }")
        ->and([$full->tryFrom->name, $full->user->data->name, $full->helperUser->data->name, $full->mwUser->data->name])
        ->toBe([Status::Published->name, 'Ada', 'Ada', 'Ada'])
        ->and([$none->tryFrom, $none->helperTryFrom, $none->user, $none->helperUser, $none->mwUser])
        ->toBe([null, null, null, null, null]);
});

it('imports the resources a resolved resource prop restates', function () {
    app(Router::class)->get('/resolved-card/{post}', [ResolvedCardController::class, 'show']);

    expect(new RouteTransformer(ResolvedCardController::class)->typeImports)
        ->toBe(['../resources' => ['PostCardResource', 'UserCardResource']]);
});

// Inertia sends a resource prop as its whole response, so the keys additional() and with() add arrive beside data.
it('publishes the keys additional() and with() add beside a resource prop\'s data', function () {
    $post = Post::create(['title' => 'First', 'content' => 'Body', 'user_id' => User::create(['name' => 'Ada', 'email' => 'ada@example.com', 'password' => 'secret'])->id]);
    $sent = inertiaProps(new ResourceExtrasController()->show($post));

    expect(pageData(ResourceExtrasController::class.'@show')['pageType'])->toBe('Inertia.SharedData & { '
        .'one: { data: UserCardResource; meta: { n: number } }, '
        .'many: AnonymousResourceCollection<UserCardResource> & { meta: { n: number } }, '
        .'withed: { data: WithMetaResource; meta: { v: number } } }')
        ->and([$sent->one->data->name, $sent->one->meta->n, $sent->many->data[0]->name, $sent->many->meta->n])
        ->toBe(['Ada', 1, 'Ada', 1])
        ->and([$sent->withed->data->title, $sent->withed->meta->v])->toBe(['First', 1]);
});

// With no wrap key, Laravel's ResourceResponse::wrap() nests the body under `data` once a key is sent beside it.
it('nests a resource prop\'s body under data beside its added keys after JsonResource::withoutWrapping()', function () {
    $user = User::create(['name' => 'Ada', 'email' => 'ada@example.com', 'password' => 'secret']);
    $post = Post::create(['title' => 'First', 'content' => 'Body', 'user_id' => $user->id]);
    JsonResource::withoutWrapping();
    $sent = inertiaProps(new ResourceExtrasController()->show($post));

    expect(pageData(ResourceExtrasController::class.'@show')['pageType'])->toBe('Inertia.SharedData & { '
        .'one: { data: UserCardResource; meta: { n: number } }, '
        .'many: { data: UserCardResource[]; meta: { n: number } }, '
        .'withed: { data: WithMetaResource; meta: { v: number } } }')
        ->and([$sent->one->data->name, $sent->many->data[0]->name, $sent->withed->data->title])->toBe(['Ada', 'Ada', 'First'])
        ->and(pageData(ResourceExtrasController::class.'@plain')['pageType'])->toBe('Inertia.SharedData & { card: UserCardResource }')
        ->and(inertiaProps(new ResourceExtrasController()->plain($post))->card)->toEqual((object) ['id' => $user->id, 'name' => 'Ada'])
        ->and(pageData(ResourceExtrasController::class.'@maybe')['pageType'])
        ->toBe('Inertia.SharedData & { card: UserCardResource | { data: UserCardResource } }')
        ->and(inertiaProps(new ResourceExtrasController()->maybe(Request::create('/'), $post))->card->name)->toBe('Ada')
        ->and(inertiaProps(new ResourceExtrasController()->maybe(Request::create('/', 'GET', ['meta' => 1]), $post))->card->data->name)
        ->toBe('Ada');
});

// Those keys reach Inertia already encoded, so a resource among them is sent bare and a callable as `[]`; a later
// additional() replaces them, and array_merge_recursive() merges a key with() adds too: two objects, or else a list.
it('types the keys added beside a resource prop\'s data as json_encode() sends them', function () {
    $user = User::create(['name' => 'Ada', 'email' => 'ada@example.com', 'password' => 'secret']);
    $sent = inertiaProps(new ResourceExtrasController()->encoded(Post::create(['title' => 'First', 'content' => 'Body', 'user_id' => $user->id])));

    expect(pageData(ResourceExtrasController::class.'@encoded')['pageType'])->toBe('Inertia.SharedData & { '
        .'card: { data: UserCardResource; author: UserCardResource; stamp: never[] }, '
        .'replaced: { data: UserCardResource; b: string }, '
        .'merged: { data: WithMetaResource; meta: { v: number; n: number } }, '
        .'clashed: { data: WithMetaResource; meta: unknown } }')
        ->and([$sent->card->author, $sent->card->stamp])->toEqual([(object) ['id' => $user->id, 'name' => 'Ada'], []])
        ->and(array_keys((array) $sent->replaced))->toBe(['data', 'b'])
        ->and($sent->merged->meta)->toEqual((object) ['v' => 1, 'n' => 1])
        ->and((array) $sent->clashed->meta)->toEqual(['v' => 1, '0' => 2]);
});

// Over a paginator Laravel merges the added keys into the pagination block with array_merge_recursive().
it('publishes the keys a collection\'s $with default and an additional() call add beside its data', function () {
    User::create(['name' => 'Ada', 'email' => 'ada@example.com', 'password' => 'secret']);
    $page = pageData(ResourceExtrasController::class.'@collections');
    $sent = inertiaProps(new ResourceExtrasController()->collections());

    expect($page['pageType'])->toBe('Inertia.SharedData & { '
        .'versioned: VersionedUserCardCollection & { version: string }, '
        .'paged: JsonResourcePaginator<UserCardResource> & { meta: { n: number } } }')
        ->and($page['externalImports'])->toBe(['@tolki/types' => ['JsonResourcePaginator']])
        ->and([$sent->versioned->data[0]->name, $sent->versioned->version])->toBe(['Ada', '1.0'])
        ->and([$sent->paged->data[0]->name, $sent->paged->meta->n, $sent->paged->meta->total])->toBe(['Ada', 1, 1]);
});

// Laravel merges the added keys into the response once with array_merge_recursive(), so a key the response holds
// already is sent as a list unless both values are arrays, whatever type the response publishes.
it('merges a key added beside a collection\'s data with the one its response holds, wrapped or not', function () {
    $user = User::create(['name' => 'Ada', 'email' => 'ada@example.com', 'password' => 'secret']);
    $card = (object) ['id' => $user->id, 'name' => 'Ada'];
    $wrapped = pageData(ResourceExtrasController::class.'@collisions')['pageType'];
    $sent = inertiaProps(new ResourceExtrasController()->collisions());
    JsonResource::withoutWrapping();
    $bare = inertiaProps(new ResourceExtrasController()->collisions());

    expect($wrapped)->toBe('Inertia.SharedData & { '
        .'versioned: VersionedUserCardCollection & { version: unknown }, '
        ."listed: Omit<AnonymousResourceCollection<UserCardResource>, 'data'> & { data: unknown } }")
        ->and(pageData(ResourceExtrasController::class.'@collisions')['pageType'])->toBe('Inertia.SharedData & { '
            .'versioned: { data: VersionedUserCardCollection; version: unknown }, listed: { data: unknown } }')
        ->and([$sent->versioned->version, $sent->listed->data])->toEqual([['1.0', '2.0'], [$card, 1]])
        ->and([$bare->versioned->version, $bare->listed->data])->toEqual([['1.0', '2.0'], [$card, 1]]);
});

// Keys no read types may be any key, so each key beside them may collide, and Laravel sends a collision as a list.
it('types every key beside keys no read types unknown, wrapped or not', function () {
    $user = User::create(['name' => 'Ada', 'email' => 'ada@example.com', 'password' => 'secret']);
    $post = Post::create(['title' => 'First', 'content' => 'Body', 'user_id' => $user->id]);
    $wrapped = pageData(ResourceExtrasController::class.'@loose')['pageType'];
    $sent = inertiaProps(new ResourceExtrasController()->loose(Request::create('/', 'GET', ['v' => 1]), $post));
    JsonResource::withoutWrapping();
    $bare = inertiaProps(new ResourceExtrasController()->loose(Request::create('/'), $post));

    expect($wrapped)->toBe('Inertia.SharedData & { card: { data: LooseWithResource; meta: unknown; n: unknown }, '
        .'cards: VersionedUserCardCollection & { version: unknown } }')
        ->and(pageData(ResourceExtrasController::class.'@loose')['pageType'])->toBe('Inertia.SharedData & { '
            .'card: { data: LooseWithResource; meta: unknown; n: unknown }, '
            .'cards: { data: VersionedUserCardCollection; version: unknown } }')
        ->and([$sent->card->meta, $sent->card->n, $sent->cards->version])->toBe([[1, 2], 3, ['1.0', '2.0']])
        ->and([$bare->card->data->title, $bare->card->meta, $bare->cards->version])->toBe(['First', [1, 2], '1.0']);
});

it('imports the classes the keys added beside a resource prop\'s data name', function () {
    app(Router::class)->get('/resource-extras/{post}/classes', [ResourceExtrasController::class, 'classes']);
    $user = User::create(['name' => 'Ada', 'email' => 'ada@example.com', 'password' => 'secret']);
    $post = Post::create(['title' => 'First', 'content' => 'Body', 'user_id' => $user->id, 'status' => Status::Draft]);
    $sent = inertiaProps(new ResourceExtrasController()->classes($post));

    expect(pageData(ResourceExtrasController::class.'@classes')['pageType'])
        ->toBe('Inertia.SharedData & { card: { data: UserCardResource; post: Post; status: StatusType } }')
        ->and(new RouteTransformer(ResourceExtrasController::class)->typeImports)->toBe([
            '../../../../../../workbench/app/enums' => ['StatusType'],
            '../../../../../../workbench/app/models' => ['Post'],
            '../resources' => ['UserCardResource'],
        ])
        ->and([$sent->card->data->name, $sent->card->post->title, $sent->card->status])->toBe(['Ada', 'First', Status::Draft->value]);
});

// ─── Top-level keys as Inertia sends them ─────────────────────────

// PropsResolver::resolve() array_merge()s each props array over shared data, renumbering its int keys from 0, then
// unpackDotProps() writes each top-level dotted key into its path with Arr::set(), after every other key.
it('publishes top-level keys as Inertia sends them', function (string $action, string $type, array $sent) {
    expect(pageData(TopLevelKeysController::class.'@'.$action)['pageType'])->toBe('Inertia.SharedData & '.$type);

    foreach ($sent as $c => $json) {
        $request = Request::create('/', 'GET', ['c' => $c]);

        expect(inertiaPropsJson(new TopLevelKeysController()->{$action}($request), $request))->toBe($json);
    }
})->with([
    'dotted' => ['dotted', '{ auth: { user: string }, "1": { "5": string } }', [0 => '{"auth":{"user":"x"},"1":{"5":"y"}}']],
    'into an existing key' => ['intoExisting', '{ auth: { id: number; name: string } }', [0 => '{"auth":{"id":1,"name":"x"}}']],
    'existing key after' => ['existingAfter', '{ auth: { id: number; name: string } }', [0 => '{"auth":{"id":1,"name":"x"}}']],
    'over a scalar' => ['overScalar', '{ a: { b: number } }', [0 => '{"a":{"b":1}}']],
    'int keys per literal' => ['ternary', '{ "0": string, x?: number }', [1 => '["a"]', 0 => '{"x":1,"0":"b"}']],
]);

it('renumbers the int keys of each props array a component may send apart, warning for each', function (string $action) {
    $sent = array_map(function (int $c) use ($action): string {
        $request = Request::create('/', 'GET', ['c' => $c]);

        return inertiaPropsJson(new TopLevelKeysController()->{$action}($request), $request);
    }, [1, 0]);

    expect(pageData(TopLevelKeysController::class.'@'.$action)['pageType'])
        ->toBe('Inertia.SharedData & { "0": string, x?: number }')
        ->and(array_column(AnalysisWarnings::all(), 'message'))->toBe([
            'The key "7" is renumbered to "0" by Laravel at the top level of a page; use a string key.',
            'The key "8" is renumbered to "0" by Laravel at the top level of a page; use a string key.',
        ])
        ->and($sent)->toBe(['["a"]', '{"x":1,"0":"b"}']);
})->with(['ternary', 'twoRenders']);

it('lays a cast on a dotted key by its dotted name, then nests it', function () {
    expect(pageData(TopLevelKeysController::class.'@castDotted')['pageType'])
        ->toBe('Inertia.SharedData & { plain: number, auth: { user: "fixed" } }')
        ->and(inertiaPropsJson(new TopLevelKeysController()->castDotted()))->toBe('{"plain":1,"auth":{"user":"fixed"}}');
});

it('nests a dotted key and renumbers an int key a props local is written', function () {
    expect(pageData(TopLevelKeysController::class.'@walked')['pageType'])
        ->toBe('Inertia.SharedData & { plain: number, "0": string, auth: { user: string } }')
        ->and(array_column(AnalysisWarnings::all(), 'message'))->toBe([
            'The key "7" is renumbered to "0" by Laravel at the top level of a page; use a string key.',
        ])
        ->and(inertiaPropsJson(new TopLevelKeysController()->walked()))->toBe('{"plain":1,"0":"y","auth":{"user":"x"}}');
});

it('nests a key of three segments and keys with an empty segment as Arr::set() writes them', function () {
    expect(pageData(TopLevelKeysController::class.'@segments')['pageType'])
        ->toBe('Inertia.SharedData & { a: { b: { c: number } }, d: { "": { e: number } }, "": { f: number }, g: { "": number } }')
        ->and(inertiaPropsJson(new TopLevelKeysController()->segments()))
        ->toBe('{"a":{"b":{"c":1}},"d":{"":{"e":2}},"":{"f":3},"g":{"":4}}');
});

it('keeps a dotted key only one props array holds optional inside the head it writes into', function () {
    $sent = array_map(function (int $c): string {
        $request = Request::create('/', 'GET', ['c' => $c]);

        return inertiaPropsJson(new TopLevelKeysController()->optionalDotted($request), $request);
    }, [1, 0]);

    expect(pageData(TopLevelKeysController::class.'@optionalDotted')['pageType'])
        ->toBe('Inertia.SharedData & { auth: { id: number; name?: string } }')
        ->and($sent)->toBe(['{"auth":{"id":1,"name":"x"}}', '{"auth":{"id":2}}']);
});

it('binds each same-named enum token under a dotted head to its own class', function () {
    app(Router::class)->get('/top-level/same-named', [TopLevelKeysController::class, 'sameNamedNested']);
    $transformer = new RouteTransformer(TopLevelKeysController::class);

    expect($transformer->actions[0]['pageType'] ?? null)
        ->toBe('Inertia.SharedData & { a: WorkbenchStatusType, pair: { a: WorkbenchStatusType; b: CrmStatusType } }')
        ->and($transformer->typeImports)->toBe([
            '../../../../../../workbench/app/enums' => ['StatusType as WorkbenchStatusType'],
            '../../../../../../workbench/crm/enums' => ['StatusType as CrmStatusType'],
        ])
        ->and(inertiaPropsJson(new TopLevelKeysController()->sameNamedNested()))->toBe('{"a":0,"pair":{"a":0,"b":"lead"}}');
});

it('sends an int key a props local or a `+` may lack on each number a key before it leaves', function (string $action, string $type) {
    $sent = array_map(function (int $c) use ($action): string {
        $request = Request::create('/', 'GET', ['c' => $c]);

        return inertiaPropsJson(new TopLevelKeysController()->{$action}($request), $request);
    }, [1, 0]);

    expect(pageData(TopLevelKeysController::class.'@'.$action)['pageType'])->toBe('Inertia.SharedData & '.$type)
        ->and($sent)->toBe([
            'walkedIntKeys' => ['{"x":1,"0":"a"}', '{"x":1,"0":5}'],
            'plusIntKeys' => ['["a","b"]', '["z","b"]'],
        ][$action]);
})->with([
    'a local written one of two' => ['walkedIntKeys', '{ x: number, "0"?: string | number, "1"?: number }'],
    'a `+` after one of two' => ['plusIntKeys', '{ "0": string, "1"?: string, "2"?: string }'],
]);

// PropsResolver::resolve() leaves an optional prop out after the merge has numbered it.
it('keeps the number of an int key after an optional prop Inertia leaves out', function () {
    expect(pageData(TopLevelKeysController::class.'@optionalIntKey')['pageType'])
        ->toBe('Inertia.SharedData & { "0"?: string, "1": string }')
        ->and(inertiaPropsJson(new TopLevelKeysController()->optionalIntKey()))->toBe('{"1":"b"}');
});

it('drops a cast on an int key another props array sends another key on, with a warning', function () {
    $sent = array_map(function (int $c): string {
        $request = Request::create('/', 'GET', ['c' => $c]);

        return inertiaPropsJson(new TopLevelKeysController()->castSharedNumber($request), $request);
    }, [1, 0]);

    expect(pageData(TopLevelKeysController::class.'@castSharedNumber')['pageType'])
        ->toBe('Inertia.SharedData & { "0": string, x?: number }')
        ->and(array_column(AnalysisWarnings::all(), 'message'))->toContain(
            'The #[TsCasts] key "8" retypes none: Laravel renumbers it to "0", which another props array sends another key '
            .'on; use a string key.',
        )
        ->and($sent)->toBe(['["a"]', '{"x":1,"0":"b"}']);
});

it('sends the last int key of a local written five it may lack on each number they leave it', function () {
    $sent = array_map(function (array $query): string {
        $request = Request::create('/', 'GET', $query);

        return inertiaPropsJson(new TopLevelKeysController()->manyIntKeys($request), $request);
    }, [[], ['b' => 1, 'd' => 1], ['a' => 1, 'b' => 1, 'c' => 1, 'd' => 1, 'e' => 1]]);

    expect(pageData(TopLevelKeysController::class.'@manyIntKeys')['pageType'])
        ->toBe('Inertia.SharedData & { "0": string, "1"?: string, "2"?: string, "3"?: string, "4"?: string, "5"?: string }')
        ->and($sent)->toBe(['["f"]', '["b","d","f"]', '["a","b","c","d","e","f"]']);
});

// PropsResolver::resolve() leaves a deferred or optional prop out of a first visit after the merge has numbered it.
it('keeps a deferred int key of a local or a `+` optional on each number it may be sent on', function (string $action, string $type, array $sent) {
    expect(pageData(TopLevelKeysController::class.'@'.$action)['pageType'])->toBe('Inertia.SharedData & '.$type);

    foreach ($sent as $c => $json) {
        $request = Request::create('/', 'GET', ['c' => $c]);

        expect(inertiaPropsJson(new TopLevelKeysController()->{$action}($request), $request))->toBe($json);
    }
})->with([
    'a local' => ['walkedDeferred', '{ "0"?: string, "1"?: string }', [0 => '{"1":"b"}']],
    'a `+`' => ['plusDeferred', '{ "0"?: string, "1"?: string }', [0 => '{"1":"b"}']],
    'a local written in a block' => ['walkedDeferredInBlock', '{ "0"?: string, "1"?: string }', [1 => '{"1":"b"}', 0 => '["b"]']],
    'a `+` after a ternary' => [
        'plusOptionalInTernary',
        '{ "0"?: string, y?: number, "1"?: string }',
        [1 => '{"1":"b"}', 0 => '{"y":1,"0":"b"}'],
    ],
]);

it('keeps the value an optional dotted key replaces beside its own', function () {
    $sent = array_map(function (int $c): string {
        $request = Request::create('/', 'GET', ['c' => $c]);

        return inertiaPropsJson(new TopLevelKeysController()->optionalOverDeeper($request), $request);
    }, [1, 0]);

    expect(pageData(TopLevelKeysController::class.'@optionalOverDeeper')['pageType'])
        ->toBe('Inertia.SharedData & { a: { b: { y: number } | { c: number } } }')
        ->and($sent)->toBe(['{"a":{"b":{"y":1}}}', '{"a":{"b":{"c":1}}}']);
});

// ensurePathIsTraversable() opens only an array, a Closure or an Arrayable, so Arr::set() replaces a resource or an
// Inertia prop object under a dotted key with `[]`, as it replaces a scalar.
it('writes a dotted key over a resource or an Inertia prop object it is written under', function (string $action, string $type, string $sent) {
    $user = User::create(['name' => 'Ada', 'email' => 'ada@example.com', 'password' => 'secret']);

    expect(pageData(TopLevelKeysController::class.'@'.$action)['pageType'])->toBe('Inertia.SharedData & '.$type)
        ->and(inertiaPropsJson(new TopLevelKeysController()->{$action}($user)))->toBe($sent);
})->with([
    'a literal' => ['closedHeads', '{ card: { can: boolean }, always: { b: number } }', '{"card":{"can":true},"always":{"b":2}}'],
    'a `+`' => ['plusClosedHead', '{ card: { can: boolean } }', '{"card":{"can":true}}'],
    'a dotted head' => ['dottedClosedHead', '{ card: { extra: { more: number } } }', '{"card":{"extra":{"more":1}}}'],
    'under a cast' => ['castClosedHead', '{ card: { can: boolean } }', '{"card":{"can":true}}'],
]);

it('writes the dotted keys a local may hold over a resource or an Inertia prop object, held or not, and into a model', function () {
    $user = User::create(['name' => 'Ada', 'email' => 'ada@example.com', 'password' => 'secret']);
    $sent = function (int $c) use ($user): array {
        $request = Request::create('/', 'GET', ['c' => $c]);

        return json_decode(inertiaPropsJson(new TopLevelKeysController()->walkedClosedHeads($request, $user), $request), true);
    };

    expect(pageData(TopLevelKeysController::class.'@walkedClosedHeads')['pageType'])->toBe('Inertia.SharedData & { '
        .'card: { can?: boolean } | { data: UserCardResource }, always: { b?: number } | { a: number }, '
        .'held: { can?: boolean } | { h: number }, either: { can?: boolean } | { data: UserCardResource }, '
        .'model: (User & { can?: boolean }) | { can?: boolean } | User }')
        ->and([$sent(1)['card'], $sent(1)['always'], $sent(1)['held'], $sent(1)['either'], $sent(1)['model']['can']])
        ->toBe([['can' => true], ['b' => 2], ['can' => true], ['can' => true], true])
        ->and([$sent(0)['card'], $sent(0)['always'], $sent(0)['held'], $sent(0)['either'], $sent(0)['model']['name']])
        ->toBe([$card = ['data' => ['id' => $user->id, 'name' => 'Ada']], ['a' => 1], ['h' => 1], $card, 'Ada']);
});

// A list or Collection is an array or an Arrayable, which Inertia opens; a JsonSerializable object is neither.
it('writes the dotted keys a local may hold into a list of resources, and over a JsonSerializable object', function () {
    $user = User::create(['name' => 'Ada', 'email' => 'ada@example.com', 'password' => 'secret']);
    $sent = function (int $c) use ($user): array {
        $request = Request::create('/', 'GET', ['c' => $c]);

        return json_decode(inertiaPropsJson(new TopLevelKeysController()->openedAndSerializedHeads($request, $user), $request), true);
    };
    $list = 'Record<number, { data: UserCardResource }> & { extra?: number } | { data: UserCardResource }[]';
    $card = ['data' => ['id' => $user->id, 'name' => 'Ada']];

    expect(pageData(TopLevelKeysController::class.'@openedAndSerializedHeads')['pageType'])->toBe('Inertia.SharedData & { '
        ."listed: {$list}, collected: {$list}, queried: {$list}, "
        .'amount: { extra?: number } | { amount: number }, made: { extra?: number } | { amount: number } }')
        ->and($sent(1))->toBe([
            'listed' => [$card, 'extra' => 1],
            'collected' => [$card, 'extra' => 1],
            'queried' => [$card, 'extra' => 1],
            'amount' => ['extra' => 1],
            'made' => ['extra' => 1],
        ])
        ->and($sent(0))->toBe(['listed' => [$card], 'collected' => [$card], 'queried' => [$card], 'amount' => ['amount' => 5], 'made' => ['amount' => 6]]);
});

// A head no dotted key writes under keeps its own value, null included.
it('keeps a head\'s null where the dotted keys a local may hold under it are not written', function () {
    $user = User::create(['name' => 'Ada', 'email' => 'ada@example.com', 'password' => 'secret']);
    $sent = function (int $c, int $k) use ($user): array {
        $request = Request::create('/', 'GET', ['c' => $c, 'k' => $k]);

        return json_decode(inertiaPropsJson(new TopLevelKeysController()->nullableHeads($request, $user), $request), true);
    };

    expect(pageData(TopLevelKeysController::class.'@nullableHeads')['pageType'])->toBe('Inertia.SharedData & { '
        .'card: { x?: number } | { data: UserCardResource } | null, '
        .'model: ((User | null) & { x?: number }) | { x?: number } | User | null, '
        .'array: { a: number; x?: number } | { x?: number } | null }')
        ->and([$sent(1, 1)['card'], $sent(1, 1)['model']['x'], $sent(1, 1)['array']])->toBe([['x' => 1], 1, ['a' => 1, 'x' => 1]])
        ->and($sent(1, 0))->toBe(['card' => ['x' => 1], 'model' => ['x' => 1], 'array' => ['x' => 1]])
        ->and([$sent(0, 1)['card'], $sent(0, 1)['model']['name'], $sent(0, 1)['array']])
        ->toBe([['data' => ['id' => $user->id, 'name' => 'Ada']], 'Ada', ['a' => 1]])
        ->and($sent(0, 0))->toBe(['card' => null, 'model' => null, 'array' => null]);
});

// TypeScript checks every key a signature covers against it (TS2411), a key the unpack nests included.
it('widens a signature that covers a dotted key\'s head with the head\'s type', function () {
    expect(pageData(TopLevelKeysController::class.'@signatureHead')['pageType'])
        ->toBe('Inertia.SharedData & { [key: `${string}_tag`]: string | undefined | { b: number }, x_tag: { b: number } }')
        ->and(inertiaPropsJson(new TopLevelKeysController()->signatureHead()))
        ->toBe('{"east_tag":"v","west_tag":"v","x_tag":{"b":1}}');
});

/** Seed an author and the one post Eloquent statics read, `First`, with a comment. */
function eloquentStaticsPost(): Post
{
    $user = User::create(['name' => 'Ada', 'email' => 'ada@example.com', 'password' => 'secret']);
    $post = Post::create(['title' => 'First', 'content' => 'Body', 'user_id' => $user->id]);
    Comment::create(['content' => 'alpha', 'post_id' => $post->id, 'user_id' => $user->id]);

    return $post;
}

// The test app's factory guesser names a class that does not exist, so the oracle builds the users from the factory.
it('reads a prop through an Eloquent static as the query it forwards to', function () {
    eloquentStaticsPost();
    $sent = inertiaProps(Inertia::render('Eloquent/Statics', [
        'findTitle' => Post::find(1)?->title,
        'failTitle' => Post::findOrFail(1)->title,
        'firstId' => Post::query()->pluck('id')->first(),
        'made' => UserFactory::new()->count(2)->make(),
        'queryTitle' => Post::query()->first()?->title,
        'whereFirst' => Post::where('id', 1)->first(),
        'found' => Post::find(1),
    ]));

    expect(pageData(EloquentStaticsController::class.'@show')['pageType'])->toBe('Inertia.SharedData & { '
        .'findTitle: string | null, failTitle: string, firstId: number | null, made: User[], '
        .'queryTitle: string | null, whereFirst: Post | null, found: Post | null }')
        ->and([$sent->findTitle, $sent->failTitle, $sent->firstId, $sent->queryTitle])->toBe(['First', 'First', 1, 'First'])
        ->and($sent->made)->toHaveCount(2)
        ->and([$sent->whereFirst->title, $sent->found->title])->toBe(['First', 'First']);
});

it('types a query chain from each step it takes before and after its terminal', function () {
    eloquentStaticsPost();
    $sent = inertiaProps(new EloquentStaticsController(new QueriedIdStats)->steps());

    expect(pageData(EloquentStaticsController::class.'@steps')['pageType'])->toBe('Inertia.SharedData & { '
        .'ordered: string | null, conditional: Post[], trashed: Post | null, titles: string[], lastTitle: string | null, '
        .'comments: Comment[], author: User | null, rows: Record<string, unknown>[], ids: number[], listed: Post[], '
        .'query: { pendingAttributes: Record<string, unknown> | never[] }, proxied: Post[], nullCallback: Post | null, '
        .'heldCallback: Post[] }')
        ->and([$sent->ordered, $sent->trashed->title, $sent->titles, $sent->lastTitle, $sent->ids])
        ->toBe(['First', 'First', ['First'], 'First', [1]])
        ->and([$sent->conditional[0]->title, $sent->comments[0]->content, $sent->author->name, $sent->rows[0]->title])
        ->toBe(['First', 'alpha', 'Ada', 'First'])
        ->and([$sent->listed[0]->title, $sent->query->pendingAttributes, $sent->proxied[0]->title, $sent->nullCallback->title])
        ->toBe(['First', [], 'First', 'First'])
        ->and($sent->heldCallback[0]->title)->toBe('First');
});

// A step no body proves or disproves hands the query on keeps the root model's reading; past a step, a branch that
// returns a count throws, so only the query arm is sent. Sent bare, the macro sends the count, so it stays `unknown`.
it('keeps the root model\'s reading past a user-defined step whose hand-back is unproven', function () {
    eloquentStaticsPost();
    $macros = new ReflectionProperty(Builder::class, 'macros');
    $saved = $macros->getValue();
    app()->register(QueryMacroServiceProvider::class, force: true);

    try {
        $type = pageData(EloquentStaticsController::class.'@unproven')['pageType'];
        $sent = inertiaProps(new EloquentStaticsController(new QueriedIdStats)->unproven());
    } finally {
        $macros->setValue(null, $saved);
    }

    expect($type)->toBe('Inertia.SharedData & { viaHelper: ScopedPost[], branched: Post[], branchedBare: unknown }')
        ->and([$sent->viaHelper[0]->title, $sent->branched[0]->title, $sent->branchedBare])->toBe(['First', 'First', 1]);
});

// A model's own method that lists posts or finds one hands that on, so a terminal or list step past it reads it.
it('types a terminal past a model\'s own method that returns a list or a model', function () {
    eloquentStaticsPost();
    $sent = inertiaProps(new EloquentStaticsController(new QueriedIdStats)->ownMethods());

    expect(pageData(EloquentStaticsController::class.'@ownMethods')['pageType'])->toBe('Inertia.SharedData & { '
        .'popularFirst: ListingPost | null, popularCount: number, popularAll: ListingPost[], typedFirst: ListingPost | null, '
        .'documentedFirst: ListingPost | null, newestCount: number, siblingsFirst: ListingPost | null, rowsViaFirst: ListingPost | null }')
        ->and([$sent->popularFirst->title, $sent->popularCount, $sent->popularAll[0]->title, $sent->typedFirst->title])
        ->toBe(['First', 1, 'First', 'First'])
        ->and([$sent->documentedFirst->title, $sent->newestCount, $sent->siblingsFirst->title, $sent->rowsViaFirst->title])
        ->toBe(['First', 1, 'First', 'First']);
});

// Arms naming a list and one model, or two models' lists, keep the root model's reading for a terminal past them.
it('keeps the root model\'s reading past a model\'s own method whose branches return different things', function () {
    eloquentStaticsPost();
    $sent = inertiaProps(new EloquentStaticsController(new QueriedIdStats)->joinedReturns());

    expect(pageData(EloquentStaticsController::class.'@joinedReturns')['pageType'])->toBe('Inertia.SharedData & { '
        .'eitherFirst: ListingPost | null, eitherCount: number, twoFirst: ListingPost | null, twoCount: number }')
        ->and([$sent->eitherFirst->title, $sent->eitherCount, $sent->twoFirst->title, $sent->twoCount])->toBe(['First', 1, 'First', 1]);
});

// Item-keeping steps keep the models, as dot() and undot() do, a list of lists counts, and a step that replaces the
// items ends the chain. Past a list of lists first() keeps the root model's reading, which the sent list won't match.
it('types terminals past collection steps that keep, list or replace the models', function () {
    eloquentStaticsPost();
    $sent = inertiaProps(new EloquentStaticsController(new QueriedIdStats)->collectionSteps());

    expect(pageData(EloquentStaticsController::class.'@collectionSteps')['pageType'])->toBe('Inertia.SharedData & { '
        .'shuffled: Post | null, merged: Post | null, concatenated: Post | null, lazyFirst: Post | null, lazyAll: Post[], '
        .'lazyCount: number, lazyByIdFirst: Post | null, cursorFiltered: Post | null, groupedCount: number, chunkedCount: number, '
        .'groupFirstCount: number, groupFirst: Post | null, mapped: unknown, keyedValues: Post[], dotted: Post | null, '
        .'dottedAll: Post[], undotted: Post | null }')
        ->and([$sent->shuffled->title, $sent->merged->title, $sent->concatenated->title, $sent->lazyFirst->title])
        ->toBe(['First', 'First', 'First', 'First'])
        ->and([$sent->lazyAll[0]->title, $sent->lazyCount, $sent->lazyByIdFirst->title, $sent->cursorFiltered->title])
        ->toBe(['First', 1, 'First', 'First'])
        ->and([$sent->groupedCount, $sent->chunkedCount, $sent->groupFirstCount, $sent->groupFirst[0]->title])
        ->toBe([1, 1, 1, 'First'])
        ->and([$sent->mapped, $sent->keyedValues[0]->title])->toBe(['First', 'First'])
        ->and([$sent->dotted->title, $sent->dottedAll[0]->title, $sent->undotted->title])->toBe(['First', 'First', 'First']);
});

// A step the engine cannot read is presumed to hand the query on only for terminals every model-rooted chain was typed
// by; a column the step's real query reads may be another model's, as the integer content sent here is.
it('leaves a column past an unread step unknown', function () {
    eloquentStaticsPost();
    $sent = inertiaProps(new EloquentStaticsController(new QueriedIdStats)->opaqueColumns());

    expect(pageData(EloquentStaticsController::class.'@opaqueColumns')['pageType'])
        ->toBe('Inertia.SharedData & { contents: unknown, content: unknown }')
        ->and([$sent->contents, $sent->content])->toBe([[0], 0]);
});

// Builder::__call() runs a local macro a global scope's extend() adds before it would throw, so such a call, and one a
// builder a constructor picks answers, keeps the root model's reading.
it('keeps the root model\'s reading past a call a local macro or a runtime builder answers', function () {
    eloquentStaticsPost();
    $sent = inertiaProps(new EloquentStaticsController(new QueriedIdStats)->localMacros());

    expect(pageData(EloquentStaticsController::class.'@localMacros')['pageType'])->toBe('Inertia.SharedData & { '
        .'archived: ArchivingPost[], archivedFirst: ArchivingPost | null, constructed: ConstructedBuilderPost[] }')
        ->and([$sent->archived[0]->title, $sent->archivedFirst->title, $sent->constructed[0]->title])->toBe(['First', 'First', 'First']);
});

it('types a chain past a custom builder\'s typed methods, a relation\'s scope and a relation\'s base-query step', function () {
    $post = eloquentStaticsPost();
    $sent = inertiaProps(new EloquentStaticsController(new QueriedIdStats)->customSteps());

    expect(pageData(EloquentStaticsController::class.'@customSteps')['pageType'])->toBe('Inertia.SharedData & { '
        .'published: BuiltPost[], withContent: BuiltPost | null, scopedComments: ScopedComment[], listedComments: Comment[] }')
        ->and([$sent->published[0]->title, $sent->withContent->title, $sent->scopedComments[0]->content])
        ->toBe(['First', 'First', 'alpha'])
        ->and($sent->listedComments[0]->post_id)->toBe($post->id);
});

// A base query's rows are plain objects of the selected columns, which no model casts, in each paginator alike.
it('types a base query\'s paginator over its rows', function () {
    eloquentStaticsPost();
    $sent = inertiaProps(new EloquentStaticsController(new QueriedIdStats)->basePages());

    expect(pageData(EloquentStaticsController::class.'@basePages')['pageType'])->toBe('Inertia.SharedData & { '
        .'paged: LengthAwarePaginator<Record<string, unknown>>, simple: SimplePaginator<Record<string, unknown>>, '
        .'cursor: CursorPaginator<Record<string, unknown>>, comments: LengthAwarePaginator<Record<string, unknown>> }')
        ->and([$sent->paged->data[0]->title, $sent->simple->data[0]->title, $sent->cursor->data[0]->title])
        ->toBe(['First', 'First', 'First'])
        ->and($sent->comments->data[0]->content)->toBe('alpha');
});

// Scout's search() returns a builder Eloquent does not define, read as the model its terminals return.
it('types a terminal on a builder a model\'s own static returns that Eloquent does not define', function () {
    eloquentStaticsPost();
    $sent = inertiaProps(new EloquentStaticsController(new QueriedIdStats)->searched());

    expect(pageData(EloquentStaticsController::class.'@searched')['pageType'])->toBe('Inertia.SharedData & { '
        .'rows: SearchedPost[], filtered: SearchedPost[], paged: LengthAwarePaginator<SearchedPost>, first: SearchedPost | null }')
        ->and([$sent->rows[0]->title, $sent->filtered[0]->title, $sent->paged->data[0]->title, $sent->first->title])
        ->toBe(['First', 'First', 'First', 'First']);
});

// A model's own static named like a terminal runs as declared; a step past a find() of a variable key reads where a
// model and a list of it answer alike.
it('reads a model\'s own static as declared, and a step past a find() a variable keys', function () {
    eloquentStaticsPost();
    $sent = inertiaProps(new EloquentStaticsController(new QueriedIdStats)->ownStatics());

    expect(pageData(EloquentStaticsController::class.'@ownStatics')['pageType'])
        ->toBe('Inertia.SharedData & { cursor: number, value: string, queried: string | null, firstFound: Post | null }')
        ->and([$sent->cursor, $sent->value, $sent->queried, $sent->firstFound->title])->toBe([7, 'own-title', 'First', 'First']);
});

// R8: make() and create() build a list once count(), times() or a number passed to factory() sets a count; a count no
// literal spells may build either.
it('publishes a factory build as a list once a count is set, else as one model', function () {
    $type = pageData(EloquentStaticsController::class.'@factories')['pageType'];
    Factory::guessFactoryNamesUsing(fn (string $model): string => 'Workbench\\Database\\Factories\\'.class_basename($model).'Factory');
    $sent = inertiaProps(new EloquentStaticsController(new QueriedIdStats)->factories());

    expect($type)->toBe('Inertia.SharedData & { '
        .'one: User, counted: User[], timed: User[], argued: User[], cleared: User, single: User, firstMade: User | null, '
        .'either: User | User[], eitherFirst: User | null }')
        ->and($sent->one->name)->toBe('One')
        ->and([count($sent->counted), count($sent->timed), count($sent->argued), count($sent->either)])->toBe([2, 2, 2, 2])
        ->and([$sent->cleared, $sent->single, $sent->firstMade, $sent->eitherFirst])->each->toHaveProperty('email');
});

// A controller's Conditionable::when() returns the callback's value or the controller, never the MissingValue a
// resource's when() returns, so Inertia always sends a resource built around it.
it('publishes a resource prop built around a controller\'s Conditionable::when() as required', function () {
    expect(pageData(ConditionableWrapController::class.'@show')['pageType'])->toBe('Inertia.SharedData & { '
        .'made: { data: UserResource }, built: { data: UserResource }, listed: AnonymousResourceCollection<UserResource> }');
});

// A key naming a model the registered set leaves out publishes `unknown` whole, so a ternary's `null` arm or a
// collection guess never stands in for the user Laravel sends.
it('keeps a page key whose finder names a model the registered set leaves out', function () {
    PublishedModelRegistry::register([Post::class, Comment::class]);

    expect(pageData(UnpublishedFinderController::class.'@show')['pageType'])->toBe('Inertia.SharedData & { '
        .'found: unknown, collected: (UserCollection & ResourcePagination) | JsonResourcePaginator<never> }');
});

// Every body reads the chain alike, the resolved resource's own interface too, so the page restates none of its keys.
it('reads a query chain past its builder in a resolved resource, a helper and a collaborator alike', function () {
    $post = eloquentStaticsPost();
    $controller = new EloquentStaticsController(new QueriedIdStats);

    expect(pageData(EloquentStaticsController::class.'@resolvedCard')['pageType'])
        ->toBe('Inertia.SharedData & { card: QueriedIdCardResource }')
        ->and(pageData(EloquentStaticsController::class.'@helperMeta')['pageType'])
        ->toBe('Inertia.SharedData & { meta: { firstId: number | null } }')
        ->and(pageData(EloquentStaticsController::class.'@collaboratorStats')['pageType'])
        ->toBe('Inertia.SharedData & { stats: { firstId: number | null } }')
        ->and(inertiaProps($controller->resolvedCard($post))->card->firstId)->toBe(1)
        ->and(inertiaProps($controller->helperMeta())->meta->firstId)->toBe(1)
        ->and(inertiaProps($controller->collaboratorStats())->stats->firstId)->toBe(1);
});

/** Configure an `admin` guard beside the default, sign a user in on the default one, and bind a request reading it. */
function signInOnDefaultGuard(): User
{
    config()->set('auth.guards.admin', ['driver' => 'session', 'provider' => 'users']);
    $user = User::create(['name' => 'Ada', 'email' => 'ada@example.com', 'password' => 'secret']);
    Auth::setUser($user);
    // Rebinding the request sets its user resolver to the auth guard's, as a request through the kernel has it.
    app()->instance('request', Request::create('/'));

    return $user;
}

it('reads the signed-in user through each spelling Laravel offers', function () {
    signInOnDefaultGuard();
    $sent = inertiaProps(new SignedInUserController()->show(request()));

    expect(pageData(SignedInUserController::class.'@show')['pageType'])->toBe('Inertia.SharedData & { '
        .'helper: string | null, facade: string | null, request: string | null, user: User | null, '
        .'injected: string | null, named: unknown }')
        ->and([$sent->helper, $sent->facade, $sent->request, $sent->user->name, $sent->injected, $sent->named])
        ->toBe(['Ada', 'ada@example.com', 'Ada', 'Ada', 'Ada', null]);
});

it('sends null for each spelling of the signed-in user to a guest', function () {
    config()->set('auth.guards.admin', ['driver' => 'session', 'provider' => 'users']);
    app()->instance('request', Request::create('/'));

    expect((array) inertiaProps(new SignedInUserController()->show(request())))
        ->toBe(['helper' => null, 'facade' => null, 'request' => null, 'user' => null, 'injected' => null, 'named' => null]);
});

// A guest's `->name` reads a property of null, which Laravel throws on, so nothing is sent.
it('reads past the signed-in user without a nullsafe call, through a relation, and through the default guard', function () {
    $user = signInOnDefaultGuard();
    Post::create(['title' => 'First', 'content' => 'Body', 'user_id' => $user->id]);
    $sent = inertiaProps(new SignedInUserController()->steps());
    Auth::forgetUser();

    expect(pageData(SignedInUserController::class.'@steps')['pageType'])->toBe('Inertia.SharedData & { '
        .'helper: string, facade: string, request: string, posts: number, maybePosts: number | null, '
        .'guard: string | null, helperGuard: string | null, namedGuard: unknown, namedRequest: unknown }')
        ->and((array) $sent)->toBe([
            'helper' => 'Ada', 'facade' => 'ada@example.com', 'request' => 'Ada', 'posts' => 1, 'maybePosts' => 1,
            'guard' => 'Ada', 'helperGuard' => 'Ada', 'namedGuard' => null, 'namedRequest' => null,
        ])
        ->and(fn () => new SignedInUserController()->steps())->toThrow(ErrorException::class);
});

it('reads the signed-in user alike in shared data and in an API resource', function () {
    $user = signInOnDefaultGuard();
    $post = Post::create(['title' => 'First', 'content' => 'Body', 'user_id' => $user->id]);
    Inertia::share(new MiddlewareWithSignedInUser()->share(request()));
    $shared = inertiaProps(Inertia::render('Shared', []));

    expect(sharedProps(MiddlewareWithSignedInUser::class))
        ->toBe(['helper' => 'string | null', 'facade' => 'string | null', 'request' => 'string | null', 'user' => 'User | null'])
        ->and(resourceProps(SignedInViewerResource::class))
        ->toBe(['id' => 'number', 'helper' => 'string | null', 'facade' => 'string | null', 'request' => 'string | null'])
        ->and([$shared->helper, $shared->facade, $shared->request, $shared->user->name])->toBe(['Ada', 'ada@example.com', 'Ada', 'Ada'])
        ->and((array) sentAsJson(new SignedInViewerResource($post)->resolve(request())))
        ->toBe(['id' => $post->id, 'helper' => 'Ada', 'facade' => 'ada@example.com', 'request' => 'Ada']);
});

/** Sign a user of the given model in on an `admin` guard over it, made the default as `auth:admin` makes it. */
function signInThroughRouteGuard(string $model): stdClass
{
    config()->set('auth.guards.admin', ['driver' => 'session', 'provider' => 'admins']);
    config()->set('auth.providers.admins', ['driver' => 'eloquent', 'model' => $model]);
    $type = pageData(SignedInUserController::class.'@routeGuard')['pageType'];
    Auth::guard('admin')->setUser($model::create(['name' => 'Ada', 'email' => 'ada@example.com', 'password' => 'secret']));
    Auth::shouldUse('admin');
    app()->instance('request', Request::create('/'));

    return (object) ['type' => $type, 'sent' => inertiaProps(new SignedInUserController()->routeGuard())];
}

// A route's `auth:admin` middleware makes the admin guard the default, so its model's user is the one sent.
it('declines the signed-in user where another guard names another model, which a route may sign in', function () {
    $page = signInThroughRouteGuard(NameLengthMember::class);

    expect($page->type)
        ->toBe('Inertia.SharedData & { helper: unknown, facade: unknown, request: unknown, guard: unknown, user: unknown }')
        ->and([$page->sent->helper, $page->sent->facade, $page->sent->request, $page->sent->guard, $page->sent->user->name])
        ->toBe([3, 3, 3, 3, 3]);
});

it('reads the signed-in user where every guard names the one model', function () {
    $page = signInThroughRouteGuard(User::class);

    expect($page->type)->toBe('Inertia.SharedData & { '
        .'helper: string | null, facade: string | null, request: string | null, guard: string | null, user: User | null }')
        ->and([$page->sent->helper, $page->sent->facade, $page->sent->request, $page->sent->guard, $page->sent->user->name])
        ->toBe(['Ada', 'Ada', 'Ada', 'Ada', 'Ada']);
});

/** Seed a post by Ada, who wrote it alone, with one comment, and return it as a route binding reads it. */
function seedLoadedPost(): Post
{
    $author = User::create(['name' => 'Ada', 'email' => 'ada@example.com', 'password' => 'secret']);
    $post = Post::create(['title' => 'First', 'content' => 'Body', 'user_id' => $author->id]);
    Comment::create(['content' => 'alpha', 'post_id' => $post->id, 'user_id' => $author->id]);

    return Post::query()->findOrFail($post->id);
}

it('publishes the relations load() and loadMissing() add', function (string $action, string $type, Closure $read, mixed $sent) {
    $loaded = inertiaProps(new LoadedRelationsController()->{$action}(seedLoadedPost()))->loaded;

    expect(pageData(LoadedRelationsController::class.'@'.$action)['pageType'])->toBe('Inertia.SharedData & '.$type)
        ->and($read($loaded))->toBe($sent);
})->with([
    'one' => ['one', '{ loaded: Post & { author: User } }', fn (stdClass $loaded) => $loaded->author->name, 'Ada'],
    'a list' => [
        'many',
        '{ loaded: Post & { author: User; comments: Comment[] } }',
        fn (stdClass $loaded) => [$loaded->author->name, $loaded->comments[0]->content],
        ['Ada', 'alpha'],
    ],
    'a nested path' => [
        'nested',
        '{ loaded: Post & { author: User & { posts: Post[] } } }',
        fn (stdClass $loaded) => [$loaded->author->name, $loaded->author->posts[0]->title],
        ['Ada', 'First'],
    ],
    'a constraint' => [
        'constrained',
        '{ loaded: Post & { author: User } }',
        fn (stdClass $loaded) => [$loaded->author->name, $loaded->author->posts_count],
        ['Ada', 1],
    ],
    'columns' => [
        'columns',
        "{ loaded: Post & { author: Pick<User, 'id' | 'name'> } }",
        fn (stdClass $loaded) => array_keys((array) $loaded->author),
        ['id', 'name'],
    ],
    'loadMissing' => ['missing', '{ loaded: Post & { author: User } }', fn (stdClass $loaded) => $loaded->author->name, 'Ada'],
    'a camel-cased relation' => [
        'camel',
        '{ loaded: Post & { category_rel: Category | null } }',
        fn (stdClass $loaded) => [property_exists($loaded, 'category_rel'), $loaded->category_rel],
        [true, null],
    ],
    'a constraint that may filter a to-one row out' => [
        'filtered',
        '{ loaded: Post & { author: User | null } }',
        fn (stdClass $loaded) => [property_exists($loaded, 'author'), $loaded->author],
        [true, null],
    ],
    // A closure that selects columns may leave any key out, so its relation stays unclaimed, as before.
    'a list constraint beside a closure that selects' => [
        'listed',
        '{ loaded: Post & { comments: Comment[] } }',
        fn (stdClass $loaded) => [$loaded->comments[0]->content, array_keys((array) $loaded->author)],
        ['alpha', ['id', 'email']],
    ],
    'several string arguments' => [
        'variadic',
        '{ loaded: Post & { author: User; comments: Comment[] } }',
        fn (stdClass $loaded) => [$loaded->author->name, $loaded->comments[0]->content],
        ['Ada', 'alpha'],
    ],
    'a nested array with columns' => [
        'nestedArray',
        "{ loaded: Post & { author: User & { posts: Pick<Post, 'id' | 'user_id' | 'title'>[] } } }",
        fn (stdClass $loaded) => array_keys((array) $loaded->author->posts[0]),
        ['id', 'user_id', 'title'],
    ],
    'columns under a dotted path' => [
        'nestedColumns',
        "{ loaded: Post & { author: Pick<User, 'id' | 'name'> & { posts: Post[] } } }",
        fn (stdClass $loaded) => [array_keys((array) $loaded->author), $loaded->author->posts[0]->title],
        [['id', 'name', 'posts'], 'First'],
    ],
    // Without the comment's `user_id`, BelongsTo matches no user, so each comment's `user` is sent as null.
    'a to-one under columns that leave out its key' => [
        'pickedParent',
        "{ loaded: Post & { comments: (Pick<Comment, 'id' | 'post_id' | 'content'> & { user: User | null })[] } }",
        fn (stdClass $loaded) => [$loaded->comments[0]->content, $loaded->comments[0]->user],
        ['alpha', null],
    ],
    'a to-one under columns that keep its key' => [
        'pickedParentKey',
        "{ loaded: Post & { comments: (Pick<Comment, 'id' | 'post_id' | 'user_id' | 'content'> & { user: User })[] } }",
        fn (stdClass $loaded) => $loaded->comments[0]->user->name,
        'Ada',
    ],
    'a column the related model hides' => [
        'hiddenColumn',
        "{ loaded: Post & { author: Pick<User, 'id'> } }",
        fn (stdClass $loaded) => array_keys((array) $loaded->author),
        ['id'],
    ],
    'loadMissing() in lowercase' => ['lowercased', '{ loaded: Post & { author: User } }', fn (stdClass $loaded) => $loaded->author->name, 'Ada'],
]);

// A key held in a local is not read, and loadCount() keeps the model's own type; both admit the keys they add.
it('publishes the relations load() adds on a found, queried or signed-in model, and keeps the rest', function () {
    $post = seedLoadedPost();
    Auth::setUser($post->author);
    $sent = inertiaProps(new LoadedRelationsController()->receivers($post));
    Auth::forgetUser();

    expect(pageData(LoadedRelationsController::class.'@receivers')['pageType'])->toBe('Inertia.SharedData & { '
        .'found: Post & { author: User } | null, queried: Post & { comments: Comment[] }, '
        .'viewer: User & { posts: Post[] } | null, held: Post, counted: Post }')
        ->and([$sent->found->author->name, $sent->queried->comments[0]->content, $sent->viewer->posts[0]->title])
        ->toBe(['Ada', 'alpha', 'First'])
        ->and([$sent->held->author->name, $sent->counted->comments_count])->toBe(['Ada', 1]);
});

it('publishes the relations load() and loadMissing() add to each model of an Eloquent collection', function () {
    $sent = inertiaProps(new LoadedRelationsController()->collections(seedLoadedPost()));
    $page = pageData(LoadedRelationsController::class.'@collections');

    expect($page['pageType'])
        ->toBe('Inertia.SharedData & { posts: (Post & { author: User })[], comments: (Comment & { user: User })[] }')
        ->and($page['classFqcns'])->toBe([Post::class, User::class, Comment::class])
        ->and([$sent->posts[0]->author->name, $sent->comments[0]->user->name])->toBe(['Ada', 'Ada']);
});

// Each step hides from the analysis, or from toArray(), what it did to the relation, so it keeps the model's own type.
it('keeps the model\'s type where a chain step narrows or hides what load() and loadMissing() then send', function () {
    $sent = inertiaProps(new LoadedRelationsController()->chained(seedLoadedPost()));

    expect(pageData(LoadedRelationsController::class.'@chained')['pageType'])->toBe('Inertia.SharedData & { '
        .'whenWith: Post | null, withWhereHas: Post | null, hiddenFirst: Post & { comments: Comment[] } }')
        ->and([array_keys((array) $sent->whenWith->author), array_keys((array) $sent->withWhereHas->author)])->toBe([['id'], ['id']])
        ->and([property_exists($sent->hiddenFirst, 'author'), $sent->hiddenFirst->comments[0]->content])->toBe([false, 'alpha']);
});

// fresh() with relations eager loads as with() does, and setRelation() sets one: only a bare fresh() reads through.
it('reads loadMissing() only past a fresh() that loads nothing, and keeps the model\'s type after setRelation()', function () {
    $sent = inertiaProps(new LoadedRelationsController()->refetched(seedLoadedPost()));

    expect(pageData(LoadedRelationsController::class.'@refetched')['pageType'])->toBe('Inertia.SharedData & { '
        .'freshWith: Post | null, freshArray: Post | null, freshPlain: Post & { author: User } | null, setRelationNull: Post }')
        ->and([array_keys((array) $sent->freshWith->author), array_keys((array) $sent->freshArray->author)])->toBe([['id'], ['id']])
        ->and([$sent->freshPlain->author->name, $sent->setRelationNull->author])->toBe(['Ada', null]);
});

// A helper of the controller's own named user() is no guard: what it eager loaded stays loaded for loadMissing().
it('keeps the model\'s type for loadMissing() on a user a helper of the application\'s own fetches', function () {
    $request = bindRequestUser(seedLoadedPost()->author);
    $sent = inertiaProps(new LoadedRelationsController()->helperUser($request), $request);

    expect(pageData(LoadedRelationsController::class.'@helperUser')['pageType'])
        ->toBe('Inertia.SharedData & { viewer: User | null, requested: User & { posts: Post[] } | null }')
        ->and([array_keys((array) $sent->viewer->posts[0]), $sent->requested->posts[0]->title])->toBe([['id', 'user_id'], 'First']);
});

it('aliases the same-named models two loaded relations name', function () {
    app(Router::class)->get('/loaded/{handover}', [LoadedRelationsController::class, 'sameNamed']);
    $sender = User::create(['name' => 'Ada', 'email' => 'ada@example.com', 'password' => 'secret']);
    $receiver = CrmUser::create(['name' => 'Grace', 'email' => 'grace@example.com']);
    $handover = Handover::create(['sender_id' => $sender->id, 'receiver_id' => $receiver->id]);
    $transformer = new RouteTransformer(LoadedRelationsController::class);
    $sent = inertiaProps(new LoadedRelationsController()->sameNamed($handover))->loaded;

    expect(array_column($transformer->actions, 'pageType', 'originalMethodName'))->toBe(['sameNamed' => 'Inertia.SharedData & '
        .'{ loaded: Handover & { sender: WorkbenchUser | null; receiver: CrmUser | null } }'])
        ->and($transformer->typeImports)->toBe([
            '../../../../../../workbench/app/models' => ['Handover', 'User as WorkbenchUser'],
            '../../../../../../workbench/crm/models' => ['User as CrmUser'],
        ])
        ->and([$sent->sender->name, $sent->receiver->name])->toBe(['Ada', 'Grace']);
});

/** Seed one post with no comment, which PostResource would read through a CommentResource that throws on it. */
function paginatedPost(): Post
{
    $user = User::create(['name' => 'Ada', 'email' => 'ada@example.com', 'password' => 'secret']);

    return Post::create(['title' => 'First', 'content' => 'Body', 'user_id' => $user->id]);
}

it('reads a paginator\'s kind from a builder variable, a helper or a service', function () {
    paginatedPost();
    $sent = inertiaProps(new PaginatorSourcesController(new PostPages)->index());

    expect(pageData(PaginatorSourcesController::class.'@index')['pageType'])->toBe('Inertia.SharedData & { '
        .'fromVariable: JsonResourcePaginator<PostResource>, fromHelper: JsonResourcePaginator<PostResource>, '
        .'fromService: JsonResourcePaginator<PostResource> }')
        ->and([$sent->fromVariable, $sent->fromHelper, $sent->fromService])->each->toHaveProperties(['data', 'links', 'meta'])
        ->and([$sent->fromVariable->meta->total, $sent->fromService->data[0]->title])->toBe([1, 'First']);
});

// A paginator's own setters hand back the same paginator, which a contract the resolver reads it by may not declare.
it('reads each paginator kind, and its kind past the paginator\'s own steps', function () {
    paginatedPost();
    $sent = inertiaProps(new PaginatorSourcesController(new PostPages)->kinds());

    expect(pageData(PaginatorSourcesController::class.'@kinds')['pageType'])->toBe('Inertia.SharedData & { '
        .'simpleVariable: JsonResourceSimplePaginator<PostResource>, cursorVariable: JsonResourceCursorPaginator<PostResource>, '
        .'simpleService: JsonResourceSimplePaginator<PostResource>, cursorService: JsonResourceCursorPaginator<PostResource>, '
        .'steppedVariable: JsonResourcePaginator<PostResource>, steppedService: JsonResourcePaginator<PostResource> }')
        ->and((array) $sent)->each->toHaveProperties(['data', 'links', 'meta'])
        ->and([$sent->simpleVariable->meta->per_page, $sent->cursorService->meta->next_cursor, $sent->steppedService->meta->total])
        ->toBe([15, null, 1]);
});

// A setter keeps the paginator and its items; through() maps them, as the call its callable names.
it('types a paginator past its own steps as the same paginator', function () {
    paginatedPost();
    $sent = inertiaProps(new PaginatorSourcesController(new PostPages)->steps());

    expect(pageData(PaginatorSourcesController::class.'@steps')['pageType'])->toBe('Inertia.SharedData & { '
        .'withQueryString: LengthAwarePaginator<Post>, onEachSide: LengthAwarePaginator<Post>, fragment: SimplePaginator<Post>, '
        .'base: CursorPaginator<Record<string, unknown>>, titles: LengthAwarePaginator<string>, unread: LengthAwarePaginator<string> }')
        ->and([$sent->withQueryString->data[0]->title, $sent->onEachSide->total, $sent->fragment->data[0]->title])
        ->toBe(['First', 1, 'First'])
        ->and([$sent->fragment->next_page_url, $sent->base->data[0]->title, $sent->titles->data, $sent->unread->data])
        ->toBe([null, 'First', ['First'], ['First']]);
});

// Nothing filters a response's `with()` keys, so a value the when() family leaves out is sent as `[]`.
it('publishes a with() key the when() family may leave out as always sent, with the [] it is sent as', function () {
    $author = User::create(['name' => 'Ada', 'email' => 'ada@example.com', 'password' => 'secret']);
    $post = Post::create(['title' => 'First', 'content' => 'Body', 'user_id' => $author->id, 'visibility' => Visibility::Public])->fresh();
    $sent = fn (string $query): array => json_decode((string) json_encode(
        inertiaProps(new ResourceExtrasController()->conditional($post), Request::create('/'.$query)),
    ), true);

    $with = 'flag: number | never[]; visibility: AsEnum<typeof Visibility> | never[]; hidden: string | never[]; '
        .'fallback: number | string; author: User | never[]; category: number | never[]; nested: { inner: { n: number } | never[] }';

    expect(pageData(ResourceExtrasController::class.'@conditional')['pageType'])->toBe('Inertia.SharedData & { '
        ."card: { data: ConditionalWithResource; {$with} }, added: { data: ConditionalWithResource; {$with}; extra: number } }")
        ->and(array_keys($sent('')['card']))->toBe(['data', 'flag', 'visibility', 'hidden', 'fallback', 'author', 'category', 'nested'])
        ->and($sent('')['card'])->toMatchArray(['flag' => [], 'visibility' => [], 'hidden' => 'hidden', 'fallback' => 'none'])
        ->and($sent('')['card'])->toMatchArray(['author' => [], 'category' => [], 'nested' => ['inner' => []]])
        ->and($sent('?shown=1')['card'])->toMatchArray(['flag' => 1, 'hidden' => [], 'fallback' => 1, 'nested' => ['inner' => ['n' => 2]]])
        ->and([$sent('?shown=1')['card']['visibility']['name'], $sent('')['added']['flag'], $sent('')['added']['extra']])
        ->toBe([Visibility::Public->name, [], 1]);
});

// A resource a `with()` key holds publishes its own type, whose kept map admits the `[]` a null enum sends.
it('publishes a resource a with() key holds as its own type', function () {
    $author = User::create(['name' => 'Ada', 'email' => 'ada@example.com', 'password' => 'secret']);
    $post = Post::create(['title' => 'First', 'content' => 'Body', 'user_id' => $author->id])->fresh();
    $sent = json_decode((string) json_encode(inertiaProps(new ResourceExtrasController()->held($post))), true);

    expect(pageData(ResourceExtrasController::class.'@held')['pageType'])->toBe('Inertia.SharedData & { card: { '
        .'data: HeldResourceWithResource; item: PostVisibilitiesResource; resolved: PostVisibilitiesResource; '
        .'kept: (AsEnum<typeof Visibility> | never[])[] } }')
        ->and(resourceProps(PostVisibilitiesResource::class))
        ->toBe(['visibility' => 'AsEnum<typeof Visibility> | null', 'visibilities' => '(AsEnum<typeof Visibility> | never[])[]'])
        ->and($sent['card'])->toBe([
            'data' => ['id' => $post->id],
            'item' => ['visibility' => null, 'visibilities' => [[]]],
            'resolved' => ['visibility' => null, 'visibilities' => [[]]],
            'kept' => [[]],
        ]);
});

// Nothing filters a response's `with()` keys, so a MergeValue there is sent whole, under a positional key.
it('publishes no key a merge() or mergeWhen() in a with() would merge', function () {
    $author = User::create(['name' => 'Ada', 'email' => 'ada@example.com', 'password' => 'secret']);
    $post = Post::create(['title' => 'First', 'content' => 'Body', 'user_id' => $author->id])->fresh();
    $sent = fn (string $query): array => json_decode((string) json_encode(
        inertiaProps(new ResourceExtrasController()->merged($post), Request::create('/'.$query)),
    ), true);

    expect(pageData(ResourceExtrasController::class.'@merged')['pageType'])->toBe('Inertia.SharedData & { '
        .'merge: { data: MergingWithResource; a: number; listed: unknown[] }, '
        .'mergeAdded: { data: MergingWithResource; a: number; listed: unknown[]; extra: number } }')
        ->and($sent('?shown=1')['merge'])->toBe([
            'data' => ['id' => $post->id], 'a' => 1, 0 => ['data' => ['b' => 2]], 1 => ['data' => ['m' => 3]],
            'listed' => [['data' => ['n' => 4]]],
        ])
        ->and($sent('')['mergeAdded'])->toBe([
            'data' => ['id' => $post->id], 'a' => 1, 0 => [], 1 => ['data' => ['m' => 3]], 'listed' => [['data' => ['n' => 4]]],
            'extra' => 1,
        ]);
});

// json_encode() writes a callable or an Inertia prop object as `{}`, and Inertia decodes the response's `{}` as `[]`.
it('publishes a callable or an Inertia prop object a with() or additional() key holds as the [] it is sent as', function () {
    $author = User::create(['name' => 'Ada', 'email' => 'ada@example.com', 'password' => 'secret']);
    $post = Post::create(['title' => 'First', 'content' => 'Body', 'user_id' => $author->id])->fresh();
    $sent = fn (string $query): array => json_decode(
        inertiaPropsJson(new ResourceExtrasController()->callables($post), Request::create('/'.$query)),
        true,
    );

    expect(pageData(ResourceExtrasController::class.'@callables')['pageType'])->toBe('Inertia.SharedData & { card: { '
        .'data: CallableWithResource; cb: never[]; prop: never[]; either: number | string | never[]; '
        .'helper: { cb: never[]; n: number }; listed: (never[] | number)[]; mapped: (number | never[])[]; written: never[] }, '
        .'added: { data: UserCardResource; cb: never[]; prop: never[]; either: number | string | never[]; '
        .'listed: (never[] | number)[] } }')
        ->and($sent(''))->toBe([
            'card' => [
                'data' => ['id' => $post->id], 'cb' => [], 'prop' => [], 'either' => 'x', 'helper' => ['cb' => [], 'n' => 6],
                'listed' => [[], 8], 'mapped' => [[]], 'written' => [],
            ],
            'added' => ['data' => ['id' => $author->id, 'name' => 'Ada'], 'cb' => [], 'prop' => [], 'either' => [], 'listed' => [[], 8]],
        ])
        ->and($sent('?shown=1')['card']['either'])->toBe([]);
});

// A declared class the paginator kinds share leaves the kind to the type, and a declared union outranks the body.
it('reads a paginator\'s kind from a declared class only where the class decides it', function () {
    paginatedPost();
    $sent = inertiaProps(new PaginatorSourcesController(new PostPages)->declared());

    expect(pageData(PaginatorSourcesController::class.'@declared')['pageType'])->toBe('Inertia.SharedData & { '
        .'contract: AnonymousResourceCollection<PostResource>, abstract: AnonymousResourceCollection<PostResource>, '
        .'either: AnonymousResourceCollection<PostResource> | JsonResourcePaginator<PostResource>, fragment: unknown }')
        ->and([$sent->contract, $sent->abstract, $sent->either])->each->toHaveProperties(['data', 'links', 'meta'])
        ->and($sent->fragment)->toBeNull();
});

// A ternary of two props alike but for a case value one writes publishes one arm once the case value goes (GH-166).
it('publishes once a prop\'s arm a case value\'s absorbing made alike another', function () {
    expect(pageData(AlikeArmsController::class.'@show')['pageType'] ?? null)
        ->toBe('Inertia.SharedData & { lst: StatusType[], obj: { s: StatusType } }');
});

// Each render's page type leaves out a case value its enum's alias admits and an empty list beside a list (GH-166).
it('publishes no case value beside its enum\'s alias and no empty list beside a list on a page', function () {
    expect(pageData(InertiaRedundantArmsController::class.'@show')['pageType'] ?? null)->toBe('Inertia.SharedData & { '
        .'priorities: (PriorityType | null)[], status: StatusType, status_or_draft?: StatusType }');
});

// GH-160: each arm of a page prop publishes as it does alone, a wrap as its own `AsEnum`, two same-named wraps apart.
it('spells each wrap of a page prop where it is read, beside a case, another wrap or a collection', function () {
    expect(pageData(InertiaEnumResourceController::class.'@mixes')['pageType'])->toBe('Inertia.SharedData & { '
        .'wrap_or_other_case: AsEnum<typeof Role> | StatusType, '
        .'wrap_or_nested_nullable_case: AsEnum<typeof Status> | StatusType | null, '
        .'three_wraps: AsEnum<typeof Role> | AsEnum<typeof Status> | AsEnum<typeof Visibility>, '
        .'same_named_wraps: AsEnum<typeof Status> | AsEnum<typeof Status>, '
        .'collection_or_case: { data: AsEnum<typeof Status>[] } | StatusType, '
        .'nested_two_wraps: { x: AsEnum<typeof Visibility> | never[] | AsEnum<typeof Status> } }');
});

// GH-108: a resource's body resolve() returns for a page keeps its map()s as Collections, which no filter() enters, so
// each wrap in a row prints its own `AsEnum`, beside the `[]` a wrap of a null enum sends.
it('spells each wrap in a kept map of a resource a page resolves', function () {
    $analysis = resolve(AstEngine::class)->analyzeMethod(KeptMapWrapsResource::class, reading: Reading::InertiaFiltered);

    expect(array_column($analysis->properties, 'type', 'name'))->toBe([
        'mixed' => '(AsEnum<typeof Role> | never[] | StatusType)[]',
        'pair' => '(AsEnum<typeof Role> | never[] | AsEnum<typeof Status>)[][]',
    ])
        ->and($analysis->wrapConstFqcns('pair'))->toBe([Role::class, Status::class]);
});

/** Props a page delegates, one key filled by a default. */
class PageClaimsBuilder
{
    /** @return array<string, mixed> */
    public function build(): array
    {
        $sort = ['name' => 'a'];
        $sort['dir'] ??= 'asc';

        return $sort;
    }
}

/** Pages that each name an import of their own beside one they share, the first by the name of a status code. */
class PageImportsController
{
    /** Renders both pages. */
    public function show(Request $request): Response
    {
        if ($request->boolean('x')) {
            return Inertia::render('404', ['status' => EnumResource::make(Status::Draft), 'role' => Role::Admin, ...$this->first()]);
        }

        return Inertia::render('Second', [
            'status' => EnumResource::make(Status::Draft),
            'priority' => EnumResource::make(Priority::High),
            'role' => Role::Admin,
            'tone' => Visibility::Public,
            ...$this->second(),
        ]);
    }

    /** Renders the first alone. */
    public function missing(): Response
    {
        return Inertia::render('404', [...$this->first()]);
    }

    /** @return array<string, mixed> */
    #[TsCasts(['a' => ['type' => 'A', 'import' => '@js/types/a']])]
    private function first(): array
    {
        return ['a' => 1];
    }

    /** @return array<string, mixed> */
    #[TsCasts(['b' => ['type' => 'B', 'import' => '@js/types/b']])]
    private function second(): array
    {
        return ['b' => 1];
    }
}

/** Two pages an action: `Lost` loses the claim its props make, each in its own way, beside a `Held` that keeps one. */
class PageClaimsController
{
    public function __construct(private readonly PageClaimsBuilder $builder = new PageClaimsBuilder) {}

    /** Spreads a local of eight tables and a search in the block that returns it. */
    public function spreadColumns(Request $request): Response
    {
        $props = [
            'a' => $this->table('a'), 'b' => $this->table('b'), 'c' => $this->table('c'), 'd' => $this->table('d'),
            'e' => $this->table('e'), 'f' => $this->table('f'), 'g' => $this->table('g'), 'h' => $this->table('h'),
        ];
        $props['search'] = $request->input('search');

        if ($request->boolean('x')) {
            return Inertia::render('Lost', [...$props, 'open' => true]);
        }

        return Inertia::render('Held', ['heading' => 'y', 'sorting' => $this->sorting()]);
    }

    /** Holds one table as an arm of a ternary, beside a page of eight. */
    public function besideTernary(Request $request): Response
    {
        if ($request->boolean('x')) {
            return Inertia::render('Held', [
                'a' => $this->table('a'), 'b' => $this->table('b'), 'c' => $this->table('c'), 'd' => $this->table('d'),
                'e' => $this->table('e'), 'f' => $this->table('f'), 'g' => $this->table('g'), 'h' => $this->table('h'),
            ]);
        }

        return Inertia::render('Lost', ['table' => $request->boolean('y') ? $this->table('z') : null]);
    }

    /** Renders one component in a block that writes eight tables a search, and again after it, beside a page of one. */
    public function renderedTwice(Request $request): Response
    {
        $props = [
            'a' => $this->table('a'), 'b' => $this->table('b'), 'c' => $this->table('c'), 'd' => $this->table('d'),
            'e' => $this->table('e'), 'f' => $this->table('f'), 'g' => $this->table('g'), 'h' => $this->table('h'),
        ];

        if ($request->has('b')) {
            $props['search'] = $request->input('b');

            return Inertia::render('Lost', $props);
        }

        if ($request->boolean('x')) {
            return Inertia::render('Lost', $props);
        }

        return Inertia::render('Held', ['heading' => 'y', 'table' => $this->table('z')]);
    }

    /** Renders a local whole in the block that writes it a search. */
    public function wholeInBlock(Request $request): Response
    {
        $props = ['table' => $this->table('a')];

        if ($request->boolean('x')) {
            $props['search'] = $request->input('search');

            return Inertia::render('Lost', $props);
        }

        return Inertia::render('Held', ['heading' => 'y', 'sorting' => $this->sorting()]);
    }

    /** Spreads a local a search is written to, past the block that returns the other page. */
    public function spreadPastBlock(Request $request): Response
    {
        $props = ['table' => $this->table('a')];

        if (! $request->boolean('x')) {
            return Inertia::render('Held', ['heading' => 'y', 'sorting' => $this->sorting()]);
        }

        $props['search'] = $request->input('search');

        return Inertia::render('Lost', [...$props, 'open' => true]);
    }

    /** Sends such a local as one prop. */
    public function valuePastBlock(Request $request): Response
    {
        $row = ['table' => $this->table('a')];
        $row['late'] = 1;

        if (! $request->boolean('x')) {
            return Inertia::render('Held', ['heading' => 'y', 'sorting' => $this->sorting()]);
        }

        $row['search'] = $request->input('search');

        return Inertia::render('Lost', ['row' => $row]);
    }

    /** Returns one of two renders of a component as the arms of a ternary. */
    public function ternaryOfRenders(Request $request): Response
    {
        if ($request->boolean('x')) {
            return $request->boolean('y')
                ? Inertia::render('Lost', ['table' => $this->table('a')])
                : Inertia::render('Lost', ['table' => 1]);
        }

        return Inertia::render('Held', ['heading' => 'y', 'sorting' => $this->sorting()]);
    }

    /** Sends a table under an int key, which Laravel renumbers. */
    public function renumbered(Request $request): Response
    {
        if ($request->boolean('x')) {
            return Inertia::render('Lost', [5 => $this->table('a'), 9 => 1]);
        }

        return Inertia::render('Held', ['heading' => 'y', 'sorting' => $this->sorting()]);
    }

    /** Sends the props a collaborator builds. */
    public function delegated(Request $request): Response
    {
        if ($request->boolean('x')) {
            return Inertia::render('Lost', $this->builder->build());
        }

        return Inertia::render('Held', ['heading' => 'y', 'sorting' => $this->sorting()]);
    }

    /** Reads one key of a table. */
    public function indexed(Request $request): Response
    {
        if ($request->boolean('x')) {
            return Inertia::render('Lost', ['dir' => $this->table('a')['dir']]);
        }

        return Inertia::render('Held', ['heading' => 'y', 'sorting' => $this->sorting()]);
    }

    /** Lists the keys of a table. */
    public function listed(Request $request): Response
    {
        if ($request->boolean('x')) {
            return Inertia::render('Lost', ['keys' => array_keys($this->table('a'))]);
        }

        return Inertia::render('Held', ['heading' => 'y', 'sorting' => $this->sorting()]);
    }

    /** Sends a table beside an arm nothing types. */
    public function besideUntyped(Request $request): Response
    {
        if ($request->boolean('x')) {
            return Inertia::render('Lost', ['table' => $request->boolean('y') ? $this->table('a') : $request->input('table')]);
        }

        return Inertia::render('Held', ['heading' => 'y', 'sorting' => $this->sorting()]);
    }

    /** Adds one of two rows to a literal that holds a local a search is written to. */
    public function addedToRow(Request $request): Response
    {
        $row = ['a' => 1, ...$this->sorting()];
        $row['late'] = 1;

        if ($request->boolean('x')) {
            $row['search'] = $request->input('search');

            return Inertia::render('Lost', ['total' => 5, 'row' => $row] + ($request->boolean('y') ? $this->plain() : ['h' => 1]));
        }

        return Inertia::render('Held', ['heading' => 'y', 'sorting' => $this->sorting()]);
    }

    /** Adds a key to a local spread, in the block, into itself. */
    public function addedToSpread(Request $request): Response
    {
        $filters = ['sort' => 'x'];

        if ($request->boolean('x')) {
            $filters = [...$filters, 'late' => 1];
            $filters['size'] = 3;

            return Inertia::render('Lost', $filters + ['embed' => true]);
        }

        return Inertia::render('Held', ['id' => 1]);
    }

    /** Adds the same to one a ternary set first, then replaced whole and, in the block, spread after a key. */
    public function addedToPrepended(Request $request): Response
    {
        $filters = $request->boolean('y') ? ['size' => 1] : ['page' => 2];
        $filters = ['sort' => 'x'];

        if ($request->boolean('x')) {
            $filters = ['late' => 1, ...$filters];
            $filters['size'] = 3;

            return Inertia::render('Lost', $filters + ['embed' => true]);
        }

        return Inertia::render('Held', ['id' => 1]);
    }

    /** Adds a key to a local a ternary set first, then replaced whole and, in the block, spread into itself. */
    public function addedToRewritten(Request $request): Response
    {
        $filters = $request->boolean('y') ? ['size' => 1] : ['page' => 2];
        $filters = ['sort' => 'x'];

        if ($request->boolean('x')) {
            $filters = [...$filters, 'late' => 1];
            $filters['size'] = 3;

            return Inertia::render('Lost', $filters + ['embed' => true]);
        }

        return Inertia::render('Held', ['id' => 1]);
    }

    /** Renders two pages by names an app's resolver may read as versions of one. */
    public function versioned(Request $request): Response
    {
        if ($request->boolean('x')) {
            return Inertia::render('Users/Index', ['total' => 1, 'sorting' => $this->sorting()]);
        }

        return Inertia::render('Users/Index@v2', ['heading' => 'y', 'sorting' => $this->sorting()]);
    }

    /** Nests a local of eight tables a search is written to in another, beside a table of its own. */
    public function besideNested(Request $request): Response
    {
        $tables = [
            'a' => $this->table('a'), 'b' => $this->table('b'), 'c' => $this->table('c'), 'd' => $this->table('d'),
            'e' => $this->table('e'), 'f' => $this->table('f'), 'g' => $this->table('g'), 'h' => $this->table('h'),
        ];

        if ($request->boolean('x')) {
            $tables['search'] = $request->input('search');
            $view = ['tables' => $tables];
            $view['open'] = true;

            return Inertia::render('Held', ['view' => $view, 'table' => $this->table('z')]);
        }

        return Inertia::render('Lost', ['id' => 1]);
    }

    /** Renders one page twice, nine tables a call. */
    public function nineEach(Request $request): Response
    {
        $filters = $request->boolean('c') ? ['q' => 'a'] : ['page' => 1];
        $filters['sort'] = 'x';

        if ($request->boolean('x')) {
            return Inertia::render('Both', [
                'filters' => $filters,
                't1' => $this->table('t1'), 't2' => $this->table('t2'), 't3' => $this->table('t3'), 't4' => $this->table('t4'),
                't5' => $this->table('t5'), 't6' => $this->table('t6'), 't7' => $this->table('t7'), 't8' => $this->table('t8'),
                't9' => $this->table('t9'),
            ]);
        }

        return Inertia::render('Both', [
            'filters' => $filters,
            't1' => $this->table('t1'), 't2' => $this->table('t2'), 't3' => $this->table('t3'), 't4' => $this->table('t4'),
            't5' => $this->table('t5'), 't6' => $this->table('t6'), 't7' => $this->table('t7'), 't8' => $this->table('t8'),
            't9' => $this->table('t9'),
            'k' => 1,
        ]);
    }

    /** Renders one page twice, twelve tables a call. */
    public function twelveEach(Request $request): Response
    {
        $filters = $request->boolean('c') ? ['q' => 'a'] : ['page' => 1];
        $filters['sort'] = 'x';

        if ($request->boolean('x')) {
            return Inertia::render('Both', [
                'filters' => $filters,
                't1' => $this->table('t1'), 't2' => $this->table('t2'), 't3' => $this->table('t3'), 't4' => $this->table('t4'),
                't5' => $this->table('t5'), 't6' => $this->table('t6'), 't7' => $this->table('t7'), 't8' => $this->table('t8'),
                't9' => $this->table('t9'), 't10' => $this->table('t10'), 't11' => $this->table('t11'), 't12' => $this->table('t12'),
            ]);
        }

        return Inertia::render('Both', [
            'filters' => $filters,
            't1' => $this->table('t1'), 't2' => $this->table('t2'), 't3' => $this->table('t3'), 't4' => $this->table('t4'),
            't5' => $this->table('t5'), 't6' => $this->table('t6'), 't7' => $this->table('t7'), 't8' => $this->table('t8'),
            't9' => $this->table('t9'), 't10' => $this->table('t10'), 't11' => $this->table('t11'), 't12' => $this->table('t12'),
            'k' => 1,
        ]);
    }

    /** Renders one page twice, sixteen tables a call. */
    public function sixteenEach(Request $request): Response
    {
        $filters = $request->boolean('c') ? ['q' => 'a'] : ['page' => 1];
        $filters['sort'] = 'x';

        if ($request->boolean('x')) {
            return Inertia::render('Both', [
                'filters' => $filters,
                't1' => $this->table('t1'), 't2' => $this->table('t2'), 't3' => $this->table('t3'), 't4' => $this->table('t4'),
                't5' => $this->table('t5'), 't6' => $this->table('t6'), 't7' => $this->table('t7'), 't8' => $this->table('t8'),
                't9' => $this->table('t9'), 't10' => $this->table('t10'), 't11' => $this->table('t11'), 't12' => $this->table('t12'),
                't13' => $this->table('t13'), 't14' => $this->table('t14'), 't15' => $this->table('t15'), 't16' => $this->table('t16'),
            ]);
        }

        return Inertia::render('Both', [
            'filters' => $filters,
            't1' => $this->table('t1'), 't2' => $this->table('t2'), 't3' => $this->table('t3'), 't4' => $this->table('t4'),
            't5' => $this->table('t5'), 't6' => $this->table('t6'), 't7' => $this->table('t7'), 't8' => $this->table('t8'),
            't9' => $this->table('t9'), 't10' => $this->table('t10'), 't11' => $this->table('t11'), 't12' => $this->table('t12'),
            't13' => $this->table('t13'), 't14' => $this->table('t14'), 't15' => $this->table('t15'), 't16' => $this->table('t16'),
            'k' => 1,
        ]);
    }

    /** Renders one page: a local of eight tables in one branch, spread beside a table of its own. */
    public function alone(Request $request): Response
    {
        if ($request->boolean('x')) {
            $props = ['columns' => [
                'a' => $this->table('a'), 'b' => $this->table('b'), 'c' => $this->table('c'), 'd' => $this->table('d'),
                'e' => $this->table('e'), 'f' => $this->table('f'), 'g' => $this->table('g'), 'h' => $this->table('h'),
            ]];
        } else {
            $props = ['empty' => true];
        }

        return Inertia::render('Held', [...$props, 'sorting' => $this->sorting()]);
    }

    /** @return array<string, mixed> */
    private function plain(): array
    {
        return ['h' => 2, 'i' => 3];
    }

    /** @return array<string, mixed> */
    private function sorting(): array
    {
        $sorting = ['page' => 1];
        $sorting['dir'] ??= 'asc';

        return $sorting;
    }

    /** @return array<string, mixed> */
    private function table(string $name): array
    {
        $table = ['name' => $name, 'size' => 20];
        $table['dir'] ??= 'asc';

        return $table;
    }
}
