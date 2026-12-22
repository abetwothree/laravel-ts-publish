<?php

declare(strict_types=1);

use AbeTwoThree\LaravelTsPublish\Ast\Calls\ByReferenceEffect;
use AbeTwoThree\LaravelTsPublish\Support\TypeStrings\VisibleGaps;

/**
 * What an effect leaves in a value of a type, when the call writes the given value types whatever the element.
 *
 * @param  list<string>  $values
 * @param  list<string>  $path
 */
function byReferenceLeft(ByReferenceEffect $effect, string $type, array $values = [], array $path = []): ?string
{
    return $effect->left($type, fn (string $element, string $key): array => $values, $path);
}

it('leaves a value the type it held while it has the form the call keeps', function (ByReferenceEffect $effect, string $type, array $values, ?string $left) {
    expect(byReferenceLeft($effect, $type, $values))->toBe($left);
})->with([
    'ksort() keeps a list' => [ByReferenceEffect::KeepsAny, 'string[]', [], 'string[]'],
    'ksort() keeps an object' => [ByReferenceEffect::KeepsAny, '{ a: number }', [], '{ a: number }'],
    'sort() keeps a list' => [ByReferenceEffect::KeepsList, 'string[]', [], 'string[]'],
    'sort() keeps a list of a union' => [ByReferenceEffect::KeepsList, '(string | number)[]', [], '(string | number)[]'],
    'sort() keeps a nullable list, since null never gets past it' => [ByReferenceEffect::KeepsList, 'string[] | null', [], 'string[] | null'],
    'sort() re-indexes an object' => [ByReferenceEffect::KeepsList, '{ a: number }', [], null],
    'sort() moves a tuple\'s members' => [ByReferenceEffect::KeepsList, '[number, string]', [], null],
    'sort() of null alone' => [ByReferenceEffect::KeepsList, 'null', [], null],
    'sort() of unknown' => [ByReferenceEffect::KeepsList, 'unknown', [], null],
    'asort() keeps an object' => [ByReferenceEffect::KeepsObject, '{ a: number; b: number }', [], '{ a: number; b: number }'],
    'asort() keeps a Record' => [ByReferenceEffect::KeepsObject, 'Record<string, number>', [], 'Record<string, number>'],
    'asort() keys a list out of order' => [ByReferenceEffect::KeepsObject, 'string[]', [], 'Record<number, string>'],
    'asort() keys a list of a union out of order' => [ByReferenceEffect::KeepsObject, '(string | number)[]', [], 'Record<number, string | number>'],
    'asort() keys a tuple out of order' => [ByReferenceEffect::KeepsObject, '[number, string]', [], 'Record<number, number | string>'],
    'asort() keys a tuple with an optional union out of order' => [ByReferenceEffect::KeepsObject, '[number, (string | null)?]', [], 'Record<number, number | string | null>'],
    'asort() keys a nullable list out of order' => [ByReferenceEffect::KeepsObject, 'string[] | null', [], 'Record<number, string> | null'],
    'asort() of a class' => [ByReferenceEffect::KeepsObject, 'User', [], null],
    'a count keeps a number' => [ByReferenceEffect::KeepsNumber, 'number', [], 'number'],
    'a count replaces a string' => [ByReferenceEffect::KeepsNumber, 'string', [], null],
    'a count replaces null' => [ByReferenceEffect::KeepsNumber, 'number | null', [], null],
    'array_push() of the element type' => [ByReferenceEffect::Appends, 'string[]', ['string'], 'string[]'],
    'array_push() of an arm of the element type' => [ByReferenceEffect::Appends, '(string | null)[]', ['null'], '(string | null)[]'],
    'array_push() into an unknown element' => [ByReferenceEffect::Appends, 'unknown[]', ['number'], 'unknown[]'],
    'array_push() of another type' => [ByReferenceEffect::Appends, 'string[]', ['number'], null],
    'array_push() of a wider type' => [ByReferenceEffect::Appends, 'string[]', ['string | number'], null],
    'array_push() into an object' => [ByReferenceEffect::Appends, '{ a: number }', ['number'], null],
    'a walk writing a list\'s element type' => [ByReferenceEffect::WritesElements, 'string[]', ['string'], 'string[]'],
    'a walk writing every member\'s type' => [ByReferenceEffect::WritesElements, '{ a: number; b?: number }', ['number'], '{ a: number; b?: number }'],
    'a walk writing a Record\'s value type' => [ByReferenceEffect::WritesElements, 'Record<string, number>', ['number'], 'Record<string, number>'],
    'a walk writing a tuple\'s member types' => [ByReferenceEffect::WritesElements, '[number, number]', ['number'], '[number, number]'],
    'a walk writing an arm of an optional union member' => [ByReferenceEffect::WritesElements, '[string, (string | null)?]', ['string'], '[string, (string | null)?]'],
    'a walk writing one member\'s type alone' => [ByReferenceEffect::WritesElements, '{ a: number; b: string }', ['string'], null],
    'a walk writing nothing' => [ByReferenceEffect::WritesElements, '{ a: number }', [], '{ a: number }'],
    'a walk over a class' => [ByReferenceEffect::WritesElements, 'User', [], null],
    'a replacing call' => [ByReferenceEffect::Replaces, 'string[]', [], null],
]);

