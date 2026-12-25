<?php

declare(strict_types=1);

use AbeTwoThree\LaravelTsPublish\Ast\Analysis\MethodAnalysis;
use AbeTwoThree\LaravelTsPublish\Ast\Composition\IndexSignatureReconciler;
use AbeTwoThree\LaravelTsPublish\Support\AnalysisWarnings;
use AbeTwoThree\LaravelTsPublish\Support\VariantRows;
use AbeTwoThree\LaravelTsPublish\Tests\Fixtures\Http\Resources\JsonApi\SameColumnsSignatureApiResource;
use AbeTwoThree\LaravelTsPublish\Transformers\ResourceTransformer;
use Illuminate\Http\Resources\JsonApi\JsonApiResource;
use Workbench\App\Enums\Status;
use Workbench\App\Http\Resources\PostResource;
use Workbench\App\Models\Artist;
use Workbench\App\Models\Post;
use Workbench\App\Models\User;
use Workbench\App\Models\Venue;
use Workbench\Crm\Models\User as CrmUser;

/**
 * The key and signature each warning of one publisher's reconcile names, over entries of a name, type and `?`.
 *
 * @param  list<array{0: string, 1: string, 2?: bool}>  $entries
 * @param  array<string, string|array{type: string, import: string|null}>  $casts  a publisher's casts, by key
 * @return list<string>
 */
function signatureConflicts(array $entries, array $casts = [], ?Closure $prepare = null, bool $unseen = false): array
{
    $analysis = new MethodAnalysis;

    foreach ($entries as $entry) {
        $analysis->addProperty($entry[0], ['type' => $entry[1], 'optional' => $entry[2] ?? false]);
    }

    if ($prepare !== null) {
        $prepare($analysis);
    }

    AnalysisWarnings::reset();
    resolve(IndexSignatureReconciler::class)->reconcile(
        $analysis,
        array_map(static fn (string|array $cast): array => is_array($cast) ? $cast : ['type' => $cast, 'import' => null], $casts),
        $unseen,
        subject: 'Subject',
    );

    return array_map(static function (array $warning): string {
        $quoted = explode('"', $warning['message']);

        return $quoted[1].' under '.$quoted[3].(str_contains($warning['message'], 'widen that cast') ? ' (cast)' : '');
    }, AnalysisWarnings::all());
}

const STRING_SIGNATURE = '[key: string]';

test('a key whose value admits no union warns, and the typed keys beside it do not', function () {
    expect(signatureConflicts([['a', 'unknown'], ['b', 'string'], ['c', 'Opaque'], [STRING_SIGNATURE, 'number']]))
        ->toBe(['a under [key: string]', 'c under [key: string]']);
});

test('a signature never warns about itself, nor one that admits every value', function (string $signature, array $castKeys) {
    expect(signatureConflicts([['a', 'unknown'], ['b', 'string'], [STRING_SIGNATURE, $signature]], $castKeys))->toBe([]);
})->with([
    'any in the body' => ['any', []],
    'unknown in the body' => ['unknown', []],
    'a cast to any' => ['number', [STRING_SIGNATURE => 'any']],
    'a cast to unknown' => ['number', [STRING_SIGNATURE => 'unknown']],
    'a cast to unknown | null' => ['number', [STRING_SIGNATURE => 'unknown | null']],
]);

