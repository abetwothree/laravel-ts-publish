<?php

declare(strict_types=1);

use AbeTwoThree\LaravelTsPublish\Ast\Effects\PlaceholderEscapes;
use AbeTwoThree\LaravelTsPublish\Tests\Fixtures\Models\CollectingPost;
use AbeTwoThree\LaravelTsPublish\Tests\Unit\Ast\Fixtures\CollectsThroughCalleesResource;
use AbeTwoThree\LaravelTsPublish\Tests\Unit\Ast\Fixtures\EscapeAnonymousMissingResource;
use AbeTwoThree\LaravelTsPublish\Tests\Unit\Ast\Fixtures\EscapeCalledWhenResource;
use AbeTwoThree\LaravelTsPublish\Tests\Unit\Ast\Fixtures\EscapeChainedSelfHandedResource;
use AbeTwoThree\LaravelTsPublish\Tests\Unit\Ast\Fixtures\EscapeCloneHandedResource;
use AbeTwoThree\LaravelTsPublish\Tests\Unit\Ast\Fixtures\EscapeDraftResource;
use AbeTwoThree\LaravelTsPublish\Tests\Unit\Ast\Fixtures\EscapeHelperIntoNewResource;
use AbeTwoThree\LaravelTsPublish\Tests\Unit\Ast\Fixtures\EscapeIntoClosureResource;
use AbeTwoThree\LaravelTsPublish\Tests\Unit\Ast\Fixtures\EscapeIntoCollectingPostResource;
use AbeTwoThree\LaravelTsPublish\Tests\Unit\Ast\Fixtures\EscapeIntoCollectingSeriesResource;
use AbeTwoThree\LaravelTsPublish\Tests\Unit\Ast\Fixtures\EscapeIntoCollectingSubjectResource;
use AbeTwoThree\LaravelTsPublish\Tests\Unit\Ast\Fixtures\EscapeIntoCollectResource;
use AbeTwoThree\LaravelTsPublish\Tests\Unit\Ast\Fixtures\EscapeIntoFactoryResource;
use AbeTwoThree\LaravelTsPublish\Tests\Unit\Ast\Fixtures\EscapeIntoMadeSeriesResource;
use AbeTwoThree\LaravelTsPublish\Tests\Unit\Ast\Fixtures\EscapeIntoNewResource;
use AbeTwoThree\LaravelTsPublish\Tests\Unit\Ast\Fixtures\EscapeIntoPropertyResource;
use AbeTwoThree\LaravelTsPublish\Tests\Unit\Ast\Fixtures\EscapeIntoSetterResource;
use AbeTwoThree\LaravelTsPublish\Tests\Unit\Ast\Fixtures\EscapeIntoSubjectResource;
use AbeTwoThree\LaravelTsPublish\Tests\Unit\Ast\Fixtures\EscapeMadeSelfHandedResource;
use AbeTwoThree\LaravelTsPublish\Tests\Unit\Ast\Fixtures\EscapeNamedWhenResource;
use AbeTwoThree\LaravelTsPublish\Tests\Unit\Ast\Fixtures\EscapeNewSelfHandedResource;
use AbeTwoThree\LaravelTsPublish\Tests\Unit\Ast\Fixtures\EscapeNewStaticHandedResource;
use AbeTwoThree\LaravelTsPublish\Tests\Unit\Ast\Fixtures\EscapeNewVariableHandedResource;
use AbeTwoThree\LaravelTsPublish\Tests\Unit\Ast\Fixtures\EscapeThisHandedResource;
use AbeTwoThree\LaravelTsPublish\Tests\Unit\Ast\Fixtures\EscapeThroughAliasResource;
use AbeTwoThree\LaravelTsPublish\Tests\Unit\Ast\Fixtures\EscapeThroughFluentLocalResource;
use AbeTwoThree\LaravelTsPublish\Tests\Unit\Ast\Fixtures\EscapeThroughOtherHelperResource;
use AbeTwoThree\LaravelTsPublish\Tests\Unit\Ast\Fixtures\EscapeThroughPresenterResource;
use AbeTwoThree\LaravelTsPublish\Tests\Unit\Ast\Fixtures\EscapeThroughSelfAliasResource;
use AbeTwoThree\LaravelTsPublish\Tests\Unit\Ast\Fixtures\EscapeThroughSharedModelResource;
use AbeTwoThree\LaravelTsPublish\Tests\Unit\Ast\Fixtures\EscapeThroughUntypedChainResource;
use AbeTwoThree\LaravelTsPublish\Tests\Unit\Ast\Fixtures\EscapeThroughUntypedLocalResource;
use AbeTwoThree\LaravelTsPublish\Tests\Unit\Ast\Fixtures\EscapeTwoIndexesDeepResource;
use AbeTwoThree\LaravelTsPublish\Tests\Unit\Ast\Fixtures\EscapeTwoKeysDeepResource;
use AbeTwoThree\LaravelTsPublish\Tests\Unit\Ast\Fixtures\EscapeTwoKeysIntoPostResource;
use AbeTwoThree\LaravelTsPublish\Tests\Unit\Ast\Fixtures\HandsPlainSelvesResource;
use AbeTwoThree\LaravelTsPublish\Tests\Unit\Ast\Fixtures\PlaceholdersKeptResource;
use AbeTwoThree\LaravelTsPublish\Tests\Unit\Ast\Fixtures\PlainDraftResource;
use AbeTwoThree\LaravelTsPublish\Tests\Unit\Ast\Fixtures\ReadsOtherResource;
use AbeTwoThree\LaravelTsPublish\Tests\Unit\Ast\Fixtures\SendsChainedSelvesResource;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\ConditionallyLoadsAttributes;
use Workbench\App\Models\Post;