// A call that may not run leaves the value held, so the matches replace only an empty list or a value they stand for.
it('leaves preg_match()\'s matches over a value they stand for', function (string $type, string $matches, ?string $left) {
    expect(ByReferenceEffect::WritesMatches->left($type, fn (string $element, string $key): array => [], matches: $matches))->toBe($left);
})->with([
    'a value the scan cannot type, which a call that may not run leaves' => ['unknown', 'string[]', null],
    'an empty list' => ['never[]', 'string[]', 'string[]'],
    'an empty tuple' => ['[]', 'string[]', 'string[]'],
    'a list of strings' => ['string[]', 'string[]', 'string[]'],
    'a string a call that may not run leaves' => ['string', 'string[]', null],
    'a nullable list' => ['string[] | null', 'string[]', null],
    'an empty list, under matches keyed by name' => ['never[]', '{ "0": string; n?: string; "1"?: string } | never[]', '{ "0": string; n?: string; "1"?: string } | never[]'],
    'the same matches keyed by name' => [
        '{ "0": string; n?: string; "1"?: string } | never[]',
        '{ "0": string; n?: string; "1"?: string } | never[]',
        '{ "0": string; n?: string; "1"?: string } | never[]',
    ],
    'a list of strings, under matches keyed by name' => ['string[]', '{ "0": string; n?: string; "1"?: string } | never[]', null],
    'a list of strings, under offsets' => ['string[]', '[string, number][]', null],
]);

// An API resource re-indexes a list a key-keeping sort reorders, so there it sends the list it was.
it('leaves a list a key-keeping sort reorders as it was where the response re-indexes it', function (string $type, array $path, string $left) {
    expect(ByReferenceEffect::KeepsObject->left($type, fn (): array => [], $path, reindexed: true))->toBe($left);
})->with([
    'a list' => ['string[]', [], 'string[]'],
    'a list member' => ['{ x: string[]; c: { 3: string } }', ['x'], '{ x: string[]; c: { 3: string } }'],
    'an object' => ['{ b: number }', [], '{ b: number }'],
    'a tuple, listed in sorted order' => ['[string, number]', [], '(string | number)[]'],
    'a tuple with an optional member' => ['[string[], number?]', [], '(string[] | number)[]'],
    'a tuple member' => ['{ x: [string, number] }', ['x'], '{ x: (string | number)[] }'],
    'an empty tuple' => ['[]', [], '[]'],
]);

// A walk's callback reads its element and its key: a list's key is an int, an object's or a string Record's a string.
it('checks what a walk writes into each element against that element, under its own key', function (string $type, ?string $left) {
    expect(ByReferenceEffect::WritesElements->left($type, fn (string $element, string $key): array => [$element, $key]))
        ->toBe($left);
})->with([
    'a list, whose int key is no string' => ['string[]', null],
    'a list of numbers under int keys' => ['number[]', 'number[]'],
    'an object of strings under string keys' => ['{ a: string; b: string }', '{ a: string; b: string }'],
    'an object under numeric keys' => ['{ 1: string }', null],
    'a string Record' => ['Record<string, string>', 'Record<string, string>'],
    'a number Record' => ['Record<number, number>', 'Record<number, number>'],
]);

