<?php

declare(strict_types=1);

use AbeTwoThree\LaravelTsPublish\Ast\Analysis\MethodAnalysis;
use AbeTwoThree\LaravelTsPublish\Ast\Arrays\Ops\ShapeWrites;
use AbeTwoThree\LaravelTsPublish\Ast\Arrays\Print\ShapeLowering;
use AbeTwoThree\LaravelTsPublish\Ast\Arrays\Read\ArrayShapes;
use AbeTwoThree\LaravelTsPublish\Ast\Arrays\Shape\ArrayShape;
use AbeTwoThree\LaravelTsPublish\Ast\Arrays\Shape\KeyValue;
use AbeTwoThree\LaravelTsPublish\Ast\Composition\IndexSignatureReconciler;
use AbeTwoThree\LaravelTsPublish\Facades\TsTypeString;
use AbeTwoThree\LaravelTsPublish\Support\AnalysisWarnings;
use AbeTwoThree\LaravelTsPublish\Support\VariantRows;
use Random\Engine\Xoshiro256StarStar;
use Random\Randomizer;
use Workbench\App\Enums\Status;
use Workbench\App\Http\Resources\PostResource;
use Workbench\App\Models\User;
use Workbench\Crm\Models\User as CrmUser;

/**
 * Reconcile an analysis built from the given entries, after an optional closure edits its channels. An entry with a
 * body type is a fill, kept as ReturnShapeRefiner keeps one: its type is also its `fillType`.
 *
 * @param  list<array{0: string, 1: string, 2?: string}>  $entries  name, type, and the body type a fill replaced
 * @param  array<string, string>  $casts  each key a publisher casts, by the text it writes
 */
function reconciled(array $entries, ?Closure $prepare = null, array $casts = [], bool $unseen = false): MethodAnalysis
{
    $analysis = new MethodAnalysis(properties: array_map(
        fn (array $e): array => [
            'name' => $e[0],
            'type' => $e[1],
            'optional' => false,
            'description' => '',
            ...(isset($e[2]) ? ['bodyType' => $e[2], 'fillType' => $e[1]] : []),
        ],
        $entries,
    ));

    if ($prepare !== null) {
        $prepare($analysis);
    }

    resolve(IndexSignatureReconciler::class)->reconcile(
        $analysis, array_map(static fn (string $type): array => ['type' => $type, 'import' => null], $casts), $unseen,
    );

    return $analysis;
}

/**
 * Each property's published type, the last entry of a name winning.
 *
 * @return array<string, string>
 */
function reconciledTypes(MethodAnalysis $analysis): array
{
    return array_column($analysis->properties, 'type', 'name');
}

const TAG_SIGNATURE = '[key: `${string}_tag`]';
const UNTYPED_SIGNATURE_VALUE = 'unknown | undefined';

test('same-pattern signatures fold into the first, whose value unions both and remembers the last body value', function () {
    $analysis = reconciled([[TAG_SIGNATURE, 'string | undefined'], ['id', 'number'], [TAG_SIGNATURE, 'number | undefined', UNTYPED_SIGNATURE_VALUE]]);

    expect($analysis->properties)->toHaveCount(2)
        ->and($analysis->properties[0])->toMatchArray(['name' => TAG_SIGNATURE, 'type' => 'string | number | undefined', 'bodyType' => UNTYPED_SIGNATURE_VALUE]);
});

test('only the last entry of a named key joins the union', function () {
    $types = reconciledTypes(reconciled([[TAG_SIGNATURE, 'string | undefined'], ['main_tag', 'PostResource'], ['main_tag', 'number']]));

    expect($types[TAG_SIGNATURE])->toBe('string | number | undefined');
});

test('a key covered only through an empty placeholder still joins', function () {
    $types = reconciledTypes(reconciled([[TAG_SIGNATURE, 'string | undefined', UNTYPED_SIGNATURE_VALUE], ['_tag', 'boolean'], ['tag', 'number']]));

    expect($types[TAG_SIGNATURE])->toBe('string | boolean | undefined');
});

test('a filled signature goes back to its body value beside a key that cannot join', function (string $named, ?Closure $prepare) {
    $types = reconciledTypes(reconciled([[TAG_SIGNATURE, 'string | undefined', UNTYPED_SIGNATURE_VALUE], ['main_tag', $named]], $prepare));

    expect($types[TAG_SIGNATURE])->toBe(UNTYPED_SIGNATURE_VALUE);
})->with([
    'unknown' => ['unknown', null],
    'a class token no import brings' => ['Carbon', null],
]);

test('a key whose class its channel names joins the signature, its class kept on the signature\'s own channel', function () {
    $analysis = reconciled(
        [[TAG_SIGNATURE, 'string | undefined', UNTYPED_SIGNATURE_VALUE], ['main_tag', 'PostResource']],
        fn (MethodAnalysis $a) => $a->nestedResources['main_tag'] = PostResource::class,
    );

    expect(reconciledTypes($analysis)[TAG_SIGNATURE])->toBe('string | PostResource | undefined')
        ->and($analysis->classFqcns(TAG_SIGNATURE))->toBe([PostResource::class]);
});

