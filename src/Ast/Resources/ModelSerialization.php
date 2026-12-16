<?php

declare(strict_types=1);

namespace AbeTwoThree\LaravelTsPublish\Ast\Resources;

use AbeTwoThree\LaravelTsPublish\Ast\Analysis\AnalysisScope;
use AbeTwoThree\LaravelTsPublish\Ast\Analysis\MethodAnalysis;
use AbeTwoThree\LaravelTsPublish\Ast\Calls\CallArguments;
use AbeTwoThree\LaravelTsPublish\Ast\Concerns\Resources\ResolvesResourceClasses;
use AbeTwoThree\LaravelTsPublish\Ast\Enums\EnumWrapSpelling;
use AbeTwoThree\LaravelTsPublish\Ast\Values\ReflectedTypeAcceptor;
use AbeTwoThree\LaravelTsPublish\Ast\Values\ValueResult;
use AbeTwoThree\LaravelTsPublish\Attributes\TsModelAttributes;
use AbeTwoThree\LaravelTsPublish\Attributes\TsModelRelationships;
use AbeTwoThree\LaravelTsPublish\Cache\PublishedResourceRegistry;
use AbeTwoThree\LaravelTsPublish\Facades\TsTypeString;
use AbeTwoThree\LaravelTsPublish\ModelAttributeResolver;
use AbeTwoThree\LaravelTsPublish\RelationMap;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Resources\Json\JsonResource;
use InvalidArgumentException;
use PhpParser\Node\Expr;
use PhpParser\Node\Expr\Array_;
use PhpParser\Node\Expr\ConstFetch;
use PhpParser\Node\Expr\MethodCall;
use PhpParser\Node\Expr\Variable;
use PhpParser\Node\Scalar\String_;
use ReflectionMethod;

/** @internal */
final class ModelSerialization
{
    use ResolvesResourceClasses;

    /**
     * Find the canonical resource identity for a model.
     *
     * @param  class-string<Model>  $model
     * @return class-string|null
     */
    public function resourceForModel(string $model): ?string
    {
        return $this->resolveResourceForModel($model);
    }

    /**
     * Decide whether a model needs its own fallback payload.
     *
     * @param  class-string<Model>  $model
     */
    public function usesDefaultResource(string $model): bool
    {
        if (ModelResourceTypes::serializer($model) === null || $this->resolveUseResourceAttribute($model) !== null) {
            return false;
        }

        foreach ($this->guessResourceNames($model) as $candidate) {
            if ($this->isResourceClass($candidate)) {
                return false;
            }
        }

        return true;
    }

