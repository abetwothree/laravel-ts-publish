<?php

declare(strict_types=1);

use AbeTwoThree\LaravelTsPublish\Analyzers\Inertia\InertiaSharedDataAnalyzer;
use AbeTwoThree\LaravelTsPublish\Ast\AstEngine;
use AbeTwoThree\LaravelTsPublish\Support\AnalysisWarnings;
use AbeTwoThree\LaravelTsPublish\Tests\Unit\Analyzers\Inertia\Fixtures\DocblockKeyUnderSignatureMiddleware;
use AbeTwoThree\LaravelTsPublish\Tests\Unit\Analyzers\Inertia\Fixtures\MiddlewareWithOptionalSignatureCast;
use AbeTwoThree\LaravelTsPublish\Tests\Unit\Analyzers\Inertia\Fixtures\NestedKeyUnderSignatureMiddleware;
use AbeTwoThree\LaravelTsPublish\Tests\Unit\Analyzers\Inertia\Fixtures\OptionalCastUnderSignatureController;
use AbeTwoThree\LaravelTsPublish\Tests\Unit\Analyzers\Inertia\Fixtures\OptionalCastUnderSignatureMiddleware;
use AbeTwoThree\LaravelTsPublish\Tests\Unit\Ast\Fixtures\CastKeysUnderSignatureResource;
use AbeTwoThree\LaravelTsPublish\Tests\Unit\Ast\Fixtures\CastThenUntypedEntryResource;
use AbeTwoThree\LaravelTsPublish\Tests\Unit\Ast\Fixtures\ClassCastSignatureResource;
use AbeTwoThree\LaravelTsPublish\Tests\Unit\Ast\Fixtures\ClassCastUnderSignatureResource;
use AbeTwoThree\LaravelTsPublish\Tests\Unit\Ast\Fixtures\CoverModelsBroadcastEvent;
use AbeTwoThree\LaravelTsPublish\Tests\Unit\Ast\Fixtures\FoldedPatternResource;
use AbeTwoThree\LaravelTsPublish\Tests\Unit\Ast\Fixtures\MergedEntryImportsResource;
use AbeTwoThree\LaravelTsPublish\Tests\Unit\Ast\Fixtures\MethodCastFillBroadcastEvent;
use AbeTwoThree\LaravelTsPublish\Tests\Unit\Ast\Fixtures\MethodCastFillResource;
use AbeTwoThree\LaravelTsPublish\Tests\Unit\Ast\Fixtures\ModelCastFillResource;
use AbeTwoThree\LaravelTsPublish\Tests\Unit\Ast\Fixtures\NestedPatternResource;
use AbeTwoThree\LaravelTsPublish\Tests\Unit\Ast\Fixtures\OptionalCastUnderSignatureResource;
use AbeTwoThree\LaravelTsPublish\Tests\Unit\Ast\Fixtures\OptionalSignatureCastBroadcastEvent;
use AbeTwoThree\LaravelTsPublish\Tests\Unit\Ast\Fixtures\OptionalSignatureModelCastResource;
use AbeTwoThree\LaravelTsPublish\Tests\Unit\Ast\Fixtures\OwnClassCastSignatureResource;
use AbeTwoThree\LaravelTsPublish\Tests\Unit\Ast\Fixtures\RecordCastSignatureResource;
use AbeTwoThree\LaravelTsPublish\Tests\Unit\Ast\Fixtures\SamePatternDeclinedResource;
use AbeTwoThree\LaravelTsPublish\Tests\Unit\Ast\Fixtures\SignatureEntryClassesBroadcastEvent;
use AbeTwoThree\LaravelTsPublish\Tests\Unit\Ast\Fixtures\SignatureEntryClassesResource;
use AbeTwoThree\LaravelTsPublish\Tests\Unit\Ast\Fixtures\TwoCastsOnSignatureResource;
use AbeTwoThree\LaravelTsPublish\Tests\Unit\Ast\Fixtures\TypedKeyBeforeFillResource;
use AbeTwoThree\LaravelTsPublish\Transformers\BroadcastEventTransformer;
use AbeTwoThree\LaravelTsPublish\Transformers\ResourceTransformer;
use Workbench\App\Http\Resources\CastRestoredFillResource;
use Workbench\App\Http\Resources\OptionalSignatureCastResource;
use Workbench\App\Models\Post;

test('an optional cast on an index signature publishes it required, its value admitting undefined', function () {
    $properties = new ResourceTransformer(OptionalSignatureCastResource::class)->properties;

    expect($properties['[key: `${string}_tag`]'])->toMatchArray(['type' => 'string | undefined', 'optional' => false])
        ->and($properties['[key: `${string}_note`]'])->toMatchArray(['type' => 'number | undefined', 'optional' => false]);
});

