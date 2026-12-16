<?php

declare(strict_types=1);

namespace AbeTwoThree\LaravelTsPublish\Runners;

use AbeTwoThree\LaravelTsPublish\Ast\Resources\ModelResourceTypes;
use AbeTwoThree\LaravelTsPublish\Collectors\Concerns\ValidatesCollectorFiles;
use AbeTwoThree\LaravelTsPublish\Collectors\ModelMetadataCollector;
use AbeTwoThree\LaravelTsPublish\Collectors\ModelsCollector;
use AbeTwoThree\LaravelTsPublish\Collectors\ResourcesCollector;
use AbeTwoThree\LaravelTsPublish\Facades\TsNaming;
use AbeTwoThree\LaravelTsPublish\Generators\BroadcastEventGenerator;
use AbeTwoThree\LaravelTsPublish\Generators\ClassTypeGenerator;
use AbeTwoThree\LaravelTsPublish\Generators\EnumGenerator;
use AbeTwoThree\LaravelTsPublish\Generators\FormRequestGenerator;
use AbeTwoThree\LaravelTsPublish\Generators\ModelGenerator;
use AbeTwoThree\LaravelTsPublish\Generators\ModelMetadataGenerator;
use AbeTwoThree\LaravelTsPublish\Generators\ResourceGenerator;
use AbeTwoThree\LaravelTsPublish\Generators\RouteGenerator;
use AbeTwoThree\LaravelTsPublish\Support\ComposedClassTypes;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Config;
use InvalidArgumentException;
use Override;
use ReflectionClass;

class RunnerForSource extends BaseRunner
{
    use ValidatesCollectorFiles;

    public function __construct(
        protected string $source,
    ) {
        /** @var Collection<int, EnumGenerator> $enumGenerators */
        $enumGenerators = collect();
        $this->enumGenerators = $enumGenerators;

        /** @var Collection<int, ModelGenerator> $modelGenerators */
        $modelGenerators = collect();
        $this->modelGenerators = $modelGenerators;

        /** @var Collection<int, ModelMetadataGenerator> $modelMetadataGenerators */
        $modelMetadataGenerators = collect();
        $this->modelMetadataGenerators = $modelMetadataGenerators;

        /** @var Collection<int, ResourceGenerator> $resourceGenerators */
        $resourceGenerators = collect();
        $this->resourceGenerators = $resourceGenerators;

        /** @var Collection<int, RouteGenerator> $routeGenerators */
        $routeGenerators = collect();
        $this->routeGenerators = $routeGenerators;

        /** @var Collection<int, FormRequestGenerator> $formRequestGenerators */
        $formRequestGenerators = collect();
        $this->formRequestGenerators = $formRequestGenerators;

        /** @var Collection<int, BroadcastEventGenerator> $broadcastEventGenerators */
        $broadcastEventGenerators = collect();
        $this->broadcastEventGenerators = $broadcastEventGenerators;

        /** @var Collection<int, ClassTypeGenerator> $classTypeGenerators */
        $classTypeGenerators = collect();
        $this->classTypeGenerators = $classTypeGenerators;
    }

