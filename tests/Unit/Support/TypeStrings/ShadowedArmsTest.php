<?php

declare(strict_types=1);

use AbeTwoThree\LaravelTsPublish\Support\TypeStrings\ShadowedArms;

// A value holding `unknown` one level down drops only where a value holding none covers it.
test('of() finds each value a fully typed value covers, beside the first path it holds unknown at', function (array $types, array $shadowed) {
    expect(ShadowedArms::of($types))->toBe($shadowed);
})->with([
    'a key' => [['{ k: unknown }', '{ k: number }'], [0 => ['k']]],
    'a key under another' => [['{ b: unknown }', '{ b: { k: number } }'], [0 => ['b']]],
    'an optional key' => [['{ by: string; k?: unknown }', '{ by: string; k: number }'], [0 => ['k']]],
    'a list\'s element' => [['unknown[]', '{ k: number }[]'], [0 => [null]]],
    'a key of a list\'s element' => [['({ row: unknown } | { row: { a: number } })[]', '{ row: { a: number } }[]'], [0 => [null, 'row']]],
    'an arm another value spells too' => [['{ k: unknown } | null', '{ k: number } | null'], [0 => ['k']]],
    'two values, one covered' => [['{ k: number }', '{ k: unknown }', 'string'], [1 => ['k']]],
    'a quoted key' => [['{ "a-b": unknown }', '{ "a-b": number }'], [0 => ['a-b']]],
    // PHP stores a numeric key as an int, but a path names every key as the string it prints.
    'a numeric key' => [['{ 2024: unknown; 2025: number }', '{ 2024: number; 2025: number }'], [0 => ['2024']]],
    'a typed leaf the covering arm admits' => [['{ a: string; k: unknown }', '{ a: string | number; k: number }'], [0 => ['k']]],
    'a typed key the covering arm keeps optional' => [['{ a?: number; k: unknown }', '{ a?: number; k: number }'], [0 => ['k']]],
    'an empty list beside a typed one' => [['{ rows: never[]; k: unknown }', '{ rows: string[]; k: number }'], [0 => ['k']]],
    'a key the covering arm makes optional' => [['{ k: unknown }', '{ k: number; z?: string }'], [0 => ['k']]],
    // A value no kept one admits whole drops beside it, and warns rightly.
    'one a kept value holding unknown does not admit' => [['{ k: unknown }', '{ a: unknown }', '{ k: number }'], [0 => ['k']]],
    'one only a whole `unknown` admits' => [['{ k: unknown }', 'unknown', '{ k: number }'], [0 => ['k']]],
    'one a kept `Record` of another value type does not admit' => [['{ k: unknown }', 'Record<string, number>', '{ k: number }'], [0 => ['k']]],
    'an object leaf holding a typed member beside `null`' => [['{ a: unknown }', '{ a: { k: null; n: number } }'], [0 => ['a']]],
    // A declared null's mark reads as the `null` it stands for, as the published type spells it.
    'a declared null\'s mark' => [['{ u: User | $declNull; k: unknown }', '{ u: User | $declNull; k: number }'], [0 => ['k']]],
    'a declared null\'s mark beside a proven one' => [['{ u: User | $declNull; k: unknown }', '{ u: User | null; k: number }'], [0 => ['k']]],
    'the keys hedge\'s mark' => [
        ['{ t: string[] | Record<string, string> | $declKeys; k: unknown }', '{ t: string[] | Record<string, string> | $declKeys; k: number }'],
        [0 => ['k']],
    ],
]);