test('a covered key brings its class token, whatever prints it', function (string $own, string $named, Closure $channels, string $expected, array $classes) {
    $analysis = reconciled([[TAG_SIGNATURE, $own], ['main_tag', $named]], $channels);

    expect(reconciledTypes($analysis)[TAG_SIGNATURE])->toBe($expected)
        ->and([...$analysis->channelFqcns(TAG_SIGNATURE), ...$analysis->wrapConstFqcns(TAG_SIGNATURE)])->toBe($classes);
})->with([
    'two models of one name' => ['User | undefined', 'User', function (MethodAnalysis $a): void {
        $a->modelFqcns = [TAG_SIGNATURE => CrmUser::class, 'main_tag' => User::class];
    }, 'User | User | undefined', [CrmUser::class, User::class]],
    'lists of two models of one name' => ['User[] | undefined', 'User[] | null', function (MethodAnalysis $a): void {
        $a->modelFqcns = [TAG_SIGNATURE => CrmUser::class, 'main_tag' => User::class];
    }, 'User[] | User[] | null | undefined', [CrmUser::class, User::class]],
    'one model on both' => ['User | undefined', 'User | null', function (MethodAnalysis $a): void {
        $a->modelFqcns = [TAG_SIGNATURE => User::class, 'main_tag' => User::class];
    }, 'User | null | undefined', [User::class]],
    'an enum wrap beside its enum' => ['StatusType | undefined', 'AsEnum<typeof Status>', function (MethodAnalysis $a): void {
        $a->directEnumFqcns[TAG_SIGNATURE] = Status::class;
        $a->inlineEnumResourceFqcns['main_tag'] = $a->wrappedEnums['main_tag'] = [Status::class];
    }, 'StatusType | AsEnum<typeof Status> | undefined', [Status::class, Status::class]],
    'columns picked off a model' => ['string | undefined', "Pick<User, 'id'>", function (MethodAnalysis $a): void {
        $a->inlineModelFqcns['main_tag'] = [User::class];
    }, "string | Pick<User, 'id'> | undefined", [User::class]],
    'a key its docblock types' => ['User | undefined', 'User', function (MethodAnalysis $a): void {
        $a->modelFqcns[TAG_SIGNATURE] = CrmUser::class;
        $a->inlineModelFqcns['main_tag'] = $a->declaredTokenFqcns['main_tag'] = [User::class];
    }, 'User | User | undefined', [CrmUser::class, User::class]],
]);

test('entries of one pattern keep each one\'s class, whether written, merged or folded over a union', function (Closure $build, array $classes) {
    $analysis = $build();
    resolve(IndexSignatureReconciler::class)->reconcile($analysis);

    expect(reconciledTypes($analysis)[TAG_SIGNATURE])->toBe(implode(' | ', array_fill(0, count($classes), 'User')).' | undefined')
        ->and($analysis->channelFqcns(TAG_SIGNATURE))->toBe($classes);
})->with([
    'two written entries' => [function (): MethodAnalysis {
        $analysis = new MethodAnalysis;
        $analysis->addSignatureEntry(TAG_SIGNATURE, ['type' => 'User', 'optional' => false, 'modelFqcn' => User::class]);
        $analysis->addSignatureEntry(TAG_SIGNATURE, ['type' => 'User', 'optional' => false, 'modelFqcn' => CrmUser::class]);

        return $analysis;
    }, [User::class, CrmUser::class]],
    'an entry written after a union' => [function (): MethodAnalysis {
        $analysis = reconciled(
            [['main_tag', 'User'], [TAG_SIGNATURE, 'User | undefined']],
            fn (MethodAnalysis $a) => $a->modelFqcns = [TAG_SIGNATURE => CrmUser::class, 'main_tag' => User::class],
        );
        $analysis->addSignatureEntry(TAG_SIGNATURE, ['type' => 'User', 'optional' => false, 'modelFqcn' => User::class]);

        return $analysis;
    }, [CrmUser::class, User::class]],
    'an entry a union is written after, in a shape' => [function (): MethodAnalysis {
        $union = reconciled(
            [['main_tag', 'User'], [TAG_SIGNATURE, 'User | undefined']],
            fn (MethodAnalysis $a) => $a->modelFqcns = [TAG_SIGNATURE => CrmUser::class, 'main_tag' => User::class],
        );
        $shape = ShapeWrites::signatureWritten(new ArrayShape, TAG_SIGNATURE, ['type' => 'User', 'optional' => false, 'modelFqcn' => User::class]);
        $analysis = new MethodAnalysis;
        ShapeLowering::into($analysis, ShapeWrites::merged($shape, ArrayShapes::ofAnalysis($union), false));

        return $analysis;
    }, [User::class, CrmUser::class]],
]);

test('entries that cannot join still know their own classes in a later reconcile', function () {
    $analysis = new MethodAnalysis;
    $analysis->addSignatureEntry(TAG_SIGNATURE, ['type' => 'User', 'optional' => false, 'modelFqcn' => User::class]);
    $analysis->addSignatureEntry(TAG_SIGNATURE, ['type' => 'unknown', 'optional' => false]);
    resolve(IndexSignatureReconciler::class)->reconcile($analysis);

    expect($analysis->properties)->toHaveCount(2);

    $analysis->properties[1]['type'] = 'PostResource | undefined';
    $analysis->properties[1]['ownChannels'] = ['nestedResources' => PostResource::class];
    resolve(IndexSignatureReconciler::class)->reconcile($analysis);

    expect($analysis->properties)->toHaveCount(1)
        ->and($analysis->properties[0]['type'])->toBe('User | PostResource | undefined')
        ->and($analysis->channelFqcns(TAG_SIGNATURE))->toBe([User::class, PostResource::class]);
});