test('an optional model or event cast on an index signature is settled the same way', function (array $properties) {
    expect($properties['[key: `${string}_tag`]'])->toMatchArray(['type' => 'string | undefined', 'optional' => false]);
})->with([
    'a model cast' => [fn (): array => new ResourceTransformer(OptionalSignatureModelCastResource::class)->properties],
    'an event cast' => [fn (): array => app(BroadcastEventTransformer::class, [
        'findable' => OptionalSignatureCastBroadcastEvent::class,
    ])->properties],
]);

test('an optional shared-data cast on an index signature prints no ?: after it', function () {
    $analyzer = Mockery::mock(InertiaSharedDataAnalyzer::class)->makePartial()->shouldAllowMockingProtectedMethods();
    $analyzer->shouldReceive('discoverMiddlewareClass')->andReturn(MiddlewareWithOptionalSignatureCast::class);

    expect($analyzer->analyze()['sharedPageProps'] ?? null)
        ->toBe('{ id: number, [key: `${string}_flag`]: boolean | undefined }');
});

test('a publisher-level cast that makes a same-pattern key joinable restores the signature\'s docblock fill', function (string $resource) {
    $properties = new ResourceTransformer($resource)->properties;

    expect($properties['[key: `${string}_tag`]'])->toMatchArray(['type' => 'string | number | undefined', 'optional' => false])
        ->and($properties['main_tag'])->toMatchArray(['type' => 'number', 'optional' => false]);
})->with([
    'a class-level cast' => [CastRestoredFillResource::class],
    'a model-level cast' => [ModelCastFillResource::class],
]);

test('a method cast counts with its cast type in the publisher\'s reconcile, so a resource-typed key it retypes joins the fill', function () {
    $properties = new ResourceTransformer(MethodCastFillResource::class)->properties;

    expect($properties['[key: `${string}_tag`]'])->toMatchArray(['type' => 'string | number | undefined', 'optional' => false])
        ->and($properties['main_tag'])->toMatchArray(['type' => 'number', 'optional' => false]);
});

test('an event\'s broadcastWith() cast counts with its cast type in the reconcile, as a resource method cast does', function () {
    $properties = app(BroadcastEventTransformer::class, ['findable' => MethodCastFillBroadcastEvent::class])->properties;

    expect($properties['[key: `${string}_tag`]'])->toMatchArray(['type' => 'string | number | undefined', 'optional' => false])
        ->and($properties['main_tag'])->toMatchArray(['type' => 'number', 'optional' => false]);
});

test('AstEngine::analyze() reconciles over the method\'s own casts before it fits their keys', function () {
    $properties = collect(resolve(AstEngine::class)->analyze(MethodCastFillResource::class, 'toArray', Post::class)->properties)
        ->keyBy('name');

    expect($properties['[key: `${string}_tag`]']['type'])->toBe('string | number | undefined')
        ->and($properties['main_tag']['type'])->toBe('number');
});

test('a named key the signature it matches cannot take warns once, naming both', function () {
    new ResourceTransformer(SamePatternDeclinedResource::class);
    new ResourceTransformer(SamePatternDeclinedResource::class);

    $messages = array_column(array_filter(
        AnalysisWarnings::all(),
        fn (array $warning): bool => $warning['subject'] === SamePatternDeclinedResource::class,
    ), 'message');

    expect($messages)->toBe([
        'The key "main_note" publishes `unknown`, which the index signature "[key: `${string}_note`]" it matches does not admit; type the key, or rename it out of the pattern.',
    ]);
});

test('a key a cast makes joinable warns about nothing', function (string $resource) {
    new ResourceTransformer($resource);

    expect(AnalysisWarnings::all())->toBe([]);
})->with([
    'a class-level cast' => [CastRestoredFillResource::class],
    'a model-level cast' => [ModelCastFillResource::class],
    'a method cast over a resource-typed key' => [MethodCastFillResource::class],
]);

test('a method-cast signature joins every key, a class too, once a class-level cast types the last untyped one', function () {
    $transformer = new ResourceTransformer(CastKeysUnderSignatureResource::class);

    expect(array_column($transformer->properties, 'type'))->toBe(['string', 'User', 'string', 'number | string | User'])
        ->and(array_merge(...array_values($transformer->typeImports)))->toBe(['User'])
        ->and(AnalysisWarnings::all())->toBe([]);
});

