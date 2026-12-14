<?php

declare(strict_types=1);

use AbeTwoThree\LaravelTsPublish\Ast\Analysis\Fold\LiteralWrites;
use AbeTwoThree\LaravelTsPublish\Ast\Analysis\MethodAnalysis;
use AbeTwoThree\LaravelTsPublish\Ast\Analysis\UnreadSpreads;
use AbeTwoThree\LaravelTsPublish\Ast\Arrays\Ops\ShapeSpread;
use AbeTwoThree\LaravelTsPublish\Ast\Arrays\Read\ArrayShapes;
use AbeTwoThree\LaravelTsPublish\Ast\Arrays\Shape\ArrayShape;
use AbeTwoThree\LaravelTsPublish\Ast\Arrays\Shape\KeyValue;
use AbeTwoThree\LaravelTsPublish\Ast\Arrays\Shape\OpaqueKind;
use AbeTwoThree\LaravelTsPublish\Ast\Arrays\Shape\OpaquePart;
use AbeTwoThree\LaravelTsPublish\Ast\Arrays\Shape\ShapeWide;
use PhpParser\Node\Expr\Variable;
use Workbench\App\Models\User;

/**
 * Each key a literal's writes fold into, as `name` (`?` where it may not be sent) => its type.
 *
 * @return array<string, string>
 */
function shapeSpreadFolded(LiteralWrites $writes): array
{
    $analysis = new MethodAnalysis;
    $writes->applyTo($analysis, false);
    $keys = [];

    foreach ($analysis->properties as $property) {
        $keys[$property['name'].($property['optional'] ? '?' : '')] = $property['type'];
    }

    return $keys;
}

/**
 * A spread value's keys, each `name => type` (a trailing `?` on the name marking one it may leave unset), as a shape
 * with the given wide data.
 *
 * @param  array<string, string>  $keys
 */
function shapeSpreadKeys(array $keys, ShapeWide $wide = new ShapeWide): ArrayShape
{
    $written = [];

    foreach ($keys as $name => $type) {
        $optional = str_ends_with($name, '?');
        $written[] = [rtrim($name, '?'), ['type' => $type, 'optional' => $optional, ...($optional ? ['absent' => true] : [])]];
    }

    return new ArrayShape(ArrayShapes::ofKeys($written)->entries, wide: $wide);
}

/**
 * A map spread's shape: the value it may write under any key, beside the custom imports it carries.
 *
 * @param  array<string, list<string>>  $customImports
 */
function shapeSpreadMap(string $value, array $customImports = []): ArrayShape
{
    return new ArrayShape(
        extras: KeyValue::ofResult('value', ['type' => $value, 'optional' => true, 'absent' => true]),
        wide: new ShapeWide(customImports: $customImports),
    );
}

it('records a spread\'s keys where it stands, over the keys before it', function () {
    $writes = new LiteralWrites;
    $writes->recordKey('a', ['type' => 'number', 'optional' => false], 0);
    ShapeSpread::onto($writes, shapeSpreadKeys(['a' => 'string', 'b?' => 'boolean']), 1, new Variable('extra'));

    expect(shapeSpreadFolded($writes))->toBe(['a' => 'string', 'b?' => 'boolean']);
});

it('writes a map\'s value under each key written before it and none after, carrying its imports', function () {
    $writes = new LiteralWrites;
    $writes->recordKey('a', ['type' => 'number', 'optional' => false], 0);
    ShapeSpread::onto($writes, shapeSpreadMap('Label', ['@/labels' => ['Label']]), 1, new Variable('labels'));
    $writes->recordKey('b', ['type' => 'number', 'optional' => false], 2);

    expect(shapeSpreadFolded($writes))->toBe(['a' => 'number | Label', 'b' => 'number'])
        ->and($writes->build(false)->wide->customImports)->toBe(['@/labels' => ['Label']]);
});

it('writes nothing for a map spread before any key, not even its imports', function () {
    $writes = new LiteralWrites;
    ShapeSpread::onto($writes, shapeSpreadMap('Label', ['@/labels' => ['Label']]), 0, new Variable('labels'));
    $writes->recordKey('a', ['type' => 'number', 'optional' => false], 1);
    $built = $writes->build(false);

    expect(shapeSpreadFolded($writes))->toBe(['a' => 'number'])
        ->and($built->wide->customImports)->toBe([])
        ->and($built->opaque)->toBe([]);
});

// The marker opens the host as an open value does, but only a value that reads open is an unread spread.
it('opens the literal at the spread for a value holding keys no name names, counting it where it reads open', function (bool $readsOpen, int $counts) {
    $site = new Variable('extra');
    $spread = shapeSpreadKeys(['a' => 'string'], new ShapeWide(holdsUnnamedKeys: true));
    $spread = $readsOpen ? new ArrayShape($spread->entries, opaque: [new OpaquePart($site, OpaqueKind::OpenValue)], wide: $spread->wide) : $spread;
    $writes = new LiteralWrites;
    $unread = UnreadSpreads::count();
    ShapeSpread::onto($writes, $spread, 0, $site);
    $built = $writes->build(false);

    expect($built->wide->holdsUnnamedKeys)->toBeTrue()
        ->and(array_map(static fn (OpaquePart $part): array => [$part->site, $part->kind], $built->opaque))->toBe([[$site, OpaqueKind::OpenValue]])
        ->and(UnreadSpreads::count() - $unread)->toBe($counts);
})->with([
    'a value that reads open' => [true, 1],
    'a value its marker opens' => [false, 0],
]);

it('leaves a key only a printed arm sends to its print, opening nothing, and the arm keeps the keys as its members', function () {
    $resource = ['fqcn' => User::class, 'isModel' => true, 'isCollection' => false];
    $spread = shapeSpreadKeys(['nick?' => 'string', 'id' => 'number'], new ShapeWide(holdsUnnamedKeys: true));
    $writes = new LiteralWrites;
    $writes->recordKey('nick', ['type' => 'number', 'optional' => false], 0);
    $writes->recordArm(['arm' => $resource, 'map' => null], 1);
    $unread = UnreadSpreads::count();
    ShapeSpread::onto($writes, $spread, 1, new Variable('user'), printedArm: true);
    $built = $writes->build(false);

    expect(shapeSpreadFolded($writes))->toBe(['nick' => 'number | string'])
        ->and($built->opaque)->toBe([])
        ->and($built->wide->holdsUnnamedKeys)->toBeFalse()
        ->and(UnreadSpreads::count() - $unread)->toBe(0)
        ->and(array_map(static fn ($arm): array => [$arm->arm, $arm->members], $built->arms))->toBe([[$resource, $spread]]);
});

it('keeps no members for a printed arm whose keys stand in for values no queue reads, nor one no item names', function () {
    $resource = ['fqcn' => User::class, 'isModel' => true, 'isCollection' => false];
    $unread = ArrayShapes::ofKeys([['id', ['type' => 'unknown', 'optional' => false]]], readsCompletely: false);
    $writes = new LiteralWrites;
    $writes->recordKey('id', ['type' => 'number', 'optional' => false], 0);
    $writes->recordArm(['arm' => $resource, 'map' => null], 1);
    ShapeSpread::onto($writes, $unread, 1, new Variable('user'), printedArm: true);
    $writes->recordArm(['arm' => $resource, 'map' => null]);
    ShapeSpread::onto($writes, shapeSpreadKeys(['id' => 'number']), 2, new Variable('owner'), printedArm: true);

    expect(array_map(static fn ($arm): ?ArrayShape => $arm->members, $writes->build(false)->arms))->toBe([null, null]);
});