test('of() keeps a value no fully typed value covers, or one it cannot read', function (array $types) {
    expect(ShadowedArms::of($types))->toBe([]);
})->with([
    'a key the typed value lacks' => [['{ a: number; k: unknown }', '{ k: number }']],
    'a typed value holding unknown elsewhere' => [['{ k: unknown }', '{ k: number; z: unknown }']],
    'two values typing each other\'s unknown' => [['{ a: unknown; b: number }', '{ a: number; b: unknown }']],
    'unknown alone' => [['unknown', 'number']],
    'an unknown arm beside others' => [['unknown | { k: unknown }', '{ k: number }']],
    'an arm nothing covers' => [['{ k: unknown } | string', '{ k: number }']],
    'an index signature' => [['{ k: unknown; [key: string]: unknown }', '{ k: number }']],
    'a generic holding unknown' => [['Record<string, unknown>', 'Record<string, number>']],
    'a gap beside it' => [['{ k: unknown }', '{ k: number } | $gap1']],
    'the open marker' => [['{ k: unknown; #$open: unknown }', '{ k: number }']],
    'a declared null\'s mark the covering arm lacks' => [['{ u: User | $declNull; k: unknown }', '{ u: User; k: number }']],
    'a typed value that does not reach the path' => [['{ k: { a: unknown } }', '{ k: string }']],
    'no unknown at all' => [['{ k: string }', '{ k: number }']],
    // The covering arm must admit each typed leaf, or the drop narrows a typed value too.
    'a typed leaf the covering arm types otherwise' => [['{ a: string; k: unknown }', '{ a: number; k: number }']],
    'a `null` leaf the covering arm lacks' => [['{ a: null; k: unknown }', '{ a: number; k: number }']],
    'a typed key optional where the covering arm requires it' => [['{ a?: number; k: unknown }', '{ a: number; k: number }']],
    'a class the covering arm lacks' => [['{ u: Post | null; k: unknown }', '{ u: null; k: number }']],
    'a list element typed otherwise' => [['{ tags: string[]; k: unknown }', '{ tags: number[]; k: number }']],
    'an object where the covering arm holds a scalar' => [['{ row: {}; k: unknown }', '{ row: string; k: number }']],
    // An empty list types no element, so it never covers a list no rule types.
    'an empty list' => [['unknown[]', 'never[]']],
    'an empty list of rows' => [['{ k: unknown }[]', 'never[]']],
    // The covering arm admits the dropped arm whole, `unknown` read as `never`.
    'a key the covering arm requires and the dropped arm lacks' => [['{ k: unknown }', '{ k: number; z: string }']],
    'a key the covering arm requires, in a list' => [['{ k: unknown }[]', '{ k: number; z: string }[]']],
    'an optional key whose object holds a typed leaf' => [
        ['{ id: number; meta?: { by: string; raw: unknown } }', '{ id: number; meta: { by: string; raw: number } }'],
    ],
    'a union that crosses arms' => [
        ['{ d: { a: string; b: string; k: unknown } }', '{ d: { a: string; b: number; k: number } | { a: number; b: string; k: number } }'],
    ],
    'a list of a union against a union of lists' => [['{ tags: (string | number)[]; k: unknown }', '{ tags: string[] | number[]; k: number }']],
    // A kept value admits the covered one whole, so its drop would leave out nothing.
    'a value a kept one holding unknown admits whole' => [['{ k: unknown }', '{ k: unknown; z: string }', '{ k: number; z: string }']],
    'a value a kept `Record` admits whole' => [['{ k: unknown }', 'Record<string, unknown>', '{ k: number }']],
    'a value a kept index signature admits whole' => [['{ k: unknown; a?: number }', '{ [key: string]: unknown }', '{ k: number; a?: number }']],
    // A leaf that is only `null` or `never[]` says nothing of the value there, as a lone placeholder keeps `unknown`.
    'a leaf only null' => [['{ k: unknown }', '{ k: null }']],
    'a leaf only an empty list' => [['{ items: unknown }', '{ items: never[] }']],
    'a leaf only null or an empty list' => [['{ k: unknown }', '{ k: null | never[] }']],
    'an object leaf holding only null' => [['{ a: unknown }', '{ a: { k: null } }']],
    'an object leaf holding only null and an empty list, deeper' => [['{ a: unknown }', '{ a: { b: { k: null; m: never[] } } }']],
    'a list leaf of objects holding only null' => [['{ rows: unknown }', '{ rows: { k: null }[] }']],
]);

test('isPlaceholder() reads a type that says nothing of its value, at any depth', function (string $type, bool $placeholder) {
    expect(ShadowedArms::isPlaceholder($type))->toBe($placeholder);
})->with([
    'null' => ['null', true],
    'an empty list' => ['never[]', true],
    'both' => ['null | never[]', true],
    'an object of null' => ['{ k: null }', true],
    'an object of null and an empty list, nested' => ['{ a: { b: { k: null; m: never[] } } }', true],
    'a list of objects of null' => ['{ k: null }[]', true],
    'an object of null or null' => ['({ k: null }) | null', true],
    'an object with a typed member' => ['{ k: null; n: number }', false],
    'an object of unknown' => ['{ k: unknown }', false],
    'an object with no member' => ['{}', false],
    'a scalar beside null' => ['string | null', false],
    'a list of numbers' => ['number[]', false],
]);

test('namesUnknown() reads the unknown type, not a key or a literal named so', function (string $type, bool $names) {
    expect(ShadowedArms::namesUnknown($type))->toBe($names);
})->with([
    'the type' => ['{ k: unknown }', true],
    'a list of it' => ['unknown[]', true],
    'a key named so' => ['{ unknown: number }', false],
    'an optional key named so' => ['{ unknown?: number }', false],
    'a string literal' => ['"unknown" | number', false],
    'a longer name' => ['UnknownThing | unknownish', false],
]);

test('printed() spells a path as a warning names it', function (array $path, string $printed) {
    expect(ShadowedArms::printed($path))->toBe($printed);
})->with([
    'a key' => [['k'], 'k'],
    'a key under another' => [['row', 'k'], 'row.k'],
    'a list\'s element' => [[null], '[]'],
    'a key of a list\'s element' => [['rows', null, 'k'], 'rows[].k'],
]);

test('admits() says whether a type takes every value another may hold', function (string $type, string $value, bool $admits) {
    expect(ShadowedArms::admits($type, $value))->toBe($admits);
})->with([
    'the same name' => ['User | null', 'User', true],
    'another name' => ['User', 'Post', false],
    'an object with a wider key' => ['{ id: number | string }', '{ id: number }', true],
    'an object with a narrower key' => ['{ id: number }', '{ id: number | string }', false],
    'a list of a wider element' => ['(string | number)[]', 'string[]', true],
    'an arm it lacks' => ['string', 'string | null', false],
]);
