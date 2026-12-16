<?php

declare(strict_types=1);

namespace AbeTwoThree\LaravelTsPublish\Ast\Concerns\Resources;

use AbeTwoThree\LaravelTsPublish\Ast\Analysis\AnalysisScope;
use AbeTwoThree\LaravelTsPublish\Ast\Calls\CallArguments;
use AbeTwoThree\LaravelTsPublish\Ast\Contracts\ExpressionHandler;
use AbeTwoThree\LaravelTsPublish\Ast\Receivers\ReceiverClassResolver;
use AbeTwoThree\LaravelTsPublish\Ast\Resources\JsonApiResources;
use AbeTwoThree\LaravelTsPublish\Ast\Values\ValueResolver;
use AbeTwoThree\LaravelTsPublish\Ast\Values\ValueResult;
use AbeTwoThree\LaravelTsPublish\ModelAttributeResolver;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Resources\Json\ResourceCollection;
use PhpParser\Node\Expr;
use PhpParser\Node\Expr\MethodCall;
use PhpParser\Node\Expr\NullsafeMethodCall;
use PhpParser\Node\Expr\PropertyFetch;
use PhpParser\Node\Expr\Variable;
use PhpParser\Node\Identifier;
use ReflectionMethod;

/**
 * Laravel's guess of the API resource a model's `toResource()` builds, and of the collection a `toResourceCollection()`
 * builds, from the model its receiver holds.
 *
 * @phpstan-import-type ValueExpressionResult from ExpressionHandler
 * @phpstan-import-type RelationTypeInfo from ModelAttributeResolver
 *
 * @phpstan-type GuessedCollection = array{collection: class-string<ResourceCollection>, resource: null}|array{collection: null, resource: class-string}
 *
 * @internal
 */
trait GuessesModelResources
{
    use ResolvesResourceClasses;

    /**
     * Whether an expression is a `$this->prop` property fetch, whichever property it names.
     */
    abstract protected function isThisPropertyFetch(Expr $expr): bool;

    /**
     * Resolve a `$this->{name}` property as a relation on the scope's backing model.
     *
     * @return RelationTypeInfo
     */
    abstract protected function resolveModelRelationTypeInfo(string $name, AnalysisScope $scope): array;

    /**
     * Analyze `$model->toResource()` / `$model->toResource(SomeResource::class)`. An explicit
     * argument wins outright; otherwise the receiver's model resolves via resolveResourceForModel(). Each resource
     * is typed as JsonApiResources::instanceType() sends it.
     *
     * @return ValueExpressionResult
     */
    protected function analyzeToResourceCall(MethodCall|NullsafeMethodCall $call, AnalysisScope $scope): array
    {
        $result = ValueResult::unknown();
        $args = $this->resourceCallArguments($call, Model::class, 'toResource');
        $explicitArg = $args->named('resourceClass') ?? $args->at(0);

        if ($explicitArg !== null) {
            $explicit = resolve(ValueResolver::class)->resolveClassConstArgument($explicitArg->value);

            if ($explicit === null || ! $this->isResourceClass($explicit)) {
                return $result;
            }

            /** @var class-string $explicit */
            return [...$result, 'type' => JsonApiResources::instanceType($explicit), 'optional' => false, 'resourceFqcn' => $explicit];
        }

        $models = $this->resolveToResourceReceiverModels($call->var, $scope);

        if (count($models) > 1) {
            $resourceFqcns = [];

            foreach ($models as $model) {
                $resolved = $this->resolveResourceForModel($model);

                // All or nothing: a union missing an arm publishes a type that is wrong for that arm.
                if ($resolved === null) {
                    return $result;
                }

                $resourceFqcns[] = $resolved;
            }

            $resourceFqcns = array_values(array_unique($resourceFqcns));

            return [
                ...$result,
                'type' => implode(' | ', array_map(JsonApiResources::instanceType(...), $resourceFqcns)),
                'optional' => false,
                'embeddedResourceFqcns' => $resourceFqcns,
            ];
        }

        $modelFqcn = $models[0] ?? null;
        $resourceFqcn = $modelFqcn !== null ? $this->resolveResourceForModel($modelFqcn) : null;

        if ($resourceFqcn === null) {
            return $result;
        }

        return [...$result, 'type' => JsonApiResources::instanceType($resourceFqcn), 'optional' => false, 'resourceFqcn' => $resourceFqcn];
    }

    /**
     * The call's arguments mapped against Laravel's own toResource()/toResourceCollection() signature. On a
     * Laravel release without the method only positions are known, which the `?? at(0)` fallback reads.
     *
     * @param  class-string  $class
     */
    protected function resourceCallArguments(MethodCall|NullsafeMethodCall $call, string $class, string $method): CallArguments
    {
        if (method_exists($class, $method)) {
            return CallArguments::for($call, new ReflectionMethod($class, $method));
        }

        return CallArguments::fromNames($call->isFirstClassCallable() ? [] : $call->getArgs(), []);
    }

    /**
     * Resolve the model class backing a toResource()/toResourceCollection() receiver: a whenLoaded closure parameter
     * (ConditionalMethodHandler::analyzeWhenLoaded()'s bindings) or `$this->relation` accessed directly. Past the write
     * that ended a parameter's binding, or under a narrowing, the receiver resolver reads what the variable holds.
     *
     * @return class-string<Model>|null
     */
    protected function resolveToResourceReceiverModel(Expr $receiver, AnalysisScope $scope): ?string
    {
        if ($receiver instanceof Variable) {
            $receivers = resolve(ReceiverClassResolver::class);

            return $receivers->boundModel($receiver, $scope) ?? $receivers->boundElementModel($receiver, $scope);
        }

        if ($receiver instanceof PropertyFetch && $this->isThisPropertyFetch($receiver) && $receiver->name instanceof Identifier) {
            return $this->resolveModelRelationTypeInfo($receiver->name->toString(), $scope)['modelFqcn'];
        }

        return null;
    }

    /**
     * Every model a toResource() receiver may hold: the single-model bindings first, then the receiver resolver.
     *
     * @return list<class-string<Model>>
     */
    private function resolveToResourceReceiverModels(Expr $receiver, AnalysisScope $scope): array
    {
        $single = $this->resolveToResourceReceiverModel($receiver, $scope);

        return $single !== null ? [$single] : (resolve(ReceiverClassResolver::class)->resolve($receiver, $scope)?->models() ?? []);
    }
}
