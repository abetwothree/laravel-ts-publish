<?php

declare(strict_types=1);

use AbeTwoThree\LaravelTsPublish\Analyzers\ResourceAnalysis;
use AbeTwoThree\LaravelTsPublish\Analyzers\ResourceAstAnalyzer;
use AbeTwoThree\LaravelTsPublish\Cache\PublishedModelRegistry;
use AbeTwoThree\LaravelTsPublish\Support\AnalysisWarnings;
use AbeTwoThree\LaravelTsPublish\Tests\Unit\Ast\Fixtures\CoverReindexedResource;
use AbeTwoThree\LaravelTsPublish\Tests\Unit\Ast\Fixtures\CoverShelfResource;
use AbeTwoThree\LaravelTsPublish\Tests\Unit\Ast\Fixtures\CoverValuesResource;
use AbeTwoThree\LaravelTsPublish\Tests\Unit\Ast\Fixtures\EnumThenStringSignatureResource;
use AbeTwoThree\LaravelTsPublish\Tests\Unit\Ast\Fixtures\ExtendedNotesResource;
use AbeTwoThree\LaravelTsPublish\Tests\Unit\Ast\Fixtures\IndexSignatureConflictResource;
use AbeTwoThree\LaravelTsPublish\Tests\Unit\Ast\Fixtures\MergedAddressResource;
use AbeTwoThree\LaravelTsPublish\Tests\Unit\Ast\Fixtures\MergedHeldEnumKeyResource;
use AbeTwoThree\LaravelTsPublish\Tests\Unit\Ast\Fixtures\MergedResourceCollection;
use AbeTwoThree\LaravelTsPublish\Tests\Unit\Ast\Fixtures\MergedValueReadsResource;
use AbeTwoThree\LaravelTsPublish\Tests\Unit\Ast\Fixtures\SignatureClassesResource;
use AbeTwoThree\LaravelTsPublish\Tests\Unit\Ast\Fixtures\SignatureEntryClassesResource;
use AbeTwoThree\LaravelTsPublish\Transformers\ResourceTransformer;
use Workbench\App\Http\Resources\MergedSignatureKeysResource;
use Workbench\App\Http\Resources\PostResource;
use Workbench\App\Models\Post;
use Workbench\App\Models\Tag;
use Workbench\App\Models\User;

/**
 * Each property of one analyzed method as `name` => `?type`, a name's last entry winning as a publisher reads it.
 *
 * @param  class-string  $class
 * @param  class-string  $model
 * @return array<string, string>
 */
function signatureShape(string $class, string $method, string $model = Post::class): array
{
    $shape = [];

    foreach (new ResourceAstAnalyzer(new ReflectionClass($class), $model, $method)->analyze()->properties as $property) {
        $shape[$property['name']] = ($property['optional'] ? '?' : '').$property['type'];
    }

    return $shape;
}

