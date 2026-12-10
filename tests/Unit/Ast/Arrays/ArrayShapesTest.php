<?php

declare(strict_types=1);

use AbeTwoThree\LaravelTsPublish\Ast\Analysis\AnalysisScope;
use AbeTwoThree\LaravelTsPublish\Ast\Analysis\MethodAnalysis;
use AbeTwoThree\LaravelTsPublish\Ast\Arrays\Print\ShapePrinter;
use AbeTwoThree\LaravelTsPublish\Ast\Arrays\Read\ArrayShapes;
use AbeTwoThree\LaravelTsPublish\Ast\Arrays\Shape\ArrayShape;
use AbeTwoThree\LaravelTsPublish\Ast\Arrays\Shape\Certainty;
use AbeTwoThree\LaravelTsPublish\Ast\Arrays\Shape\KeyPresence;
use AbeTwoThree\LaravelTsPublish\Ast\Arrays\Shape\KeyValue;
use AbeTwoThree\LaravelTsPublish\Ast\Arrays\Shape\OpaqueKind;
use AbeTwoThree\LaravelTsPublish\Ast\Arrays\Shape\ShapeKey;
use AbeTwoThree\LaravelTsPublish\Ast\Arrays\Shape\ShapeObserver;
use AbeTwoThree\LaravelTsPublish\Ast\Handlers\Values\InlineArrayHandler;
use AbeTwoThree\LaravelTsPublish\Ast\Values\ObjectMembers;
use AbeTwoThree\LaravelTsPublish\Support\TypeStrings\VisibleGaps;
use AbeTwoThree\LaravelTsPublish\Tests\Fixtures\Http\Resources\SpreadValueOverrideResource;
use PhpParser\Node\Expr;
use PhpParser\Node\Expr\FuncCall;
use PhpParser\Node\Expr\MethodCall;
use PhpParser\Node\Expr\StaticCall;
use PhpParser\Node\Expr\Variable;
use PhpParser\Node\Name;
use Workbench\App\Models\Post;
use Workbench\App\Models\User;

/**
 * The scope the spread readers read a value in: a resource's toArray() over a post.
 */
function spreadReaderScope(): AnalysisScope
{
    return new AnalysisScope(new ReflectionClass(SpreadValueOverrideResource::class), Post::class);
}

/**
 * A spread value typed $type, the extra facts of its result beside.
 *
 * @param  array<string, mixed>  $extra
 * @return array{type: string, optional: bool}
 */
function spreadReaderValue(string $type, array $extra = []): array
{
    return ['type' => $type, 'optional' => false, ...$extra];
}

/**
 * Each key a spread's shape writes as `name: type`, `?` marking one it may leave unset, then `absent` and `removed` as
 * its presence says; null for no shape.
 *
 * @return list<string>|null
 */
function spreadShapeKeys(?ArrayShape $shape): ?array
{
    return $shape === null ? null : array_map(static function (mixed $entry): string {
        assert($entry instanceof ShapeKey);
        $presence = $entry->presence;

        return $entry->name.($presence->optional ? '?' : '').': '.$entry->value->type()
            .($presence->absent ? ' absent' : '').($presence->removed ? ' removed' : '');
    }, $shape->entries);
}

/**
 * The keys InlineArrayHandler::spreadKeys() reads for a spread of $value typed $type, each as `name: type`, `?` marking
 * one it may leave out.
 *
 * @param  array<string, mixed>  $extra  more of the value's result
 * @return list<string>|null
 */
function spreadValueKeys(string $type, array $extra = [], ?Expr $value = null): ?array
{
    $keys = InlineArrayHandler::spreadKeys($value ?? new Variable('extra'), spreadReaderValue($type, $extra), spreadReaderScope());

    return $keys === null ? null : array_map(
        static fn (array $key): string => $key[0].($key[1]['optional'] ? '?' : '').': '.$key[1]['type'],
        $keys,
    );
}