// A call on a key of a variable keeps the variable while the member at that key keeps its form.
it('leaves a value the member a key path names keeps, rewritten where a key-keeping sort keys a list member', function (ByReferenceEffect $effect, string $type, array $path, ?string $left) {
    expect(byReferenceLeft($effect, $type, [], $path))->toBe($left);
})->with([
    'sort() of a list member' => [ByReferenceEffect::KeepsList, '{ x: number[]; y: string }', ['x'], '{ x: number[]; y: string }'],
    'sort() of a nested list member' => [ByReferenceEffect::KeepsList, '{ x: { y: number[] } }', ['x', 'y'], '{ x: { y: number[] } }'],
    'sort() of a Record\'s list' => [ByReferenceEffect::KeepsList, 'Record<string, number[]>', ['k'], 'Record<string, number[]>'],
    'sort() of a list in a list' => [ByReferenceEffect::KeepsList, 'number[][]', ['0'], 'number[][]'],
    'sort() of an optional list member' => [ByReferenceEffect::KeepsList, '{ x?: number[] }', ['x'], '{ x?: number[] }'],
    'sort() of an object member, which it re-indexes' => [ByReferenceEffect::KeepsList, '{ x: { b: number } }', ['x'], null],
    'ksort() of any member' => [ByReferenceEffect::KeepsAny, '{ x: { b: number } }', ['x'], '{ x: { b: number } }'],
    'asort() of a list member' => [ByReferenceEffect::KeepsObject, '{ x: string[]; y: number }', ['x'], '{ x: Record<number, string>; y: number }'],
    'asort() of a nested list member' => [ByReferenceEffect::KeepsObject, '{ x: { y: string[] } }', ['x', 'y'], '{ x: { y: Record<number, string> } }'],
    'asort() of a list in a Record, whose other keys keep theirs' => [ByReferenceEffect::KeepsObject, 'Record<string, string[]>', ['k'], 'Record<string, string[] | Record<number, string>>'],
    'asort() of a list member under a key json_encode() escapes' => [ByReferenceEffect::KeepsObject, '{ "a\\/b": string[]; y: number }', ['a/b'], '{ "a\\/b": Record<number, string>; y: number }'],
    'asort() of a list member beside a Record arm' => [ByReferenceEffect::KeepsObject, 'Record<string, string[]> | { x: string[] }', ['x'], 'Record<string, string[] | Record<number, string>> | { x: Record<number, string> }'],
    'a member the type does not hold' => [ByReferenceEffect::KeepsList, '{ x: number[] }', ['y'], null],
    'a member of a list by a name' => [ByReferenceEffect::KeepsList, 'number[][]', ['x'], null],
    'a member of an opaque type' => [ByReferenceEffect::KeepsList, 'User', ['x'], null],
    'a member typed unknown, which any call leaves unknown' => [ByReferenceEffect::KeepsList, '{ x: unknown }', ['x'], '{ x: unknown }'],
    'a member below one typed unknown' => [ByReferenceEffect::KeepsList, '{ x: unknown }', ['x', 'y'], '{ x: unknown }'],
    'a replacing call on a member typed unknown' => [ByReferenceEffect::Replaces, '{ x: unknown }', ['x'], null],
]);

it('keeps a value a recursive walk writes while every leaf it visits holds each written value', function (string $type, array $values, ?string $left) {
    expect(byReferenceLeft(ByReferenceEffect::WritesLeaves, $type, $values))->toBe($left);
})->with([
    'a nested object\'s leaves' => ['{ a: { b: number } }', ['number'], '{ a: { b: number } }'],
    'a list of lists\' leaves' => ['number[][]', ['number'], 'number[][]'],
    'leaves beside a nested array' => ['{ a: number; b: { c: number[] } }', ['number'], '{ a: number; b: { c: number[] } }'],
    'a tuple\'s leaves' => ['[number, { a: number }]', ['number'], '[number, { a: number }]'],
    'a leaf of a union holding the value' => ['{ a: number | null }', ['number'], '{ a: number | null }'],
    'a leaf of another type' => ['{ a: { b: string } }', ['number'], null],
    'a null leaf beside a nested array' => ['{ a: number[] | null }', ['number'], null],
    'a list written into a leaf beside a list that would hold it' => ['{ a: string | unknown[] }', ['unknown[]'], null],
    'a walk that writes nothing' => ['{ a: { b: string } }', [], '{ a: { b: string } }'],
    'a value that is no array' => ['User', [], null],
]);