test('a body-typed signature beside a key that cannot join is left as it is', function () {
    $analysis = reconciled([[TAG_SIGNATURE, 'string | undefined'], ['main_tag', 'unknown']]);

    expect(reconciledTypes($analysis)[TAG_SIGNATURE])->toBe('string | undefined')
        ->and($analysis->properties[0])->not->toHaveKey('bodyType');
});

test('a template signature takes in each one whose every key its pattern matches, and no other', function (array $entries, array $expected) {
    $entry = static fn (string $pattern, string $type): array => ["[key: `{$pattern}`]", $type, UNTYPED_SIGNATURE_VALUE];
    $types = reconciledTypes(reconciled(array_map($entry, array_keys($entries), $entries)));

    expect(array_values($types))->toBe($expected);
})->with([
    'a longer tail' => [['${string}_tag' => 'string | undefined', '${string}_a_tag' => 'number | undefined'], ['string | number | undefined', 'number | undefined']],
    'a longer head, written first' => [['ab${string}' => 'string | undefined', 'a${string}' => 'number | undefined'], ['string | undefined', 'number | string | undefined']],
    'a chain of three' => [
        ['a${string}' => 'string | undefined', 'abc${string}' => 'boolean | undefined', 'ab${string}' => 'number | undefined'],
        ['string | boolean | number | undefined', 'boolean | undefined', 'number | boolean | undefined'],
    ],
    'two spellings of one pattern' => [
        ['a${string}' => 'string | undefined', 'a${string}${string}' => 'number | undefined'],
        ['string | number | undefined', 'number | string | undefined'],
    ],
    'text between two placeholders' => [['${string}a${string}' => 'string | undefined', 'b${string}a' => 'number | undefined'], ['string | number | undefined', 'number | undefined']],
    'patterns that share only some keys' => [['x${string}' => 'number | undefined', '${string}_tag' => 'string | undefined'], ['number | undefined', 'string | undefined']],
    'patterns that share no key' => [['a${string}_tag' => 'string | undefined', 'b${string}_tag' => 'number | undefined'], ['string | undefined', 'number | undefined']],
]);

test('the first of two spellings of one pattern to settle takes every entry of the other', function (array $entries, string $type, array $classes) {
    $analysis = new MethodAnalysis;

    foreach ($entries as [$pattern, $value]) {
        $analysis->addSignatureEntry("[key: `{$pattern}`]", ['optional' => false, ...$value]);
    }

    resolve(IndexSignatureReconciler::class)->reconcile($analysis);

    expect($analysis->properties)->toHaveCount(2)
        ->and($analysis->properties[0]['type'])->toBe($type)
        ->and($analysis->classFqcns('[key: `by_${string}${string}`]'))->toBe($classes);
})->with([
    'scalars' => [
        [['by_${string}${string}', ['type' => 'string']], ['by_${string}', ['type' => 'boolean']], ['by_${string}', ['type' => 'number']]],
        'string | boolean | number | undefined',
        [],
    ],
    'two models of one name' => [
        [
            ['by_${string}${string}', ['type' => 'number']],
            ['by_${string}', ['type' => 'User', 'modelFqcn' => User::class]],
            ['by_${string}', ['type' => 'User', 'modelFqcn' => CrmUser::class]],
        ],
        'number | User | User | undefined',
        [User::class, CrmUser::class],
    ],
]);

test('a signature whose cast imports its type takes in no key, and none warns', function () {
    $analysis = new MethodAnalysis(casts: ['[key: string]' => ['type' => 'Money', 'import' => '@/types/money']]);
    $analysis->addProperty('total', ['type' => 'number', 'optional' => false]);
    $analysis->addProperty('[key: string]', ['type' => 'Money', 'optional' => false]);
    resolve(IndexSignatureReconciler::class)->reconcile($analysis, subject: 'S');

    expect(reconciledTypes($analysis))->toBe(['total' => 'number', '[key: string]' => 'Money'])
        ->and(AnalysisWarnings::all())->toBe([]);
});

test('a key two patterns match joins both, though neither pattern holds the other', function () {
    $types = reconciledTypes(reconciled([['x_tag', 'boolean'], ['[key: `x${string}`]', 'number | undefined'], [TAG_SIGNATURE, 'string | undefined']]));

    expect($types)->toBe([
        'x_tag' => 'boolean', '[key: `x${string}`]' => 'number | boolean | undefined', TAG_SIGNATURE => 'string | boolean | undefined',
    ]);
});

test('a template signature takes in no pattern that is untyped', function () {
    $types = reconciledTypes(reconciled([[TAG_SIGNATURE, 'string | undefined'], ['[key: `${string}_a_tag`]', 'unknown | undefined']]));

    expect($types[TAG_SIGNATURE])->toBe('string | undefined');
});