// Each spread value type the suite meets, pinned to what the readers ArrayShapes replaced answered for it.
it('reads each spread value the suite meets as the readers it replaced did', function (
    string $type,
    bool $unnamedKeys,
    ?array $keys,
    bool $closed,
    bool $holdsUnnamed,
    ?bool $readsOpen,
    ?string $extras = null,
) {
    $value = spreadReaderValue($type, $unnamedKeys ? ['unnamedKeys' => true] : []);
    $shape = ArrayShapes::of($value, new Variable('extra'), spreadReaderScope());
    $keyed = $shape?->extras === null ? $shape : null;

    expect(spreadShapeKeys($keyed))->toBe($keys)
        ->and($shape?->extras?->type())->toBe($extras)
        ->and($shape?->extras === null ? null : [$shape->entries, $shape->opaque, $shape->wide->holdsUnnamedKeys])
        ->toBe($extras === null ? null : [[], [], false])
        ->and(ObjectMembers::isClosed($value)->yes())->toBe($closed)
        ->and(ArrayShapes::holdsUnnamedKeys($value)->yes())->toBe($holdsUnnamed)
        ->and($keyed?->wide->holdsUnnamedKeys)->toBe($keyed === null ? null : $holdsUnnamed)
        ->and($keyed === null ? null : $keyed->opaque !== [])->toBe($readsOpen);
})->with([
    ['Comment[]', false, null, false, false, null],
    ['CreditArmResource', false, null, false, false, null],
    ['IdTitleArmResource', false, null, false, false, null],
    ['MailRecipientResource', false, null, false, false, null],
    ['NullNoteArmResource', false, null, false, false, null],
    ['Omit<Record<string, string>, \'by\'> & { by: string }', true, null, false, true, null],
    ['PageItemResource', false, null, false, false, null],
    ['Pick<User, \'id\' | \'name\' | \'email\' | \'email_verified_at\' | \'options\' | \'remember_token\' | \'created_at\' | \'updated_at\' | \'role\' | \'membership_level\' | \'phone\' | \'avatar\' | \'bio\' | \'settings\' | \'last_login_at\' | \'last_login_ip\'>', false, null, false, false, null],
    ['Pick<User, \'id\' | \'name\'> | null', false, null, false, false, null],
    ['Pick<User, \'id\'>', false, null, false, false, null],
    ['PostPriorityResource', false, null, false, false, null],
    ['ProfileResource', false, null, false, false, null],
    ['Record<number, string>', false, null, false, false, null],
    ['Record<string, Comment>', false, null, false, false, null, 'Comment'],
    ['Record<string, User>', false, null, false, false, null, 'User'],
    ['Record<string, boolean>', false, null, false, false, null, 'boolean'],
    ['Record<string, boolean> | never[]', false, null, false, false, null, 'boolean'],
    ['Record<string, boolean> | never[] | null', false, null, false, false, null, 'boolean'],
    ['Record<string, number>', false, null, false, false, null, 'number'],
    ['Record<string, number> | $gap9', false, null, false, false, null, 'number'],
    ['Record<string, number> | never[]', false, null, false, false, null, 'number'],
    ['Record<string, string>', false, null, false, false, null, 'string'],
    ['Record<string, string>', true, null, false, true, null, 'string'],
    ['Record<string, string> | $gap1', false, null, false, false, null, 'string'],
    ['Record<string, string> | never[]', false, null, false, false, null, 'string'],
    ['Record<string, string> | null', false, null, false, false, null, 'string'],
    ['Record<string, unknown>', false, null, false, false, null, 'unknown'],
    ['Record<string, unknown>[]', false, null, false, false, null],
    ['StatusWrapArmResource', false, null, false, false, null],
    ['TagSignatureArmResource', false, null, false, false, null],
    ['TeamMemberResource', false, null, false, false, null],
    ['TitleFlagArmResource', false, null, false, false, null],
    ['UserResource', false, null, false, false, null],
    ['WhenKeySpreadResource', false, null, false, false, null],
    ['never[]', false, null, false, false, null],
    ['number[]', false, null, false, false, null],
    ['string[]', false, null, false, false, null],
    ['unknown', false, null, false, false, null],
    ['unknown[]', false, null, false, false, null],
    ['{ 0: string; a: number }', false, null, true, false, null],
    ['{ [key: string]: number | undefined }', false, null, false, false, null, 'number'],
    ['{ [key: string]: number }', false, null, false, false, null, 'number'],
    ['{ [key: string]: number; #$open: unknown }', false, null, false, true, null, 'number'],
    ['{ [key: string]: string }', false, null, false, false, null, 'string'],
    ['{ [key: string]: string; #$open: unknown }', false, null, false, true, null, 'string'],
    ['{ [key: string]: string; a: string }', false, ['a: string'], false, true, true],
    ['{ a: number }', false, ['a: number'], true, false, false],
    ['{ a: number } | never[]', false, ['a?: number absent'], false, false, false],
    ['{ a: number } | { a: string }', false, ['a: number | string'], false, false, false],
    ['{ a: number } | { a: string; c: boolean }', false, ['a: number | string', 'c?: boolean absent'], false, false, false],
    ['{ a: number; b: number }', false, ['a: number', 'b: number'], true, false, false],
    ['{ a: number; k: unknown }', false, ['a: number', 'k: unknown'], true, false, false],
    ['{ a: number; k: { unknown: number } }', false, ['a: number', 'k: { unknown: number }'], true, false, false],
    ['{ a: string }', false, ['a: string'], true, false, false],
    ['{ a: string }', true, ['a: string'], true, true, true],
    ['{ a: string } | $gap9', false, ['a: string'], true, false, false],
    ['{ a: string } | never[]', false, ['a?: string absent'], false, false, false],
    ['{ a: string } | null', false, ['a: string'], true, false, false],
    ['{ a: string } | { a: number }', false, ['a: string | number'], false, false, false],
    ['{ a: string } | { b: number }', false, ['a?: string absent', 'b?: number absent'], false, false, false],
    ['{ a: string } | { b: number } | $gap9', false, ['a?: string absent', 'b?: number absent'], false, false, false],
    ['{ a: string; #$open: unknown }', false, ['a: string'], false, true, false],
    ['{ a: string; #$open: unknown } | { b: number }', false, ['a?: string absent', 'b?: number absent'], false, false, false],
    ['{ a: string; b?: number }', false, ['a: string', 'b?: number absent removed'], true, false, false],
    ['{ a: string; k?: number }', false, ['a: string', 'k?: number absent removed'], true, false, false],
    ['{ a: string; k?: number } | $gap9', false, ['a: string', 'k?: number absent removed'], true, false, false],
    ['{ a: string; k?: number; #$open: unknown }', false, ['a: string', 'k?: number absent removed'], false, true, false],
    ['{ a?: string; k: never[] | number[] | Record<number, number> }', false, ['a?: string absent removed', 'k: never[] | number[] | Record<number, number>'], true, false, false],
    ['{ about?: string; note?: string }', false, ['about?: string absent removed', 'note?: string absent removed'], true, false, false],
    ['{ address: Address | null; raw: Address | null }', false, ['address: Address | null', 'raw: Address | null'], true, false, false],
    ['{ b: number }', false, ['b: number'], true, false, false],
    ['{ by: User; #$open: unknown }', true, ['by: User'], false, true, true],
    ['{ by: boolean }', false, ['by: boolean'], true, false, false],
    ['{ by: boolean }', true, ['by: boolean'], true, true, true],
    ['{ by: string | $gap2 } | $gap1', false, ['by: string | $gap2'], true, false, false],
    ['{ by: string | $gap2; #$open: unknown }', false, ['by: string | $gap2'], false, true, false],
    ['{ by: string | $gap2; #$open: unknown } | null | $gap1', false, ['by: string | $gap2'], false, true, false],
    ['{ by: string }', false, ['by: string'], true, false, false],
    ['{ by: string }', true, ['by: string'], true, true, true],
    ['{ by: string } | $gap1', false, ['by: string'], true, false, false],
    ['{ by: string } | never[]', false, ['by?: string absent'], false, false, false],
    ['{ by: string } | { by: number }', false, ['by: string | number'], false, false, false],
    ['{ by: string; #$open: unknown }', false, ['by: string'], false, true, false],
    ['{ by: string; [key: string]: number; #$open: unknown }', false, ['by: string'], false, true, true],
    ['{ by: string; n?: number }', false, ['by: string', 'n?: number absent removed'], true, false, false],
    ['{ by: string; x: number }', true, ['by: string', 'x: number'], true, true, true],
    ['{ by: string; x: number } | { by: number }', false, ['by: string | number', 'x?: number absent'], false, false, false],
    ['{ by: unknown }', false, ['by: unknown'], true, false, false],
    ['{ by?: number } | never[]', false, ['by?: number absent removed'], false, false, false],
    ['{ by?: number } | { by: string }', false, ['by?: number | string absent removed'], false, false, false],
    ['{ by?: string }', false, ['by?: string absent removed'], true, false, false],
    ['{ c: StatusType }', false, ['c: StatusType'], true, false, false],
    ['{ c: StatusType } | never[]', false, ['c?: StatusType absent'], false, false, false],
    ['{ c?: StatusType }', false, ['c?: StatusType absent removed'], true, false, false],
    ['{ credited_title: number }', false, ['credited_title: number'], true, false, false],
    ['{ done: boolean }[]', false, null, false, false, null],
    ['{ e: number }', false, ['e: number'], true, false, false],
    ['{ extra: string }', false, ['extra: string'], true, false, false],
    ['{ h: number }', false, ['h: number'], true, false, false],
    ['{ heading: string }', false, ['heading: string'], true, false, false],
    ['{ id: number }', false, ['id: number'], true, false, false],
    ['{ id: number; a: number }', false, ['id: number', 'a: number'], true, false, false],
    ['{ id: number; by: string }', true, ['id: number', 'by: string'], true, true, true],
    ['{ id: number; k?: number }', false, ['id: number', 'k?: number absent removed'], true, false, false],
    ['{ id: number; name: string }', false, ['id: number', 'name: string'], true, false, false],
    ['{ id: number; status: StatusType }', false, ['id: number', 'status: StatusType'], true, false, false],
    ['{ id: number; w?: number }', false, ['id: number', 'w?: number absent removed'], true, false, false],
    ['{ k: string }', false, ['k: string'], true, false, false],
    ['{ k: string }', true, ['k: string'], true, true, true],
    ['{ k: string } | { k: unknown }', false, ['k: string'], false, false, false],
    ['{ k: unknown } | never[]', false, ['k?: unknown absent'], false, false, false],
    ['{ k?: string }', false, ['k?: string absent removed'], true, false, false],
    ['{ local: User }', false, ['local: User'], true, false, false],
    ['{ local?: string }', false, ['local?: string absent removed'], true, false, false],
    ['{ m?: string }', false, ['m?: string absent removed'], true, false, false],
    ['{ maybe?: string }', false, ['maybe?: string absent removed'], true, false, false],
    ['{ name: number }', false, ['name: number'], true, false, false],
    ['{ name: string }', false, ['name: string'], true, false, false],
    ['{ name?: number }', false, ['name?: number absent removed'], true, false, false],
    ['{ named: number }', false, ['named: number'], true, false, false],
    ['{ pair: { address: Address | null; raw: Address | null } }', false, ['pair: { address: Address | null; raw: Address | null }'], true, false, false],
    ['{ pinned: boolean; v: string | null }', false, ['pinned: boolean', 'v: string | null'], true, false, false],
    ['{ pinned: true; v: string } | { pinned: false; v: null }', false, ['pinned: true | false', 'v: string | null'], false, false, false],
    ['{ probe?: string }', false, ['probe?: string absent removed'], true, false, false],
    ['{ raw: string }', false, ['raw: string'], true, false, false],
    ['{ top: string }', false, ['top: string'], true, false, false],
    ['{ top_id: number; top: string }', true, ['top_id: number', 'top: string'], true, true, true],
    ['{ u: User }', false, ['u: User'], true, false, false],
    ['{ u?: User }', false, ['u?: User absent removed'], true, false, false],
    ['{ unless: string }', false, ['unless: string'], true, false, false],
    ['{ v: { k: number }; b: boolean }', false, ['v: { k: number }', 'b: boolean'], true, false, false],
    ['{ v: { o: number; [key: string]: unknown } }', false, ['v: { o: number; [key: string]: unknown }'], true, false, false],
    ['{ v: { w: { k: number } }; b: boolean }', false, ['v: { w: { k: number } }', 'b: boolean'], true, false, false],
    ['{ w: { a: number }; b: boolean }', false, ['w: { a: number }', 'b: boolean'], true, false, false],
    ['{ w: { k: number } }', false, ['w: { k: number }'], true, false, false],
    ['{ w: { o: number } }', false, ['w: { o: number }'], true, false, false],
    ['{ w: { title: number } }', false, ['w: { title: number }'], true, false, false],
    ['{ walked_top: string }', false, ['walked_top: string'], true, false, false],
    ['{ walked_top: string }', true, ['walked_top: string'], true, true, true],
    ['{ x: number }', false, ['x: number'], true, false, false],
]);