it('leaves a gap arm beside the arms a call leaves, and decides on those arms alone', function () {
    expect(byReferenceLeft(ByReferenceEffect::KeepsList, 'string[] | $gap1'))->toBe('string[] | $gap1')
        ->and(byReferenceLeft(ByReferenceEffect::KeepsNumber, 'number | $gap1'))->toBe('number | $gap1')
        ->and(byReferenceLeft(ByReferenceEffect::KeepsList, 'null | $gap1'))->toBe(byReferenceLeft(ByReferenceEffect::KeepsList, 'null'));
});

// Out of the gap mode the drop leaves the arm out, so the write decides on the arms beside it, at any depth.
it('decides on a written value with its gaps set aside, and carries each to where the call writes it', function (ByReferenceEffect $effect, string $type, array $values, ?string $left, array $path = []) {
    $bare = fn (?string $type): ?string => $type === null ? null : VisibleGaps::stripped($type)[0];

    expect(byReferenceLeft($effect, $type, $values, $path))->toBe($left)
        ->and($bare($left))->toBe(byReferenceLeft($effect, $bare($type), array_map($bare, $values), $path));
})->with([
    'a gap beside the element type' => [ByReferenceEffect::Appends, 'string[]', ['string | $gap1'], '(string | $gap1)[]'],
    'a gap of each value' => [ByReferenceEffect::Appends, 'string[]', ['string | $gap1', 'string | $gap2'], '(string | $gap1 | $gap2)[]'],
    'a gap beside another type' => [ByReferenceEffect::Appends, 'string[]', ['number | $gap1'], null],
    'a gap alone' => [ByReferenceEffect::Appends, 'string[]', ['$gap1'], null],
    'a gap the element has too' => [ByReferenceEffect::Appends, '(string | $gap1)[]', ['string | $gap1'], '(string | $gap1)[]'],
    'a value without the gap the element has' => [ByReferenceEffect::Appends, '(string | $gap1)[]', ['string'], '(string | $gap1)[]'],
    'a gap into an unknown element' => [ByReferenceEffect::Appends, 'unknown[]', ['string | $gap1'], 'unknown[]'],
    'a gap inside an object' => [ByReferenceEffect::Appends, '{ a: string; b: number }[]', ['{ a: string | $gap1; b: number }'], '{ a: string | $gap1; b: number }[]'],
    'a gap inside each of two objects' => [ByReferenceEffect::Appends, '{ a: string | $gap1 }[]', ['{ a: string | $gap2 }'], '{ a: string | $gap1 | $gap2 }[]'],
    'a gap inside a list, a tuple and a Record' => [
        ByReferenceEffect::Appends,
        '(number[] | [string, number?] | Record<string, boolean>)[]',
        ['(number | $gap1)[]', '[string, (number | $gap2)?]', 'Record<string, boolean | $gap3>'],
        '((number | $gap1)[] | [string, (number | $gap2)?] | Record<string, boolean | $gap3>)[]',
    ],
    'a gap inside an intersection' => [ByReferenceEffect::Appends, '(User & { a: string })[]', ['User & { a: string | $gap1 }'], '(User & { a: string | $gap1 })[]'],
    'a gap inside each of two intersections, the written one beside its arm' => [
        ByReferenceEffect::Appends,
        '(User & { a: string | $gap1 })[]',
        ['User & { a: string | $gap2 }'],
        '(User & { a: string | $gap1 } | $gap2)[]',
    ],
    'an open object into a closed one' => [ByReferenceEffect::Appends, '{ a: string }[]', ['{ a: string; #$open: unknown }'], '{ a: string; #$open: unknown }[]'],
    'a closed object into an open one' => [ByReferenceEffect::Appends, '{ a: string; #$open: unknown }[]', ['{ a: string }'], '{ a: string; #$open: unknown }[]'],
    'an open object below' => [ByReferenceEffect::Appends, '{ x: { a: string } }[]', ['{ x: { a: string; #$open: unknown } }'], '{ x: { a: string; #$open: unknown } }[]'],
    'a walk of a list' => [ByReferenceEffect::WritesElements, 'string[]', ['string | $gap1'], '(string | $gap1)[]'],
    'a walk of an object' => [ByReferenceEffect::WritesElements, '{ a: string; b?: string }', ['string | $gap1'], '{ a: string | $gap1; b?: string | $gap1 }'],
    'a walk of an open object' => [ByReferenceEffect::WritesElements, '{ a: string; #$open: unknown }', ['string | $gap1'], '{ a: string | $gap1; #$open: unknown }'],
    'a walk of a tuple' => [ByReferenceEffect::WritesElements, '[string, string?]', ['string | $gap1'], '[string | $gap1, (string | $gap1)?]'],
    'a walk of a Record' => [ByReferenceEffect::WritesElements, 'Record<string, string>', ['string | $gap1'], 'Record<string, string | $gap1>'],
    'a recursive walk of two lists one value makes alike' => [ByReferenceEffect::WritesLeaves, '((string | null)[] | (string | $declNull)[])[]', ['null'], '(string | null)[][]'],
    'a recursive walk' => [ByReferenceEffect::WritesLeaves, '{ a: { b: string }; c: string | string[] }', ['string | $gap1'], '{ a: { b: string | $gap1 }; c: string | (string | $gap1)[] | $gap1 }'],
    'a key of an object, its other keys as they were' => [ByReferenceEffect::Appends, '{ n: string[]; t: string[] }', ['string | $gap1'], '{ n: (string | $gap1)[]; t: string[] }', ['n']],
    'a key of an object beside another that holds it alike' => [ByReferenceEffect::Appends, '{ n: string[]; a: null } | { n: string[]; a: string }', ['string | $gap1'], '{ n: (string | $gap1)[]; a: null } | { n: (string | $gap1)[]; a: string }', ['n']],
    'a key of an object beside another that holds it alike but for a gap' => [ByReferenceEffect::Appends, '{ n: string[] } | { n: (string | $gap2)[]; a: string }', ['string | $gap1'], '{ n: (string | $gap1)[] } | { n: (string | $gap2 | $gap1)[]; a: string }', ['n']],
    'a key of an object beside another without it' => [ByReferenceEffect::Appends, '{ n: string[] } | { m: number[] }', ['string | $gap1'], '{ n: (string | $gap1)[] } | { m: number[] }', ['n']],
    'a key of an object beside arms that hold no key' => [ByReferenceEffect::Appends, '{ n: string[] } | number[] | [number] | string | null | $gap2', ['string | $gap1'], '{ n: (string | $gap1)[] } | number[] | [number] | string | null | $gap2', ['n']],
    'a key of an object beside an empty list' => [ByReferenceEffect::Appends, '{ n: string[] } | never[]', ['string | $gap1'], '{ n: (string | $gap1)[] } | never[]', ['n']],
    'a key of a list beside an empty one' => [ByReferenceEffect::Appends, 'string[][] | never[]', ['string | $gap1'], '(string | $gap1)[][] | never[]', ['0']],
    'a key below a key' => [ByReferenceEffect::Appends, '{ a: { n: string[] } }', ['string | $gap1'], '{ a: { n: (string | $gap1)[] } }', ['a', 'n']],
    'a key of a list' => [ByReferenceEffect::Appends, 'string[][]', ['string | $gap1'], '(string | $gap1)[][]', ['0']],
    'a key of a tuple' => [ByReferenceEffect::Appends, '[string[], string[]]', ['string | $gap1'], '[string[], (string | $gap1)[]]', ['1']],
    'a key of a Record' => [ByReferenceEffect::Appends, 'Record<string, string[]>', ['string | $gap1'], 'Record<string, (string | $gap1)[]>', ['k']],
    'a key an index signature answers' => [ByReferenceEffect::Appends, '{ [key: string]: string[] }', ['string | $gap1'], '{ [key: string]: (string | $gap1)[] }', ['k']],
    'a key of a value beside a gap' => [ByReferenceEffect::Appends, '{ n: string[] } | $gap2', ['string | $gap1'], '{ n: (string | $gap1)[] } | $gap2', ['n']],
]);