test('a number signature keeps nothing from a template one, which TypeScript never checks against it', function () {
    $types = reconciledTypes(reconciled([
        ['[key: `1${string}`]', 'string | undefined', UNTYPED_SIGNATURE_VALUE],
        ['12', 'boolean'],
        ['1st', 'number'],
        ['[key: number]', 'null'],
    ]));

    expect($types['[key: `1${string}`]'])->toBe('string | boolean | number | undefined')
        ->and($types['[key: number]'])->toBe('boolean | null');
});

test('an escaped placeholder is literal text, not a wildcard', function () {
    $types = reconciledTypes(reconciled([
        ['[key: `${string}\${x}`]', 'string | undefined', UNTYPED_SIGNATURE_VALUE],
        ['q${x}', 'number'],
        ['q_x', 'boolean'],
    ]));

    expect($types['[key: `${string}\${x}`]'])->toBe('string | number | undefined');
});

test('an escaped backslash is one literal backslash and an escaped CR one CR, as TypeScript reads them', function (string $signature, string $covered, string $uncovered) {
    $types = reconciledTypes(reconciled([[$signature, 'string | undefined', UNTYPED_SIGNATURE_VALUE], [$covered, 'number'], [$uncovered, 'boolean']]));

    expect($types[$signature])->toBe('string | number | undefined');
})->with([
    'after a placeholder' => ['[key: `${string}\\\\_tag`]', 'main\\_tag', 'main_tag'],
    'before a placeholder, which stays one' => ['[key: `a\\\\${string}`]', 'a\\x', 'ax'],
    'an escaped carriage return' => ['[key: `${string}\\r`]', "a\r", 'ar'],
]);

test('a folded union goes back to the last body value when an outer conflict appears', function () {
    $inner = reconciled([[TAG_SIGNATURE, 'string | undefined'], [TAG_SIGNATURE, 'number | undefined', UNTYPED_SIGNATURE_VALUE]]);
    $outer = new MethodAnalysis(properties: [
        ...$inner->properties,
        ['name' => 'main_tag', 'type' => 'unknown', 'optional' => false, 'description' => ''],
    ]);

    resolve(IndexSignatureReconciler::class)->reconcile($outer);

    expect(reconciledTypes($outer)[TAG_SIGNATURE])->toBe(UNTYPED_SIGNATURE_VALUE);
});

test('an FQCN channel on the signature\'s own name joins its entries, the channel kept', function () {
    $analysis = reconciled(
        [[TAG_SIGNATURE, 'string | undefined', UNTYPED_SIGNATURE_VALUE], [TAG_SIGNATURE, "'red' | undefined"]],
        fn (MethodAnalysis $a) => $a->directEnumFqcns[TAG_SIGNATURE] = Status::class,
    );

    expect($analysis->properties)->toHaveCount(1)
        ->and($analysis->properties[0]['type'])->toBe("string | 'red' | undefined")
        ->and($analysis->directEnumFqcns[TAG_SIGNATURE])->toBe(Status::class);
});

test('string and number literal types join the union', function () {
    $types = reconciledTypes(reconciled([
        [TAG_SIGNATURE, 'string | undefined', UNTYPED_SIGNATURE_VALUE],
        ['a_tag', "'x' | 'y'"],
        ['b_tag', '1 | -2.5'],
    ]));

    expect($types[TAG_SIGNATURE])->toBe("string | 'x' | 'y' | 1 | -2.5 | undefined");
});

test('a union keeps its undefined arm when another arm names undefined only inside it', function (string $named, string $expected) {
    $types = reconciledTypes(reconciled([[TAG_SIGNATURE, 'string | undefined', UNTYPED_SIGNATURE_VALUE], ['main_tag', $named]]));

    expect($types[TAG_SIGNATURE])->toBe($expected);
})->with([
    'a string literal' => ["'undefined' | 'defined'", "string | 'undefined' | 'defined' | undefined"],
    'a Record value' => ['Record<string, number | undefined>', 'string | Record<string, number | undefined> | undefined'],
    'a nested signature' => [
        '{ "[key: `${string}_tag`]": string | undefined }',
        'string | { "[key: `${string}_tag`]": string | undefined } | undefined',
    ],
]);

test('a string literal holding a backslash joins the union as its unescaped twin does', function (string $cast, string $twin) {
    $typeWith = fn (string $literal): string => reconciledTypes(reconciled(
        [[TAG_SIGNATURE, 'number | undefined', UNTYPED_SIGNATURE_VALUE]],
        casts: ['state_tag' => $literal],
    ))[TAG_SIGNATURE];

    expect($typeWith($cast))->toBe("number | {$cast} | undefined")
        ->and($typeWith($twin))->toBe("number | {$twin} | undefined");
})->with([
    'an undefined in single quotes' => ["'it\\'s | undefined | x'", "'its | undefined | x'"],
    'a null in single quotes' => ["'it\\'s | null | x'", "'its | null | x'"],
    'an undefined in double quotes' => ['"q\\" | undefined | r"', '"q | undefined | r"'],
    'an escaped backslash' => ["'a\\\\' | 'b'", "'a' | 'b'"],
]);

