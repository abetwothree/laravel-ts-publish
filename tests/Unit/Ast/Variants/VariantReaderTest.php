<?php

declare(strict_types=1);

use AbeTwoThree\LaravelTsPublish\Analyzers\ResourceAstAnalyzer;
use AbeTwoThree\LaravelTsPublish\Ast\Analysis\AnalysisMemo;
use AbeTwoThree\LaravelTsPublish\Ast\Analysis\AnalysisScope;
use AbeTwoThree\LaravelTsPublish\Ast\Analysis\DroppedUnionArms;
use AbeTwoThree\LaravelTsPublish\Ast\Analysis\Fold\LiteralWrites;
use AbeTwoThree\LaravelTsPublish\Ast\Analysis\MethodAnalysis;
use AbeTwoThree\LaravelTsPublish\Ast\AstEngine;
use AbeTwoThree\LaravelTsPublish\Ast\Members\MethodReturnTypeResolver;
use AbeTwoThree\LaravelTsPublish\Ast\Parsing\MethodLocator;
use AbeTwoThree\LaravelTsPublish\Ast\Variants\ConditionalArm;
use AbeTwoThree\LaravelTsPublish\Ast\Variants\ConditionalArms;
use AbeTwoThree\LaravelTsPublish\Ast\Variants\DiscriminantValue;
use AbeTwoThree\LaravelTsPublish\Ast\Variants\LiteralVariants;
use AbeTwoThree\LaravelTsPublish\Ast\Variants\Variant;
use AbeTwoThree\LaravelTsPublish\Ast\Variants\VariantReader;
use AbeTwoThree\LaravelTsPublish\Support\AnalysisWarnings;
use AbeTwoThree\LaravelTsPublish\Support\TypeStrings\VisibleGaps;
use AbeTwoThree\LaravelTsPublish\Tests\Unit\Ast\Variants\Fixtures\VariantFormsResource;
use AbeTwoThree\LaravelTsPublish\Transformers\ResourceTransformer;
use Illuminate\Support\Str;
use PhpParser\Node\Expr;
use PhpParser\Node\Expr\Array_;
use PhpParser\Node\Expr\Ternary;
use PhpParser\Node\Stmt\Return_;
use Workbench\App\Enums\Status;
use Workbench\App\Http\Resources\Discriminated\PinnedWrapsResource;
use Workbench\App\Http\Resources\Discriminated\WrapArmsResource;
use Workbench\App\Http\Resources\Discriminated\WrapOrReadResource;
use Workbench\App\Models\Post;

/**
 * Each group an analysis holds that still holds for it, as its discriminant => one `[literal, [key => type]]` per
 * variant, where an optional key reads `key?` and a removed one `-`.
 *
 * @return array<string, list<array{string, array<string, string>}>>
 */
function variantRows(MethodAnalysis $analysis): array
{
    $rows = [];

    foreach ($analysis->variants->groups ?? [] as $group) {
        if (! $group->holdsFor($analysis)) {
            continue;
        }

        $rows[$group->discriminant] = array_map(static function (Variant $variant): array {
            $dependents = [];

            foreach ($variant->dependents as $key => $result) {
                $dependents[$key.(($result['optional'] ?? false) ? '?' : '')] = $result['type'] ?? '-';
            }

            return [$variant->literal(), $dependents];
        }, $group->variants);
    }

    return $rows;
}

/**
 * The analysis of the fixture method named for a DiscriminantFormsResource cell.
 */
function variantFormsAnalysis(string $cell): MethodAnalysis
{
    return resolve(AstEngine::class)->analyzeMethod(VariantFormsResource::class, Str::camel($cell));
}

/**
 * The variants the fixture method named for a cell holds, as variantRows() lists them.
 *
 * @return array<string, list<array{string, array<string, string>}>>
 */
function variantsOf(string $cell): array
{
    return variantRows(variantFormsAnalysis($cell));
}