    /**
     * Resolve the configured source to a class and generate the matching TypeScript output, rendering each template
     * from its source as it is on disk.
     *
     * Starts from a clean slate, so an earlier run in the same process leaks nothing into this one.
     */
    public function run(): void
    {
        $this->resetRunState();

        $this->renderingViewsFromSource(function (): void {
            $fqcn = $this->resolveSourceToFqcn();

            // An interface can compose, and a trait's or interface's override can decide a composed class's module.
            if (! class_exists($fqcn) && ! interface_exists($fqcn) && ! trait_exists($fqcn)) {
                throw new InvalidArgumentException("Class does not exist: {$fqcn}");
            }

            $reflection = new ReflectionClass($fqcn);

            // An enum names no model, nor does the class-type module a trait or interface republishes. Any other class
            // may, and reads the same published set a full run does.
            if (! $reflection->isEnum() && ! $reflection->isInterface() && ! $reflection->isTrait()
                && ($this->shouldPublishModels || Config::boolean('ts-publish.models.enabled', false))
            ) {
                $this->buildModelMorphTargetMap();
            }

            if ($this->validateEnum($reflection)) {
                if (! $this->shouldPublishEnums) {
                    throw new InvalidArgumentException("Nothing to publish for {$fqcn}: enums are disabled");
                }

                $this->generateEnum($fqcn);
            } elseif ($this->validateModel($reflection)) {
                /** @var ModelsCollector $modelCollector */
                $modelCollector = resolve(Config::string('ts-publish.models.collector_class', ModelsCollector::class));

                /** @var ModelMetadataCollector $metadataCollector */
                $metadataCollector = resolve(Config::string(
                    'ts-publish.model_metadata.collector_class',
                    ModelMetadataCollector::class,
                ));

                $publishModel = $this->shouldPublishModels && $modelCollector->allows($fqcn);
                // A model published on demand is outside the collected list, and a full run writes it no companion.
                $publishMetadata = $this->shouldPublishModelMetadata && $metadataCollector->collect()->contains($fqcn);
                $publishResource = $this->shouldPublishResources
                    && ModelResourceTypes::serializer($fqcn) !== null
                    && $this->collectedModelResources()->contains($fqcn);

                if (! $publishModel && ! $publishMetadata && ! $publishResource) {
                    $modelReason = $this->shouldPublishModels ? 'are excluded by filters' : 'are disabled';
                    $metadataReason = $this->shouldPublishModelMetadata ? 'is excluded by filters' : 'is disabled';

                    throw new InvalidArgumentException(
                        "Nothing to publish for {$fqcn}: models {$modelReason}; model metadata {$metadataReason}",
                    );
                }

                if ($publishModel) {
                    $this->generateModel($fqcn);
                }

                if ($publishMetadata) {
                    $this->generateModelMetadata($fqcn);
                }

                if ($publishResource) {
                    $this->generateResource($fqcn);
                }
            } elseif ($this->validateResource($reflection)) {
                if (! $this->shouldPublishResources) {
                    throw new InvalidArgumentException("Nothing to publish for {$fqcn}: resources are disabled");
                }

                $this->generateResource($fqcn);

                foreach ($this->collectedModelResources() as $model) {
                    $serializer = ModelResourceTypes::serializer($model);

                    if ($serializer !== null && is_a($serializer, $fqcn, true)) {
                        /** @var ResourceGenerator $generator */
                        $generator = resolve(
                            Config::string('ts-publish.resources.generator_class', ResourceGenerator::class),
                            ['findable' => $model],
                        );
                        $this->resourceGenerators->push($generator);
                    }
                }
            } elseif ($this->validateController($reflection)) {
                if (! $this->shouldPublishRoutes) {
                    throw new InvalidArgumentException("Nothing to publish for {$fqcn}: routes are disabled");
                }

                $this->generateRoute($fqcn);
            } elseif ($this->validateFormRequest($reflection)) {
                if (! $this->shouldPublishFormRequests) {
                    throw new InvalidArgumentException("Nothing to publish for {$fqcn}: form requests are disabled");
                }

                $this->generateFormRequest($fqcn);
            } elseif ($this->validateBroadcastEvent($reflection)) {
                if (! $this->shouldPublishBroadcastEvents) {
                    throw new InvalidArgumentException("Nothing to publish for {$fqcn}: broadcast events are disabled");
                }

                $this->generateBroadcastEvent($fqcn);
            } else {
                $composed = $this->composedClassesDecidedBy($reflection);

                if ($composed === []) {
                    throw new InvalidArgumentException("Class is not a publishable enum, model, resource, controller, form request, broadcast event, or composed class: {$fqcn}");
                }

                if (! $this->shouldPublishClassTypes) {
                    throw new InvalidArgumentException("Nothing to publish for {$fqcn}: class types are disabled");
                }

                $this->generateClassTypes($composed);
            }
        });
    }

    /**
     * A source run generates one class, which reads the tables it needs itself, so the set reads none.
     */
    #[Override]
    protected function inspectsModelTables(): bool
    {
        return false;
    }

    protected function resolveSourceToFqcn(): string
    {
        if (str_ends_with($this->source, '.php')) {
            $fqcn = TsNaming::resolveClassFromFile($this->source);

            if ($fqcn === null) {
                throw new InvalidArgumentException("Could not resolve a class from file: {$this->source}");
            }

            return $fqcn;
        }

        return $this->source;
    }

    protected function generateEnum(string $fqcn): void
    {
        /** @var EnumGenerator $generator */
        $generator = resolve(
            Config::string('ts-publish.enums.generator_class', EnumGenerator::class),
            ['findable' => $fqcn],
        );

        $this->enumGenerators = collect([$generator]);
    }

