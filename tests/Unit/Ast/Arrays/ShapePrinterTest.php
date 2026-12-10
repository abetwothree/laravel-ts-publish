<?php

declare(strict_types=1);

use AbeTwoThree\LaravelTsPublish\Ast\Arrays\Print\ShapePrinter;
use AbeTwoThree\LaravelTsPublish\Ast\Arrays\Shape\ArrayShape;
use AbeTwoThree\LaravelTsPublish\Ast\Arrays\Shape\KeyPresence;
use AbeTwoThree\LaravelTsPublish\Ast\Arrays\Shape\KeyValue;
use AbeTwoThree\LaravelTsPublish\Ast\Arrays\Shape\ShapeArm;
use AbeTwoThree\LaravelTsPublish\Ast\Arrays\Shape\ShapeKey;
use AbeTwoThree\LaravelTsPublish\Ast\Arrays\Shape\ShapeSignature;
use AbeTwoThree\LaravelTsPublish\Ast\Arrays\Shape\ShapeWide;
use AbeTwoThree\LaravelTsPublish\Support\TypeStrings\VisibleGaps;
use Workbench\App\Http\Resources\UserResource;
use Workbench\App\Models\User;

/**
 * A shape of named keys, each `name => type`, beside its arms.
 *
 * @param  array<string, string>  $keys
 * @param  list<ShapeArm>  $arms
 */
function printerShape(array $keys, array $arms = [], ShapeWide $wide = new ShapeWide): ArrayShape
{
    $entries = [];

    foreach ($keys as $name => $type) {
        $entries[] = new ShapeKey($name, new KeyValue(['type' => $type, 'optional' => false, 'description' => '']), new KeyPresence);
    }

    return new ArrayShape($entries, wide: $wide, arms: $arms);
}

/**
 * A map spread's recorded arm, holding the value it may write under any key.
 *
 * @return array{arm: array{type: string, result: array{type: string, optional: bool}}, map: array<string, mixed>}
 */
function printerMapArm(string $value, bool $checksKeys = true, bool $mayBeEmpty = false): array
{
    $type = "Record<string, {$value}>";

    return [
        'arm' => ['type' => $type, 'result' => ['type' => $type, 'optional' => false]],
        'map' => ['value' => ['type' => $value, 'optional' => false], 'checksKeys' => $checksKeys, 'mayBeEmpty' => $mayBeEmpty],
    ];
}

/**
 * A resource spread's recorded arm.
 *
 * @return array{arm: array{fqcn: class-string, isModel: bool, isCollection: bool}, map: null}
 */
function printerResourceArm(bool $isCollection = false): array
{
    return ['arm' => ['fqcn' => UserResource::class, 'isModel' => false, 'isCollection' => $isCollection], 'map' => null];
}

// Each row is the nested value SpreadOverrideOrderTest publishes for the fixture key it names, from the same keys and
// arms; a map after another item checks its keys, and a spread of `$maybe ?? []` or `$flagged ? $map : []` may be `[]`.
it('prints a literal\'s keys beside the arms its spreads keep, in both modes', function (array $keys, array $arms, string $type) {
    $shape = printerShape($keys, ShapePrinter::arms($arms, $keys));

    expect(ShapePrinter::inline($shape, false)['type'])->toBe($type)
        ->and(ShapePrinter::inline($shape, true)['type'])->toBe($type);
})->with([
    'SpreadValueMapResource row: a map no key before it fits' => [
        ['id' => 'number | string', 'by' => 'User | string'],
        [printerMapArm('string')],
        '{ id: number | string; by: User | string }',
    ],
    'SpreadValueMapResource tones: a map after a key' => [
        ['tone' => 'string'],
        [printerMapArm('string')],
        "Omit<Record<string, string>, 'tone'> & { tone: string }",
    ],
    'SpreadMapThenMapResource row: two maps joined' => [
        [],
        [printerMapArm('string', checksKeys: false), printerMapArm('number')],
        'Record<string, string | number>',
    ],
    'SpreadMapThenMapResource deep: a key holding the joined map' => [
        ['in' => 'Record<string, string | number>'],
        [],
        '{ in: Record<string, string | number> }',
    ],
    'SpreadMapThenMapResource keyed: two maps after a key' => [
        ['by' => 'string | number'],
        [printerMapArm('string'), printerMapArm('number')],
        "Omit<Record<string, string | number>, 'by'> & { by: string | number }",
    ],
    'SpreadMapThenMapResource armed: two maps before an arm' => [
        [],
        [printerMapArm('string', checksKeys: false), printerMapArm('number'), printerResourceArm()],
        'Omit<Record<string, string | number>, keyof UserResource> & UserResource',
    ],
    'SpreadMapThenMapResource three: three maps joined' => [
        [],
        [printerMapArm('string', checksKeys: false), printerMapArm('number'), printerMapArm('boolean')],
        'Record<string, string | number | boolean>',
    ],
    'SpreadMaybeEmptyMapResource coalesced: a map that may be empty after a map' => [
        [],
        [printerMapArm('string', checksKeys: false), printerMapArm('number', mayBeEmpty: true)],
        'Record<string, string | number>',
    ],
    'SpreadMaybeEmptyMapResource empty_first: a map that may be empty before a map' => [
        [],
        [printerMapArm('number', checksKeys: false, mayBeEmpty: true), printerMapArm('string')],
        'Record<string, number | string>',
    ],
    'SpreadMaybeEmptyMapResource before_two: a map that may be empty before two maps' => [
        [],
        [printerMapArm('boolean', checksKeys: false, mayBeEmpty: true), printerMapArm('string'), printerMapArm('number')],
        'Record<string, boolean | string | number>',
    ],
    'SpreadMaybeEmptyMapResource keyed: a map that may be empty after a key and a map' => [
        ['by' => 'string | number'],
        [printerMapArm('string'), printerMapArm('number', mayBeEmpty: true)],
        "Omit<Record<string, string | number>, 'by'> & { by: string | number }",
    ],
    'SpreadMaybeEmptyMapResource alone: a map that may be empty alone' => [
        [],
        [printerMapArm('number', checksKeys: false, mayBeEmpty: true)],
        'Record<string, unknown>',
    ],
    'SpreadMaybeEmptyMapResource before_arm: a map that may be empty before an arm' => [
        [],
        [printerMapArm('number', checksKeys: false, mayBeEmpty: true), printerResourceArm()],
        'UserResource',
    ],
]);