/**
 * The reader's read of a fixture method's returned literal, each key written once by its own item with the type $types
 * gives it, and every arm handed over by $armsOf.
 *
 * @param  array<string, string>  $types  each key's type, in item order
 * @param  Closure(Expr): ?ConditionalArms  $armsOf
 */
function readFixtureLiteral(string $method, array $types, Closure $armsOf): ?LiteralVariants
{
    $return = resolve(MethodLocator::class)->locate(VariantFormsResource::class, $method)?->method->stmts[0] ?? null;
    assert($return instanceof Return_ && $return->expr instanceof Array_);
    $writes = new LiteralWrites;
    $keyNames = [];

    foreach (array_keys($types) as $index => $name) {
        $writes->recordKey($name, ['type' => $types[$name], 'optional' => false], $index);
        $keyNames[$index] = $name;
    }

    $analysis = new MethodAnalysis;
    $writes->applyTo($analysis, true);

    return VariantReader::read(
        $return->expr,
        $keyNames,
        $writes,
        true,
        $analysis,
        new AnalysisScope(new ReflectionClass(VariantFormsResource::class), Post::class),
        $armsOf,
        static fn (array $result): array => $result,
    );
}

/**
 * Arms for the strict_true literal's `v`: its true arm sends $true, its false arm `null`.
 *
 * @param  array{type: string, optional: bool}  $true
 * @return Closure(Expr): ?ConditionalArms
 */
function strictTrueArms(array $true, ?Closure $whileRead = null): Closure
{
    return static function (Expr $expr) use ($true, $whileRead): ?ConditionalArms {
        if (! $expr instanceof Ternary) {
            return null;
        }

        if ($whileRead !== null) {
            $whileRead($expr);
        }

        return new ConditionalArms([
            new ConditionalArm($expr->cond, $expr->if, $true),
            new ConditionalArm(null, $expr->else, ['type' => 'null', 'optional' => false]),
        ]);
    };
}

it('reads which arm each key takes for every value a sibling key sends', function () {
    expect(variantsOf('negated'))->toBe(['pinned' => [['true', ['v' => 'number']], ['false', ['v' => 'string | null']]]])
        ->and(variantsOf('unit_enum_default'))->toBe(['visibility' => [
            ["'Public'", ['v' => 'string']],
            ["'Private' | 'Protected' | 'Internal' | 'Draft' | null", ['v' => 'null']],
        ]])
        ->and(variantsOf('when_dependent'))->toBe(['pinned' => [['true', ['until' => 'string | null']], ['false', ['until' => '-']]]])
        ->and(variantsOf('throw_arm'))->toBe(['priority' => [['0', ['v' => 'string']], ['2', ['v' => 'number']]]])
        ->and(variantsOf('two_discriminants'))->toBe([
            'pinned' => [['true', ['a' => 'string']], ['false', ['a' => 'null']]],
            'status' => [['0', ['b' => 'string | null']], ['1', ['b' => 'number']]],
        ])
        ->and(variantsOf('nullsafe_value'))->toBe(['p' => [['0', ['v' => 'string']], ['1 | 2 | 3', ['v' => 'number']], ['null', ['v' => 'null']]]]);
});

