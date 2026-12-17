<?php

declare(strict_types=1);

use AbeTwoThree\LaravelTsPublish\Ast\Composition\ReturnShape\ReturnMembers;
use AbeTwoThree\LaravelTsPublish\Support\AnalysisWarnings;
use AbeTwoThree\LaravelTsPublish\Tests\Fixtures\Http\Resources\WrittenGapsArmsResource;
use AbeTwoThree\LaravelTsPublish\Tests\Fixtures\Http\Resources\WrittenGapsClassesResource;
use AbeTwoThree\LaravelTsPublish\Tests\Fixtures\Http\Resources\WrittenGapsKeyedResource;
use AbeTwoThree\LaravelTsPublish\Tests\Fixtures\Http\Resources\WrittenGapsLoopResource;
use AbeTwoThree\LaravelTsPublish\Tests\Fixtures\Http\Resources\WrittenGapsResource;
use AbeTwoThree\LaravelTsPublish\Tests\Fixtures\Http\Resources\WrittenGapsShapeResource;
use AbeTwoThree\LaravelTsPublish\Tests\Fixtures\Http\Resources\WrittenGapsWalkResource;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Workbench\App\Models\Post;
use Workbench\App\Models\User;

/**
 * What Laravel sends for a resource of a post whose `published_at` is null.
 *
 * @param  class-string<JsonResource>  $resource
 */
function writtenGapsSent(string $resource): string
{
    $post = new Post;
    $post->forceFill(['id' => 7, 'title' => 'Banana', 'published_at' => null]);
    $post->setRelation('author', new User()->forceFill(['id' => 3]));

    return (string) json_encode(new $resource($post)->resolve(Request::create('/')));
}

// The gap mode spells the arm no rule typed as `$gapN`; the write decides on the arms beside it, as it does where the
// drop leaves the arm out.
it('reads a local past a write in place of a value one arm of which no rule types alike in and out of the gap mode', function (bool $everyKey) {
    ReturnMembers::$typesEveryKey = $everyKey;

    expect(publishedResourceKeyTypes(WrittenGapsResource::class, Post::class))->toBe([
        'own_key' => '{ names: string[] }',
        // The push reads the local it writes, which ends the read there.
        'own_key_collected' => 'unknown',
        'own' => 'string[]',
        'own_collected' => 'string[]',
        'other_key' => '{ names: string[] }',
        // No arm of the pushed value is typed, so no list holds it.
        'whole' => 'unknown',
        'unshifted_key' => '{ names: string[] }',
        'unshifted' => 'string[]',
        'unshifted_collected' => 'string[]',
        'spliced_key' => '{ names: string[] }',
        'spliced' => 'string[]',
        'spliced_collected' => 'string[]',
        'in_list' => 'string[][]',
        'two_keys' => '{ names: string[]; tags: string[] }',
        'rows' => '{ a: string }[]',
        'open' => '{ a: string }[]',
        'nullable' => '(string | null)[]',
        'walked' => '{ a: string }',
        'walked_below' => '{ a: { b: string } }',
        'looped' => '{ a: string }',
    ])->and(writtenGapsSent(WrittenGapsResource::class))->toBe(
        '{"own_key":{"names":["ok","ok"]},"own_key_collected":{"names":["ok","ok"]},"own":["ok","ok"],'
        .'"own_collected":["ok","ok"],"other_key":{"names":["ok","no"]},"whole":["ok","no"],'
        .'"unshifted_key":{"names":["no","ok"]},"unshifted":["ok","ok"],"unshifted_collected":["ok","ok"],'
        .'"spliced_key":{"names":["no","ok"]},"spliced":["ok","ok"],"spliced_collected":["ok","ok"],'
        .'"in_list":[["ok","no"]],"two_keys":{"names":["ok","no"],"tags":["t"]},"rows":[{"a":"ok"},{"a":"no"}],'
        .'"open":[{"a":"ok"},{"0":"no","a":"z"}],"nullable":[null,null],"walked":{"a":"no"},'
        .'"walked_below":{"a":{"b":"no"}},"looped":{"a":"no"}}',
    );
})->with(['typed keys in the gap mode' => [false], 'every key in the gap mode' => [true]]);