test('a class-level cast that makes a covered key optional adds undefined to the signature', function () {
    $properties = new ResourceTransformer(OptionalCastUnderSignatureResource::class)->properties;

    expect($properties['total'])->toMatchArray(['type' => 'number', 'optional' => true])
        ->and($properties['[key: string]'])->toMatchArray(['type' => 'number | undefined', 'optional' => false]);
});

test('an action\'s or a middleware\'s cast that makes a covered key optional adds undefined to the signature', function () {
    expect(pageData(OptionalCastUnderSignatureController::class.'@show')['pageType'] ?? null)
        ->toBe('Inertia.SharedData & { total?: number, [key: string]: number | undefined }')
        ->and(analyzeSharedDataFor(OptionalCastUnderSignatureMiddleware::class)['sharedPageProps'] ?? null)
        ->toBe('{ total?: number, [key: string]: number | User | null | undefined, errors: User | null }')
        ->and(AnalysisWarnings::all())->toBe([]);
});

test('a prop that publishes in another form joins no signature as it stood', function () {
    $page = static fn (string $action): ?string => pageData(OptionalCastUnderSignatureController::class.'@'.$action)['pageType'] ?? null;

    expect($page('nested'))->toBe('Inertia.SharedData & { auth: { id: number; user: User | null }, '
        .'[key: string]: number | { id: number; user: User | null } | { a: unknown }, raw: { a: unknown } }')
        ->and($page('nestedUnderCast'))->toBe('Inertia.SharedData & { [key: string]: number | object | { name: string }, auth: { name: string } }')
        ->and($page('nestedLate'))->toBe('Inertia.SharedData & { '
            .'[key: `stats_${string}`]: number | { total?: number } | undefined, stats_all?: { total?: number } }')
        ->and(analyzeSharedDataFor(NestedKeyUnderSignatureMiddleware::class)['sharedPageProps'] ?? null)
        ->toBe('{ [key: string]: boolean | object[] | { name: string } | { total?: number } | undefined, '
            .'app: { name: string }, late?: { total?: number } }')
        ->and(AnalysisWarnings::all())->toBe([]);
});

test('a class a docblock or a class-level cast names for its own key joins the signature that covers it', function () {
    $transformer = new ResourceTransformer(ClassCastUnderSignatureResource::class);

    expect(array_column($transformer->properties, 'type'))->toBe(['User | null', 'string | User | null | undefined'])
        ->and(array_merge(...array_values($transformer->typeImports)))->toBe(['User'])
        ->and(analyzeSharedDataFor(DocblockKeyUnderSignatureMiddleware::class)['sharedPageProps'] ?? null)
        ->toBe('{ owner: User, total: number, [key: string]: number | string[] | User | Post | null, errors: string[], latest: Post | null }')
        ->and(AnalysisWarnings::all())->toBe([]);
});

test('a docblock\'s class types a runtime key after a typed one of its pattern', function () {
    $transformer = new ResourceTransformer(TypedKeyBeforeFillResource::class);

    expect(array_column($transformer->properties, 'type'))->toBe(['User | null | undefined'])
        ->and(array_merge(...array_values($transformer->typeImports)))->toBe(['User']);
});

test('a string signature one level down takes in both runtime keys of a pattern', function () {
    expect(array_column(new ResourceTransformer(FoldedPatternResource::class)->data()->properties, 'type'))->toBe([
        '{ [key: `x_${string}`]: boolean | string | undefined; [key: string]: number | boolean | string | undefined }',
        '{ [key: `x_${string}`]: WorkbenchUser | CrmUser | undefined; [key: string]: number | WorkbenchUser | CrmUser | undefined }',
    ])->and(AnalysisWarnings::all())->toBe([]);
});

test('a runtime key\'s signature takes in one whose pattern its own contains', function () {
    expect(array_column(new ResourceTransformer(NestedPatternResource::class)->data()->properties, 'type'))->toBe([
        'number | string | undefined',
        'string | undefined',
        '{ [key: `${string}_by`]: WorkbenchUser | CrmUser | undefined; [key: `${string}_sent_by`]: CrmUser | undefined }',
    ])->and(AnalysisWarnings::all())->toBe([]);
});

test('a class-level cast\'s signature publishes its own text and warns about each key that text does not admit', function () {
    $properties = new ResourceTransformer(ClassCastSignatureResource::class)->properties;

    expect($properties['[key: string]']['type'])->toBe('string | number | boolean')
        ->and(array_column(AnalysisWarnings::all(), 'message'))->toBe(array_map(
            static fn (string $key): string => 'The key "'.$key.'" does not fit the type a #[TsCasts] gives the index signature '
                .'"[key: string]" it matches; widen that cast to admit the key, or rename the key out of the pattern.',
            ['owner', 'untyped', 'cast'],
        ));
});

