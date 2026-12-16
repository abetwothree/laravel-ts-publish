<?php

declare(strict_types=1);

namespace AbeTwoThree\LaravelTsPublish\Ast\Concerns\Resources;

use AbeTwoThree\LaravelTsPublish\Ast\Analysis\AnalysisMemo;
use AbeTwoThree\LaravelTsPublish\Ast\Resources\ModelResourceTypes;
use AbeTwoThree\LaravelTsPublish\Cache\PublishedResourceRegistry;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Resources\Json\ResourceCollection;
use Illuminate\Support\Str;
use ReflectionClass;

/**
 * @phpstan-type GuessedCollection = array{collection: class-string<ResourceCollection>, resource: null}|array{collection: null, resource: class-string}
 */
trait ResolvesResourceClasses
{
    abstract protected function isResourceClass(string $fqcn): bool;

    abstract protected function isPublishedResourceClass(string $fqcn): bool;

    /**
     * Resolve explicit, conventional, then opted-in default model resources.
     *
     * @param  class-string<Model>  $modelFqcn
     * @return class-string|null
     */
    protected function resolveResourceForModel(string $modelFqcn): ?string
    {
        return resolve(AnalysisMemo::class)->rememberFact('model-resource:'.$modelFqcn, function () use ($modelFqcn): ?string {
            $fromAttribute = $this->resolveUseResourceAttribute($modelFqcn);

            if ($fromAttribute !== null) {
                return ModelResourceTypes::serializer($modelFqcn) === null || PublishedResourceRegistry::isPublished($fromAttribute)
                    ? $fromAttribute
                    : null;
            }

            foreach ($this->guessResourceNames($modelFqcn) as $candidate) {
                if ($this->isPublishedResourceClass($candidate)) {
                    return $candidate;
                }

                if (ModelResourceTypes::serializer($modelFqcn) !== null && $this->isResourceClass($candidate)) {
                    return null;
                }
            }

            return ModelResourceTypes::serializer($modelFqcn) !== null && PublishedResourceRegistry::isPublished($modelFqcn)
                ? $modelFqcn
                : null;
        });
    }

    /**
     * Resolve the collection or element resource a model's collection uses.
     *
     * @param  class-string<Model>  $modelFqcn
     * @return GuessedCollection|null
     */
    protected function resolveResourceCollectionForModel(string $modelFqcn): ?array
    {
        return resolve(AnalysisMemo::class)->rememberFact(
            'model-resource-collection:'.$modelFqcn,
            fn (): ?array => $this->guessResourceCollectionForModel($modelFqcn),
        );
    }

    /**
     * Read a model's resource association.
     *
     * @param  class-string<Model>  $modelFqcn
     * @return class-string|null
     */
    private function resolveUseResourceAttribute(string $modelFqcn): ?string
    {
        $resource = $this->resourceAttribute($modelFqcn, 'Illuminate\Database\Eloquent\Attributes\UseResource');

        return $resource !== null && $this->isResourceClass($resource) ? $resource : null;
    }

    /**
     * List Laravel's resource naming candidates in precedence order.
     *
     * @param  class-string<Model>  $modelFqcn
     * @return list<class-string>
     */
    private function guessResourceNames(string $modelFqcn): array
    {
        if (! str_contains($modelFqcn, '\\Models\\')) {
            return [];
        }

        $basename = class_basename($modelFqcn);
        $relativeNamespace = Str::after($modelFqcn, '\\Models\\');
        $relativeNamespace = str_contains($relativeNamespace, '\\')
            ? Str::beforeLast($relativeNamespace, '\\'.$basename)
            : '';
        $potentialResource = sprintf(
            '%s\\Http\\Resources\\%s%s',
            Str::before($modelFqcn, '\\Models'),
            $relativeNamespace !== '' ? $relativeNamespace.'\\' : '',
            $basename,
        );

        /** @var list<class-string> */
        return [$potentialResource.'Resource', $potentialResource];
    }

    /**
     * Follow Laravel's collection association and naming precedence.
     *
     * @param  class-string<Model>  $modelFqcn
     * @return GuessedCollection|null
     */
    private function guessResourceCollectionForModel(string $modelFqcn): ?array
    {
        $collection = $this->resourceAttribute($modelFqcn, 'Illuminate\Database\Eloquent\Attributes\UseResourceCollection');

        if ($collection !== null && is_a($collection, ResourceCollection::class, true)) {
            return ['collection' => $collection, 'resource' => null];
        }

        $resource = $this->resolveUseResourceAttribute($modelFqcn);

        if ($resource !== null) {
            return ['collection' => null, 'resource' => $resource];
        }

        $candidates = $this->guessResourceNames($modelFqcn);

        foreach ($candidates as $candidate) {
            $collection = $candidate.'Collection';

            if (class_exists($collection)
                && is_a($collection, ResourceCollection::class, true)
                && PublishedResourceRegistry::isPublished($collection)) {
                return ['collection' => $collection, 'resource' => null];
            }
        }

        foreach ($candidates as $candidate) {
            if ($this->isPublishedResourceClass($candidate)) {
                return ['collection' => null, 'resource' => $candidate];
            }

            if (ModelResourceTypes::serializer($modelFqcn) !== null && $this->isResourceClass($candidate)) {
                return null;
            }
        }

        return ModelResourceTypes::serializer($modelFqcn) !== null && PublishedResourceRegistry::isPublished($modelFqcn)
            ? ['collection' => null, 'resource' => $modelFqcn]
            : null;
    }

    /**
     * Read resource attributes, inheriting nearest declarations for opted-in default models.
     *
     * @param  class-string<Model>  $model
     * @return class-string|null
     */
    private function resourceAttribute(string $model, string $attribute): ?string
    {
        if (! class_exists($attribute)) {
            return null;
        }

        $reflection = new ReflectionClass($model);

        do {
            $attributes = $reflection->getAttributes($attribute);

            if ($attributes !== []) {
                $association = $attributes[0]->newInstance();

                if (! property_exists($association, 'class')) {
                    return null;
                }

                $class = $association->class;

                return is_string($class) && class_exists($class) ? $class : null;
            }

            if (ModelResourceTypes::serializer($model) === null) {
                break;
            }
        } while ($reflection = $reflection->getParentClass());

        return null;
    }
}
