<?php

declare(strict_types=1);

use AbeTwoThree\LaravelTsPublish\Ast\AstEngine;
use AbeTwoThree\LaravelTsPublish\Ast\Resources\ModelResourceTypes;
use AbeTwoThree\LaravelTsPublish\Ast\Resources\ModelSerialization;
use AbeTwoThree\LaravelTsPublish\Ast\Resources\ResourceCollections;
use AbeTwoThree\LaravelTsPublish\Ast\Resources\ResourceResponseType;
use AbeTwoThree\LaravelTsPublish\Cache\DependencyRecorder;
use AbeTwoThree\LaravelTsPublish\Cache\PublishedResourceRegistry;
use AbeTwoThree\LaravelTsPublish\Collectors\ResourcesCollector;
use AbeTwoThree\LaravelTsPublish\Concerns\SerializesModelAttributes;
use AbeTwoThree\LaravelTsPublish\EnumResource;
use AbeTwoThree\LaravelTsPublish\Generators\ResourceGenerator;
use AbeTwoThree\LaravelTsPublish\Runners\Runner;
use AbeTwoThree\LaravelTsPublish\Runners\RunnerForSource;
use AbeTwoThree\LaravelTsPublish\Tests\Fixtures\Http\Resources\NamedPostResource;
use AbeTwoThree\LaravelTsPublish\Tests\Fixtures\Models\ComputedSerializedPost;
use AbeTwoThree\LaravelTsPublish\Tests\Fixtures\Models\Concerns\HasNestedSharedModelResource;
use AbeTwoThree\LaravelTsPublish\Tests\Fixtures\Models\Concerns\HasProjectionModelResource;
use AbeTwoThree\LaravelTsPublish\Tests\Fixtures\Models\ExplicitDefaultSerializedPost;
use AbeTwoThree\LaravelTsPublish\Tests\Fixtures\Models\ExplicitSerializedPost;
use AbeTwoThree\LaravelTsPublish\Tests\Fixtures\Models\NamedPost;
use Illuminate\Http\Request;
use Workbench\App\Enums\Visibility;
use Workbench\App\Http\Resources\ModelAttributesResource;
use Workbench\App\Http\Resources\PostResource;
use Workbench\App\Http\Resources\Projections\SerializedPostProjection;
use Workbench\App\Http\Resources\SharedModelResource;
use Workbench\App\Models\Concerns\HasSharedModelResource;
use Workbench\App\Models\Post;
use Workbench\App\Models\SerializedChildPost;
use Workbench\App\Models\SerializedPost;

beforeEach(function () {
    config()->set('ts-publish.output_to_files', false);
});

test('publishes contracted attribute and loaded relationship projections', function () {
    $content = new ResourceGenerator(ModelAttributesResource::class)->content;

    expect($content)
        ->toContain('id: number;', 'title: string;', 'visibility: AsEnum<typeof Visibility> | null;')
        ->toContain('author?: UserResource | null;', 'comments?: (CommentResource | null)[] | null;')
        ->toContain("import type { CommentResource, UserResource } from '.';")
        ->not->toContain('content:', 'status:');
});

test('keeps empty attribute selections empty', function () {
    $analysis = resolve(AstEngine::class)->analyze(ModelAttributesResource::class, 'emptyAttributes', Post::class);

    expect($analysis->properties)->toBe([]);
});

test('reads named selections and omitted selections', function () {
    $engine = resolve(AstEngine::class);
    $named = $engine->analyze(ModelAttributesResource::class, 'namedAttributes', Post::class);
    $all = $engine->analyze(ModelAttributesResource::class, 'allAttributes', Post::class);

    expect(array_column($named->properties, 'name'))->toBe(['title'])
        ->and(array_column($all->properties, 'name'))->toContain('id', 'title', 'content');
});