describe('a runtime key a signature covers reaches the reconcile wherever it is written', function () {
    test('an interpolated key in the returned array and in a merge closure joins the same-pattern keys', function () {
        expect(signatureShape(MergedSignatureKeysResource::class, 'toArray', Tag::class))->toMatchArray([
            'id' => 'number',
            '[key: `${string}_note`]' => 'string | number | undefined',
            'main_label' => 'string',
            '[key: `${string}_label`]' => 'number | string | undefined',
        ]);
    });

    test('a merge closure returning the model merges its serialized keys, each optional behind the condition', function () {
        expect(signatureShape(MergedSignatureKeysResource::class, 'toArray', Tag::class))->toMatchArray([
            'name' => '?string',
            'slug' => '?string',
            'color' => '?string | null',
            'posts' => '?Post[]',
        ]);
    });

    test('a concatenated key is a signature, and an interpolated key in a nested array is one of its shape', function () {
        expect(signatureShape(MergedValueReadsResource::class, 'toArray'))->toBe([
            '[key: `tag_${string}`]' => 'boolean | undefined',
            'box' => '{ [key: `${string}_inner`]: number | undefined; x: number }',
        ]);
    });

    test('a merge closure returning the model keeps a key set before it, and its own keys optional', function () {
        expect(signatureShape(MergedValueReadsResource::class, 'closureModel'))->toMatchArray([
            'id' => 'number',
            'title' => '?string',
            'is_pinned' => '?boolean',
        ]);
    });

    test('a merge closure returning a method call merges the method\'s keys', function () {
        expect(signatureShape(MergedValueReadsResource::class, 'closureMethod'))->toBe([
            'id' => 'number',
            'extra_a' => 'number',
            'extra_b' => 'string',
        ]);
    });

    test('a model or a method call passed without a closure merges as a closure returning it would', function () {
        expect(signatureShape(MergedValueReadsResource::class, 'directValues'))->toMatchArray([
            'id' => '?number',
            'title' => '?string',
            'extra_a' => 'number',
            'extra_b' => 'string',
        ]);
    });

    test('a key set before a merge keeps its value and presence, as Laravel unions the merged keys after it', function () {
        expect(signatureShape(MergedValueReadsResource::class, 'keyBeforeMerge'))->toBe(['id' => 'string']);
    });

    test('a key set before a merge keeps none of the merged key\'s import channels', function () {
        $analysis = new ResourceAstAnalyzer(new ReflectionClass(MergedHeldEnumKeyResource::class), Post::class)->analyze();
        $transformer = new ResourceTransformer(MergedHeldEnumKeyResource::class);

        expect($analysis->directEnumFqcns)->not->toHaveKey('status')
            ->and($transformer->properties['status']['type'])->toBe('string')
            ->and(implode(' ', array_merge(...array_values($transformer->typeImports))))->not->toContain('StatusType');
    });

    test('a += keeps each signature entry beside the ones the variable holds', function () {
        expect(signatureShape(MergedValueReadsResource::class, 'plusNotes'))
            ->toBe(['[key: `${string}_note`]' => 'string | number | undefined']);
    });

    test('a second key write of one pattern keeps the first, while a named key written twice keeps its last value', function () {
        $analysis = new ResourceAstAnalyzer(new ReflectionClass(MergedValueReadsResource::class), Post::class, 'twoNoteWrites')->analyze();

        expect(signatureShape(MergedValueReadsResource::class, 'twoNoteWrites'))
            ->toBe(['[key: `${string}_note`]' => 'string | number | undefined', 'main' => 'number'])
            ->and(array_column($analysis->properties, 'name'))->toBe(['[key: `${string}_note`]', 'main']);
    });

    test('a signature whose first entry reads an enum and a later one a string imports no enum it does not spell', function () {
        $transformer = new ResourceTransformer(EnumThenStringSignatureResource::class);
        $type = $transformer->properties['[key: `${string}_state`]']['type'];
        $imports = implode(' ', array_merge(...array_values($transformer->typeImports)));

        foreach (['StatusType', 'Status'] as $name) {
            expect(str_contains($imports, $name))->toBe(str_contains($type, $name));
        }
    });

    test('a whole-array write keeps every signature entry it holds apart, for a later reconcile to join', function () {
        expect(signatureShape(MergedValueReadsResource::class, 'wholeWriteNotes'))
            ->toBe(['[key: `${string}_note`]' => 'string | number | undefined', 'main_note' => 'number']);
    });

    test('a collection merging its own resource merges no model keys', function () {
        expect(signatureShape(MergedResourceCollection::class, 'toArray'))->toBe(['meta' => 'number']);
    });

    test('a signature folds its entries and the resource-typed key beside them into one value', function () {
        expect(signatureShape(MergedValueReadsResource::class, 'putBackNotes'))->toMatchArray([
            '[key: `${string}_note`]' => 'string | number | PostResource | undefined',
            'main_note' => 'PostResource',
        ]);
    });

    // Both classes are `User`, so a signature that took the other's channel would publish the wrong alias.
    it('publishes under a signature each class its keys hold, wherever the signature is merged', function (string $key, string $type) {
        expect(new ResourceTransformer(SignatureClassesResource::class)->properties[$key]['type'])->toBe($type);
    })->with([
        'a key after it' => ['key_after', '{ x_a: WorkbenchUser; [key: `x_${string}`]: CrmUser | WorkbenchUser | number | undefined; x_b: number }'],
        'a class key replaced' => ['key_replaced', '{ x_a: number; [key: `x_${string}`]: CrmUser | number | undefined }'],
        'another entry after it' => ['entry_after', '{ x_a: WorkbenchUser; [key: `x_${string}`]: CrmUser | WorkbenchUser | undefined }'],
        'another entry before it' => ['entry_before', '{ [key: `x_${string}`]: WorkbenchUser | CrmUser | undefined; x_a: WorkbenchUser }'],
        'at the top level' => ['[key: `x_${string}`]', 'CrmUser | WorkbenchUser | undefined'],
    ]);

    it('spreads every named key of an object whose signature holds a class again, two classes sharing a name', function (string $key, string $type) {
        expect(new ResourceTransformer(SignatureEntryClassesResource::class)->properties[$key]['type'])->toBe($type);
    })->with([
        'a conditional spread' => ['spread', '{ b: number; x_a?: CrmUser; owner?: WorkbenchUser }'],
        'a variable' => ['spread_variable', '{ b: number; x_a: CrmUser; owner: WorkbenchUser }'],
        'a class only the signature holds' => [
            'spread_namesake', '{ b: number; x_a: WorkbenchUser; [key: `x_${string}`]: CrmUser | WorkbenchUser | undefined }',
        ],
        'a class only the signature holds, spread or not' => ['spread_namesake_maybe', '{ b: number; x_a?: WorkbenchUser }'],
        'a class only one arm\'s signature holds' => [
            'spread_namesake_either', '{ b: number; x_a?: WorkbenchUser; lead?: CrmUser }',
        ],
        'a model only the signature holds, beside its resource' => ['spread_two_kinds', '{ b: number; home: Address }'],
        'a class only the signature holds, at the top level' => ['x_a', 'WorkbenchUser'],
    ]);

    it('keeps an earlier key required under a spread that may leave it unset, and leaves the spread\'s signature out', function () {
        expect(new ResourceTransformer(SignatureClassesResource::class)->properties['unset_over_earlier']['type'])->toBe('{ a: number | string }');
    });

    it('keeps every entry a union folded when an extends clause puts the signature back', function () {
        $properties = new ResourceTransformer(ExtendedNotesResource::class)->properties;

        expect($properties['[key: `${string}_note`]'])->toMatchArray(['type' => 'string | number | undefined', 'optional' => false]);
    });

    it('applies the model\'s #[TsCasts] to a key a merged model brings', function () {
        $properties = new ResourceTransformer(MergedAddressResource::class)->properties;

        expect($properties['latitude'])->toMatchArray(['type' => 'number | null', 'optional' => true]);
    });
});