test('a publisher\'s cast over a signature warns about a key its text does not admit', function (string $cast, string $key, bool $fits) {
    expect(signatureConflicts([['a', $key], [STRING_SIGNATURE, 'number']], [STRING_SIGNATURE => $cast]))
        ->toBe($fits ? [] : ['a under [key: string] (cast)']);
})->with([
    'the same type' => ['number', 'number', true],
    'another type' => ['number', 'string', false],
    'a literal of the type' => ['string | number', "'a' | 1", true],
    'a literal of another type' => ['number', "'a'", false],
    'a boolean literal' => ['boolean', 'true', true],
    'boolean under both its literals' => ['number | true | false', 'boolean', true],
    'boolean under one of them' => ['number | true', 'boolean', false],
    'null' => ['string', 'string | null', false],
    'an object under an object' => ['{ id: number | string }', '{ id: number }', true],
    'a name no key\'s class publishes under may stand for any type' => ['Money', 'number', true],
    'such a name may stand for unknown too' => ['Money | null', 'unknown', true],
    'unknown under a type that is known' => ['Record<string, unknown> | null', 'unknown', false],
    'null under a type of objects' => ['Record<string, unknown>', 'Record<string, number> | null', false],
    'a scalar under a Record' => ['Record<string, unknown>', 'number', false],
    'an object under scalars' => ['string | number', '{ id: number }', false],
    'a list under scalars' => ['string | null', 'string[]', false],
    'a scalar under a list' => ['string[]', 'string', false],
    'a list of another element' => ['string[]', 'number[]', false],
    'an untyped list' => ['string[]', 'unknown[]', false],
    'a wide type under its literals' => ["'a' | 'b'", 'string', false],
    'another literal' => ["'a' | 'b'", "'c'", false],
    'a date under scalars' => ['string | number', 'Date', false],
]);

test('a cast that names the signature\'s own model warns about what is no such model', function (string|array $cast, string $type, array $models, array $expected) {
    expect(signatureConflicts(
        [['a', $type], [STRING_SIGNATURE, 'User']],
        [STRING_SIGNATURE => $cast],
        static function (MethodAnalysis $analysis) use ($models): void {
            $analysis->modelFqcns = array_filter(['a' => $models[0] ?? null, STRING_SIGNATURE => User::class]);
        },
    ))->toBe($expected);
})->with([
    'the model itself' => ['User | null', 'User', [User::class], []],
    'another model of its name' => ['User | null', 'User', [CrmUser::class], ['a under [key: string] (cast)']],
    'another model in a list' => ['User[]', 'User[]', [CrmUser::class], ['a under [key: string] (cast)']],
    'a model of another name' => ['User', 'Post', [Post::class], ['a under [key: string] (cast)']],
    'a number' => ['User', 'number', [], ['a under [key: string] (cast)']],
    'some of its keys' => ['User', "Pick<User, 'id'>", [User::class], []],
    'the model as an event publishes it' => ['User', 'Partial<User>', [User::class], ['a under [key: string] (cast)']],
    'a number, where the cast imports its own `User`' => [['type' => 'User', 'import' => '@/types/user'], 'number', [], []],
    'another model, where the cast imports its own `User`' => [['type' => 'User', 'import' => '@/types/user'], 'User', [CrmUser::class], []],
]);

test('a model whose columns the cast\'s model shares never warns, whichever of the two the cast names', function (string $shape, string $held, string $own) {
    $models = ['Venue' => Venue::class, 'Artist' => Artist::class];

    expect(signatureConflicts(
        [['a', sprintf($shape, $held)], [STRING_SIGNATURE, sprintf($shape, $own)]],
        [STRING_SIGNATURE => sprintf($shape, $own).' | null'],
        static function (MethodAnalysis $analysis) use ($models, $held, $own): void {
            $analysis->inlineModelFqcns = ['a' => [$models[$held]], STRING_SIGNATURE => [$models[$own]]];
        },
    ))->toBe([]);
})->with([
    'the model' => ['%s'],
    'a list' => ['%s[]'],
    'an object\'s member' => ['{ v: %s }'],
])->with([
    'an Artist under a Venue' => ['Artist', 'Venue'],
    'a Venue under an Artist' => ['Venue', 'Artist'],
]);