test('a class-level cast\'s signature warns about no key its text admits', function () {
    new ResourceTransformer(RecordCastSignatureResource::class);

    expect(AnalysisWarnings::all())->toBe([]);
});

test('a class-level cast that names its signature\'s own model warns about another model of that name', function () {
    $transformer = new ResourceTransformer(OwnClassCastSignatureResource::class);

    expect(array_column($transformer->data()->properties, 'type'))->toBe(['WorkbenchUser', 'CrmUser', 'number', 'WorkbenchUser | null'])
        ->and(array_map(static fn (array $warning): string => explode('"', $warning['message'])[1], AnalysisWarnings::all()))
        ->toBe(['x_contact', 'x_total']);
});

test('entries of a signature cast apart join both types, a name one cast imports staying that import\'s', function () {
    $transformer = new ResourceTransformer(TwoCastsOnSignatureResource::class);

    expect($transformer->typeImports)->toBe(['@/types/user' => ['User']])
        ->and(array_column($transformer->properties, 'type'))->toBe([
            '{ id: number; [key: `x_${string}`]: number | string | undefined }',
            '{ [key: `by_${string}`]: boolean | undefined | User | null; count?: number }',
            '{ [key: `by_${string}`]: User | null; [key: `b${string}`]: number | undefined }',
            'boolean | undefined | User | null',
            'number | string | undefined',
        ])
        ->and(array_map(static fn (array $warning): string => explode('"', $warning['message'])[1], AnalysisWarnings::all()))
        ->toBe(['beside_model.[key: `by_${string}`]']);
});

test('a value of one return keeps its own model where another return\'s cast imports that name', function () {
    $resource = new ResourceTransformer(SignatureEntryClassesResource::class)->properties;
    $event = app(BroadcastEventTransformer::class, ['findable' => SignatureEntryClassesBroadcastEvent::class])->properties;

    expect($resource['author']['type'])->toBe('WorkbenchUser | CrmUser | null')
        ->and($resource['editor']['type'])->toBe('WorkbenchUser | null')
        ->and($resource['lead']['type'])->toBe('string | User | null')
        ->and($resource['[key: `by_${string}`]']['type'])->toBe('CrmUser | undefined | WorkbenchUser | string | null')
        ->and($event['[key: `by_${string}`]']['type'])->toBe('CrmUser | undefined | AppUser | null');
});

test('a signature that takes in a wrapped enum moves no other key\'s wrap to it', function () {
    $resource = new ResourceTransformer(SignatureEntryClassesResource::class)->properties;
    $event = app(BroadcastEventTransformer::class, ['findable' => SignatureEntryClassesBroadcastEvent::class])->properties;
    $covered = 'x_a: AsEnum<typeof WorkbenchStatus>; [key: `x_${string}`]: string | AsEnum<typeof WorkbenchStatus> | undefined; state: AsEnum<typeof CrmStatus>';

    expect($resource['wraps']['type'])->toBe("{ {$covered} }")
        ->and($resource['wraps_spread']['type'])->toBe("{ b: number; {$covered} }")
        ->and($resource['wraps_after']['type'])->toBe('{ [key: `x_${string}`]: string | AsEnum<typeof WorkbenchStatus> | undefined; state: AsEnum<typeof CrmStatus>; x_a: AsEnum<typeof WorkbenchStatus> }')
        ->and($event['wraps']['type'])->toBe('{ '.str_replace('Workbench', 'App', $covered).' }');
});

test('an entry a docblock types joins another of its pattern by the class both name', function () {
    $resource = new ResourceTransformer(SignatureEntryClassesResource::class)->properties;
    $event = app(BroadcastEventTransformer::class, ['findable' => SignatureEntryClassesBroadcastEvent::class])->properties;

    expect($resource['written']['type'])->toBe('{ id: number; [key: `user_${string}`]: WorkbenchUser | undefined }')
        ->and($resource['written_cast']['type'])->toBe('{ id: number; [key: `user_${string}`]: WorkbenchUser | undefined | null }')
        ->and($event['[key: `user_${string}`]']['type'])->toBe('Partial<AppUser> | undefined');
});

test('a signature that goes back to its body\'s type leaves its docblock\'s class to no other key', function () {
    $properties = new ResourceTransformer(SignatureEntryClassesResource::class)->properties;

    expect($properties['restored']['type'])->toBe('{ [key: `x_${string}`]: unknown | undefined | number; x_a: unknown; owner: WorkbenchUser }')
        ->and($properties['restored_pair']['type'])->toBe('{ id: number; x_a?: unknown; [key: `x_${string}`]: unknown | undefined }');
});