describe('a merge closure\'s unread return leaves an enclosing returned variable unread', function () {
    test('the issue\'s shape: the merged model keeps title optional where its condition can fail', function () {
        expect(signatureShape(MergedValueReadsResource::class, 'pinnedModel'))->toMatchArray([
            'id' => 'number',
            'title' => '?string',
            'content' => '?string',
        ]);
    });

    test('a model merged on every path keeps title required', function () {
        expect(signatureShape(MergedValueReadsResource::class, 'pinnedMergedModel'))->toMatchArray([
            'id' => 'number',
            'title' => 'string',
            'content' => '?string',
        ]);
    });

    test('a return the analysis cannot read skips the variable, so the literal keeps its keys required', function (string $method) {
        expect(signatureShape(MergedValueReadsResource::class, $method))->toMatchArray(['id' => 'number', 'extra_a' => 'number']);
    })->with([
        'a closure returning a static call' => ['unreadClosure'],
        'a closure returning a variable the gate rejects' => ['unreadVariable'],
        'a static call passed as it is' => ['unreadValue'],
    ]);

    test('a key only the skipped variable sets still publishes, optional, beside the keys the read branches agree on', function () {
        expect(signatureShape(MergedValueReadsResource::class, 'unreadValue'))
            ->toBe(['id' => 'number', 'extra_a' => 'number', 'title' => '?string']);
    });
});

describe('a docblock fill a reconcile put back survives for a later one', function () {
    test('a later key that replaces the unjoinable one lets the fill union', function () {
        expect(signatureShape(IndexSignatureConflictResource::class, 'laterKeyRestoresFill'))
            ->toMatchArray(['[key: `${string}_tag`]' => 'string | number | undefined', 'main_tag' => 'number']);
    });

    test('a method\'s own #[TsCasts] that types the unjoinable key lets the fill union', function () {
        expect(signatureShape(IndexSignatureConflictResource::class, 'castRestoresFill'))
            ->toMatchArray(['[key: `${string}_tag`]' => 'string | boolean | undefined', 'main_tag' => 'boolean']);
    });

    test('a fill beside a key that stays unjoinable is still put back', function () {
        $property = collect(new ResourceAstAnalyzer(new ReflectionClass(IndexSignatureConflictResource::class), Post::class, 'declinedKey')->analyze()->properties)
            ->firstWhere('name', '[key: `${string}_tag`]');

        expect($property)->toMatchArray(['type' => 'unknown | undefined', 'fillType' => 'string | undefined'])
            ->and($property)->not->toHaveKey('bodyType');
    });

    test('a branch\'s fill still unions after the branches merge into a type that is the fill itself', function () {
        expect(signatureShape(IndexSignatureConflictResource::class, 'branchFillBesideKey'))
            ->toMatchArray(['[key: `${string}_tag`]' => 'string | number | undefined', 'main_tag' => '?number']);
    });

    test('mergeReturnBranches() unions the fills beside the types, each branch\'s own value standing in for a missing one', function () {
        $branch = fn (string $type, array $extra = []): ResourceAnalysis => new ResourceAnalysis(properties: [[
            'name' => '[key: `${string}_tag`]',
            'type' => $type,
            'optional' => false,
            'description' => '',
            ...$extra,
        ]]);
        $analyzer = new ResourceAstAnalyzer(new ReflectionClass(PostResource::class), Post::class);

        $merged = $analyzer->mergeReturnBranches([
            $branch('unknown | undefined', ['fillType' => 'string | undefined']),
            $branch('number | undefined'),
        ]);
        $plain = $analyzer->mergeReturnBranches([$branch('string | undefined'), $branch('number | undefined')]);

        expect($merged->properties[0])->toMatchArray(['fillType' => 'string | undefined | number'])
            ->and($plain->properties[0])->not->toHaveKey('fillType');
    });

    test('a signature whose value names a model no generated file exports is still filled as a signature', function () {
        PublishedModelRegistry::register([Post::class]);
        $signature = fn (string $method): mixed => collect(new ResourceAstAnalyzer(new ReflectionClass(IndexSignatureConflictResource::class), Post::class, $method)->analyze()->properties)
            ->firstWhere('name', '[key: `${string}_tag`]');

        expect($signature('userTags'))->toMatchArray(['type' => 'string | undefined', 'fillType' => 'string | undefined'])
            ->and($signature('declinedUserTags'))->toMatchArray(['type' => 'unknown | undefined', 'fillType' => 'string | undefined']);
    });

    test('a spread helper\'s fill stands over the analyzed method\'s own docblock', function () {
        expect(signatureShape(IndexSignatureConflictResource::class, 'docblockOverHelperFill'))
            ->toMatchArray(['[key: `${string}_tag`]' => 'string | number | undefined', 'main_tag' => 'number']);
    });

    test('a signature entry written without a cast clears the cast an earlier entry of its name brought', function () {
        $analysis = new ResourceAstAnalyzer(new ReflectionClass(IndexSignatureConflictResource::class), Post::class, 'entryAfterCastSignature')->analyze();

        expect($analysis->casts)->not->toHaveKey('[key: `${string}_tag`]');
    });

    it('replaces a matched key\'s earlier arm when a method cast retypes it', function () {
        expect(signatureShape(IndexSignatureConflictResource::class, 'castReplacesUnionArm'))
            ->toMatchArray(['[key: `${string}_tag`]' => 'string | boolean | undefined', 'main_tag' => 'boolean']);
    });
});