test('a JSON:API resource never warns about a model whose columns the signature\'s model shares', function () {
    $attributes = new ResourceTransformer(SameColumnsSignatureApiResource::class)->properties['attributes']['type'];

    expect($attributes)->toBe('{ x_main: Artist; [key: `x_${string}`]: Venue | null; y_main: Venue; [key: `y_${string}`]: Artist | null }')
        ->and(AnalysisWarnings::all())->toBe([]);
})->skip(fn (): bool => ! class_exists(JsonApiResource::class), 'JsonApiResource needs Laravel 12.45');

test('a key a cast leaves optional needs undefined in a cast signature', function (string $cast, array $expected) {
    expect(signatureConflicts([['a', 'number', true], [STRING_SIGNATURE, 'number']], [STRING_SIGNATURE => $cast]))->toBe($expected);
})->with([
    'without it' => ['number', ['a under [key: string] (cast)']],
    'with it' => ['number | undefined', []],
]);

test('an enum fits a cast signature by the values its alias stands for', function (string $cast, array $expected) {
    expect(signatureConflicts(
        [['a', 'StatusType'], [STRING_SIGNATURE, 'number']],
        [STRING_SIGNATURE => $cast],
        static function (MethodAnalysis $analysis): void {
            $analysis->directEnumFqcns['a'] = Status::class;
        },
    ))->toBe($expected);
})->with([
    'its backing type' => ['number', []],
    'another type' => ['string', ['a under [key: string] (cast)']],
]);

test('a publisher\'s cast whose text may admit a key never warns about it', function (string $cast, string $key, string $channel = '', string $class = '') {
    expect(signatureConflicts(
        [['a', $key], [STRING_SIGNATURE, 'number']],
        [STRING_SIGNATURE => $cast],
        static function (MethodAnalysis $analysis) use ($channel, $class): void {
            if ($channel !== '') {
                $analysis->{$channel}['a'] = str_starts_with($channel, 'inline') ? [$class] : $class;
            }
        },
    ))->toBe([]);
})->with([
    'a Record of any value' => ['Record<string, unknown>', 'Record<string, number>'],
    'a Record of any over an object' => ['Record<string, any>', '{ x: number }'],
    'a Record or a list' => ['Record<string, unknown> | unknown[] | null', 'Record<string, unknown> | null'],
    'a list of an enum' => ['number[]', 'StatusType[]', 'inlineEnumFqcns', Status::class],
    'an object over a model\'s keys' => ['object', 'Partial<User>', 'modelFqcns', User::class],
    'an object over a resource' => ['object', 'PostResource', 'nestedResources', PostResource::class],
    'an object over a wrapped enum' => ['object', 'AsEnum<typeof Status>', 'inlineEnumResourceFqcns', Status::class],
    'an object over an object literal' => ['object', '{ id: number }'],
    'a Record of what an optional member holds' => ['Record<string, string | number>', '{ id: number; note?: string | undefined }'],
    'a key cast to any' => ['string', 'any'],
    'a name that may stand for any type' => ['string', 'Money'],
    'a list of literals' => ['string[]', "('a' | 'b')[]"],
    'an empty list' => ['string[]', 'never[]'],
    'a tuple' => ['unknown[]', '[string, number]'],
    'a template literal' => ['string', '`x_${number}`'],
    'a string under a template literal' => ['`${string}`', 'string'],
    'a literal in other quotes' => ["'a' | 'b'", '"a"'],
    'an object a model may match' => ['{ id: number }', 'User', 'modelFqcns', User::class],
    'an empty object type' => ['{}', 'string'],
    'every value but null and undefined, with both' => ['{} | null | undefined', 'unknown'],
]);

test('a signature covers another, which a cast\'s text must admit too', function () {
    expect(signatureConflicts([['[key: `x_${string}`]', 'string | undefined'], [STRING_SIGNATURE, 'number']], [STRING_SIGNATURE => 'number']))
        ->toBe(['[key: `x_${string}`] under [key: string] (cast)']);
});