beforeEach(function () {
    require_once __DIR__.'/../Fixtures/PlaceholderEscapeResources.php';
});

/**
 * The JSON a resource of an unsaved post sends, whose `when()` conditions all fail.
 *
 * @param  class-string  $resource
 * @param  class-string<Post>  $model
 */
function placeholderEscapeJson(string $resource, string $model = Post::class): string
{
    $post = new $model;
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
            'deep_plain' => '{ a: number } | never[]',
            'called_plain' => '{ a: number } | never[]',
        ])
        ->and(placeholderEscapeJson(PlaceholdersKeptResource::class))
        ->toBe('{"nested":{"inner":{"b":2}},"local":[],"merged":{"m":1},"unioned":{"u":1},"chosen":[],"extra":"e","merged_when":1,'
            .'"declared":{"a":1},"created":{"a":1},"factory_local_plain":{"a":1},"setter_plain":{"a":1},'
            .'"alias_after_plain":{"a":1},"shared_plain":{"a":1},"made":{"a":1},"model_plain":{"a":"y"},'
            .'"labels":["n1","n2"],"deep_plain":{"a":1},"called_plain":{"a":1}}');
});

// A placeholder handed to a call, a `new`, a property or a closure may be held in an object the filter never enters,
// where it sends as `{}`; any collected member read in that class may find it, whatever path reaches it.
it('leaves every collected member read to unknown in a resource letting a when() value escape into an object', function (string $resource, array $keys, string $json, string $model = Post::class) {
    expect(PlaceholderEscapes::leaks($resource))->toBeTrue()
        ->and(publishedResourceKeyTypes($resource, $model))->toMatchArray($keys)
        ->and(placeholderEscapeJson($resource, $model))->toBe($json);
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
    'a series collecting it in its own method (I1)' => [
        EscapeIntoCollectingSeriesResource::class,
        ['kept' => 'unknown'],
        '{"kept":{"a":{}}}',
    ],
    'a series a factory builds, collecting it in its own method (I1)' => [
        EscapeIntoMadeSeriesResource::class,
        ['kept' => 'unknown'],
        '{"kept":{"a":{}}}',
    ],
    'a built post collecting it in its own method (I1)' => [
        EscapeIntoCollectingPostResource::class,
        ['kept' => 'unknown'],
        '{"kept":{"a":[]}}',
    ],
    'the resource\'s own post collecting it in a method and accessors (I1)' => [
        EscapeIntoCollectingSubjectResource::class,
        ['listed' => 'unknown', 'bagged' => 'unknown', 'bagged_old' => 'unknown'],
        '{"listed":{"a":[]},"bagged":{"a":[]},"bagged_old":{"a":[]}}',
        CollectingPost::class,
    ],
    'another resource\'s helper collecting it (I1)' => [
        EscapeThroughOtherHelperResource::class,
        ['kept' => 'unknown'],
        '{"kept":{"a":[]}}',
    ],
    'a key write two keys deep into a series (M1)' => [
        EscapeTwoKeysDeepResource::class,
        ['kept' => 'unknown'],
        '{"kept":{"a":{}}}',
    ],
    'a key write two indexes deep into a series (M1)' => [
        EscapeTwoIndexesDeepResource::class,
        ['kept' => 'unknown'],
        '{"kept":{"a":{}}}',
    ],
    'a key write two keys deep into a post (M1)' => [
        EscapeTwoKeysIntoPostResource::class,
        ['kept' => 'unknown'],
        '{"kept":{"a":[]}}',
    ],
    'a when() called through a local holding the resource (M2)' => [
        EscapeThroughSelfAliasResource::class,
        ['kept' => 'unknown'],
        '{"kept":{"a":{}}}',
    ],
    'a when() called through a local an own `static` method hands back (N1)' => [
        EscapeThroughFluentLocalResource::class,
        ['kept' => 'unknown'],
        '{"kept":{"a":{}}}',
    ],
    'a when() called through a local an own untyped method hands back (N1)' => [
        EscapeThroughUntypedLocalResource::class,
        ['kept' => 'unknown'],
        '{"kept":{"a":{}}}',
    ],
    'a when() called on what an own untyped method hands back (N1)' => [
        EscapeThroughUntypedChainResource::class,
        ['kept' => 'unknown'],
        '{"kept":{"a":{}}}',
    ],
    'an anonymous missing value (M2)' => [
        EscapeAnonymousMissingResource::class,
        ['kept' => 'unknown'],
        '{"kept":{"a":{}}}',
    ],
    'a when() called through call_user_func() (M2)' => [
        EscapeCalledWhenResource::class,
        ['kept' => 'unknown'],
        '{"kept":{"a":{}}}',
    ],
    'a when() named at runtime (M2)' => [
        EscapeNamedWhenResource::class,
        ['kept' => 'unknown'],
        '{"kept":{"a":{}}}',
    ],
    'a copy of the resource handed to a presenter (M3)' => [
        EscapeCloneHandedResource::class,
        ['presented' => 'unknown'],
        '{"pairs":[],"presented":{"a":{}}}',
    ],
    'a new instance of the resource handed to a presenter (M3)' => [
        EscapeNewSelfHandedResource::class,
        ['presented' => 'unknown'],
        '{"pairs":[],"presented":{"a":{}}}',
    ],
    'an instance new (static::class) builds handed to a presenter (N1)' => [
        EscapeNewStaticHandedResource::class,
        ['presented' => 'unknown'],
        '{"pairs":[],"presented":{"a":{}}}',
    ],
    'an instance new of a class name in a local builds handed to a presenter (N1)' => [
        EscapeNewVariableHandedResource::class,
        ['presented' => 'unknown'],
        '{"pairs":[],"presented":{"a":{}}}',
    ],
    'an instance make() builds handed to a presenter (M3)' => [
        EscapeMadeSelfHandedResource::class,
        ['presented' => 'unknown'],
        '{"pairs":[],"presented":{"a":{}}}',
    ],
    'a new instance handed through its fluent method to a presenter (M3)' => [
        EscapeChainedSelfHandedResource::class,
        ['presented' => 'unknown'],
        '{"pairs":[],"presented":{"a":{}}}',
    ],
]);