// A union of objects is no one shape: the analyzer reads it as no closed shape, the literal as holding no unnamed key.
it('answers maybe where a value is no one object, which each caller reads as not yes', function (
    string $type,
    array $extra,
    Certainty $closed,
    Certainty $holdsUnnamed,
) {
    $value = spreadReaderValue($type, $extra);

    expect(ObjectMembers::isClosed($value))->toBe($closed)
        ->and(ArrayShapes::holdsUnnamedKeys($value))->toBe($holdsUnnamed);
})->with([
    'a closed object' => ['{ a: string }', [], Certainty::Yes, Certainty::No],
    'one beside null' => ['{ a: string } | null', [], Certainty::Yes, Certainty::No],
    'one beside []' => ['{ a: string } | never[]', [], Certainty::Maybe, Certainty::No],
    'a literal holding a key no name names' => ['{ a: string }', ['unnamedKeys' => true], Certainty::Yes, Certainty::Yes],
    'a signature beside a key' => ['{ [key: string]: string; a: string }', [], Certainty::No, Certainty::Yes],
    'an object its open marker opens' => [VisibleGaps::opened('{ a: string }', true), [], Certainty::No, Certainty::Yes],
    'a signature alone' => ['{ [key: string]: string }', [], Certainty::No, Certainty::Maybe],
    'a union of objects' => ['{ a: string } | { b: number }', [], Certainty::Maybe, Certainty::Maybe],
    'a map' => ['Record<string, string>', [], Certainty::Maybe, Certainty::Maybe],
    'a list' => ['string[]', [], Certainty::Maybe, Certainty::Maybe],
    'an untyped value' => ['unknown', [], Certainty::Maybe, Certainty::Maybe],
]);