test('a nested object names each key its signature cannot hold by the path to it', function (string $type, array $expected) {
    expect(signatureConflicts([['row', $type]]))->toBe($expected);
})->with([
    'one level down' => ['{ a: unknown; b: string; [key: string]: number }', ['row.a under [key: string]']],
    'a list\'s element' => ['{ a: unknown; [key: string]: number }[]', ['row[].a under [key: string]']],
    'a Record\'s value' => ['Record<string, { a: unknown; [key: string]: number }>', ['row[].a under [key: string]']],
    'an arm beside null' => ['({ a: unknown; [key: string]: number } | null)[]', ['row[].a under [key: string]']],
    'two levels down, a quoted key' => ['{ in: { "a-b": unknown; [key: string]: number } }', ['row.in.a-b under [key: string]']],
    'an intersection' => ['{ c: number } & { a: unknown; [key: string]: number }', ['row.a under [key: string]']],
    'a signature that took its keys in' => ['{ a: string; [key: string]: number | string }', []],
    'a signature nothing types' => ['{ a: string; [key: string]: unknown }', []],
    'typed keys beside an untyped one' => ['{ a: unknown; b: string; [key: string]: number }', ['row.a under [key: string]']],
    'an optional key' => ['{ a?: number; [key: string]: number }', ['row.a under [key: string]']],
    'an untyped key under an imported name, which may stand for `any`' => ['{ a: unknown; [key: string]: Json }', []],
]);

test('a signature that kept its own value over typed keys warns about each its type cannot hold', function () {
    // A neighbour holds the class the cast's text names, so nothing says that the name is what kept `a` out.
    expect(signatureConflicts(
        [['row', '{ a: User | null; b: User; c: string; [key: string]: string }']],
        [],
        static function (MethodAnalysis $analysis): void {
            $analysis->inlineModelFqcns['row'] = [User::class];
        },
    ))->toBe(['row.a under [key: string]', 'row.b under [key: string]']);
});

test('a cast\'s own text never warns about the keys it writes', function () {
    $text = '{ a: unknown; [key: string]: number }';

    expect(signatureConflicts([['row', $text]], ['row' => $text]))->toBe([])
        ->and(signatureConflicts([['row', $text]], [], static function (MethodAnalysis $analysis) use ($text): void {
            $analysis->casts['row'] = ['type' => $text, 'import' => null];
        }))->toBe([]);
});

test('two classes of one name each join, so neither warns', function () {
    expect(signatureConflicts([['a', 'User'], ['b', 'User'], [STRING_SIGNATURE, 'number']], [], static function (MethodAnalysis $analysis): void {
        $analysis->modelFqcns = ['a' => User::class, 'b' => CrmUser::class];
    }))->toBe([]);
});

test('a key cast to an imported type warns where the signature names a class of its own alike, and one of that class does not', function () {
    $entries = [['x_a', 'User'], ['x_b', 'User'], ['[key: `x_${string}`]', 'User | null | undefined']];
    $cast = ['x_a' => ['type' => 'User', 'import' => '@/types/user']];

    expect(signatureConflicts($entries, $cast, static function (MethodAnalysis $analysis): void {
        $analysis->modelFqcns = array_fill_keys(['x_a', 'x_b', '[key: `x_${string}`]'], CrmUser::class);
    }))->toBe(['x_a under [key: `x_${string}`]']);
});

test('a key cast to the signature\'s own class by name alone does not warn', function () {
    $entries = [['x_a', 'User'], ['[key: `x_${string}`]', 'User | undefined']];

    expect(signatureConflicts($entries, ['x_a' => ['type' => 'User', 'import' => null]], static function (MethodAnalysis $analysis): void {
        $analysis->modelFqcns = ['[key: `x_${string}`]' => User::class];
    }))->toBe([]);
});