test('publishes distinct model payloads from one inherited serializer', function () {
    $parent = new ResourceGenerator(SerializedPost::class);
    $child = new ResourceGenerator(SerializedChildPost::class);

    expect($parent->content)
        ->toContain('export interface SerializedPostResource', 'id: number;', 'title: string;', 'meta:')
        ->not->toContain("\n    content:")
        ->and($child->content)->toContain('export interface SerializedChildPostResource', 'title: string;')
        ->and($parent->namespacePath())->toBe('workbench/app/http/resources')
        ->and($parent->transformer->globalNamespace())->toBe('workbench.app.http.resources')
        ->and($parent->content)->toContain('peer?: SerializedChildPostResource | null;')
        ->and($child->content)->not->toContain('import type { SerializedChildPostResource }')
        ->and(resolve(ResourcesCollector::class)->collect()->all())->toContain(SerializedPost::class, SerializedChildPost::class);
});

test('retains all possible keys as optional for dynamic attribute selections', function () {
    $analysis = resolve(AstEngine::class)->analyze(ModelAttributesResource::class, 'dynamicAttributes', Post::class);

    expect(array_column($analysis->properties, 'name'))->toContain('id', 'title', 'content')
        ->and(array_unique(array_column($analysis->properties, 'optional')))->toBe([true]);
});

test('retains possible keys for dynamic exclusions and reads bound literal selections', function () {
    $engine = resolve(AstEngine::class);
    $except = $engine->analyze(ModelAttributesResource::class, 'dynamicExceptAttributes', Post::class);
    $bound = $engine->analyze(ModelAttributesResource::class, 'boundSelection', Post::class);

    expect(array_column($except->properties, 'name'))->toContain('id', 'title', 'content')
        ->and(array_unique(array_column($except->properties, 'optional')))->toBe([true])
        ->and(array_column($bound->properties, 'name'))->toBe(['id', 'title']);
});

test('does not restore unrestricted attributes for a disjoint selection', function () {
    $analysis = resolve(AstEngine::class)->analyze(ModelAttributesResource::class, 'hiddenSelection', SerializedPost::class);

    expect($analysis->properties)->toBe([]);
});

test('the selected payload satisfies the published helper contract without database records', function () {
    $post = new Post;
    $post->setRawAttributes(['id' => 7, 'title' => 'Hello', 'visibility' => Visibility::Public->name]);

    $payload = new ModelAttributesResource($post)->resolve(new Request);

    expect($payload)->toHaveKeys(['id', 'title', 'visibility', 'context'])
        ->not->toHaveKeys(['content', 'author', 'comments'])
        ->and($payload['visibility'])->toBeInstanceOf(EnumResource::class);
});

test('respects inherited custom associations instead of publishing fallback payloads', function () {
    $child = new class extends ExplicitSerializedPost {};
    $resolver = resolve(ModelSerialization::class);

    expect($resolver->usesDefaultResource(ExplicitSerializedPost::class))->toBeFalse()
        ->and($resolver->usesDefaultResource($child::class))->toBeFalse()
        ->and($resolver->resourceForModel($child::class))->toBe(PostResource::class)
        ->and($resolver->usesDefaultResource(Post::class))->toBeFalse();
});

test('publishes model-specific toResource references with the resource namespace import', function () {
    $generator = new ResourceGenerator(SerializedPostProjection::class);

    expect($generator->content)->toContain('record: SerializedPostResource;', "import type { SerializedPostResource } from '..';")
        ->and($generator->transformer->globalTypeReferenceMap())
        ->toHaveKey('SerializedPostResource', 'workbench.app.http.resources.SerializedPostResource');
});

test('only names fallback payloads that the resource collector publishes', function () {
    PublishedResourceRegistry::register([PostResource::class]);
    $generator = new ResourceGenerator(SerializedPostProjection::class);

    expect($generator->content)->not->toContain('record: SerializedPostResource;');
});

test('honors visible and appended attributes independently of model publishing settings', function () {
    config()->set('ts-publish.models.exclude_hidden', false);
    $model = new class extends SerializedPost
    {
        protected $visible = ['id', 'title_display'];

        protected $appends = ['title_display'];
    };

    $analysis = resolve(AstEngine::class)->analyze(ModelAttributesResource::class, 'allAttributes', $model::class);

    expect(array_column($analysis->properties, 'name'))->toBe(['id', 'title_display'])
        ->and(array_column($analysis->properties, 'type'))->toBe(['number', 'string | null']);
});