it('marks a spread value that reads open with an opaque part at the spread', function () {
    $at = new Variable('extra');
    $shape = ArrayShapes::of(spreadReaderValue('{ [key: string]: string; a: string }'), $at, spreadReaderScope());

    expect($shape?->opaque)->toHaveCount(1)
        ->and($shape?->opaque[0]->site)->toBe($at)
        ->and($shape?->opaque[0]->kind)->toBe(OpaqueKind::OpenValue);
});

// An open value's named keys are written too (D14), and a union of objects writes per key its arms' union (D15).
it('reads the keys a spread writes from a value typed as objects whose named keys the engine reads', function (string $type, ?array $keys, array $extra = []) {
    expect(spreadValueKeys($type, $extra))->toBe($keys);
})->with([
    'a closed object' => ['{ a: string; b?: number }', ['a: string', 'b?: number']],
    'one beside [], each key one it may leave out' => ['{ a: string } | never[]', ['a?: string']],
    'one beside null, which spreads no key' => ['{ a: string } | null', ['a: string']],
    'two objects, a key one lacks one it may leave out' => ['{ a: string } | { b: number }', ['a?: string', 'b?: number']],
    'two objects writing one key' => ['{ a: string } | { a: number }', ['a: string | number']],
    'a literal holding a key no name names' => ['{ a: string }', ['a: string'], ['unnamedKeys' => true]],
    'a signature beside a key, its named key' => ['{ [key: string]: string; a: string }', ['a: string']],
    'a key PHP stores as an int' => ['{ 0: string; a: number }', null],
    'a map' => ['Record<string, string>', null],
    'a signature' => ['{ [key: string]: string }', null],
    'a list' => ['string[]', null],
]);