it('reads one variant per arm for each other condition form', function (string $cell, array $variants) {
    expect(variantsOf($cell))->toBe($variants);
})->with([
    'strict_true' => ['strict_true', ['pinned' => [['true', ['v' => 'string']], ['false', ['v' => 'null']]]]],
    'strict_false' => ['strict_false', ['pinned' => [['true', ['v' => 'number']], ['false', ['v' => 'string | null']]]]],
    'case_compare' => ['case_compare', ['status' => [['0', ['v' => 'null']], ['1', ['v' => 'string | null']]]]],
    'case_not_equal' => ['case_not_equal', ['status' => [['0', ['v' => 'number']], ['1', ['v' => 'string']]]]],
    'value_read' => ['value_read', ['status' => [['0', ['v' => 'string | null']], ['1', ['v' => 'number']]]]],
    'match_true' => ['match_true', ['status' => [['0', ['v' => 'string | null']], ['1', ['v' => 'number']]]]],
    'when_closure' => ['when_closure', ['pinned' => [['true', ['until' => 'number']], ['false', ['until' => '-']]]]],
    'unless_default' => ['unless_default', ['pinned' => [['true', ['v' => 'number']], ['false', ['v' => 'string | null']]]]],
    'two_dependents' => ['two_dependents', ['pinned' => [
        ['true', ['a' => 'string', 'b' => 'null']],
        ['false', ['a' => 'null', 'b' => 'string | null']],
    ]]],
    'nested_ternary' => ['nested_ternary', ['pinned' => [['true', ['v' => 'string']], ['false', ['v' => 'string | number | null']]]]],
    'shared_keys' => ['shared_keys', ['pinned' => [['true', ['v' => 'string']], ['false', ['v' => 'number']]]]],
    'a read assigned before the group' => ['mutate_before', ['pinned' => [['true', ['v' => 'string']], ['false', ['v' => 'null']]]]],
    'arms that spell one name for two enums' => ['same_name_arms', ['pinned' => [
        ['true', ['v' => 'StatusType']],
        ['false', ['v' => 'StatusType']],
    ]]],
    'arms that bind two same-named resources in swapped order' => ['swapped_resources', ['priority' => [
        ['0', ['pair' => '{ primary: UserResource; secondary: UserResource }']],
        ['1', ['pair' => '{ primary: UserResource; secondary: UserResource }']],
        ['2 | 3 | null', ['pair' => 'null']],
    ]]],
]);

// The first group spans the assignment, so it declines and leaves `v` to the second, which PHP reads after it.
it('leaves a declined group\'s keys to a later discriminant', function () {
    expect(variantsOf('owned_after_decline'))->toBe(['b' => [['true', ['v' => 'string']], ['false', ['v' => 'null']]]]);
});

// A call writes the read only through a body it runs, so one whose body holds no write of it keeps the group.
it('keeps a group past calls that write no read it holds', function () {
    expect(variantsOf('harmless_calls'))->toBe(['pinned' => [['true', ['v' => 'string']], ['false', ['v' => 'null']]]]);
});

// Eloquent's reading methods change nothing on the model, and no call on an enum case rebinds the read holding it.
it('keeps a group past calls that only read the model or the read itself', function () {
    expect(variantsOf('model_readers'))->toBe(['status' => [['0', ['v' => 'null']], ['1', ['v' => 'string']]]]);
});

// `check` drops `null` from the values sent, so the write scan reaches it; `z` neither drops a value nor differs.
it('keeps a group a later key that throws for a value follows, with no write before that key', function () {
    expect(variantsOf('dropper_after_group'))->toBe(['priority' => [['0', ['v' => 'string']], ['1 | 2 | 3', ['v' => 'null']]]]);
});

// A call in the last guard's arm runs after that guard, and every earlier guard has read the discriminant by then.
it('keeps a group past a writing call in the arm of the last key that reads the discriminant as a guard', function (string $cell, array $variants) {
    expect(variantsOf($cell))->toBe($variants);
})->with([
    'the last dependent' => ['call_in_last_arm', ['pinned' => [['true', ['a' => 'string', 'v' => 'boolean']], ['false', ['a' => 'null', 'v' => 'null']]]]],
    'a key after the group that throws for a value' => ['call_in_dropper_arm', ['priority' => [['0', ['v' => 'string']], ['1 | 2 | 3', ['v' => 'null']]]]],
    'a when() in a when()\'s value, handed the helper after its condition' => [
        'positional_when_in_value',
        ['pinned' => [['true', ['v' => 'boolean']], ['false', ['v' => '-']]]],
    ],
    'a `match (true)` arm, before a later arm\'s guard' => ['match_true_arm_call', ['pinned' => [['true', ['v' => 'boolean']], ['false', ['v' => 'null']]]]],
    'a ternary branch, before the guard of the ternary in its other branch' => ['ternary_chain_arm_call', ['priority' => [
        ['0', ['v' => 'string']],
        ['1 | 3 | null', ['v' => 'null']],
        ['2', ['v' => 'number']],
    ]]],
]);