// A body another class holds is read for the resource sending it, so a series or post the resource filled is judged by
// that resource's scan, and a clean resource reading the same body keeps its type whichever is read first.
it('types what a callee collects only for a resource letting no when() value escape (I1)', function () {
    $clean = [
        'series' => '{ a: number } | never[]',
        'made' => '{ a: number } | never[]',
        'built' => 'Record<string, string> | never[]',
        'listed' => 'Record<string, string> | never[]',
        'bagged' => 'Record<string, string> | never[]',
        'bagged_old' => 'Record<string, string> | never[]',
        'other' => 'Record<string, string> | never[]',
    ];

    expect(PlaceholderEscapes::leaks(CollectsThroughCalleesResource::class))->toBeFalse()
        ->and(publishedResourceKeyTypes(CollectsThroughCalleesResource::class, CollectingPost::class))->toMatchArray($clean)
        ->and(publishedResourceKeyTypes(EscapeIntoCollectingSeriesResource::class, Post::class))->toMatchArray(['kept' => 'unknown'])
        ->and(publishedResourceKeyTypes(EscapeIntoCollectingSubjectResource::class, CollectingPost::class))
        ->toMatchArray(['listed' => 'unknown', 'bagged' => 'unknown', 'bagged_old' => 'unknown'])
        ->and(publishedResourceKeyTypes(CollectsThroughCalleesResource::class, CollectingPost::class))->toMatchArray($clean)
        ->and(placeholderEscapeJson(CollectsThroughCalleesResource::class, CollectingPost::class))
        ->toBe('{"series":{"a":1},"made":{"a":1},"built":{"a":"y"},"listed":[],"bagged":[],"bagged_old":[],"other":[]}');
});