test('publishes enum object types without the tolki package', function () {
    config()->set('ts-publish.enums.use_tolki_package', false);
    $content = new ResourceGenerator(ModelAttributesResource::class)->content;

    expect($content)->toContain('visibility: VisibilityType | null;', 'import type { VisibilityType }')
        ->not->toContain('AsEnum');
});

test('writes model-specific resource fixtures through the normal writer', function () {
    config()->set([
        'ts-publish.output_to_files' => true,
        'ts-publish.globals.enabled' => false,
        'ts-publish.json.enabled' => false,
        'ts-publish.watcher.enabled' => false,
        'ts-publish.vite_env.enabled' => false,
        'ts-publish.inertia.enabled' => false,
    ]);
    $runner = new Runner;
    $runner->shouldPublishEnums = false;
    $runner->shouldPublishModelMetadata = false;
    $runner->shouldPublishRoutes = false;
    $runner->shouldPublishFormRequests = false;
    $runner->shouldPublishBroadcastChannels = false;
    $runner->shouldPublishBroadcastEvents = false;
    $runner->shouldPublishClassTypes = false;
    $runner->run();

    foreach ([ModelAttributesResource::class, SharedModelResource::class, SerializedPost::class, SerializedChildPost::class, SerializedPostProjection::class] as $class) {
        $generator = $runner->resourceGenerators->first(fn ($generator) => $generator->findable === $class);
        $file = config('ts-publish.output_directory').'/'.$generator->namespacePath().'/'.$generator->filename().'.ts';

        expect(file_get_contents($file))->toBe($generator->content);
    }
});

test('full publishing includes fallback payloads in resource barrels and globals', function () {
    config()->set([
        'ts-publish.resources.included' => [SerializedPost::class, SerializedChildPost::class],
        'ts-publish.model_metadata.enabled' => false,
        'ts-publish.inertia.enabled' => false,
        'ts-publish.routes.enabled' => false,
    ]);
    $runner = new Runner;
    $runner->run();

    expect($runner->resourceGenerators->map(fn ($generator) => $generator->filename())->all())
        ->toBe(['serialized-child-post-resource', 'serialized-post-resource'])
        ->and($runner->resourceModularBarrels['workbench/app/http/resources'])
        ->toContain("export * from './serialized-post-resource';", "export * from './serialized-child-post-resource';")
        ->and($runner->globalsContent)->toContain('interface SerializedPostResource', 'interface SerializedChildPostResource');
});

test('source publishing refreshes a model payload and all payloads of a shared serializer', function () {
    $model = new RunnerForSource(SerializedPost::class);
    $model->run();

    expect($model->resourceGenerators->map(fn ($generator) => $generator->filename())->all())
        ->toBe(['serialized-post-resource']);

    $serializer = new RunnerForSource(SharedModelResource::class);
    $serializer->run();

    expect($serializer->resourceGenerators->map(fn ($generator) => $generator->filename())->all())
        ->toContain('shared-model-resource', 'serialized-post-resource', 'serialized-child-post-resource');
});

test('supports except attribute selections', function () {
    $engine = resolve(AstEngine::class);
    $except = $engine->analyze(ModelAttributesResource::class, 'exceptAttributes', Post::class);

    expect(array_column($except->properties, 'name'))->toContain('id', 'title', 'status')
        ->not->toContain('content', 'visibility')
        ->and(array_merge(...array_values($except->valueImports)))->not->toContain('Visibility');
});

