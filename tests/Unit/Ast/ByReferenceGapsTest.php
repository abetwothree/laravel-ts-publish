<?php

declare(strict_types=1);

use AbeTwoThree\LaravelTsPublish\Ast\Composition\ReturnShape\ReturnMembers;
use AbeTwoThree\LaravelTsPublish\Support\AnalysisWarnings;
use AbeTwoThree\LaravelTsPublish\Tests\Fixtures\Http\Resources\WrittenGapsResource;
use AbeTwoThree\LaravelTsPublish\Tests\Fixtures\Http\Resources\WrittenGapsShapeResource;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Workbench\App\Models\Post;

/**
 * What Laravel sends for a resource of a post whose `published_at` is null.
 *
 * @param  class-string<JsonResource>  $resource
 */
function writtenGapsSent(string $resource): string
{
    $post = new Post;
    $post->forceFill(['id' => 7, 'title' => 'Banana', 'published_at' => null]);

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
