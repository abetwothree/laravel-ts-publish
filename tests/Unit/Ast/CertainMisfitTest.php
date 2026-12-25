<?php

declare(strict_types=1);

use AbeTwoThree\LaravelTsPublish\Ast\Composition\CertainMisfit;
use Workbench\App\Models\Artist;
use Workbench\App\Models\Laravel13Connection;
use Workbench\App\Models\Post;
use Workbench\App\Models\User;
use Workbench\App\Models\Venue;
use Workbench\App\Models\Warehouse;

const NO_NAMES = ['models' => [], 'resources' => [], 'enums' => []];
const KNOWN_NAMES = [
    'models' => [
        'User' => [User::class], 'Post' => [Post::class], 'Venue' => [Venue::class], 'Artist' => [Artist::class],
        'Empty' => [Laravel13Connection::class], 'Warehouse' => [Warehouse::class],
    ],
    'resources' => ['PostResource'],
    'enums' => ['StatusType' => [0, 1]],
];

test('a type tsc is sure to reject is a misfit', function (string $value, string $expected) {
    expect(CertainMisfit::between($value, KNOWN_NAMES, $expected, KNOWN_NAMES))->toBeTrue();
})->with([
    'an untyped value' => ['unknown', 'string'],
    'an untyped value where null is left out' => ['unknown', '{} | undefined'],
    'one arm of many' => ['string | number', 'string | null'],
    'an arm in parentheses' => ['(string | number)', '(string | null)'],
    'undefined' => ['string | undefined', 'string'],
    'a boolean under one of its literals' => ['boolean', 'true'],
    'a number under an enum\'s literals' => ['2', 'StatusType'],
    'an enum under a string' => ['StatusType', 'string'],
    'a tuple under a scalar' => ['[string, number]', 'string'],
    'a scalar under a date' => ['string', 'Date'],
    'a list under an entry of a record' => ['string[]', 'Record<string, unknown>'],
    'a model under a record' => ['User', '{ [key: string]: unknown }'],
    'a record with other entries' => ['Record<string, number>', 'Record<string, string>'],
    'a literal with an entry of another type' => ['{ a: string; b: number }', 'Record<string, string>'],
    'a scalar under an object literal' => ['string', '{ id: number }'],
    'a literal that lacks a key' => ['{ name: string }', '{ id: number }'],
    'a literal whose key may be absent' => ['{ id?: number }', '{ id: number }'],
    'a literal whose key has another type' => ['{ id: string }', '{ id?: number }'],
    'a record under a model' => ['Record<string, unknown>', 'User'],
    'another model' => ['Post', 'User | null'],
    'a model that lacks a column of another' => ['Venue', 'User'],
    'a model with every key optional under that model' => ['Partial<User>', 'User'],
    'null under a model with no column' => ['null', 'Empty'],
    'null under some keys of a model' => ['null', "Omit<User, 'id' | 'name'> | string"],
    'a model with every key optional under a required key' => ['Partial<User>', '{ id: number; name?: string }'],
    'a resource under a date' => ['PostResource', 'Date | null'],
]);

test('a type tsc takes, or one these rules leave in doubt, is no certain misfit', function (string $value, string $expected) {
    expect(CertainMisfit::between($value, KNOWN_NAMES, $expected, KNOWN_NAMES))->toBeFalse();
})->with([
    'any' => ['any', 'string'],
    'a value under unknown' => ['unknown', 'unknown'],
    'a value under every value' => ['unknown', '{} | null | undefined'],
    'a value under every value, its empty object spaced' => ['unknown', '{ } | null | undefined'],
    'an enum under its literals' => ['StatusType', '0 | 1'],
    'a boolean under both literals' => ['boolean', 'true | false'],
    'a number in another spelling' => ['1', '1.0'],
    'a string in other quotes' => ["'a'", '"a"'],
    'a template literal under a literal' => ['`${number}`', "'1'"],
    'a resource, which may publish as a list' => ['PostResource', 'string[]'],
    'a list under a resource' => ['User[]', 'PostResource'],
    'a tuple under a list' => ['[string, string]', 'string[]'],
    'anything under a record of any' => ['User', 'Record<string, any>'],
    'a model whose extends clause may bring an index signature under a record' => ['Warehouse', 'Record<string, unknown>'],
    'a model under an object' => ['User', 'object'],
    'a key a model may have' => ['User', '{ id: number }'],
    'a literal under a model' => ['{ id: number }', 'User'],
    'some keys of a model under that model' => ["Omit<User, 'id'>", 'User'],
    'a model with every key optional under optional keys' => ['Partial<User>', '{ id?: number }'],
    'a model with every key optional under itself' => ['Partial<User>', 'Partial<User>'],
    'a model that holds every column of another' => ['Venue', 'Artist'],
    'a scalar under a model with no column' => ['number', 'Empty'],
    'null under the keys of a union that holds it' => ['null', 'Partial<User | null>'],
    'the keys of a list, which are a list' => ['Partial<User[]>', 'unknown[]'],
    'an optional member under a record of its other arms' => ['{ a?: string | undefined }', 'Record<string, string>'],
    'a scalar under an object of optional keys' => ['string', '{ id?: number }'],
    'a scalar under a key it has' => ['string', '{ length: number }'],
    'a scalar under a key a method fits' => ['string', '{ at: object }'],
    'a literal split over several' => ['{ a: 1 | 2 }', '{ a: 1 } | { a: 2 }'],
    'a literal under a literal with a signature' => ['{ id: number }', '{ id: number; [key: `x_${string}`]: string }'],
    'a readonly key' => ['{ id: number }', '{ readonly id: number }'],
]);

test('a name no class stands for is no certain misfit, on either side', function (string $name) {
    expect(CertainMisfit::between($name, NO_NAMES, 'string', NO_NAMES))->toBeFalse()
        ->and(CertainMisfit::between('string', NO_NAMES, $name, NO_NAMES))->toBeFalse()
        ->and(CertainMisfit::between('string[]', NO_NAMES, "{$name}[]", NO_NAMES))->toBeFalse()
        ->and(CertainMisfit::between('string', NO_NAMES, "{ id: {$name} }", NO_NAMES))->toBeFalse();
})->with(['Money', 'User', 'Partial<User>', 'User & { pivot: string }', 'keyof User', 'string & {}']);

test('a model named after a built-in type decides by its own columns', function () {
    $names = ['models' => ['Date' => [User::class]]] + NO_NAMES;

    expect(CertainMisfit::between('Date', $names, '{ id: number }', NO_NAMES))->toBeFalse()
        ->and(CertainMisfit::between('Date', $names, 'Date', NO_NAMES))->toBeTrue()
        ->and(CertainMisfit::between('Date', NO_NAMES, '{ id: number }', NO_NAMES))->toBeTrue();
});

test('two classes behind one name decide by their own columns', function () {
    $names = static fn (string ...$classes): array => ['models' => ['Place' => $classes]] + NO_NAMES;

    expect(CertainMisfit::between('Place', $names(Venue::class), 'Place', $names(Artist::class)))->toBeFalse()
        ->and(CertainMisfit::between('Place', $names(Venue::class), 'Place', $names(User::class)))->toBeTrue()
        ->and(CertainMisfit::between('Place', $names(Venue::class), 'Place', $names(User::class, Artist::class)))->toBeFalse()
        ->and(CertainMisfit::between('Place', $names(User::class, Venue::class), 'Place', $names(User::class)))->toBeFalse();
});