test('publishes selected and appended computed attributes with enum objects', function () {
    $engine = resolve(AstEngine::class);
    $appended = $engine->analyze(ModelAttributesResource::class, 'appendedAttributes', ComputedSerializedPost::class);
    $selected = $engine->analyze(ModelAttributesResource::class, 'selectedComputedAttributes', ComputedSerializedPost::class);
    $excluded = $engine->analyze(ModelAttributesResource::class, 'excludedAppendedAttributes', ComputedSerializedPost::class);
    $properties = array_column($appended->properties, null, 'name');

    expect($properties)->toHaveKeys(['id', 'title', 'computed_visibility', 'legacy_visibility', 'failed_names'])
        ->and($properties['computed_visibility']['type'])->toBe('AsEnum<typeof Visibility> | null')
        ->and($properties['legacy_visibility']['type'])->toBe('AsEnum<typeof Visibility> | null')
        ->and($properties['failed_names']['type'])->toBe('string[]')
        ->and(array_column($selected->properties, 'name'))->toBe(['id', 'computed_visibility', 'failed_names'])
        ->and(array_column($excluded->properties, 'name'))->toContain('id', 'failed_names')
        ->not->toContain('computed_visibility', 'title');
});

test('dynamic appends keep defaults required and possible computed attributes optional', function () {
    $analysis = resolve(AstEngine::class)->analyze(ModelAttributesResource::class, 'dynamicAppendedAttributes', ComputedSerializedPost::class);
    $properties = array_column($analysis->properties, null, 'name');

    expect($properties['id']['optional'])->toBeFalse()
        ->and($properties['computed_visibility']['optional'])->toBeTrue()
        ->and($properties['failed_names']['optional'])->toBeTrue();
});

test('computed appends respect visibility and are absent from defaults', function () {
    $model = new class extends ComputedSerializedPost
    {
        protected $visible = ['id', 'computed_visibility'];

        protected $hidden = ['computed_visibility'];
    };
    $engine = resolve(AstEngine::class);
    $visible = $engine->analyze(ModelAttributesResource::class, 'appendedAttributes', $model::class);
    $defaults = $engine->analyze(ModelAttributesResource::class, 'allAttributes', ComputedSerializedPost::class);

    expect(array_column($visible->properties, 'name'))->toBe(['id'])
        ->and(array_column($defaults->properties, 'name'))
        ->not->toContain('computed_visibility', 'legacy_visibility', 'failed_names');
});

test('the appended accessor contract matches runtime without changing model appends', function () {
    $post = new ComputedSerializedPost;
    $post->forceFill(['id' => 7, 'title' => 'Hello', 'visibility' => Visibility::Public]);

    $payload = new ModelAttributesResource($post)->appendedAttributes();

    expect($payload)->toHaveKeys(['id', 'computed_visibility', 'legacy_visibility', 'failed_names'])
        ->and($payload['computed_visibility'])->toBeInstanceOf(EnumResource::class)
        ->and($payload['legacy_visibility'])->toBeInstanceOf(EnumResource::class)
        ->and($payload['failed_names'])->toBe(['Alpha', 'Beta'])
        ->and($post->getAppends())->toBe([]);
});

test('rejects only mixed with attribute append or exclusion selectors', function (string $method) {
    expect(fn () => resolve(AstEngine::class)->analyze(ModelAttributesResource::class, $method, ComputedSerializedPost::class))
        ->toThrow(InvalidArgumentException::class, 'only cannot be combined');
})->with(['onlyAndExceptAttributes', 'onlyAndAppendAttributes']);

test('model payload responses use the shared serializers wrapping and body', function () {
    $responses = resolve(ResourceResponseType::class);

    expect($responses->single(SerializedPost::class)['type'])->toBe('{ data: SerializedPostResource }')
        ->and($responses->anonymousCollection(SerializedPost::class, [null])['type'])
        ->toBe('AnonymousResourceCollection<SerializedPostResource>');
});

test('raw model collections keep model types rather than canonical payload types', function () {
    $raw = ResourceCollections::elementValue(['fqcn' => SerializedPost::class, 'model' => true]);

    expect($raw['type'])->toBe('SerializedPost')
        ->and($raw['modelFqcn'])->toBe(SerializedPost::class)
        ->and($raw)->not->toHaveKey('resourceFqcn');
});

test('records model and serializer dependencies after discovery has memoized the default', function () {
    ModelResourceTypes::serializer(SerializedChildPost::class);
    DependencyRecorder::start();

    try {
        new ResourceGenerator(SerializedChildPost::class);
        $paths = DependencyRecorder::paths();
    } finally {
        DependencyRecorder::stop();
    }

    foreach ([SerializedPost::class, SerializedChildPost::class, HasSharedModelResource::class, SharedModelResource::class, ModelAttributesResource::class, SerializesModelAttributes::class] as $class) {
        expect($paths)->toContain(new ReflectionClass($class)->getFileName());
    }
});

