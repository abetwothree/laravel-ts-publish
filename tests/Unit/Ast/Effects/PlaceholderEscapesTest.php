<?php

declare(strict_types=1);

use AbeTwoThree\LaravelTsPublish\Ast\Effects\PlaceholderEscapes;
use AbeTwoThree\LaravelTsPublish\Tests\Unit\Ast\Fixtures\EscapeDraftResource;
use AbeTwoThree\LaravelTsPublish\Tests\Unit\Ast\Fixtures\EscapeHelperIntoNewResource;
use AbeTwoThree\LaravelTsPublish\Tests\Unit\Ast\Fixtures\EscapeIntoClosureResource;
use AbeTwoThree\LaravelTsPublish\Tests\Unit\Ast\Fixtures\EscapeIntoCollectResource;
use AbeTwoThree\LaravelTsPublish\Tests\Unit\Ast\Fixtures\EscapeIntoFactoryResource;
use AbeTwoThree\LaravelTsPublish\Tests\Unit\Ast\Fixtures\EscapeIntoNewResource;
use AbeTwoThree\LaravelTsPublish\Tests\Unit\Ast\Fixtures\EscapeIntoPropertyResource;
use AbeTwoThree\LaravelTsPublish\Tests\Unit\Ast\Fixtures\EscapeIntoSetterResource;
use AbeTwoThree\LaravelTsPublish\Tests\Unit\Ast\Fixtures\EscapeIntoSubjectResource;
use AbeTwoThree\LaravelTsPublish\Tests\Unit\Ast\Fixtures\EscapeThisHandedResource;
use AbeTwoThree\LaravelTsPublish\Tests\Unit\Ast\Fixtures\EscapeThroughAliasResource;
use AbeTwoThree\LaravelTsPublish\Tests\Unit\Ast\Fixtures\EscapeThroughPresenterResource;
use AbeTwoThree\LaravelTsPublish\Tests\Unit\Ast\Fixtures\EscapeThroughSharedModelResource;
use AbeTwoThree\LaravelTsPublish\Tests\Unit\Ast\Fixtures\PlaceholdersKeptResource;
use AbeTwoThree\LaravelTsPublish\Tests\Unit\Ast\Fixtures\PlainDraftResource;
use AbeTwoThree\LaravelTsPublish\Tests\Unit\Ast\Fixtures\ReadsOtherResource;
use Illuminate\Http\Request;
use Workbench\App\Models\Post;

beforeEach(function () {
    require_once __DIR__.'/../Fixtures/PlaceholderEscapeResources.php';
});

/**
 * The JSON a resource of an unsaved post sends, whose `when()` conditions all fail.
 *
 * @param  class-string  $resource
 */
function placeholderEscapeJson(string $resource): string
{
    $post = new Post;
    $post->forceFill(['id' => 7, 'title' => 'Banana']);

    return (string) json_encode(new $resource($post)->resolve(Request::create('/')));
}

// Laravel's filter strips a placeholder from every array it enters, so a member read off any object holds none.
it('types collected member reads where every when*() value stays inside arrays the filter enters', function () {
    expect(PlaceholderEscapes::leaks(PlaceholdersKeptResource::class))->toBeFalse()
        ->and(publishedResourceKeyTypes(PlaceholdersKeptResource::class, Post::class))->toMatchArray([
            'declared' => '{ a: number } | never[]',
            'created' => '{ a: number } | never[]',
            'factory_local_plain' => '{ a: number } | never[]',
            'setter_plain' => '{ a: number } | never[]',
            'alias_after_plain' => '{ a: number } | never[]',
            'shared_plain' => '{ a: number } | never[]',
            'made' => '{ a: number } | never[]',
            'model_plain' => 'Record<string, string> | never[]',
        ])
        ->and(placeholderEscapeJson(PlaceholdersKeptResource::class))
        ->toBe('{"nested":{"inner":{"b":2}},"local":[],"merged":{"m":1},"unioned":{"u":1},"chosen":[],"extra":"e","merged_when":1,'
            .'"declared":{"a":1},"created":{"a":1},"factory_local_plain":{"a":1},"setter_plain":{"a":1},'
            .'"alias_after_plain":{"a":1},"shared_plain":{"a":1},"made":{"a":1},"model_plain":{"a":"y"},'
            .'"labels":["n1","n2"]}');
});