it('reads no keys from a spread its item loop reads another way', function (?Expr $value, array $extra) {
    expect(spreadValueKeys('{ a: string }', $extra, $value))->toBeNull();
})->with([
    'the keys a walk holds' => [fn (): Expr => new Variable(AnalysisScope::walkAlias('data')), []],
    'a parent:: call' => [fn (): Expr => new StaticCall(new Name('parent'), 'helper'), []],
    'a $this-> call' => [fn (): Expr => new MethodCall(new Variable('this'), 'helper'), []],
    'a call of the class\'s own method' => [fn (): Expr => new FuncCall(new Name('authored')), []],
    'a resource' => [null, ['resourceFqcn' => SpreadValueOverrideResource::class]],
]);

it('reads the keys a PHP function\'s array writes, as any value\'s', function () {
    expect(spreadValueKeys('{ a: string }', [], new FuncCall(new Name('array_merge'))))->toBe(['a: string']);
});

it('reads the value a spread of a map may write under any key', function (string $type, ?string $value) {
    expect(InlineArrayHandler::spreadSignature(new Variable('labels'), spreadReaderValue($type), spreadReaderScope())['type'] ?? null)
        ->toBe($value)
        ->and(ArrayShapes::of(spreadReaderValue($type), new Variable('labels'), spreadReaderScope())?->extras?->type())
        ->toBe($value);
})->with([
    'a string-keyed Record' => ['Record<string, string>', 'string'],
    'one beside [] or null' => ['Record<string, boolean> | never[] | null', 'boolean'],
    'a lone string signature, undefined aside' => ['{ [key: string]: number | undefined }', 'number'],
    'a number-keyed Record' => ['Record<number, string>', null],
    'a signature beside a key' => ['{ [key: string]: string; a: string }', null],
    'a closed object' => ['{ a: string }', null],
]);