// A template literal's text is a value, as a string literal's is; a class in its placeholder still needs an import.
test('a template literal joins the union unless its placeholder names a class', function (string $cast, string $expected) {
    $types = reconciledTypes(reconciled([[TAG_SIGNATURE, 'number | undefined', UNTYPED_SIGNATURE_VALUE]], casts: ['state_tag' => $cast]));

    expect($types[TAG_SIGNATURE])->toBe($expected);
})->with([
    'text around a string placeholder' => ['`User-${string}`', 'number | `User-${string}` | undefined'],
    'a class in the placeholder' => ['`${User}-x`', UNTYPED_SIGNATURE_VALUE],
]);

test('a lone fill is never put back, whatever its type', function () {
    $analysis = reconciled([[TAG_SIGNATURE, 'Carbon | undefined', UNTYPED_SIGNATURE_VALUE]]);

    expect($analysis->properties[0])->toMatchArray(['type' => 'Carbon | undefined', 'bodyType' => UNTYPED_SIGNATURE_VALUE]);
});

test('a cast key a publisher lays over the analysis joins the union in place of the analysis\'s own type', function () {
    $types = reconciledTypes(reconciled(
        [[TAG_SIGNATURE, 'string | undefined', UNTYPED_SIGNATURE_VALUE], ['main_tag', 'PostResource']],
        fn (MethodAnalysis $a) => $a->nestedResources['main_tag'] = PostResource::class,
        ['main_tag' => 'number', 'extra_tag' => 'boolean'],
    ));

    expect($types[TAG_SIGNATURE])->toBe('string | number | boolean | undefined');
});

test('a cast key naming a class puts the fill back', function () {
    $analysis = reconciled([[TAG_SIGNATURE, 'string | undefined', UNTYPED_SIGNATURE_VALUE]], casts: ['extra_tag' => 'Money']);
    $types = reconciledTypes($analysis);

    expect($types[TAG_SIGNATURE])->toBe(UNTYPED_SIGNATURE_VALUE);
});

test('unseen inherited keys put back every changed value and leave body values alone', function () {
    $analysis = reconciled([
        [TAG_SIGNATURE, 'string | number | undefined', UNTYPED_SIGNATURE_VALUE],
        ['[key: `${string}_label`]', 'string | undefined'],
        ['price_tag', 'number'],
    ], unseen: true);

    expect(reconciledTypes($analysis))->toMatchArray([
        TAG_SIGNATURE => UNTYPED_SIGNATURE_VALUE,
        '[key: `${string}_label`]' => 'string | undefined',
    ]);
});

test('a fill an earlier reconcile put back unions once the key beside it can join', function () {
    $analysis = reconciled([[TAG_SIGNATURE, 'string | undefined', UNTYPED_SIGNATURE_VALUE], ['main_tag', 'unknown']]);

    expect($analysis->properties[0])->toMatchArray(['type' => UNTYPED_SIGNATURE_VALUE, 'fillType' => 'string | undefined']);

    resolve(IndexSignatureReconciler::class)->reconcile($analysis, ['main_tag' => ['type' => 'number', 'import' => null]]);

    expect(reconciledTypes($analysis)[TAG_SIGNATURE])->toBe('string | number | undefined');
});

test('a union re-unions from its own value, so a retyped key leaves no earlier arm behind', function () {
    $analysis = reconciled([[TAG_SIGNATURE, 'string | undefined'], ['main_tag', 'number']]);
    $analysis->properties[1]['type'] = 'boolean';

    resolve(IndexSignatureReconciler::class)->reconcile($analysis);

    expect(reconciledTypes($analysis)[TAG_SIGNATURE])->toBe('string | boolean | undefined');
});

test('a put-back fold keeps the fills of every entry it folds, joined', function () {
    $inner = reconciled([[TAG_SIGNATURE, 'string | undefined', UNTYPED_SIGNATURE_VALUE], [TAG_SIGNATURE, 'boolean | undefined']]);
    $outer = new MethodAnalysis(properties: [
        ...$inner->properties,
        ['name' => TAG_SIGNATURE, 'type' => 'number | undefined', 'optional' => false, 'description' => ''],
        ['name' => 'main_tag', 'type' => 'unknown', 'optional' => false, 'description' => ''],
    ]);

    resolve(IndexSignatureReconciler::class)->reconcile($outer);

    expect($outer->properties)->toHaveCount(2)
        ->and($outer->properties[0])->toMatchArray([
            'type' => 'boolean | number | undefined',
            'fillType' => 'string | boolean | number | undefined',
        ]);
});

test('a string signature takes in every named key', function () {
    $types = reconciledTypes(reconciled([['by', 'string'], ['z', 'boolean'], ['[key: string]', 'number']]));

    expect($types['[key: string]'])->toBe('number | string | boolean');
});

test('a string signature admits undefined only where a key it covers may be absent', function (bool $optional, string $expected) {
    $types = reconciledTypes(reconciled(
        [['n', 'number'], ['[key: string]', 'number']],
        function (MethodAnalysis $a) use ($optional): void {
            $a->properties[0]['optional'] = $optional;
        },
    ));

    expect($types['[key: string]'])->toBe($expected);
})->with([
    'a key always sent' => [false, 'number'],
    'an optional key' => [true, 'number | undefined'],
]);