    protected function generateModel(string $fqcn): void
    {
        /** @var ModelGenerator $generator */
        $generator = resolve(
            Config::string('ts-publish.models.generator_class', ModelGenerator::class),
            ['findable' => $fqcn],
        );

        $this->modelGenerators = collect([$generator]);
    }

    /**
     * Generate model metadata from its FQCN.
     *
     * @param  class-string  $fqcn  The fully qualified model class name.
     */
    protected function generateModelMetadata(string $fqcn): void
    {
        /** @var ModelMetadataGenerator $metadataGenerator */
        $metadataGenerator = resolve(
            Config::string('ts-publish.model_metadata.generator_class', ModelMetadataGenerator::class),
            ['findable' => $fqcn],
        );

        $this->modelMetadataGenerators = collect([$metadataGenerator]);
    }

    protected function generateResource(string $fqcn): void
    {
        /** @var ResourceGenerator $generator */
        $generator = resolve(
            Config::string('ts-publish.resources.generator_class', ResourceGenerator::class),
            ['findable' => $fqcn],
        );

        $this->resourceGenerators = collect([$generator]);
    }

    /** @return Collection<int, class-string<Model>> */
    protected function collectedModelResources(): Collection
    {
        /** @var ResourcesCollector $collector */
        $collector = resolve(Config::string('ts-publish.resources.collector_class', ResourcesCollector::class));

        return $collector->collect()->filter(
            fn (string $class): bool => is_a($class, Model::class, true),
        )->values();
    }

    /**
     * Generate a route from a controller FQCN.
     *
     * Class existence and TsExclude are already validated by run() → validateController(),
     * so no redundant checks are needed here.
     *
     * @param  class-string  $fqcn  The fully qualified class name of the controller.
     */
    protected function generateRoute(string $fqcn): void
    {
        /** @var RouteGenerator $generator */
        $generator = resolve(
            Config::string('ts-publish.routes.generator_class', RouteGenerator::class),
            ['findable' => $fqcn],
        );

        $this->routeGenerators = collect([$generator]);
    }

    /**
     * Generate a FormRequest interface from its FQCN.
     *
     * @param  class-string  $fqcn  The fully qualified class name of the FormRequest.
     */
    protected function generateFormRequest(string $fqcn): void
    {
        /** @var FormRequestGenerator $generator */
        $generator = resolve(
            Config::string('ts-publish.form_requests.generator_class', FormRequestGenerator::class),
            ['findable' => $fqcn],
        );

        $this->formRequestGenerators = collect([$generator]);
    }

    /**
     * Generate a broadcast event interface from its FQCN.
     *
     * @param  class-string  $fqcn  The fully qualified class name of the broadcast event.
     */
    protected function generateBroadcastEvent(string $fqcn): void
    {
        /** @var BroadcastEventGenerator $generator */
        $generator = resolve(
            Config::string('ts-publish.broadcast_events.generator_class', BroadcastEventGenerator::class),
            ['findable' => $fqcn],
        );

        $this->broadcastEventGenerators = collect([$generator]);
    }

    /**
     * The composed classes whose module the source decides: the source itself when it composes, and each scanned
     * composed class reading an override it declares, as the watcher lists its file for them.
     *
     * @param  ReflectionClass<object>  $reflection
     * @return list<class-string>
     */
    protected function composedClassesDecidedBy(ReflectionClass $reflection): array
    {
        $fqcn = $reflection->getName();
        $readers = array_keys(array_filter(
            ComposedClassTypes::scanned(),
            static fn (array $declaredBy): bool => in_array($fqcn, $declaredBy, true),
        ));

        return array_values(array_unique([...($this->validateClassType($reflection) ? [$fqcn] : []), ...$readers]));
    }

    /**
     * Generate each composed class's module from its FQCN.
     *
     * @param  list<class-string>  $classes  The fully qualified names of classes whose override composes.
     */
    protected function generateClassTypes(array $classes): void
    {
        $generatorClass = Config::string('ts-publish.class_types.generator_class', ClassTypeGenerator::class);

        /** @var Collection<int, ClassTypeGenerator> $generators */
        $generators = collect($classes)->map(static fn (string $fqcn): mixed => resolve($generatorClass, ['findable' => $fqcn]));

        $this->classTypeGenerators = $generators;
    }
}
