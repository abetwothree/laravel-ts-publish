<?php

declare(strict_types=1);

use AbeTwoThree\LaravelTsPublish\Analyzers\ResourceAstAnalyzer;
use AbeTwoThree\LaravelTsPublish\Ast\Analysis\AnalysisScope;
use AbeTwoThree\LaravelTsPublish\Ast\Parsing\AstParser;
use AbeTwoThree\LaravelTsPublish\Tests\Fixtures\Events\CollectedRecordEvent;
use AbeTwoThree\LaravelTsPublish\Tests\Fixtures\Events\ExtendedCollectedRecordEvent;
use AbeTwoThree\LaravelTsPublish\Tests\Fixtures\Http\Resources\CollectedBagResource;
use AbeTwoThree\LaravelTsPublish\Tests\Fixtures\Http\Resources\CollectedEventResource;
use AbeTwoThree\LaravelTsPublish\Tests\Fixtures\Http\Resources\CollectedGuardsResource;
use AbeTwoThree\LaravelTsPublish\Tests\Fixtures\Http\Resources\CollectedHolderResource;
use AbeTwoThree\LaravelTsPublish\Tests\Fixtures\Http\Resources\CollectedMadeResource;
use AbeTwoThree\LaravelTsPublish\Tests\Fixtures\Http\Resources\CollectedOthersResource;
use AbeTwoThree\LaravelTsPublish\Tests\Fixtures\Http\Resources\CollectedOverridesResource;
use AbeTwoThree\LaravelTsPublish\Tests\Fixtures\Http\Resources\CollectedPairsResource;
use AbeTwoThree\LaravelTsPublish\Tests\Fixtures\Http\Resources\CollectedPrivateResource;
use AbeTwoThree\LaravelTsPublish\Tests\Fixtures\Http\Resources\CollectedSubjectWriteResource;
use AbeTwoThree\LaravelTsPublish\Tests\Fixtures\Http\Resources\CollectedWritesResource;
use AbeTwoThree\LaravelTsPublish\Tests\Fixtures\Models\CollectingPost;
use AbeTwoThree\LaravelTsPublish\Tests\Fixtures\ValueObjects\CollectedBag;
use AbeTwoThree\LaravelTsPublish\Tests\Fixtures\ValueObjects\CollectedGuards;
use AbeTwoThree\LaravelTsPublish\Tests\Fixtures\ValueObjects\CollectedPairs;
use AbeTwoThree\LaravelTsPublish\Tests\Fixtures\ValueObjects\ConditionalHolder;
use AbeTwoThree\LaravelTsPublish\Tests\Fixtures\ValueObjects\ConditionalOpenPresenter;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use PhpParser\Node\Expr;
use Workbench\App\Http\Resources\PostResource;
use Workbench\App\Models\Post;

/** What Laravel sends for a resource. */
function collectedSent(JsonResource $resource): string
{
    return (string) json_encode($resource->resolve(Request::create('/')));
}

/**
 * The type of `collect($c ? $local : [])` after a chain of locals, each reading the one before it in both arms, over
 * a first one holding $items.
 */