test('a number signature takes in the names TypeScript reads as a number\'s', function (string $key, string $expected) {
    $types = reconciledTypes(reconciled([[$key, 'boolean'], ['[key: number]', 'string']]));

    expect($types['[key: number]'])->toBe($expected);
})->with([
    'NaN' => ['NaN', 'string | boolean'],
    'Infinity' => ['Infinity', 'string | boolean'],
    '-1' => ['-1', 'string | boolean'],
    '0.5' => ['0.5', 'string | boolean'],
    '0.00001' => ['0.00001', 'string | boolean'],
    '1e-7' => ['1e-7', 'string | boolean'],
    '1e+21' => ['1e+21', 'string | boolean'],
    '100000000000000000000' => ['100000000000000000000', 'string | boolean'],
    '1.0' => ['1.0', 'string'],
    '1e3' => ['1e3', 'string'],
    '.5' => ['.5', 'string'],
    '00' => ['00', 'string'],
    '-0' => ['-0', 'string'],
    'a word' => ['total', 'string'],
]);

test('a string signature takes in a number and a template signature, wherever it stands', function (array $entries) {
    $types = reconciledTypes(reconciled($entries));

    expect($types['[key: string]'])->toBe('string | boolean | number | undefined')
        ->and($types['[key: number]'])->toBe('boolean')
        ->and($types[TAG_SIGNATURE])->toBe('number | undefined');
})->with([
    'last' => [[['[key: number]', 'boolean'], [TAG_SIGNATURE, 'number | undefined'], ['[key: string]', 'string']]],
    'first' => [[['[key: string]', 'string'], ['[key: number]', 'boolean'], [TAG_SIGNATURE, 'number | undefined']]],
]);

test('a string signature beside a template one takes the value the template settles on', function () {
    $types = reconciledTypes(reconciled([['[key: string]', 'string'], ['main_tag', 'number'], [TAG_SIGNATURE, 'boolean | undefined']]));

    expect($types)->toMatchArray([
        TAG_SIGNATURE => 'boolean | number | undefined',
        '[key: string]' => 'string | number | boolean | undefined',
    ]);
});

test('a string signature takes in every entry of a pattern beside it, not the last alone', function (array $types, array $models, string $expected) {
    $analysis = new MethodAnalysis;

    foreach ($types as $index => $type) {
        $analysis->addSignatureEntry(TAG_SIGNATURE, ['type' => $type, 'optional' => false, ...(isset($models[$index]) ? ['modelFqcn' => $models[$index]] : [])]);
    }

    $analysis->addProperty('[key: string]', ['type' => 'number', 'optional' => false]);
    resolve(IndexSignatureReconciler::class)->reconcile($analysis);

    expect(reconciledTypes($analysis)['[key: string]'])->toBe($expected)
        ->and($analysis->channelFqcns('[key: string]'))->toBe($models)
        ->and(array_is_list($analysis->properties))->toBeTrue();
})->with([
    'scalars' => [['boolean', 'string'], [], 'number | boolean | string | undefined'],
    'two models of one name' => [['User', 'User'], [User::class, CrmUser::class], 'number | User | User | undefined'],
]);

test('a string signature takes in no key a variant row holds, which prints as an intersection\'s arm', function () {
    $types = reconciledTypes(reconciled([['id', 'string'], [VariantRows::key('kind'), "{ kind: 'a' } | { kind: 'b' }"], ['[key: string]', 'number']]));

    expect($types['[key: string]'])->toBe('number | string');
});

test('a key a publisher casts to a class its own value holds joins with that class', function (string $cast, string $expected, array $classes) {
    $analysis = reconciled(
        [['main_tag', 'User'], [TAG_SIGNATURE, 'number | undefined']],
        fn (MethodAnalysis $a) => $a->modelFqcns['main_tag'] = User::class,
        ['main_tag' => $cast],
    );

    expect(reconciledTypes($analysis)[TAG_SIGNATURE])->toBe($expected)
        ->and($analysis->channelFqcns(TAG_SIGNATURE))->toBe($classes);
})->with([
    'the class' => ['User[] | null', 'number | User[] | null | undefined', [User::class]],
    'no class' => ['string', 'number | string | undefined', []],
    'a class its value does not hold' => ['Post', 'number | undefined', []],
]);

test('a signature that already admits every value takes in no key', function (string $own, string $named) {
    expect(reconciledTypes(reconciled([['[key: string]', $own], ['x', $named]]))['[key: string]'])->toBe($own);
})->with([
    'any beside an untyped key' => ['any', 'unknown'],
    'any beside a typed key' => ['any', 'number'],
    'unknown' => ['unknown', 'number'],
]);

test('a string signature keeps its own value beside a key nothing types', function () {
    expect(reconciledTypes(reconciled([['x', 'unknown'], ['y', 'string'], ['[key: string]', 'number']]))['[key: string]'])->toBe('number');
});

test('a union stands under a later reconcile that sees unseen keys, as it only widens the own value', function () {
    $analysis = reconciled(
        [[TAG_SIGNATURE, 'User | undefined'], ['main_tag', 'PostResource'], ['x_tag', 'User']],
        function (MethodAnalysis $a): void {
            $a->modelFqcns = [TAG_SIGNATURE => CrmUser::class, 'x_tag' => User::class];
            $a->nestedResources['main_tag'] = PostResource::class;
        },
    );

    resolve(IndexSignatureReconciler::class)->reconcile($analysis, inheritsUnseenKeys: true);

    expect(reconciledTypes($analysis)[TAG_SIGNATURE])->toBe('User | PostResource | User | undefined')
        ->and($analysis->properties[0]['bodyType'])->toBe('User | undefined')
        ->and($analysis->channelFqcns(TAG_SIGNATURE))->toBe([CrmUser::class, User::class, PostResource::class]);
});