// The effect reads the key of the first arm alone, so a gap filled there would hide that another arm lacks the value.
it('reads one arm alone of a key another arm holds another member under, and carries no gap there', function (ByReferenceEffect $effect, string $type, string $value, array $path = ['n']) {
    expect($effect->missesAnArm($type, $path, [$value]))->toBeTrue()
        ->and(byReferenceLeft($effect, $type, [$value], $path))->toBeNull();
})->with([
    'an empty list' => [ByReferenceEffect::Appends, '{ n: string[]; a: null } | { n: never[]; a: string }', 'string | $gap1'],
    'a list of another type' => [ByReferenceEffect::Appends, '{ n: string[] } | { n: number[] }', 'string | $gap1'],
    'a list of a null' => [ByReferenceEffect::Appends, '{ n: string[] } | { n: null[] }', 'string | $gap1'],
    'a gap inside the value' => [ByReferenceEffect::Appends, '{ n: { a: string }[] } | { n: never[] }', '{ a: string | $gap1 }'],
    'a Record' => [ByReferenceEffect::Appends, '{ n: string[] } | Record<string, number[]>', 'string | $gap1'],
    'an intersection' => [ByReferenceEffect::Appends, "{ n: string[] } | Omit<User, 'n'> & { n: never[] }", 'string | $gap1'],
    'a class' => [ByReferenceEffect::Appends, '{ n: string[] } | User', 'string | $gap1'],
    'a key below a key' => [ByReferenceEffect::Appends, '{ a: { n: string[] } | { n: never[] } }', 'string | $gap1', ['a', 'n']],
    'a key below a key of two arms' => [ByReferenceEffect::Appends, '{ a: { n: string[] } } | { a: { n: never[] } }', 'string | $gap1', ['a', 'n']],
    'a row of a list of two' => [ByReferenceEffect::Appends, '({ n: string[] } | { n: never[] })[]', 'string | $gap1', ['1', 'n']],
    'a walk' => [ByReferenceEffect::WritesElements, '{ n: string[] } | { n: number[] }', 'string | $gap1'],
    'a recursive walk' => [ByReferenceEffect::WritesLeaves, '{ n: { b: string } } | { n: { b: number } }', 'string | $gap1'],
]);