test('supports except for loaded relationships and required all relationship contracts', function () {
    $engine = resolve(AstEngine::class);
    $except = $engine->analyze(ModelAttributesResource::class, 'exceptRelationships', Post::class);
    $all = $engine->analyze(ModelAttributesResource::class, 'requiredRelationships', Post::class);
    $both = $engine->analyze(ModelAttributesResource::class, 'onlyAndExceptRelationships', Post::class);
    $empty = $engine->analyze(ModelAttributesResource::class, 'emptyRelationships', Post::class);

    expect(array_column($except->properties, 'name'))->toContain('author', 'category_rel')
        ->not->toContain('comments')
        ->and(array_unique(array_column($except->properties, 'optional')))->toBe([true])
        ->and(array_column($all->properties, 'name'))->toBe(['author'])
        ->and($all->properties[0]['optional'])->toBeFalse()
        ->and(array_column($both->properties, 'name'))->toBe(['author'])
        ->and($empty->properties)->toBe([]);
});

test('finds defaults through nested and repeated trait composition', function () {
    $model = new class extends Post
    {
        use HasNestedSharedModelResource;
        use HasSharedModelResource;
    };

    ModelResourceTypes::serializer($model::class);
    DependencyRecorder::start();

    try {
        $serializer = ModelResourceTypes::serializer($model::class);
        $paths = DependencyRecorder::paths();
    } finally {
        DependencyRecorder::stop();
    }

    expect($serializer)->toBe(SharedModelResource::class)
        ->and($paths)->toContain(
            new ReflectionClass(HasNestedSharedModelResource::class)->getFileName(),
            new ReflectionClass(HasSharedModelResource::class)->getFileName(),
        );
});

test('an explicit model declaration overrides trait defaults and is inherited by children', function () {
    $child = new class extends ExplicitDefaultSerializedPost
    {
        use HasSharedModelResource;
    };
    $generator = new ResourceGenerator(ExplicitDefaultSerializedPost::class);

    expect(ModelResourceTypes::serializer($child::class))->toBe(ModelAttributesResource::class)
        ->and($generator->content)->toContain('export interface ExplicitDefaultSerializedPostResource', 'title: string;')
        ->not->toContain('meta:');
});

test('a trait declaration overrides the defaults of traits it composes', function () {
    $model = new class extends Post
    {
        use HasProjectionModelResource;
    };

    expect(ModelResourceTypes::serializer($model::class))->toBe(ModelAttributesResource::class);
});

test('the nearest model trait overrides inherited trait defaults', function () {
    $model = new class extends SerializedPost
    {
        use HasProjectionModelResource;
    };

    expect(ModelResourceTypes::serializer($model::class))->toBe(ModelAttributesResource::class);
});

test('rejects conflicting trait defaults rather than choosing by trait order', function () {
    $model = new class extends Post
    {
        use HasProjectionModelResource;
        use HasSharedModelResource;
    };

    expect(fn () => ModelResourceTypes::serializer($model::class))
        ->toThrow(InvalidArgumentException::class, 'Conflicting default resources');
});

test('also publishes a real resource subclass from its concrete generic and inherited serializer', function () {
    $generator = new ResourceGenerator(NamedPostResource::class);

    expect($generator->content)->toContain('export interface NamedPostResource', 'id: number;', 'title: string;', 'content: string;')
        ->and($generator->transformer->modelClass)->toBe(Post::class);
});

test('a conventional resource replaces the trait fallback at the same payload identity', function () {
    $resolver = resolve(ModelSerialization::class);

    expect(ModelResourceTypes::identity(NamedPost::class))->toBe(NamedPostResource::class)
        ->and($resolver->usesDefaultResource(NamedPost::class))->toBeFalse()
        ->and($resolver->resourceForModel(NamedPost::class))->toBe(NamedPostResource::class);
});