// A helper's or a closure's join leaves an arm out beside a typed one and warns, as the flat rows read it, so the group
// stands with the narrowed arm.
it('keeps a group whose arm reads a join that leaves a covered value out beside a typed one', function (string $cell, array $variants) {
    expect(variantsOf($cell))->toBe($variants);
})->with([
    'a helper\'s returns' => ['covered_helper_arm', ['pinned' => [['true', ['v' => '{ k: number }']], ['false', ['v' => '{ z: number }']]]]],
    'a closure\'s returns' => ['covered_closure_arm', ['pinned' => [['true', ['v' => '{ k: number }[]']], ['false', ['v' => 'never[]']]]]],
]);

// A `@return` that fills the gap an arm read as gone types the dropped value, which the arm would reject; with no
// `@return` the group stands, and the warning names what it leaves out.
it('makes no group where the `@return` fills a gap an arm read as gone', function (string $cell, array $variants, string $flat) {
    $analysis = variantFormsAnalysis($cell);

    expect(variantRows($analysis))->toBe($variants)
        ->and(array_column($analysis->properties, 'type', 'name')['v'])->toBe($flat);
})->with([
    'a nullable int' => ['gap_filled_null', [], 'number | null'],
    'an int or a string' => ['gap_filled_string', [], 'number | string'],
    'no `@return`' => ['gap_left_warned', ['pinned' => [['true', ['v' => 'number']], ['false', ['v' => 'string']]]], 'number | string'],
]);

// A nested literal prints before the fill, so its arm would reject the `null` its key's `@return` declares.
it('makes no group in a nested literal under a key the `@return` types', function () {
    AnalysisWarnings::reset();
    resolve(AnalysisMemo::class)->reset();
    $analysis = variantFormsAnalysis('nested_gap_declared');

    expect(array_column($analysis->properties, 'type', 'name')['row'])->toBe('{ on: boolean; v: number | null }')
        ->and(AnalysisWarnings::all())->toBe([]);
});

// Under a local's `@var` a nested literal's arm would reject the `null` the tag declares, so any drop declines it; the
// ternary still warns of the value it left out.
it('makes no group in a nested literal under a local\'s `@var`', function () {
    AnalysisWarnings::reset();
    resolve(AnalysisMemo::class)->reset();
    $analysis = variantFormsAnalysis('nested_var_declared');

    expect(array_column($analysis->properties, 'type', 'name')['row'])->toBe('{ on: boolean; v: number | null }')
        ->and(variantRows($analysis))->toBe([])
        ->and(array_column(AnalysisWarnings::all(), 'message'))->toBe([
            'The value on line 1193 leaves out `json_decode($this->title)`, which could not be typed, so its published type '
                .'may not admit every value it sends. Give what it reads a return type or a `@return` docblock.',
        ]);
});

// Eight levels deep the true arm keeps its own union, the ninth ternary's, rather than select its `title` arm.
it('selects a value through eight levels of arms at most', function () {
    expect(variantsOf('nine_levels'))->toBe(['pinned' => [['true', ['v' => 'string | number']], ['false', ['v' => 'null']]]]);
});