it('marks an object that may hold unread keys open in the gap mode only, unless a string map types every key', function () {
    $open = new ShapeWide(holdsUnreadKeys: true);
    $keys = printerShape(['a' => 'string'], wide: $open);
    $armed = printerShape([], [new ShapeArm(printerResourceArm()['arm'])], $open);
    $mapped = printerShape([], [new ShapeArm(printerMapArm('string')['arm'])], $open);

    expect(ShapePrinter::inline($keys, false)['type'])->toBe('{ a: string }')
        ->and(ShapePrinter::inline($keys, true)['type'])->toBe(VisibleGaps::opened('{ a: string }', true))
        ->and(ShapePrinter::inline($armed, false)['type'])->toBe('UserResource')
        ->and(ShapePrinter::inline($armed, true)['type'])->toBe('UserResource & { '.VisibleGaps::MARKER.' }')
        ->and(ShapePrinter::inline($mapped, true)['type'])->toBe('Record<string, string>');
});

it('queues the classes each arm and then each key names, one entry per arm, each distinct arm text printed once', function () {
    $named = new ShapeArm(printerResourceArm(isCollection: true)['arm']);
    $object = new ShapeArm(['type' => '{ by: User }', 'result' => ['type' => '{ by: User }', 'optional' => false, 'embeddedModelFqcns' => [User::class]]]);
    $owner = new ShapeKey('owner', new KeyValue(['type' => 'User', 'optional' => false, 'description' => ''], ['modelFqcns' => User::class]), new KeyPresence);
    $printed = ShapePrinter::inline(new ArrayShape([$owner], arms: [$named, $object, $named]), false);

    expect($printed)->toBe([
        'type' => "Record<number, UserResource> & Omit<{ by: User }, 'owner'> & { owner: User }",
        'optional' => false,
        'embeddedModelFqcns' => [User::class, User::class],
        'embeddedResourceFqcns' => [UserResource::class, UserResource::class],
    ]);
});

it('says why a key may be left out where a body says only one of the two', function () {
    $removed = new KeyPresence(true, false, true);
    $shape = new ArrayShape([
        new ShapeKey('gone', new KeyValue(['type' => 'string', 'optional' => true, 'description' => '', ...$removed->facts()]), $removed),
    ]);

    $printed = ShapePrinter::inline($shape, false);
    $carried = $printed['shape'] ?? null;
    unset($printed['shape']);

    expect($printed)->toBe([
        'type' => '{ gone?: string }',
        'optional' => false,
        'keyPresence' => ['{ gone?: string }' => ['gone' => ['removed' => true]]],
        'keepsKeys' => true,
    ])->and($carried)->toBe(['of' => '{ gone?: string }', 'shape' => $shape]);
});

it('prints one object per variant, carrying the object a reader takes the keys back from', function () {
    $printed = ShapePrinter::inline(
        printerShape(['k' => 'string | number']),
        false,
        [printerShape(['k' => 'string']), printerShape(['k' => 'number'])],
    );

    expect($printed['type'])->toBe('{ k: string } | { k: number }')
        ->and($printed['unsplit'] ?? null)->toBe([
            'of' => '{ k: string } | { k: number }',
            'print' => ['type' => '{ k: string | number }', 'optional' => false, 'keepsKeys' => true],
        ]);
});

it('prints an empty shape as a record of unknown values', function () {
    expect(ShapePrinter::inline(new ArrayShape, true))->toBe(['type' => 'Record<string, unknown>', 'optional' => false]);
});

// Each row is what BuildsInlineObjectTypes printed for the same row, before the printer owned it.
it('prints each key as TypeScript reads it', function (ShapeKey|ShapeSignature $entry, string $expected) {
    expect(ShapePrinter::inline(new ArrayShape([$entry]), false)['type'])->toBe($expected);
})->with([
    'an optional identifier' => [
        new ShapeKey('price_tag', new KeyValue(['type' => 'number', 'optional' => true, 'description' => '']), new KeyPresence(true, true, false)),
        '{ price_tag?: number }',
    ],
    'a key that is not an identifier' => [
        new ShapeKey('can-edit', new KeyValue(['type' => 'boolean', 'optional' => false, 'description' => '']), new KeyPresence),
        '{ "can-edit": boolean }',
    ],
    'a literal key spelled with brackets' => [
        new ShapeKey('[weird]', new KeyValue(['type' => 'number', 'optional' => false, 'description' => '']), new KeyPresence),
        '{ "[weird]": number }',
    ],
    'a signature, bare' => [
        new ShapeSignature('[key: `${string}_tag`]', new KeyValue(['type' => 'string | undefined', 'optional' => false, 'description' => ''])),
        '{ [key: `${string}_tag`]: string | undefined }',
    ],
    'a signature marked optional, which never prints ?' => [
        new ShapeSignature('[key: number]', new KeyValue(['type' => 'string', 'optional' => true, 'description' => ''])),
        '{ [key: number]: string }',
    ],
]);