test('a signature whose own entries cannot join warns only about a sure misfit', function () {
    $entries = [['x_a', 'Money'], ['x_b', 'number | undefined'], ['x_c', 'unknown'], ['x_d', 'boolean']];
    $cast = ['x_a' => ['type' => 'Money', 'import' => '@/types/money']];

    expect(signatureConflicts($entries, $cast, static function (MethodAnalysis $analysis): void {
        $analysis->addSignatureEntry('[key: `x_${string}`]', ['type' => 'unknown', 'optional' => false]);
        $analysis->addSignatureEntry('[key: `x_${string}`]', ['type' => 'number', 'optional' => false]);
    }))->toBe(['x_c under [key: `x_${string}`]', 'x_d under [key: `x_${string}`]']);
});

test('a pattern inside another warns only where the outer one cannot take it in', function (string $outer, string $inner, array $casts, array $expected) {
    $entries = [['[key: `total_${string}`]', $outer], ['[key: `total_label_${string}`]', $inner]];
    $object = '{ '.implode('; ', array_map(static fn (array $entry): string => implode(': ', $entry), $entries)).' }';

    expect(signatureConflicts($entries, $casts))->toBe($expected)
        ->and(signatureConflicts([['row', $object]]))->toBe(['row.[key: `total_label_${string}`] under [key: `total_${string}`]']);
})->with([
    'typed ones' => ['number', 'string', [], []],
    'an untyped inner one' => ['number', 'unknown', [], ['[key: `total_label_${string}`] under [key: `total_${string}`]']],
    'a cast outer one' => [
        'number', 'string', ['[key: `total_${string}`]' => 'number'], ['[key: `total_label_${string}`] under [key: `total_${string}`] (cast)'],
    ],
]);

test('an extends clause keeps no key from a signature', function (string $key, array $expected) {
    expect(signatureConflicts([['x_a', 'boolean'], ['x_b', $key], ['[key: `x_${string}`]', 'number']], unseen: true))->toBe($expected);
})->with([
    'typed keys' => ['string | null', []],
    'an untyped key' => ['unknown', ['x_b under [key: `x_${string}`]']],
]);

test('a cast\'s signature never warns about a variant row, which prints as an intersection\'s arm', function () {
    expect(signatureConflicts([['id', 'number'], [VariantRows::key('kind'), "{ kind: 'a' } | { kind: 'b' }"]], [STRING_SIGNATURE => 'number']))
        ->toBe([]);
});

test('an object inside a variant row\'s arm names its keys by the path from the arm\'s key', function () {
    $arms = "{ kind: 'a'; meta: { x_a: unknown; [key: `x_\${string}`]: string } } | { kind: 'b' }";

    expect(signatureConflicts([['id', 'number'], [VariantRows::key('kind'), $arms]]))->toBe(['meta.x_a under [key: `x_${string}`]']);
});

test('a warning says to type only a key that nothing types', function (array $entries, array $casts, string $expected) {
    signatureConflicts([['x_a', 'unknown'], ...$entries], $casts);

    expect(array_column(AnalysisWarnings::all(), 'message'))->toBe([$expected]);
})->with([
    'an untyped key' => [
        [['[key: `x_${string}`]', 'number']],
        [],
        'The key "x_a" publishes `unknown`, which the index signature "[key: `x_${string}`]" it matches does not admit; '
            .'type the key, or rename it out of the pattern.',
    ],
    'a key cast to an imported type' => [
        [['[key: `x_${string}`]', 'number']],
        ['x_a' => ['type' => 'Money', 'import' => '@/types/money']],
        'The key "x_a" may not fit the type of the index signature "[key: `x_${string}`]" it matches, which could not take the '
            .'key in; give the signature a wider type with #[TsCasts], or rename the key out of the pattern.',
    ],
    'a cast signature' => [
        [],
        [STRING_SIGNATURE => 'number'],
        'The key "x_a" does not fit the type a #[TsCasts] gives the index signature "[key: string]" it matches; widen that cast '
            .'to admit the key, or rename the key out of the pattern.',
    ],
]);