describe('a covered key whose class no file can import leaves the signature its own value', function () {
    test('the key is `unknown` and the signature keeps the type its own runtime key has', function (?array $published, string $twice) {
        if ($published !== null) {
            PublishedModelRegistry::register($published);
        }

        $transformer = new ResourceTransformer(CoverShelfResource::class);

        expect(array_column($transformer->properties, 'type'))->toBe([
            '{ x_latest: unknown; [key: `x_${string}`]: string | undefined }',
            '{ x_latest: unknown; [key: `x_${string}`]: User | undefined }',
            '{ x_latest: unknown; x_owner: User; [key: `x_${string}`]: string | undefined }',
            '{ x_latest: unknown; [key: `x_${string}`]: string | undefined; y_owner: User; [key: `y_${string}`]: number | User | undefined }',
            '{ latest: unknown; [key: string]: number }',
            '{ [key: `x_${string}`]: '.$twice.' }',
            '{ ext: Post; x_latest: unknown; [key: `x_${string}`]: string | undefined }',
        ])->and(array_merge(...array_values($transformer->typeImports)))->toEqualCanonicalizing(['Post', 'User']);
    })->with([
        'no registered models' => [null, 'unknown'],
        'the app\'s models registered' => [[Post::class, User::class], 'unknown | undefined'],
    ]);

    test('each such key warns, by its path, that the signature cannot take it', function () {
        new ResourceTransformer(CoverShelfResource::class);

        expect(array_column(AnalysisWarnings::all(), 'message'))->each->toContain('publishes `unknown`, which the index signature')
            ->and(array_map(
                static fn (string $message): string => explode('"', $message)[1],
                array_column(AnalysisWarnings::all(), 'message'),
            ))->toBe(['text.x_latest', 'owner.x_latest', 'text_and_owner.x_latest', 'two_patterns.x_latest', 'cast.latest', 'imported.x_latest']);
    });
});

test('the values of an array whose signature took in a key print each class once', function () {
    $data = new ResourceTransformer(CoverValuesResource::class)->data();

    expect(array_column($data->properties, 'type'))->toBe([
        '(WorkbenchUser | CrmUser | undefined)[]',
        '(WorkbenchUser | CrmUser | undefined)[]',
        '{ user: WorkbenchUser | CrmUser | undefined | null }[]',
    ]);
});

test('a signature over numeric-keyed arrays keeps each class of its own and its cast\'s text once they re-index', function () {
    expect(array_column(new ResourceTransformer(CoverReindexedResource::class)->data()->properties, 'type'))->toBe([
        'WorkbenchUser[]',
        '(CrmUser | WorkbenchUser)[] | WorkbenchUser[] | undefined',
        'Record<number, string> | WorkbenchUser[] | (CrmUser | WorkbenchUser)[] | undefined',
    ]);
});