// A map may write any key, so each key the literal holds before it may hold the map's value or keep its own.
it('reads a map spread\'s value as extras it may write under any key, with the value\'s imports and classes', function () {
    $carried = ['models' => [User::class]];
    $value = spreadReaderValue('Record<string, number> | never[]', ['customImports' => ['@/labels' => ['Label']], 'carriedFqcns' => $carried]);
    $shape = ArrayShapes::of($value, new Variable('labels'), spreadReaderScope());

    expect($shape?->extras?->row)->toBe(['type' => 'number', 'optional' => true, 'description' => '', 'absent' => true])
        ->and($shape?->wide->customImports)->toBe(['@/labels' => ['Label']])
        ->and($shape?->wide->carried)->toBe($carried);
});

it('hands on a writer\'s keys with their value\'s imports and classes, read completely unless stood in for', function (bool $read) {
    $carried = ['models' => [User::class]];
    $value = spreadReaderValue('{ a: string }', ['customImports' => ['@/labels' => ['Label']], 'carriedFqcns' => $carried]);
    $shape = ArrayShapes::ofKeys([['a', ['type' => 'string', 'optional' => false]]], $value, $read);

    expect(spreadShapeKeys($shape))->toBe(['a: string'])
        ->and([$shape->wide->customImports, $shape->wide->carried, $shape->wide->readsCompletely])
        ->toBe([['@/labels' => ['Label']], $carried, $read]);
})->with(['read' => [true], 'stood in for' => [false]]);

// A publish's null observer checks nothing, so a read skips the channel; a checking one must still see every read.
it('hands a spread\'s carried shape to an observer that checks it on each read, and to one that checks none never', function (bool $checks, int $reads) {
    $observer = new class($checks) implements ShapeObserver
    {
        /** @var list<string> */
        public array $read = [];

        public function __construct(private readonly bool $checks) {}

        public function observed(MethodAnalysis $analysis): void {}

        public function channelRead(array $value, ArrayShape $carried): void
        {
            $this->read[] = $value['type'];
        }

        public function checksChannel(): bool
        {
            return $this->checks;
        }
    };
    $absent = new KeyPresence(true, true, false);
    $printed = ShapePrinter::inline(new ArrayShape([
        new ShapeKey('a', new KeyValue(['type' => 'string', 'optional' => true, 'description' => '', 'absent' => true]), $absent),
    ]), false);
    app()->instance(ShapeObserver::class, $observer);
    ArrayShapes::of($printed, new Variable('extra'), spreadReaderScope());
    ArrayShapes::of(spreadReaderValue('{ a?: string }'), new Variable('extra'), spreadReaderScope());
    $shape = ArrayShapes::of($printed, new Variable('extra'), spreadReaderScope());

    expect($printed)->toHaveKey('shape')
        ->and($observer->read)->toBe(array_fill(0, $reads, '{ a?: string }'))
        ->and(spreadShapeKeys($shape))->toBe(['a?: string absent']);
})->with(['checking' => [true, 2], 'checking none' => [false, 0]]);