// A copy or a new instance of the resource handed on runs its helpers elsewhere, which matters only where it makes one.
it('types a presenter\'s read of copies of a resource making no placeholder (M3)', function () {
    expect(PlaceholderEscapes::leaks(HandsPlainSelvesResource::class))->toBeFalse()
        ->and(publishedResourceKeyTypes(HandsPlainSelvesResource::class, Post::class))->toMatchArray([
            'cloned' => '{ a: number } | never[]',
            'built' => '{ a: number } | never[]',
            'made' => '{ a: number } | never[]',
        ])
        ->and(placeholderEscapeJson(HandsPlainSelvesResource::class))
        ->toBe('{"pairs":{"a":1},"cloned":{"a":1},"built":{"a":1},"made":{"a":1}}');
});

// A fluent method hands back the instance it runs on, so a chain on a new instance lands where the chain does.
it('keeps a resource clean that sends new instances of itself through fluent chains as its own values (M3)', function () {
    expect(PlaceholderEscapes::leaks(SendsChainedSelvesResource::class))->toBeFalse()
        ->and(placeholderEscapeJson(SendsChainedSelvesResource::class))->toBe('{"id":7}');
});

// A producer Laravel adds must count as one: the trait's methods, less those that only read or filter placeholders.
it('names every method of Laravel\'s trait that makes a placeholder as a producer', function () {
    $readers = ['filter', 'mergedata', 'removemissingvalues', 'haspivotloaded', 'haspivotloadedas'];
    $methods = array_map(
        static fn (ReflectionMethod $method): string => strtolower($method->getName()),
        new ReflectionClass(ConditionallyLoadsAttributes::class)->getMethods(),
    );
    $producers = array_values(array_diff($methods, $readers));
    sort($producers);

    expect(PlaceholderEscapes::PRODUCERS)->toBe($producers);
});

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