    /** Read an annotated helper's promised fields without executing its body. */
    public function analyze(ReflectionMethod $method, ?Expr $call, AnalysisScope $scope): ?MethodAnalysis
    {
        $attributes = $method->getAttributes(TsModelAttributes::class);
        $relationships = $method->getAttributes(TsModelRelationships::class);

        if (($attributes === [] && $relationships === []) || $scope->modelClass === null) {
            return null;
        }

        $contract = ($attributes[0] ?? $relationships[0])->newInstance();
        $keys = $this->selection($method, $call, $contract->only, $scope);
        $excluded = $this->selection($method, $call, $contract->except, $scope);

        $resolver = resolve(ModelAttributeResolver::class);
        $analysis = new MethodAnalysis;
        $instance = $resolver->getInstance($scope->modelClass);

        if ($contract instanceof TsModelAttributes) {
            $appended = $this->selection($method, $call, $contract->append, $scope);

            if (is_array($keys) && ((is_array($appended) && $appended !== []) || (is_array($excluded) && $excluded !== []))) {
                throw new InvalidArgumentException('only cannot be combined with append or except.');
            }

            $defaults = $resolver->serializedAttributeNames($scope->modelClass);
            $extra = [...(is_array($keys) ? $keys : []), ...(is_array($appended) ? $appended : [])];

            if ($keys === false || $appended === false) {
                foreach ($resolver->getAttributes($scope->modelClass) ?? [] as $attribute) {
                    $extra[] = $attribute['name'];
                }
            }

            foreach ($resolver->serializedAttributeNames($scope->modelClass, $extra) as $name) {
                if ((is_array($keys) && ! in_array($name, $keys, true))
                    || (is_array($excluded) && in_array($name, $excluded, true))) {
                    continue;
                }

                $enum = $resolver->resolveAttributeClass($scope->modelClass, $name);
                $wrapEnum = $contract->wrapEnums && $enum !== null && enum_exists($enum);
                $value = resolve(ReflectedTypeAcceptor::class)->accept(
                    $wrapEnum
                        ? $resolver->resolveAttributeValue($scope->modelClass, $name, $scope->carriesImports)
                        : $resolver->resolveAttribute($scope->modelClass, $name, $scope->carriesImports),
                ) ?? ValueResult::unknown();

                if ($wrapEnum) {
                    $nullable = TsTypeString::hasNullArm($value['type']);

                    if (EnumWrapSpelling::enabled()) {
                        $value['type'] = EnumWrapSpelling::ofEnum($enum).($nullable ? ' | null' : '');
                    }

                    unset($value['directEnumFqcn'], $value['embeddedEnumFqcns']);
                    $value['wrappedEnumFqcns'] = [$enum];
                    $value[EnumWrapSpelling::enabled() ? 'embeddedEnumResourceFqcns' : 'embeddedEnumFqcns'] = [$enum];
                }

                $value['optional'] = $keys === false || $excluded === false
                    || ($appended === false && ! in_array($name, $defaults, true));
                $analysis->addProperty($name, $value);
            }

            return $analysis;
        }

        foreach ($resolver->getRelations($scope->modelClass) ?? [] as $relation) {
            $name = $relation['name'];
            $key = $instance === null ? null : $resolver->sentRelationKey($instance, $name);

            if ($key === null
                || (is_array($keys) && ! in_array($name, $keys, true))
                || (is_array($excluded) && in_array($name, $excluded, true))) {
                continue;
            }

            $info = $resolver->resolveRelation($scope->modelClass, $name);
            $models = $info['morphFqcns'] !== [] ? $info['morphFqcns'] : array_filter([$info['modelFqcn']]);
            $resources = [];

            foreach ($models as $model) {
                if (! is_a($model, Model::class, true)) {
                    $resources = [];
                    break;
                }

                $resource = $this->resolveResourceForModel($model);

                if ($resource === null) {
                    $resources = [];
                    break;
                }

                $resources[] = $resource;
            }

            $type = $resources === [] ? 'unknown' : implode(' | ', array_map(JsonApiResources::instanceType(...), $resources));

            if (RelationMap::isToMany($relation['type'], $relation['class'])) {
                $type = '('.$type.' | null)[]';
            }

            $analysis->addProperty($key, [
                'type' => TsTypeString::orNull($type),
                'optional' => $contract->loadedOnly || $keys === false || $excluded === false,
                'embeddedResourceFqcns' => array_values(array_unique($resources)),
            ]);
        }

        return $analysis;
    }

    /** Recognize Laravel resource classes. */
    protected function isResourceClass(string $fqcn): bool
    {
        return is_a($fqcn, JsonResource::class, true);
    }

    /** Only reference resource classes the run publishes. */
    protected function isPublishedResourceClass(string $fqcn): bool
    {
        return $this->isResourceClass($fqcn) && PublishedResourceRegistry::isPublished($fqcn);
    }

    /**
     * Bind a helper's selector parameter to a known selection or an unknown one.
     *
     * @return list<string>|false|null
     */
    private function selection(ReflectionMethod $method, ?Expr $call, ?string $parameter, AnalysisScope $scope): array|false|null
    {
        if ($parameter === null || ! $call instanceof MethodCall) {
            return null;
        }

        $arguments = CallArguments::for($call, $method);
        $value = $arguments->named($parameter)?->value;

        if ($arguments->unexpanded() !== []) {
            return false;
        }

        if ($value === null) {
            foreach ($method->getParameters() as $declared) {
                if ($declared->getName() !== $parameter) {
                    continue;
                }

                $default = $declared->isDefaultValueAvailable() ? $declared->getDefaultValue() : null;

                if ($default === null) {
                    return null;
                }

                if (! is_array($default)) {
                    return false;
                }

                $keys = [];

                foreach ($default as $name) {
                    if (! is_string($name)) {
                        return false;
                    }

                    $keys[] = $name;
                }

                return $keys;
            }

            throw new InvalidArgumentException("The serialization selector {$parameter} is not a parameter of {$method->getName()}.");
        }

        return $this->selectionValue($value, $scope);
    }

    /**
     * Read literal selections through stable local bindings.
     *
     * @return list<string>|false|null
     */
    private function selectionValue(Expr $value, AnalysisScope $scope): array|false|null
    {
        if ($value instanceof ConstFetch && $value->name->toLowerString() === 'null') {
            return null;
        }

        if ($value instanceof Variable && is_string($value->name)) {
            $bound = $scope->soleWriteSeenBy($value);

            if ($bound === null || $scope->resolvesBinding($value->name, $bound)) {
                return false;
            }

            return $scope->resolvingBinding($value->name, $bound, fn (): array|false|null => $this->selectionValue($bound, $scope));
        }

        if (! $value instanceof Array_) {
            return false;
        }

        $keys = [];

        foreach ($value->items as $item) {
            if ($item->unpack || ! $item->value instanceof String_) {
                return false;
            }

            $keys[] = $item->value->value;
        }

        return $keys;
    }
}