it('reads every arm that holds a key where they hold it alike', function (string $type, array $path = ['n']) {
    expect(ByReferenceEffect::Appends->missesAnArm($type, $path, ['string']))->toBeFalse();
})->with([
    'the value itself' => ['string[] | never[]', []],
    'one arm' => ['{ n: string[] }'],
    'two arms alike' => ['{ n: string[]; a: null } | { n: string[]; a: string }'],
    'two arms alike but for a gap' => ['{ n: string[] } | { n: (string | $gap2)[] }'],
    'an arm without the key' => ['{ n: string[] } | { m: number[] }'],
    'arms that hold no key' => ['{ n: string[] } | number[] | [number] | string | null | $declNull | $gap2'],
    'a list beside an empty one' => ['string[][] | never[]', ['0']],
    'no arm with the key' => ['{ m: string[] } | { m: never[] }'],
]);

// A call that leaves the member it reads as it was leaves each arm its own: an empty list holds no element to write, and a
// wider element holds the value written.
it('reads every arm that holds a key where the call leaves each as it was', function (ByReferenceEffect $effect, string $type, array $written, array $path = ['n']) {
    expect($effect->missesAnArm($type, $path, $written))->toBeFalse();
})->with([
    'a walk of an empty list' => [ByReferenceEffect::WritesElements, '{ n: string[]; a: null } | { n: never[]; a: string }', ['string']],
    'a walk of an empty tuple' => [ByReferenceEffect::WritesElements, '{ n: string[] } | { n: [] }', ['string']],
    'a recursive walk of an empty list' => [ByReferenceEffect::WritesLeaves, '{ n: string[] } | { n: never[] }', ['string']],
    'a sort of an empty list' => [ByReferenceEffect::KeepsList, '{ n: string[] } | { n: never[] }', []],
    'a walk a wider element holds' => [ByReferenceEffect::WritesElements, '{ n: string[] } | { n: (string | number)[] }', ['string']],
    'an append a wider element holds' => [ByReferenceEffect::Appends, '{ n: string[] } | { n: (string | number)[] }', ['string']],
    'a value with a gap the element holds aside' => [ByReferenceEffect::Appends, '{ n: string[] } | { n: (string | number)[] }', ['string | $gap1']],
    'a walk of an empty list below a key of two arms' => [ByReferenceEffect::WritesElements, '{ a: { n: string[] } } | { a: { n: never[] } }', ['string'], ['a', 'n']],
    'a walk of an empty list in a row' => [ByReferenceEffect::WritesElements, '({ n: string[] } | { n: never[] })[]', ['string'], ['1', 'n']],
]);