// A placeholder handed to a call, a `new`, a property or a closure may be held in an object the filter never enters,
// where it sends as `{}`; any collected member read in that class may find it, whatever path reaches it.
it('leaves every collected member read to unknown in a resource letting a when() value escape into an object', function (string $resource, array $keys, string $json) {
    expect(PlaceholderEscapes::leaks($resource))->toBeTrue()
        ->and(publishedResourceKeyTypes($resource, Post::class))->toMatchArray($keys)
        ->and(placeholderEscapeJson($resource))->toBe($json);
})->with([
    'a new (I1)' => [
        EscapeIntoNewResource::class,
        ['built' => 'unknown', 'kept' => 'unknown'],
        '{"built":{"a":{}},"kept":{"a":1}}',
    ],
    'a factory (C1)' => [
        EscapeIntoFactoryResource::class,
        ['made' => 'unknown', 'kept' => 'unknown'],
        '{"made":{"a":{}},"kept":{"a":1}}',
    ],
    'a setter (C1)' => [
        EscapeIntoSetterResource::class,
        ['set' => 'unknown', 'kept' => 'unknown'],
        '{"set":{"a":{}},"kept":{"a":1}}',
    ],
    'collect()' => [
        EscapeIntoCollectResource::class,
        ['kept' => 'unknown'],
        '{"held":{"a":{}},"kept":{"a":1}}',
    ],
    'a property write' => [
        EscapeIntoPropertyResource::class,
        ['kept' => 'unknown'],
        '{"written":{"a":{}},"kept":{"a":1}}',
    ],
    'a helper\'s return passed to a new' => [
        EscapeHelperIntoNewResource::class,
        ['helped' => 'unknown', 'kept' => 'unknown'],
        '{"helped":{"a":{}},"kept":{"a":1}}',
    ],
    'an alias through a choice (N1)' => [
        EscapeThroughAliasResource::class,
        ['coalesce' => 'unknown', 'ternary' => 'unknown', 'match' => 'unknown'],
        '{"coalesce":{"a":{}},"ternary":{"a":{}},"match":{"a":{}}}',
    ],
    'a model shared by two names (N2)' => [
        EscapeThroughSharedModelResource::class,
        ['shared' => 'unknown'],
        '{"shared":{"a":[]}}',
    ],
    'the resource\'s own model (N3)' => [
        EscapeIntoSubjectResource::class,
        ['subject' => 'unknown', 'aliased' => 'unknown'],
        '{"subject":{"a":[]},"aliased":{"a":[]}}',
    ],
    'a helper only another class calls (I2)' => [
        EscapeThroughPresenterResource::class,
        ['presented' => 'unknown', 'kept' => 'unknown'],
        '{"presented":{"a":{}},"kept":{"a":1}}',
    ],
    'the resource handed to a presenter calling its helper (I2)' => [
        EscapeThisHandedResource::class,
        ['presented' => 'unknown', 'kept' => 'unknown'],
        '{"pairs":[],"presented":{"a":{}},"kept":{"a":1}}',
    ],
    'a closure' => [
        EscapeIntoClosureResource::class,
        ['kept' => 'unknown'],
        '{"later":{"a":{}},"kept":{"a":1}}',
    ],
]);

// A member read through another resource holds what that resource's code built, so its own scan must pass too.
it('reads a collected member off another resource only where that resource lets no when() value escape (N4)', function () {
    expect(PlaceholderEscapes::leaks(ReadsOtherResource::class))->toBeFalse()
        ->and(PlaceholderEscapes::leaks(EscapeDraftResource::class))->toBeTrue()
        ->and(PlaceholderEscapes::leaks(PlainDraftResource::class))->toBeFalse()
        ->and(publishedResourceKeyTypes(ReadsOtherResource::class, Post::class))->toMatchArray([
            'drafted' => 'unknown',
            'drafted_plain' => 'Record<string, string> | never[]',
            'kept' => '{ a: number } | never[]',
        ])
        ->and(placeholderEscapeJson(ReadsOtherResource::class))
        ->toBe('{"drafted":{"a":[]},"drafted_plain":{"a":"y"},"kept":{"a":1}}');
});