// The `@return` of a `missed*` key denies something its body proves: a string, a null or that it is a list. `vague` types
// nothing, so its arm is left out with the one warning, as out of the gap mode.
it('fills the arm no rule typed from the key\'s @return where the write put it, and warns only of the arm it leaves', function (bool $everyKey) {
    ReturnMembers::$typesEveryKey = $everyKey;
    AnalysisWarnings::reset();

    expect(publishedResourceKeyTypes(WrittenGapsShapeResource::class, Post::class))->toBe([
        'filled' => '(string | number)[]',
        'filled_key' => '{ names: (string | number)[]; total: number }',
        'filled_rows' => '{ a: string | number; b?: number }[]',
        'filled_walk' => '{ a: string | number; b: string | number }',
        'missed' => '(string | number)[]',
        'missed_null' => '(string | null)[]',
        'missed_list' => '(string | number)[]',
        'vague' => 'string[]',
    ])->and(writtenGapsSent(WrittenGapsShapeResource::class))->toBe(
        '{"filled":["ok",5],"filled_key":{"names":["ok",5],"total":2},"filled_rows":[{"a":"ok"},{"b":0,"a":5}],'
        .'"filled_walk":{"a":5,"b":5},"missed":["ok",5],"missed_null":["ok",null,null],"missed_list":["ok",5],"vague":["ok",5]}',
    )->and(array_column(AnalysisWarnings::all(), 'message'))->toHaveCount(1)
        ->each->toContain('`$counts[0]`');
})->with(['typed keys in the gap mode' => [false], 'every key in the gap mode' => [true]]);

// A call reads the key of the first arm alone. Filling a gap would take the warning away and leave the other arm as the
// body wrote it, `items: never[]` over a list PHP sent a value in, so the `@return` answers whole.
it('leaves a key two arms hold apart to its @return where the value written into it has a gap', function (bool $everyKey) {
    ReturnMembers::$typesEveryKey = $everyKey;
    AnalysisWarnings::reset();
    $declared = '{ items: (string | number)[]; error: string | null }';

    expect(publishedResourceKeyTypes(WrittenGapsArmsResource::class, Post::class))->toBe([
        'ternary' => $declared,
        'matched' => $declared,
        'unshifted' => $declared,
        'looped' => $declared,
        'rows' => $declared.'[]',
        'either' => '{ items: (string | number)[]; error: null } | { items: (string | number)[]; error: string }',
        'model' => '{ items: (string | number)[]; id: number }',
        'nullable' => '{ items: (string | null)[]; error: string | null }',
        'other_key' => '{ items: (string | number)[]; errors: string[] }',
        'sorted_key' => '{ items: (string | number)[]; errors: string[] } | { items: (string | number)[]; errors: never[] }',
        'no_gap' => '{ items: string[]; error: null } | { items: (string | number)[]; error: string }',
        'alike' => '{ items: (string | number)[]; error: null } | { items: (string | number)[]; error: string }',
    ])->and(writtenGapsSent(WrittenGapsArmsResource::class))->toBe(
        '{"ternary":{"items":[5],"error":"empty"},"matched":{"items":[5],"error":"empty"},'
        .'"unshifted":{"items":[5],"error":"empty"},"looped":{"items":[5],"error":"some"},'
        .'"rows":[{"items":["ok"],"error":null},{"items":[5],"error":"empty"}],"either":{"items":[5],"error":"empty"},'
        .'"model":{"id":3,"items":[5]},"nullable":{"items":[null],"error":"empty"},"other_key":{"items":["no",5],"errors":["late"]},'
        .'"sorted_key":{"items":["no",5],"errors":[]},"no_gap":{"items":["no",3,"z"],"error":"late"},'
        .'"alike":{"items":["no",5],"error":"late"}}',
    )->and(array_column(AnalysisWarnings::all(), 'message'))->toHaveCount(8)
        ->each->toContain('`$counts[0]`');
})->with(['typed keys in the gap mode' => [false], 'every key in the gap mode' => [true]]);

it('leaves a local to its @return where a sort rewrites a key its arms hold apart, past a value with a gap', function () {
    expect(publishedResourceKeyTypes(WrittenGapsKeyedResource::class, Post::class))
        ->toBe(['sorted' => '{ items: (string | number)[]; errors: (string | number)[] }'])
        ->and(writtenGapsSent(WrittenGapsKeyedResource::class))
        ->toBe('{"sorted":{"items":["no",5],"errors":{"1":1,"0":2}}}');
});