it('makes no group for a control, or for a literal no variant can stand for', function (string $cell) {
    expect(variantsOf($cell))->toBe([]);
})->with([
    'cast_discriminant_kept',
    'method_condition_kept',
    'unpublished_condition_kept',
    'string_discriminant_kept',
    'wrapped_discriminant_kept',
    'optional_discriminant_kept',
    'undecidable_kept',
    'same_arms_kept',
    'untypable_arm_kept',
    'dropped_arm_kept',
    'scalar_local_kept',
    'merge_parent_kept',
    'mutate_between_kept',
    'a `$this` property with a get hook' => 'hooked_kept',
    'a `?->` read written through `->`' => 'nullsafe_write_kept',
    'a read written through `$this->resource`' => 'resource_write_kept',
    'a helper writing the read' => 'call_write_kept',
    'a static-syntax helper writing the read' => 'static_call_write_kept',
    'a call no class of the resource declares' => 'forwarded_call_kept',
    'a call on the object holding the read' => 'receiver_call_kept',
    'a closure call' => 'closure_call_kept',
    'a writing call in an earlier dependent\'s arm' => 'call_in_earlier_arm_kept',
    'a write between the last dependent and a key that throws for a value' => 'write_before_dropper_kept',
    'a write before a numeric key that throws for a value' => 'numeric_dropper_kept',
    'a write between a key that throws for a value and the discriminant' => 'dropper_leads_kept',
    'a writing call named before the condition of a when() in the last key\'s arm' => 'named_argument_in_arm_kept',
    'a writing call named before the condition of a when() in a `match` arm' => 'named_argument_in_match_arm_kept',
    'a writing call named before the condition of a when() in a `match (true)` arm' => 'named_argument_in_match_true_arm_kept',
    'a writing call named before the condition of a when() in a when()\'s value' => 'named_argument_in_value_kept',
    'a when() value testing the read and calling a writer, named before the condition' => 'reading_value_named_first_kept',
    'index_signature',
    'spread_writes',
    'two_returns',
]);

it('records each group\'s keys in item order, with the row each had at the fold', function () {
    $analysis = variantFormsAnalysis('two_dependents');
    $group = $analysis->variants->groups[0] ?? null;

    expect($group?->discriminant)->toBe('pinned')
        ->and($group?->keys)->toBe(['a', 'pinned', 'b'])
        ->and($group?->fingerprints)->toBe([
            'a' => ['type' => 'string | null', 'optional' => false],
            'pinned' => ['type' => 'boolean', 'optional' => false],
            'b' => ['type' => 'string | null', 'optional' => false],
        ])
        ->and($group?->holdsFor($analysis))->toBeTrue();
});

it('stops holding a group once a row it was read from changes', function () {
    $analysis = variantFormsAnalysis('shared_keys');
    $retyped = clone $analysis;
    $retyped->properties[2]['type'] = 'string';
    $shared = clone $analysis;
    $shared->properties[0]['type'] = 'string';
    $group = $analysis->variants->groups[0] ?? null;

    expect($group?->holdsFor($retyped))->toBeFalse()
        ->and($group?->holdsFor($shared))->toBeTrue();
});

it('reads a group under a `@return` whose fill changes a row, which then no longer holds', function () {
    $analysis = variantFormsAnalysis('docblock_filled');

    expect($analysis->variants?->groups)->toHaveCount(1)
        ->and(variantRows($analysis))->toBe([]);
});

// The declared `string` stands beside the `null` the body proves, so both rows stay as the fold wrote them.
it('keeps a group under a `@return` whose fill leaves its rows as they were', function () {
    expect(variantsOf('docblock_agreeing'))->toBe(['pinned' => [['true', ['v' => 'string']], ['false', ['v' => 'null']]]]);
});

// PHP writes the keys after the spread over any it sends, though the item loop reads that spread's keys as unnamed.
it('reads a nested literal\'s group past a spread of a resource before its keys', function () {
    $return = resolve(MethodLocator::class)->locate(VariantFormsResource::class, 'spreadArmLeads')?->method->stmts[0] ?? null;
    assert($return instanceof Return_ && $return->expr instanceof Array_);
    $nested = new ResourceAstAnalyzer(new ReflectionClass(VariantFormsResource::class), Post::class)->returnArrayAnalysis($return->expr);

    expect(variantRows($nested))->toBe(['pinned' => [['true', ['v' => 'string']], ['false', ['v' => 'null']]]]);
});

// The body fallback prints the case as `0 | 1`, but PHP holds the case, which is always truthy.
it('makes no group from a scalar a body fallback prints where PHP holds a case', function () {
    $published = resolve(MethodReturnTypeResolver::class)->resolve(VariantFormsResource::class, 'casesAsLiterals');
    $analysis = resolve(AstEngine::class)->analyzeMethod(VariantFormsResource::class, 'casesAsLiterals', casesAsLiterals: true, readsCall: true);

    expect($published['type'] ?? null)->toStartWith('{ s: 0 | 1;')
        ->and(variantRows($analysis))->toBe([]);
});