function collectedChainType(int $locals, string $items): string
{
    $parse = fn (string $source): Expr => new AstParser()->parseSource('<?php '.$source.';')[0]->expr;
    $scope = new AnalysisScope(new ReflectionClass(PostResource::class), Post::class);
    $scope->localVarBindings['step1'] = $parse($items);

    foreach (range(2, $locals) as $step) {
        $scope->localVarBindings['step'.$step] = $parse('$c ? $step'.($step - 1).' : $step'.($step - 1));
    }

    return new ResourceAstAnalyzer(new ReflectionClass(PostResource::class), Post::class, 'toArray', null, $scope)
        ->resolve($parse('collect($c ? $step'.$locals.' : [])'))['type'];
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
        'passed_object' => 'unknown',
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

// The declaration of a member names no MissingValue that its body, its caller or an object it holds puts there.
it('leaves collect() of the resource\'s own member to unknown where its declaration does not tell what it sends', function () {
    expect(analyzedKeyTypes(CollectedGuardsResource::class))->toBe([
        'plain' => '{ a: number } | never[]',
        'generated' => 'unknown',
        'filled' => 'unknown',
        'defaulted' => 'unknown',
        'unpacked' => 'unknown',
        'open' => 'unknown',
        'object' => 'unknown',
        'passed_arrayable' => 'unknown',
        'passed_made' => 'unknown',
    ])->and(collectedSent(new CollectedGuardsResource(new CollectedGuards)))->toBe(
        '{"plain":{"a":1},"generated":{"a":{}},"filled":{"a":1,"b":{}},"defaulted":{"a":{}},"unpacked":{"a":{}},'
        .'"open":{"held":{"a":1}},"object":{"held":{"itemId":7}},"passed_arrayable":{"held":{"a":{}}},"passed_made":{"held":{"tags":{"a":{}}}}}',
    )->and(analyzedKeyTypes(CollectedBagResource::class))->toBe(['method' => 'unknown'])
        ->and(collectedSent(new CollectedBagResource(new CollectedBag)))->toBe('{"method":{"a":1}}');
});

// The resource's code may have put a `when()` value in whatever it makes, or holds in a property it declares.
it('leaves collect() of what the resource itself made or declares to unknown, read in place or passed to a helper', function () {
    $post = new Post;
    $post->forceFill(['id' => 7, 'title' => 'Banana']);

    expect(publishedResourceKeyTypes(CollectedMadeResource::class, Post::class))->toBe([
        'method_passed' => 'unknown',
        'property_passed' => 'unknown',
        'model' => 'unknown',
        'model_passed' => 'unknown',
        'subject' => '{ post: Post } | never[]',
    ])->and(collectedSent(new CollectedMadeResource($post)))->toBe(
        '{"method_passed":{"held":{"tags":{"a":{}}}},"property_passed":{"held":{"tags":{"a":{}}}},'
        .'"model":{"post":{"options":{"a":[]}}},"model_passed":{"post":{"options":{"a":[]}}},'
        .'"subject":{"post":{"id":7,"title":"Banana"}}}',
    );
});

// PHP binds `$this->options` to the base's private property there, not to the subject's attribute of that name.
it('leaves collect() of a base resource\'s private property to unknown, though the subject has an attribute of its name', function () {
    $post = new Post;
    $post->forceFill(['id' => 7, 'title' => 'Banana']);

    expect(publishedResourceKeyTypes(CollectedPrivateResource::class, Post::class))->toBe(['options' => 'unknown'])
        ->and(collectedSent(new CollectedPrivateResource($post)))->toBe('{"options":{"a":{}}}');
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

// array_walk() writes its callback's values into the local, and `new Collection()` sends its items as collect() does.
// A push that reads the local it writes, directly or through another local, ends the read there, as `unknown`.
it('leaves collect() beside the empty array to unknown where a call in place or a helper\'s new Collection() holds a when() value', function () {
    $post = new Post;
    $post->forceFill(['id' => 7, 'title' => 'Banana']);

    expect(publishedResourceKeyTypes(CollectedWritesResource::class, Post::class))->toBe([
        'walked' => '{ a: string } | never[]',
        'walked_when' => 'unknown',
        'counted' => '{ a: number } | never[]',
        'pushed' => '{ names: string[] } | never[]',
        'pushed_when' => 'unknown',
        'pushed_own' => 'unknown',
        'pushed_in_turns' => 'unknown',
        'constructed' => 'Record<string, string> | never[]',
        'constructed_when' => 'unknown',
        'capitalized' => 'Record<string, string> | never[]',
        'capitalized_when' => 'unknown',
    ])->and(collectedSent(new CollectedWritesResource($post)))
        ->toBe('{"walked":{"a":"OK"},"walked_when":{"a":{}},"counted":{"a":2},"pushed":{"names":["ok","y"]},"pushed_when":{"names":["ok",{}]},"pushed_own":{"names":["ok","ok"]},"pushed_in_turns":{"names":["ok","no","no"]},"constructed":{"a":"ok"},"constructed_when":{"a":{}},"capitalized":{"a":"ok"},"capitalized_when":{"a":{}}}');
});

// Each local read in two arms doubles the walk, so it stops after 8 of them.
it('follows a chain of at most 8 locals to what a collect() beside the empty array sends', function (int $locals, string $items, string $type) {
    expect(collectedChainType($locals, $items))->toBe($type);
})->with([
    'plain items 8 locals away' => [8, '["a" => 1]', '{ a: number } | never[]'],
    'a when() value 8 locals away' => [8, '["a" => $this->when($d, 1)]', 'unknown'],
    'plain items 9 locals away' => [9, '["a" => 1]', 'unknown'],
]);

// The owner's accepted gap, recorded in docs/known-gaps.md: the resource's own subject is trusted, though this one put
// the `when()` value there itself. Laravel sends `{"a":[]}`, which the published type does not admit.
it('known gap: publishes a type for a when() value the resource writes into its own subject', function () {
    $post = new Post;
    $post->forceFill(['id' => 7, 'title' => 'Banana']);

    expect(publishedResourceKeyTypes(CollectedSubjectWriteResource::class, Post::class))
        ->toBe(['known_gap' => 'Record<string, string> | never[]'])
        ->and(collectedSent(new CollectedSubjectWriteResource($post)))->toBe('{"known_gap":{"a":[]}}');
});