test('a second reconcile or another order of the entries changes no type', function (int $seed) {
    $random = new Randomizer(new Xoshiro256StarStar($seed));
    $pick = static fn (array $of): string => $of[$random->getInt(0, count($of) - 1)];
    $signatures = [
        '[key: string]', '[key: number]', '[key: `x_${string}`]', '[key: `x_a${string}`]', '[key: `${string}_b`]',
        '[key: `x_${string}${string}`]',
    ];
    $types = ['string', 'number', 'boolean', 'null', 'string | null', 'string[]', '{ id: number }'];
    $arms = static fn (MethodAnalysis $analysis): array => collect($analysis->properties)
        ->map(static fn (array $row): string => $row['name'].': '
            .collect(TsTypeString::splitTopLevelUnion($row['type']))->sort()->implode(' | '))
        ->sort()->values()->all();

    foreach (range(1, 500) as $_) {
        $entries = [];

        foreach (range(1, $random->getInt(2, 4)) as $_) {
            $entries[] = [$pick($signatures), $pick($types)];
        }

        foreach ($random->pickArrayKeys(['x_a' => 1, 'x_a_b' => 1, 'y' => 1, 'z1' => 1], $random->getInt(1, 3)) as $key) {
            $entries[] = [$key, $pick($types)];
        }

        $analysis = reconciled($entries);
        $settled = $arms($analysis);
        resolve(IndexSignatureReconciler::class)->reconcile($analysis);

        expect($arms($analysis))->toBe($settled, 'again: '.json_encode($entries))
            ->and($arms(reconciled($random->shuffleArray($entries))))->toBe($settled, 'order: '.json_encode($entries));
    }
})->with([1, 2, 3, 193]);

test('a union merged into another analysis starts again from its own value and class', function () {
    $inner = reconciled(
        [['main_tag', 'User'], [TAG_SIGNATURE, 'User | undefined']],
        fn (MethodAnalysis $a) => $a->modelFqcns = [TAG_SIGNATURE => CrmUser::class, 'main_tag' => User::class],
    );
    $outer = new MethodAnalysis;
    $outer->merge($inner);
    $outer->properties[0]['type'] = 'number';
    $outer->forgetChannels('main_tag');

    resolve(IndexSignatureReconciler::class)->reconcile($outer);

    expect(reconciledTypes($outer)[TAG_SIGNATURE])->toBe('User | number | undefined')
        ->and($outer->channelFqcns(TAG_SIGNATURE))->toBe([CrmUser::class]);
});

test('unions two branches join keep each branch\'s own class apart from the keys it covered', function () {
    $branch = fn (string $signed, string $named): KeyValue => (function () use ($signed, $named): KeyValue {
        $analysis = reconciled(
            [[TAG_SIGNATURE, 'User | undefined'], ['main_tag', 'User']],
            fn (MethodAnalysis $a) => $a->modelFqcns = [TAG_SIGNATURE => $signed, 'main_tag' => $named],
        );

        return KeyValue::of($analysis, $analysis->properties[0]);
    })();
    $joined = KeyValue::joined([$branch(CrmUser::class, User::class), $branch(User::class, CrmUser::class)]);
    $own = $joined->uncovered();

    expect($joined->type())->toBe('User | User | undefined')
        ->and($joined->channels['inlineModelFqcns'] ?? [])->toBe([CrmUser::class, User::class])
        ->and($own->type())->toBe('User | undefined | User')
        ->and($own->channels['inlineModelFqcns'] ?? [])->toBe([CrmUser::class, User::class]);
});

test('a signature left alone after a union goes back to its own value', function () {
    $analysis = reconciled(
        [[TAG_SIGNATURE, 'string | undefined'], ['main_tag', 'PostResource']],
        fn (MethodAnalysis $a) => $a->nestedResources['main_tag'] = PostResource::class,
    );
    $analysis->dropKeys(['main_tag']);

    resolve(IndexSignatureReconciler::class)->reconcile($analysis);

    expect($analysis->properties)->toBe([['name' => TAG_SIGNATURE, 'type' => 'string | undefined', 'optional' => false, 'description' => '']])
        ->and($analysis->hasFqcnChannel(TAG_SIGNATURE))->toBeFalse();
});

test('a signature a cast retypes takes in no class, as its channels are fit to the cast\'s text', function () {
    $analysis = reconciled(
        [['[key: string]', 'number'], ['owner', 'User'], ['id', 'number']],
        fn (MethodAnalysis $a) => $a->modelFqcns['owner'] = User::class,
        ['[key: string]' => 'number'],
    );

    expect(reconciledTypes($analysis)['[key: string]'])->toBe('number')
        ->and($analysis->hasFqcnChannel('[key: string]'))->toBeFalse();
});