it('prints a variant\'s discriminant as its values\' literals, both booleans as `boolean`', function (array $values, string $literal) {
    expect(new Variant($values, [])->literal())->toBe($literal);
})->with([
    'one boolean' => [[new DiscriminantValue(true, 'true')], 'true'],
    'both booleans' => [[new DiscriminantValue(true, 'true'), new DiscriminantValue(false, 'false')], 'boolean'],
    'both booleans and null' => [
        [new DiscriminantValue(true, 'true'), new DiscriminantValue(false, 'false'), new DiscriminantValue(null, 'null')],
        'boolean | null',
    ],
    'a boolean and null' => [[new DiscriminantValue(false, 'false'), new DiscriminantValue(null, 'null')], 'false | null'],
    'cases' => [[new DiscriminantValue(Status::Draft, '0'), new DiscriminantValue(Status::Published, '1')], '0 | 1'],
    'strings' => [[new DiscriminantValue('image', "'image'"), new DiscriminantValue('video', "'video'")], "'image' | 'video'"],
]);

it('reads no arm for a literal with one keyed item, or none whose value picks between arms', function (string $method, array $types) {
    expect(readFixtureLiteral($method, $types, static fn (): never => throw new LogicException('No arm is read.')))->toBeNull();
})->with([
    'one keyed item' => ['oneKey', ['v' => 'string | null']],
    'no value picking between arms' => ['plainKeys', ['pinned' => 'boolean', 'title' => 'string']],
]);

it('makes no group where an arm is untyped or holds a gap', function (array $true) {
    $types = ['pinned' => 'boolean', 'v' => 'string | null'];

    expect(readFixtureLiteral('strictTrue', $types, strictTrueArms($true)))->toBeNull()
        ->and(readFixtureLiteral('strictTrue', $types, strictTrueArms(['type' => 'string', 'optional' => false]))?->groups)
        ->toHaveCount(1);
})->with([
    'untyped' => [['type' => 'unknown', 'optional' => false]],
    'a gap' => [['type' => VisibleGaps::withArm('string', 1), 'optional' => false]],
]);

// A child class may hook a property that is neither final nor readonly, and an implementer any an interface names.
it('makes no group for a discriminant read through an object whose class may hook it', function (string $cell) {
    expect(variantsOf($cell))->toBe([]);
})->with([
    'a property an interface types' => 'interface_step_kept',
    'a plain property of a non-final class' => 'open_step_kept',
    'a plain property of a non-final class a docblock types' => 'docblock_step_kept',
    'a plain property of a non-final class, a step past a final one' => 'open_past_final_kept',
]);

it('keeps a group for a discriminant read through an object whose class no child can hook', function (
    string $cell,
    string $discriminant,
) {
    expect(variantsOf($cell))->toBe([$discriminant => [['true', ['v' => 'string']], ['false', ['v' => 'null']]]]);
})->with([
    'a property of a final class' => ['final_class_step', 'open'],
    'a readonly property' => ['readonly_step', 'frozen'],
    'a final property' => ['final_property_step', 'fixed'],
]);

// Each read of the discriminant runs the hook, so no group is read for it, its arms included.
it('reads no arm for a discriminant whose read runs a get hook at any step', function () {
    expect(readFixtureLiteral(
        'hookedStepKept',
        ['flag' => 'boolean', 'v' => 'string | null'],
        static fn (): never => throw new LogicException('No arm is read.'),
    ))->toBeNull()
        ->and(variantsOf('other_object_step'))
        ->toBe(['enabled' => [['true', ['v' => 'string']], ['false', ['v' => 'null']]]]);
});