test('an entry a docblock types joins one of another type a condition writes', function () {
    $resource = new ResourceTransformer(SignatureEntryClassesResource::class)->properties;
    $event = app(BroadcastEventTransformer::class, ['findable' => SignatureEntryClassesBroadcastEvent::class])->properties;

    expect($resource['written_number']['type'])->toBe('{ id: number; [key: `user_${string}`]: WorkbenchUser | undefined | number }')
        ->and($resource['written_enum']['type'])->toBe('{ id: number; [key: `user_${string}`]: WorkbenchUser | undefined | StatusType }')
        ->and($resource['written_wrap']['type'])->toBe('{ id: number; [key: `user_${string}`]: WorkbenchUser | undefined | AsEnum<typeof WorkbenchStatus> }')
        ->and($event['[key: `lead_${string}`]']['type'])->toBe('AppUser | undefined | number');
});

test('two classes of one name in one return both stand beside another return\'s value', function () {
    $transformer = new ResourceTransformer(SignatureEntryClassesResource::class);

    expect($transformer->properties['both']['type'])->toBe('{ [key: `user_${string}`]: Venue | undefined | WorkbenchUser | CrmUser }')
        ->and($transformer->properties['both_covered']['type'])
        ->toBe('{ [key: `user_${string}`]: string | WorkbenchUser | CrmUser | boolean | undefined; user_flag?: boolean }')
        ->and($transformer->properties['cast_beside_twice']['type'])->toBe('{ [key: `by_${string}`]: User | undefined | null }')
        ->and(array_merge(...array_values($transformer->typeImports)))->toContain('User', 'Venue');
});

test('a docblock\'s class joins a signature that took a key in another return, and neither is left out', function () {
    $resource = new ResourceTransformer(SignatureEntryClassesResource::class)->properties;

    expect($resource['covered_either']['type'])->toBe('{ [key: `user_${string}`]: WorkbenchUser | boolean | undefined; user_flag?: boolean }')
        ->and($resource['covered_else']['type'])->toBe('{ [key: `user_${string}`]: WorkbenchUser | CrmUser | boolean | undefined; user_flag?: boolean }')
        ->and($resource['covered_untyped']['type'])->toBe('{ [key: `user_${string}`]: WorkbenchUser | undefined | unknown; user_flag?: boolean }')
        ->and(pageData(OptionalCastUnderSignatureController::class.'@either')['pageType'] ?? null)
        ->toBe('Inertia.SharedData & { [key: `user_${string}`]: User | number | undefined, user_count?: number }')
        ->and(AnalysisWarnings::all())->toBe([]);
});

test('a class a cast\'s text leaves out takes no other key\'s name once another entry joins the cast one', function () {
    $resource = new ResourceTransformer(SignatureEntryClassesResource::class)->properties;
    $event = app(BroadcastEventTransformer::class, ['findable' => SignatureEntryClassesBroadcastEvent::class])->properties;

    expect($resource['uncast']['type'])->toBe('{ [key: `user_${string}`]: number | string | undefined; owner: WorkbenchUser }')
        ->and($event['uncast']['type'])->toContain('[key: `user_${string}`]: number | string | AppUser | undefined;');
});

test('an entry a docblock types in a merge keeps its class\'s import beside an untyped one', function () {
    $transformer = new ResourceTransformer(MergedEntryImportsResource::class);

    expect(array_column($transformer->properties, 'type'))->toBe([
        'WorkbenchUser | undefined | unknown',
        'CrmUser | undefined | unknown',
        'StatusType | undefined | unknown',
    ])->and(array_merge(...array_values($transformer->typeImports)))
        ->toEqualCanonicalizing(['StatusType', 'User as WorkbenchUser', 'User as CrmUser']);
});

test('a model\'s cast types a signature a helper casts for only one of its entries', function () {
    $properties = new ResourceTransformer(CastThenUntypedEntryResource::class)->properties;

    expect($properties['[key: `label_${string}`]']['type'])->toBe('number');
});

test('an event\'s signature takes in each model as the event presents it', function () {
    $transformer = app(BroadcastEventTransformer::class, ['findable' => CoverModelsBroadcastEvent::class]);

    expect(array_column($transformer->data()->properties, 'type', null))->toBe([
        'AppUser[]',
        'Partial<AppUser>',
        'Partial<CrmUser>',
        'Partial<AppUser> | Partial<CrmUser> | undefined',
        'number | AppUser[] | Partial<AppUser> | Partial<CrmUser> | undefined',
    ])->and(array_merge(...array_values($transformer->data()->typeImports)))->toBe(['User as AppUser', 'User as CrmUser']);
});