// A type names a class by its short name, so a value that reads as the row before it may be of another class.
it('leaves a key to its @return where a value with a gap names another class of a name the local holds', function (bool $everyKey) {
    ReturnMembers::$typesEveryKey = $everyKey;
    AnalysisWarnings::reset();

    expect(publishedResourceKeyTypes(WrittenGapsClassesResource::class, Post::class))->toBe([
        'models' => '{ u: WorkbenchUser | CrmUser; t: string | number }[]',
        'enums' => '{ s: WorkbenchStatusType | CrmStatusType; t: string | number }[]',
        'walked' => '{ a: { u: WorkbenchUser | CrmUser; t: string | number } }',
        'held' => '{ u: WorkbenchUser | CrmUser; t: string | number }[]',
        'beside' => '{ u: WorkbenchUser | CrmUser; t: string | number }[]',
        'earlier' => '{ u: WorkbenchUser | CrmUser; t: string | number }[]',
        'other_key' => '{ x: { u: WorkbenchUser; t: string | number }[]; y: (WorkbenchUser | CrmUser)[] }',
        'own' => '{ u: WorkbenchUser; t: string | number }[]',
    ])->and(writtenGapsSent(WrittenGapsClassesResource::class))->toBe(
        '{"models":[{"u":{"id":1},"t":"x"},{"u":{"company":"c"},"t":5}],"enums":[{"s":1,"t":"x"},{"s":"lead","t":5}],'
        .'"walked":{"a":{"u":{"company":"c"},"t":5}},"held":[{"u":{"id":1},"t":5},{"u":{"company":"c"},"t":"y"}],'
        .'"beside":[{"u":{"id":1},"t":"x"},{"u":{"id":1},"t":5},{"u":{"company":"c"},"t":"y"}],'
        .'"earlier":[{"u":{"id":1},"t":"x"},{"u":{"company":"c"},"t":"y"},{"u":{"id":1},"t":5}],'
        .'"other_key":{"x":[{"u":{"id":1},"t":"x"},{"u":{"id":1},"t":5}],"y":[{"id":1},{"company":"c"}]},'
        .'"own":[{"u":{"id":1},"t":"x"},{"u":{"id":1},"t":5}]}',
    )->and(array_column(AnalysisWarnings::all(), 'message'))->toHaveCount(7)
        ->each->toContain('`$counts[0]`');
})->with(['typed keys in the gap mode' => [false], 'every key in the gap mode' => [true]]);

// A loop or a walk finds no element to write in an empty list, and a wider list holds the value a push writes into it, so
// each arm keeps its own list there, beside a gap the @return fills.
it('reads each arm of a local past a loop that finds no element in an empty list', function (bool $everyKey) {
    ReturnMembers::$typesEveryKey = $everyKey;
    AnalysisWarnings::reset();

    expect(publishedResourceKeyTypes(WrittenGapsLoopResource::class, Post::class))->toBe([
        'items' => '(string | number)[]',
        'tags' => 'string[]',
        'z9' => 'number',
    ])->and(writtenGapsSent(WrittenGapsLoopResource::class))->toBe('{"items":["no",5],"tags":[],"z9":1}')
        ->and(AnalysisWarnings::all())->toBe([]);
})->with(['typed keys in the gap mode' => [false], 'every key in the gap mode' => [true]]);

it('reads each arm of a local past a walk, and past a push every arm holds', function (bool $everyKey) {
    ReturnMembers::$typesEveryKey = $everyKey;
    AnalysisWarnings::reset();

    expect(publishedResourceKeyTypes(WrittenGapsWalkResource::class, Post::class))->toBe([
        'items' => '(string | number)[]',
        'tags' => 'string[]',
        'z9' => 'number',
        'narrowed' => '{ items: (string | number)[]; tags: string[] } | { items: (string | number)[]; tags: never[] }',
        'pushed' => '{ items: (string | number)[]; tags: string[] } | { items: (string | number)[]; tags: (string | number)[] }',
        // A push into the empty list writes a value that arm lacks.
        'appended' => '{ items: (string | number)[]; tags: string[] }',
    ])->and(writtenGapsSent(WrittenGapsWalkResource::class))->toBe(
        '{"items":["no",5],"tags":[],"z9":1,"narrowed":{"items":["no",5],"tags":[]},'
        .'"pushed":{"items":["no",5],"tags":["b",3,"c"]},"appended":{"items":["no",5],"tags":["c"]}}',
    )->and(array_column(AnalysisWarnings::all(), 'message'))->toHaveCount(1)
        ->each->toContain('`$counts[0]`');
})->with(['typed keys in the gap mode' => [false], 'every key in the gap mode' => [true]]);
