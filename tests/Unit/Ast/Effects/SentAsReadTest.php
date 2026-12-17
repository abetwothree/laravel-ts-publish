<?php

declare(strict_types=1);

use AbeTwoThree\LaravelTsPublish\Tests\Fixtures\Events\CollectedRecordEvent;
use AbeTwoThree\LaravelTsPublish\Tests\Fixtures\Events\ExtendedCollectedRecordEvent;
use AbeTwoThree\LaravelTsPublish\Tests\Fixtures\Http\Resources\CollectedEventResource;
use AbeTwoThree\LaravelTsPublish\Tests\Fixtures\Http\Resources\CollectedHolderResource;
use AbeTwoThree\LaravelTsPublish\Tests\Fixtures\Http\Resources\CollectedOthersResource;
use AbeTwoThree\LaravelTsPublish\Tests\Fixtures\Http\Resources\CollectedOverridesResource;
use AbeTwoThree\LaravelTsPublish\Tests\Fixtures\Http\Resources\CollectedPairsResource;
use AbeTwoThree\LaravelTsPublish\Tests\Fixtures\Http\Resources\CollectedSubjectWriteResource;
use AbeTwoThree\LaravelTsPublish\Tests\Fixtures\Models\CollectingPost;
use AbeTwoThree\LaravelTsPublish\Tests\Fixtures\ValueObjects\CollectedPairs;
use AbeTwoThree\LaravelTsPublish\Tests\Fixtures\ValueObjects\ConditionalHolder;
use AbeTwoThree\LaravelTsPublish\Tests\Fixtures\ValueObjects\ConditionalOpenPresenter;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Workbench\App\Models\Post;

/** What Laravel sends for a resource. */
function collectedSent(JsonResource $resource): string
{
    return (string) json_encode($resource->resolve(Request::create('/')));
}

// The resource's own subject holds what the application put there, so its members read as they are declared; a method's
// body is read too, whose `when()` value or MissingValue the Collection keeps from Laravel's filter.
it('reads collect() of the resource\'s own member beside the empty array, read or called', function () {
    $record = 'Record<string, number> | never[]';

    expect(analyzedKeyTypes(CollectedPairsResource::class))->toBe([
        'property' => $record,
        'property_chosen' => $record,
        'resource_property' => $record,
        'resource_property_chosen' => $record,
        'nullsafe_property' => $record,
        'local_property' => $record,
        'method' => $record,
        'method_chosen' => $record,
        'helper' => $record,
        'passed' => $record,
        'passed_object' => '{ held: { itemId: number } } | never[]',
        'passed_local_object' => 'unknown',
        'declared' => '{ a: number } | never[]',
        'wrapped' => '{ a: number } | never[]',
        'wrapped_when' => 'unknown',
        'built' => 'unknown',
        'lied' => 'unknown',
        'untyped' => 'unknown',
        'next_method' => 'unknown',
        'forwarded_method' => 'unknown',
    ])->and(collectedSent(new CollectedPairsResource(new CollectedPairs(next: new CollectedPairs))))->toBe(
        '{"property":{"a":1},"property_chosen":{"a":1},"resource_property":{"a":1},"resource_property_chosen":{"a":1},'
        .'"nullsafe_property":{"a":1},"local_property":{"a":1},"method":{"a":1},"method_chosen":{"a":1},"helper":{"a":1},'
        .'"passed":{"a":1},"passed_object":{"held":{"itemId":7}},"passed_local_object":{"held":{"itemId":7}},"declared":{"a":1},"wrapped":{"a":1},"wrapped_when":{"a":{}},"built":{"a":{},"b":2},'
        .'"lied":{"a":{},"b":2},"untyped":{"a":1},"next_method":{"a":1},"forwarded_method":{"a":1}}',
    );
});

// Any object but the subject may hold a `when()` value some resource handed it, which no read of one body can rule out.
it('leaves collect() of another object\'s member beside the empty array to unknown', function () {
    expect(publishedResourceKeyTypes(CollectedOthersResource::class, CollectingPost::class))->toBe([
        'own' => 'Record<string, string> | never[]',
        'relation' => 'unknown',
        'resource_relation' => 'unknown',
        'local' => 'unknown',
        'parameter' => 'unknown',
        'held_property' => 'unknown',
        'held_method' => 'unknown',
        'built_property' => 'unknown',
        'built_method' => 'unknown',
        'subject_method_body' => 'unknown',
        'accessor_body' => 'unknown',
        'old_accessor_body' => 'unknown',
        'passed' => 'unknown',
        'scalar_method' => '{ year: string } | never[]',
        'relation_model' => '{ by: User } | never[]',
    ]);
});

// A subclass may override the subject's open method, and a class making `when()` values may store one in a property.
it('leaves collect() of the resource\'s own member to unknown where the subject\'s class cannot vouch for it', function () {
    expect(analyzedKeyTypes(CollectedOverridesResource::class))->toBe([
        'overridden' => 'unknown',
        'fixed' => '{ a: number } | never[]',
    ])->and(collectedSent(new CollectedOverridesResource(new ConditionalOpenPresenter)))
        ->toBe('{"overridden":{"a":{},"b":2},"fixed":{"a":1}}')
        ->and(analyzedKeyTypes(CollectedHolderResource::class))->toBe(['held' => 'unknown'])
        ->and(collectedSent(new CollectedHolderResource(new ConditionalHolder)))->toBe('{"held":{"a":{},"b":2}}');
});

// No resource's filter runs over an event's payload, so its own property reads as declared; a resource reading the same
// payload may have handed the event a `when()` value, whichever of the two is read first.
it('reads collect() of an event\'s own property in its payload, and leaves it to unknown in a resource reading that payload', function (bool $resourceFirst) {
    $sent = fn (): array => publishedResourceKeyTypes(CollectedEventResource::class, Post::class);
    $before = $resourceFirst ? $sent() : null;
    $record = 'Record<string, string> | never[]';
    $payload = [
        'own' => $record,
        'own_list' => 'string[]',
        'passed' => $record,
        'other' => 'unknown',
        'built' => '{ records: unknown }',
        'records' => $record,
    ];

    expect(analyzedKeyTypes(CollectedRecordEvent::class, 'broadcastWith'))->toBe($payload)
        ->and(analyzedKeyTypes(ExtendedCollectedRecordEvent::class, 'broadcastWith'))->toBe([...$payload, 'extended' => $record]);

    $read = [...array_fill_keys(array_keys($payload), 'unknown'), 'built' => '{ records: unknown }'];
    $inline = '{ own: unknown; own_list: unknown; passed: unknown; other: unknown; built: { records: unknown }; records: unknown';

    expect($before ?? $sent())->toBe([
        'payload' => $inline.' }',
        'extended_payload' => $inline.'; extended: unknown }',
        ...$read,
        'extended' => 'unknown',
    ]);
})->with(['the event first' => false, 'the resource first' => true]);

// The owner's accepted gap, recorded in docs/known-gaps.md: the resource's own subject is trusted, though this one put
// the `when()` value there itself. Laravel sends `{"a":[]}`, which the published type does not admit.
it('known gap: publishes a type for a when() value the resource writes into its own subject', function () {
    $post = new Post;
    $post->forceFill(['id' => 7, 'title' => 'Banana']);

    expect(publishedResourceKeyTypes(CollectedSubjectWriteResource::class, Post::class))
        ->toBe(['known_gap' => 'Record<string, string> | never[]'])
        ->and(collectedSent(new CollectedSubjectWriteResource($post)))->toBe('{"known_gap":{"a":[]}}');
});