// A method's cast is one more value of its key, so a signature it types joins like any other and one answer stands
// whichever reconcile first can join it; only a publisher's own cast is the text that publishes.
describe('a signature a method casts', function () {
    $castOver = fn (string $type, ?string $import = null): Closure => function (MethodAnalysis $a) use ($type, $import): void {
        $a->casts['[key: string]'] = ['type' => $type, 'import' => $import];
        $a->modelFqcns['owner'] = User::class;
    };

    test('takes in a class key, in this reconcile or a later one', function () use ($castOver) {
        $analysis = reconciled([['[key: string]', 'number'], ['owner', 'User'], ['total', 'unknown']], $castOver('number'));

        expect(reconciledTypes($analysis)['[key: string]'])->toBe('number');

        resolve(IndexSignatureReconciler::class)->reconcile($analysis, ['total' => ['type' => 'string', 'import' => null]]);

        expect(reconciledTypes($analysis)['[key: string]'])->toBe('number | User | string')
            ->and($analysis->channelFqcns('[key: string]'))->toBe([User::class])
            ->and($analysis->casts)->toBe([])
            ->and($analysis->methodCasts())->toBe(['[key: string]' => ['type' => 'number', 'import' => null]]);
    });

    test('joins no class behind a name the cast\'s text does not spell', function () {
        $analysis = reconciled(
            [['[key: string]', 'number'], ['owner', 'User']],
            function (MethodAnalysis $a): void {
                $a->casts['[key: string]'] = ['type' => 'number', 'import' => null];
                $a->modelFqcns = ['[key: string]' => CrmUser::class, 'owner' => User::class];
            },
        );

        expect($analysis->channelFqcns('[key: string]'))->toBe([User::class])
            ->and($analysis->carried['models'] ?? [])->toBe([CrmUser::class]);
    });

    test('keeps the cast\'s text over two entries of its pattern', function () {
        $analysis = reconciled(
            [[TAG_SIGNATURE, 'User | null'], ['id', 'number'], [TAG_SIGNATURE, 'User | null']],
            function (MethodAnalysis $a): void {
                $a->casts[TAG_SIGNATURE] = ['type' => 'User | null', 'import' => null];
                $a->modelFqcns[TAG_SIGNATURE] = User::class;
            },
        );

        expect(reconciledTypes($analysis))->toBe([TAG_SIGNATURE => 'User | null', 'id' => 'number'])
            ->and($analysis->channelFqcns(TAG_SIGNATURE))->toBe([User::class]);
    });
});

test('a publisher\'s cast over a signature keeps every class its entries hold, for its text to spell', function () {
    $analysis = reconciled(
        [[TAG_SIGNATURE, 'User | undefined'], [TAG_SIGNATURE, UNTYPED_SIGNATURE_VALUE], ['main_tag', 'PostResource']],
        function (MethodAnalysis $a): void {
            $a->modelFqcns[TAG_SIGNATURE] = User::class;
            $a->nestedResources['main_tag'] = PostResource::class;
        },
        [TAG_SIGNATURE => 'User | null'],
    );

    expect($analysis->channelFqcns(TAG_SIGNATURE))->toBe([User::class]);
});

test('a plain signature takes in the class a publisher casts a template signature it covers to', function () {
    $analysis = reconciled(
        [['[key: string]', 'string'], [TAG_SIGNATURE, 'User | undefined']],
        fn (MethodAnalysis $a) => $a->modelFqcns[TAG_SIGNATURE] = User::class,
        [TAG_SIGNATURE => 'User | null'],
    );

    expect(reconciledTypes($analysis)['[key: string]'])->toBe('string | User | null')
        ->and($analysis->channelFqcns('[key: string]'))->toBe([User::class]);
});

test('a publisher\'s cast that makes a covered key optional admits undefined', function (array $optional, string $expected) {
    $analysis = new MethodAnalysis;
    $analysis->addProperty('[key: string]', ['type' => 'string', 'optional' => false]);
    $analysis->addProperty('total', ['type' => 'number', 'optional' => true]);

    resolve(IndexSignatureReconciler::class)->reconcile($analysis, optionalCasts: $optional);

    expect(reconciledTypes($analysis)['[key: string]'])->toBe($expected);
})->with([
    'the analysis\'s own flag' => [[], 'string | number | undefined'],
    'a cast that requires the key' => [['total' => false], 'string | number'],
    'a cast that makes it optional' => [['total' => true], 'string | number | undefined'],
]);

test('overOwnValues() shows its pass each signature\'s own value and class, then joins what the pass left', function () {
    $analysis = reconciled(
        [[TAG_SIGNATURE, 'User | undefined'], ['main_tag', 'PostResource'], ['id', 'number']],
        function (MethodAnalysis $a): void {
            $a->modelFqcns[TAG_SIGNATURE] = CrmUser::class;
            $a->nestedResources['main_tag'] = PostResource::class;
        },
    );
    $seen = [];

    resolve(IndexSignatureReconciler::class)->overOwnValues($analysis, function () use ($analysis, &$seen): void {
        $seen = [reconciledTypes($analysis)[TAG_SIGNATURE], $analysis->channelFqcns(TAG_SIGNATURE)];
        $analysis->retypeClassLess('main_tag', 'string');
    });

    expect($seen)->toBe(['User | undefined', [CrmUser::class]])
        ->and(reconciledTypes($analysis)[TAG_SIGNATURE])->toBe('User | string | undefined')
        ->and($analysis->channelFqcns(TAG_SIGNATURE))->toBe([CrmUser::class]);
});
