<?php

declare(strict_types=1);

namespace AbeTwoThree\LaravelTsPublish\Ast\Resources;

use AbeTwoThree\LaravelTsPublish\Ast\Analysis\AnalysisMemo;
use AbeTwoThree\LaravelTsPublish\Attributes\TsDefaultResource;
use AbeTwoThree\LaravelTsPublish\Cache\DependencyRecorder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Http\Resources\Json\ResourceCollection;
use InvalidArgumentException;
use ReflectionClass;

/** @internal */
final class ModelResourceTypes
{
    /**
     * Find the nearest shared serializer declaration.
     *
     * @return class-string<JsonResource>|null
     */
    public static function serializer(string $model): ?string
    {
        return resolve(AnalysisMemo::class)->rememberFact('default-resource:'.$model, function () use ($model): ?string {
            if (! is_a($model, Model::class, true)) {
                return null;
            }

            DependencyRecorder::recordClass($model);
            $declaration = self::declaration(new ReflectionClass($model));

            if ($declaration === null) {
                return null;
            }

            $resource = $declaration->resource;

            if (! is_a($resource, JsonResource::class, true)) {
                throw new InvalidArgumentException("The default resource for {$model} must extend JsonResource.");
            }

            if (is_a($resource, ResourceCollection::class, true) || JsonApiResources::is($resource)) {
                throw new InvalidArgumentException("The default resource for {$model} must be an ordinary model resource.");
            }

            DependencyRecorder::recordClass($resource);

            return $resource;
        });
    }

    /** Name the payload's virtual resource namespace without creating a PHP class. */
    public static function identity(string $model): string
    {
        if (str_contains($model, '\\Models\\')) {
            return str_replace('\\Models\\', '\\Http\\Resources\\', $model).'Resource';
        }

        $namespace = str_contains($model, '\\') ? substr($model, 0, (int) strrpos($model, '\\')) : '';

        return ($namespace === '' ? '' : $namespace.'\\').'Resources\\'.class_basename($model).'Resource';
    }

    /**
     * Identify a payload's backing model.
     *
     * @return class-string<Model>|null
     */
    public static function model(string $class): ?string
    {
        return is_a($class, Model::class, true) ? $class : null;
    }

    /** Keep raw-model imports distinct from payload imports for the same model. */
    public static function importedIdentity(string $fqcn, string $name): string
    {
        return self::serializer($fqcn) !== null && $name === class_basename($fqcn).'Resource'
            ? self::identity($fqcn)
            : $fqcn;
    }

    /**
     * Prefer explicit class declarations over trait defaults, nearest model first.
     *
     * @template T of object
     *
     * @param  ReflectionClass<T>  $model
     */
    private static function declaration(ReflectionClass $model): ?TsDefaultResource
    {
        $hierarchy = [];

        do {
            $hierarchy[] = $model;
            $attributes = $model->getAttributes(TsDefaultResource::class);

            if ($attributes !== []) {
                return $attributes[0]->newInstance();
            }
        } while ($model = $model->getParentClass());

        foreach ($hierarchy as $owner) {
            $defaults = self::traitDefaults($owner);
            $resources = array_unique(array_map(static fn (TsDefaultResource $default): string => $default->resource, $defaults));

            if (count($resources) > 1) {
                throw new InvalidArgumentException("Conflicting default resources for {$owner->getName()}: ".implode(', ', $resources).'. Declare TsDefaultResource on the model.');
            }

            if ($defaults !== []) {
                return $defaults[0];
            }
        }

        return null;
    }

    /**
     * Read composed traits without overriding a trait's own declaration.
     *
     * @template T of object
     *
     * @param  ReflectionClass<T>  $owner
     * @return list<TsDefaultResource>
     */
    private static function traitDefaults(ReflectionClass $owner): array
    {
        $defaults = [];

        foreach ($owner->getTraits() as $trait) {
            $attributes = $trait->getAttributes(TsDefaultResource::class);

            if ($attributes !== []) {
                $defaults[] = $attributes[0]->newInstance();
            } else {
                array_push($defaults, ...self::traitDefaults($trait));
            }
        }

        return $defaults;
    }
}