it('reads one arm alone where the call leaves another arm otherwise, or changes the member it reads', function (ByReferenceEffect $effect, string $type, array $written, array $path = ['n']) {
    expect($effect->missesAnArm($type, $path, $written))->toBeTrue();
})->with([
    'an append into an empty list' => [ByReferenceEffect::Appends, '{ n: string[] } | { n: never[] }', ['string']],
    'an append into an empty tuple' => [ByReferenceEffect::Appends, '{ n: string[] } | { n: [] }', ['string']],
    'a walk into an element of another type' => [ByReferenceEffect::WritesElements, '{ n: string[] } | { n: number[] }', ['string']],
    'a value with a gap the element lacks aside' => [ByReferenceEffect::Appends, '{ n: string[] } | { n: number[] }', ['string | $gap1']],
    'a key-keeping sort of another list' => [ByReferenceEffect::KeepsObject, '{ n: string[] } | { n: number[] }', []],
    'a key-keeping sort beside an empty list' => [ByReferenceEffect::KeepsObject, '{ n: string[] } | { n: never[] }', []],
    'an intersection' => [ByReferenceEffect::WritesElements, "{ n: string[] } | Omit<User, 'n'> & { n: never[] }", ['string']],
    'a walk into an element of another type below a key of two arms' => [ByReferenceEffect::WritesElements, '{ a: { n: string[] } } | { a: { n: number[] } }', ['string'], ['a', 'n']],
]);

it('keeps a value the key holds as spelled, whatever another arm holds there', function (string $type, string $value) {
    expect(byReferenceLeft(ByReferenceEffect::Appends, $type, [$value], ['n']))->toBe($type);
})->with([
    'no gap' => ['{ n: string[]; a: null } | { n: never[]; a: string }', 'string'],
    'a value without the gap the key has' => ['{ n: (string | $gap1)[] } | { n: never[] }', 'string'],
    'the gap the key has' => ['{ n: (string | $gap1)[] } | { n: never[] }', 'string | $gap1'],
    'a gap into an unknown element' => ['{ n: unknown[] } | { n: never[] }', 'string | $gap1'],
]);

it('declines a gap under a key of a form it cannot rebuild', function () {
    expect(byReferenceLeft(ByReferenceEffect::Appends, 'readonly [string[]]', ['string | $gap1'], ['0']))->toBeNull();
});

// A `null` only a declaration produced yields to an outer one that has none; one the body proves never does.
it('keeps a null a written value or the element proves over the mark of a declared one', function (string $type, string $value, string $left) {
    expect(byReferenceLeft(ByReferenceEffect::Appends, $type, [$value]))->toBe($left);
})->with([
    'a declared null into a declared one' => ['(string | $declNull)[]', 'string | $declNull', '(string | $declNull)[]'],
    'a proven null into a declared one' => ['(string | $declNull)[]', 'null', '(string | null)[]'],
    'a proven null into both' => ['(string | $declNull | null)[]', 'null', '(string | $declNull | null)[]'],
    'a proven null into one of two lists' => ['((string | $declNull)[] | (string | null)[])[]', '(string | null)[]', '((string | $declNull)[] | (string | null)[])[]'],
    'a declared null into a proven one' => ['(string | null)[]', 'string | $declNull', '(string | null)[]'],
    'a proven null into a declared one below' => ['{ a: string | $declNull }[]', '{ a: string | null }', '{ a: string | null }[]'],
    'a declared null into a proven one below' => ['{ a: string | null }[]', '{ a: string | $declNull }', '{ a: string | null }[]'],
    'a declared null and a gap into a proven one' => ['(string | null)[]', 'string | $declNull | $gap1', '(string | null | $gap1)[]'],
]);
