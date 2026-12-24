<?php

declare(strict_types=1);

use AbeTwoThree\LaravelTsPublish\Ast\Analysis\MethodAnalysis;
use AbeTwoThree\LaravelTsPublish\Ast\Composition\IndexSignatureReconciler;
use AbeTwoThree\LaravelTsPublish\Support\AnalysisWarnings;
use Workbench\App\Enums\Status;
use Workbench\App\Models\User;
use Workbench\Crm\Models\User as CrmUser;

/**
 * The key and signature each warning of one publisher's reconcile names, over entries of a name, type and `?`.
 *
 * @param  list<array{0: string, 1: string, 2?: bool}>  $entries
 * @param  array<string, string>  $castKeys
 * @return list<string>
 */
function signatureConflicts(array $entries, array $castKeys = [], ?Closure $prepare = null): array
{
    $analysis = new MethodAnalysis;

    foreach ($entries as $entry) {
        $analysis->addProperty($entry[0], ['type' => $entry[1], 'optional' => $entry[2] ?? false]);
    }

    if ($prepare !== null) {
        $prepare($analysis);
    }

    AnalysisWarnings::reset();
    resolve(IndexSignatureReconciler::class)->reconcile($analysis, $castKeys, subject: 'Subject');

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
    'unknown fits no such name' => ['Money', 'unknown', false],
]);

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
]);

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