it('makes no group where reading its arms leaves one out, and keeps neither the drop nor its count', function () {
    $scope = new AnalysisScope(new ReflectionClass(VariantFormsResource::class), Post::class);
    $before = DroppedUnionArms::dropped();
    $read = readFixtureLiteral('strictTrue', ['pinned' => 'boolean', 'v' => 'string | null'], strictTrueArms(
        ['type' => 'string', 'optional' => false],
        static fn (Expr $expr) => DroppedUnionArms::record($expr, $scope, 'ternary-narrowed'),
    ));

    expect($read)->toBeNull()
        ->and(DroppedUnionArms::dropped())->toBe($before);
});

// A wrap sends its enum as an object, so a key that wraps one never discriminates, whether the wrap prints `AsEnum` or,
// without the tolki package, its enum's value type.
it('never reads a key that wraps an enum as a discriminant', function (bool $tolki) {
    config()->set('ts-publish.enums.use_tolki_package', $tolki);

    expect(variantsOf('wrapped_discriminant_kept'))->toBe([]);
})->with(['tolki on' => [true], 'tolki off' => [false]]);

// GH-160: with the tolki package a wrap and a read of one enum print apart, so their values split; without it both
// print the enum's value type and stay one variant, as a key holding the wrap never discriminates either way.
it('splits the values a wrap and a read of one enum send only where they print apart', function (string $resource, bool $tolki, array $rows) {
    config()->set('ts-publish.enums.use_tolki_package', $tolki);

    expect(variantRows(resolve(AstEngine::class)->analyzeMethod($resource)))->toBe($rows);
})->with([
    'a wrap or a read, tolki on' => [WrapOrReadResource::class, true, [
        'priority' => [
            ['0', ['status' => 'AsEnum<typeof Status>', 'tally' => 'number']],
            ['1', ['status' => 'StatusType', 'tally' => 'number']],
            ['2 | 3 | null', ['status' => 'null', 'tally' => 'string']],
        ],
        'is_pinned' => [['true', ['stage' => 'AsEnum<typeof Status>']], ['false', ['stage' => 'StatusType']]],
    ]],
    'a wrap or a read, tolki off' => [WrapOrReadResource::class, false, [
        'priority' => [
            ['0 | 1', ['status' => 'StatusType', 'tally' => 'number']],
            ['2 | 3 | null', ['status' => 'null', 'tally' => 'string']],
        ],
    ]],
    'two wraps, tolki on' => [PinnedWrapsResource::class, true, [
        'is_pinned' => [
            ['true', ['state' => 'AsEnum<typeof Status>', 'stage' => 'StatusType', 'author' => 'UserResource']],
            ['false', ['state' => 'AsEnum<typeof Visibility> | null', 'stage' => 'StatusType', 'author' => '-']],
        ],
    ]],
    'two wraps, tolki off' => [PinnedWrapsResource::class, false, [
        'is_pinned' => [
            ['true', ['state' => 'StatusType', 'stage' => 'StatusType', 'author' => 'UserResource']],
            ['false', ['state' => 'VisibilityType | null', 'stage' => 'StatusType', 'author' => '-']],
        ],
    ]],
]);

// A nested literal beside a same-named enum read splits per variant in either mode: without the tolki package the
// wrap's value type rides its member's queue once, so no enum the object nests is queued twice.
it('splits a nested literal holding a wrap beside a same-named enum read, with or without the tolki package', function (bool $tolki, string $type) {
    config()->set('ts-publish.enums.use_tolki_package', $tolki);

    expect(new ResourceTransformer(WrapArmsResource::class)->properties['beside_same_named']['type'])->toBe($type);
})->with([
    'tolki on' => [true, '{ pinned: true; e: AsEnum<typeof WorkbenchStatus>; c: StatusType; v: number } '
        .'| { pinned: false; e: AsEnum<typeof WorkbenchStatus>; c: StatusType; v: null }'],
    'tolki off' => [false, '{ pinned: true; e: WorkbenchStatusType; c: CrmStatusType; v: number } '
        .'| { pinned: false; e: WorkbenchStatusType; c: CrmStatusType; v: null }'],
]);
