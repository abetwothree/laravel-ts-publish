<?php

declare(strict_types=1);

namespace AbeTwoThree\LaravelTsPublish\Ast\Handlers\Calls;

use AbeTwoThree\LaravelTsPublish\Ast\Analysis\AnalysisScope;
use AbeTwoThree\LaravelTsPublish\Ast\Analysis\DeclaredArms;
use AbeTwoThree\LaravelTsPublish\Ast\Analysis\RuntimeClass;
use AbeTwoThree\LaravelTsPublish\Ast\Calls\CallArguments;
use AbeTwoThree\LaravelTsPublish\Ast\Calls\CallSite;
use AbeTwoThree\LaravelTsPublish\Ast\Concerns\InspectsAstNodes;
use AbeTwoThree\LaravelTsPublish\Ast\Concerns\ResolvesAuthHelperCalls;
use AbeTwoThree\LaravelTsPublish\Ast\Concerns\Resources\InspectsResourceCalls;
use AbeTwoThree\LaravelTsPublish\Ast\Concerns\Resources\ReadsNullablePayloads;
use AbeTwoThree\LaravelTsPublish\Ast\Contracts\ExpressionEngine;
use AbeTwoThree\LaravelTsPublish\Ast\Contracts\ExpressionHandler;
use AbeTwoThree\LaravelTsPublish\Ast\Enums\EnumWrapPayload;
use AbeTwoThree\LaravelTsPublish\Ast\Members\FrameworkClasses;
use AbeTwoThree\LaravelTsPublish\Ast\Members\MethodReturnTypeResolver;
use AbeTwoThree\LaravelTsPublish\Ast\Members\SubjectMethodTypeResolver;
use AbeTwoThree\LaravelTsPublish\Ast\Receivers\DeclaredClasses;
use AbeTwoThree\LaravelTsPublish\Ast\Receivers\ReceiverClassResolver;
use AbeTwoThree\LaravelTsPublish\Ast\Resources\JsonApiResources;
use AbeTwoThree\LaravelTsPublish\Ast\Resources\ResolvedResourceBody;
use AbeTwoThree\LaravelTsPublish\Ast\Resources\ResourceCollectionBody;
use AbeTwoThree\LaravelTsPublish\Ast\Resources\ResourceCollections;
use AbeTwoThree\LaravelTsPublish\Ast\Values\InlineObjectResult;
use AbeTwoThree\LaravelTsPublish\Ast\Values\KeptKeys;
use AbeTwoThree\LaravelTsPublish\Ast\Values\ObjectMembers;
use AbeTwoThree\LaravelTsPublish\Ast\Values\ValueResolver;
use AbeTwoThree\LaravelTsPublish\Ast\Values\ValueResult;
use AbeTwoThree\LaravelTsPublish\Cache\DependencyRecorder;
use AbeTwoThree\LaravelTsPublish\Facades\LaravelTsPublish;
use AbeTwoThree\LaravelTsPublish\Facades\TsNaming;
use AbeTwoThree\LaravelTsPublish\Facades\TsTypeString;
use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Http\Resources\Json\ResourceCollection;
use Illuminate\Support\Arr;
use PhpParser\Node\Expr;
use PhpParser\Node\Expr\MethodCall;
use PhpParser\Node\Expr\New_;
use PhpParser\Node\Expr\StaticCall;
use PhpParser\Node\Expr\Variable;
use PhpParser\Node\Identifier;
use PhpParser\Node\Name;
use ReflectionClass;
use ReflectionMethod;
use ReflectionNamedType;

/**
 * Static calls: `EnumResource::make()`/`::collection()`, `SomeResource::make()`/`::collection()`, a chain onto a
 * resource-resolving receiver, the `$this::`-style shapes, an enum's `cases()` and any other return. Its guard order is
 * load-bearing; it declines a `$this::` method nothing declares and a class expression it cannot name.
 *
 * @phpstan-import-type ValueExpressionResult from ExpressionHandler
 *
 * @internal
 */
final class StaticCallHandler implements ExpressionHandler
{
    use InspectsAstNodes;
    use InspectsResourceCalls;
    use ReadsNullablePayloads;
    use ResolvesAuthHelperCalls;

    /** @return list<class-string<Expr>> */
    public function nodeClasses(): array
    {
        return [StaticCall::class, MethodCall::class];
    }

    /** @return ValueExpressionResult|null */
    public function resolve(Expr $expr, AnalysisScope $scope, ExpressionEngine $engine): ?array
    {
        // SomeResource::collection(...)->resolve() — strip the trailing ->resolve() and delegate. resolve() runs the
        // resource's own toArray(), so a null payload never makes it null.
        if ($expr instanceof MethodCall
            && $expr->name instanceof Identifier
            && $expr->name->toString() === 'resolve'
            && $expr->var instanceof StaticCall
        ) {
            $resolved = $this->analyzeStaticCall($expr->var, $scope, $engine);

            return isset($resolved['resourceFqcn'])
                ? $this->sentResolvedBody([...$resolved, 'type' => TsTypeString::withoutNullArm($resolved['type'])], $engine)
                : $resolved;
        }

        // new SomeResource(...)->resolve() — resolve() is Laravel's serializer, not the resource's own
        // method, so strip it and keep the constructed receiver's type. Must precede the fluent arm
        // below, which would otherwise see this shape first and decline a foreign resource's resolve().
        if ($expr instanceof MethodCall
            && $expr->name instanceof Identifier
            && $expr->name->toString() === 'resolve'
            && $expr->var instanceof New_
        ) {
            $receiver = $engine->resolve($expr->var);

            if (isset($receiver['resourceFqcn'])) {
                return $this->sentResolvedBody($this->resolvedBody($expr->var, $receiver, $receiver['resourceFqcn'], $scope), $engine);
            }
        }

        // A fluent method chained onto a resource-resolving receiver — `new self($x)->foo()`,
        // `SomeResource::make($x)->foo()`, or a chain of such calls — keeps the receiver's type
        // when the method's own declared return type hands the same instance back.
        if ($expr instanceof MethodCall
            && $expr->name instanceof Identifier
            && ($expr->var instanceof New_ || $expr->var instanceof StaticCall || $expr->var instanceof MethodCall)
        ) {
            $selfReturning = $this->analyzeSelfReturningResourceMethodCall($expr, $scope, $engine);

            if ($selfReturning !== null) {
                return $selfReturning;
            }
        }

        // `$this::staticMethod()` — the resource itself is the receiver.
        if ($expr instanceof StaticCall
            && $expr->class instanceof Variable
            && $expr->class->name === 'this'
            && $expr->name instanceof Identifier
        ) {
            $site = new CallSite($expr, $scope, $engine);
            // `$this::` always binds, to the runtime class.
            $reached = $scope->runtime->class;

            return resolve(SubjectMethodTypeResolver::class)->resolve($scope, $expr->name->toString(), $site, $reached);
        }

        // `$this->resource::staticMethod()`. Any other `$this->prop::m()` is ReceiverMethodCallHandler's.
        if ($expr instanceof StaticCall
            && $expr->class instanceof Expr
            && $this->isProxyFetch($expr->class, $scope)
            && $expr->name instanceof Identifier
        ) {
            return $this->analyzeStaticMethodOnResource($expr, $expr->name->toString(), $scope, $engine);
        }

        // `Auth::user()`/`Auth::id()`. Must precede the general StaticCall arm below, whose reflection
        // fallback sees a facade with no such real method and floors the value at unknown.
        if ($expr instanceof StaticCall
            && $expr->class instanceof Name
            && $expr->class->getLast() === 'Auth'
            && $expr->name instanceof Identifier
            && ! $expr->isFirstClassCallable()
        ) {
            $auth = $this->authMethodResult($expr->name->toString());

            if ($auth !== null) {
                return $auth;
            }
        }

        // A value read of `parent::toArray()` over a parent that sends the collected list is that list.
        if ($expr instanceof StaticCall && $this->readsParentCollectedList($expr, $scope)) {
            return ResourceCollections::listValue($scope->collectedElement, ! $scope->reindexesNumericKeys);
        }

        // EnumResource::make($this->prop) or SomeResource::make/collection(); a `$expr::m()` it cannot name declines.
        if ($expr instanceof StaticCall) {
            return $this->resolveStaticCallClassName($expr) === null ? null : $this->analyzeStaticCall($expr, $scope, $engine);
        }

        return null;
    }

    /**
     * Whether a call is `parent::toArray()` over a parent whose toArray() sends the collected list; a value read of any
     * other `parent::` call is not read as that list.
     */
    private function readsParentCollectedList(StaticCall $call, AnalysisScope $scope): bool
    {
        return $this->isParentCallTo($call, 'toArray')
            && resolve(ResourceCollectionBody::class)->parentCallSendsCollectedList('toArray', $scope->declaringClass);
    }

    /**
     * Analyze a static method call like EnumResource::make() or SomeResource::make/collection().
     *
     * @return ValueExpressionResult|null null where the subject's `__call()` answers the call and types nothing, so
     *                                    ReceiverMethodCallHandler reads it as it reads `$this->m()`
     */
    private function analyzeStaticCall(StaticCall $call, AnalysisScope $scope, ExpressionEngine $engine): ?array
    {
        $result = ValueResult::unknown();
        $className = $this->resolveStaticCallClassName($call);
        $methodName = $call->name instanceof Identifier ? $call->name->toString() : null;

        if ($className === null || $methodName === null) {
            return $result; // @codeCoverageIgnore
        }

        // `self`, `static` and `parent` read as the class they name in the body, so those are ClassName::*() calls.
        if ($call->class instanceof Name) {
            $className = $this->scopeClassName($call->class, $scope);
        }

        $built = $this->builtClass($call, $className, $methodName, $scope);

        if ($built === $className && $this->callsFrameworkParent($call, $className, $methodName)) {
            return $result;
        }

        // In an instance method PHP sends a static-syntax call to a method the subject lacks to `__call()`; a named
        // class it admits is the subject's own name.
        if (resolve(ReceiverClassResolver::class)->sendsToSubjectCall($call, $scope)) {
            $reached = $scope->staticCallClass($call) ?? $scope->subjectReflection;

            return resolve(SubjectMethodTypeResolver::class)
                ->resolve($scope, $methodName, new CallSite($call, $scope, $engine), $reached);
        }

        // EnumResource::make($this->prop)
        if ($this->isEnumResourceClass($built) && $methodName === 'make') {
            return $this->analyzeEnumResourceMake($call, $built, $scope, $engine);
        }

        // EnumResource::collection($this->prop) — must precede the generic isResourceClass()
        // checks below: EnumResource extends JsonResource, so those would match it too and
        // yield the unsuffixed 'EnumResource[]' instead of resolving the wrapped enum.
        if ($this->isEnumResourceClass($built) && $methodName === 'collection') {
            return $this->analyzeEnumResourceCollection($call, $built, $scope, $engine);
        }

        // SomeCollection::make() builds the collection a key nests, so it must precede the generic make() arm below;
        // SomeCollection::collection() is JsonResource::collection(), a list of collections that arm spells.
        if (is_a($built, ResourceCollection::class, true) && $methodName === 'make') {
            $nested = resolve(ResourceCollectionBody::class)->nestedValue($built);

            if ($nested !== null) {
                return [...$nested, 'optional' => $this->hasConditionalArgument($call, $built, $scope)];
            }
        }

        // SomeResource::make($this->prop) — nested resource
        if ($this->isResourceClass($built) && $methodName === 'make') {
            /** @var class-string $built */
            $type = $this->resourceWrapType($call, $built, $scope, $engine);
            $optional = $this->hasConditionalArgument($call, $built, $scope);

            return [
                ...$result,
                'type' => $type,
                'optional' => $optional,
                ...($type === 'null' ? [] : ['resourceFqcn' => $built]),
            ];
        }

        // SomeResource::collection(...) — array or keyed record of nested resource
        if ($this->isResourceClass($built) && $methodName === 'collection') {
            $resourceName = TsNaming::resourceTypeName($built);
            $optional = $this->hasConditionalArgument($call, $built, $scope);

            /** @var class-string $built */
            return [
                ...$result,
                'type' => ResourceCollections::listType($resourceName, new ReflectionClass($built)),
                'optional' => $optional,
                'resourceFqcn' => $built,
            ];
        }

        $cases = $this->enumCasesResult($className, $call, $scope);

        if ($cases !== null) {
            return $cases;
        }

        // Any other existing class — its declared return type, else the shape its literal body spells.
        // Accepted only when it cannot break generated imports; see MethodReturnTypeResolver::resolve().
        if (class_exists($className)) {
            $site = new CallSite($call, $scope, $engine);
            // A static method called through a class's name binds `static` to that class; an instance method runs on
            // `$this` wherever the object is one, which may be a further subclass.
            $static = method_exists($className, $methodName)
                && new ReflectionMethod($className, $methodName)->isStatic();
            $runtime = match (true) {
                $scope->forwardsRuntimeClass($call, $className, $methodName) => $scope->runtime,
                $static => RuntimeClass::known(new ReflectionClass($className)),
                default => RuntimeClass::held($className),
            };

            $returned = resolve(MethodReturnTypeResolver::class)->resolve($className, $methodName, $site, runtime: $runtime)
                ?? $result;

            return KeptKeys::of($returned, $call, $this->arrKeptKeys($call, $className, $methodName));
        }

        return $result;
    }

    /**
     * The array whose keys bound what `Arr::only()` hands back, or `Arr::except()` of keys a dot reaches into none of,
     * each value as it was; null for any other call.
     */
    private function arrKeptKeys(StaticCall $call, string $className, string $methodName): ?Expr
    {
        if (! in_array($methodName, ['only', 'except'], true) || ! method_exists($className, $methodName)
            || new ReflectionMethod($className, $methodName)->getDeclaringClass()->getName() !== Arr::class) {
            return null;
        }

        $arguments = CallArguments::for($call, new ReflectionMethod(Arr::class, $methodName));
        $keys = $arguments->named('keys')?->value;

        return $arguments->hasUnpack() || $keys === null || ($methodName === 'except' && ! KeptKeys::topLevel($keys))
            ? null
            : $arguments->named('array')?->value;
    }

    /**
     * `E::cases()` as the list its cases encode as: each case as its enum, or in the body fallback as the literal it
     * sends; null for any other call, or for cases json_encode() cannot write as literals, a pure enum's.
     *
     * @return ValueExpressionResult|null
     */
    private function enumCasesResult(string $className, StaticCall $call, AnalysisScope $scope): ?array
    {
        if (! enum_exists($className)
            || ! $call->name instanceof Identifier
            || $call->name->toLowerString() !== 'cases'
            || $call->args !== []
        ) {
            return null;
        }

        DependencyRecorder::recordClass($className);

        return resolve(ValueResolver::class)->resolveConstantValue($className::cases(), $scope->casesAsLiterals);
    }

    /**
     * Whether a `parent::` call reaches a method Laravel declares, whose body serves the runtime class, as make()'s
     * `new static` does: the analyzer reads the ones it knows, such as parent::toArray(), and leaves the rest unknown.
     */
    private function callsFrameworkParent(StaticCall $call, string $className, string $methodName): bool
    {
        return $call->class instanceof Name
            && $call->class->toLowerString() === 'parent'
            && method_exists($className, $methodName)
            && FrameworkClasses::is(new ReflectionMethod($className, $methodName)->getDeclaringClass()->getName());
    }

    /**
     * The class a static call to make() or collection() builds: JsonResource's own builds `new static`, the runtime
     * class wherever the call forwards it, as `self::` and `parent::` do; any other call builds the class it names.
     */
    private function builtClass(StaticCall $call, string $className, string $methodName, AnalysisScope $scope): string
    {
        return in_array($methodName, ['make', 'collection'], true)
            && method_exists($className, $methodName)
            && new ReflectionMethod($className, $methodName)->getDeclaringClass()->getName() === JsonResource::class
            && $scope->forwardsRuntimeClass($call, $className, $methodName)
                ? $scope->runtime->class->getName()
                : $className;
    }

    /**
     * Resolve a fluent method chained onto a receiver that itself resolves to a resource — e.g.
     * `new self($x)->foo()`, `SomeResource::make($x)->foo()`, or a chain of such calls. The
     * receiver's own resolved result is returned unchanged when the method preserves it; otherwise
     * the method's own body is resolved, and an unreflectable receiver yields null to degrade.
     *
     * @return ValueExpressionResult|null
     */
    private function analyzeSelfReturningResourceMethodCall(MethodCall $expr, AnalysisScope $scope, ExpressionEngine $engine): ?array
    {
        if (! $expr->name instanceof Identifier) {
            return null; // @codeCoverageIgnore
        }

        $receiverResult = $engine->resolve($expr->var);
        $resourceFqcn = $receiverResult['resourceFqcn'] ?? null;

        // A collection receiver (e.g. ::collection()) resolves to an AnonymousResourceCollection
        // instance, not a $resourceFqcn instance — reflecting the method below would validate
        // against the wrong receiver, so exclude it rather than misfire on e.g. ->additional().
        if ($resourceFqcn === null || ! $this->holdsOneResource($expr->var, $receiverResult['type'], $resourceFqcn, $scope)) {
            return null;
        }

        $methodName = $expr->name->toString();

        if (! method_exists($resourceFqcn, $methodName)) {
            return null;
        }

        $receiver = new ReflectionClass($resourceFqcn);
        $method = AnalysisScope::memberClassOf($scope->declaringClass, $receiver, $methodName, true)
            ->getMethod($methodName);

        // Not self-returning: the expression is the method's payload, not the resource. Resolving it needs the
        // receiver's own analyzer, so only the subject, the runtime class or the declaring class is in scope — a
        // foreign resource class returns null and keeps the `unknown` floor rather than claiming its keys.
        if (! $this->methodPreservesReceiverType($method, $resourceFqcn)) {
            $built = match ($resourceFqcn) {
                $scope->subjectReflection->getName() => $scope->subjectReflection,
                $scope->runtime->class->getName() => $scope->runtime->class,
                $scope->declaringClass->getName() => $scope->declaringClass,
                default => null,
            };

            if ($built === null) {
                return null;
            }

            $analysis = $engine->spreadAnalysis($methodName, $built);

            if ($analysis === null || $analysis->properties === []) {
                return null;
            }

            return new InlineObjectResult()->of($analysis);
        }

        if ($this->methodReturnAllowsNull($method)) {
            $receiverResult['type'] = DeclaredArms::withDeclaredNull($receiverResult['type']);
        }

        return $receiverResult;
    }

    /**
     * Whether a method's declared return type says it hands the same instance back — a native or tentative `static`,
     * `self`, or the resource class itself; falling back to a `@return $this` docblock only when it declares neither. A
     * union or intersection return type is rejected outright and never falls through to the docblock.
     */
    private function methodPreservesReceiverType(ReflectionMethod $method, string $resourceFqcn): bool
    {
        $returnType = DeclaredClasses::reflectedReturnType($method);

        if ($returnType instanceof ReflectionNamedType) {
            $name = $returnType->getName();

            return $name === 'static' || $name === 'self' || $name === $resourceFqcn;
        }

        if ($returnType !== null) {
            return false;
        }

        $docComment = $method->getDocComment();

        if ($docComment === false) {
            return false;
        }

        // extractReturnTypeFromDocblock() trims the type and collapses its whitespace, so no trim() before comparing.
        return LaravelTsPublish::extractReturnTypeFromDocblock($docComment) === '$this';
    }

    /**
     * Whether a self-returning method's native return type also allows null (`?static`). The
     * docblock-only `@return $this` fallback carries no nullability signal, so this only
     * inspects a `ReflectionNamedType` — the same shape methodPreservesReceiverType() required
     * to have already matched before this is ever called.
     */
    private function methodReturnAllowsNull(ReflectionMethod $method): bool
    {
        $returnType = DeclaredClasses::reflectedReturnType($method);

        return $returnType instanceof ReflectionNamedType && $returnType->allowsNull();
    }

    /**
     * What `new X(...)->resolve()` returns: the value X nests as in a resource key, never the response an Inertia prop
     * types for its receiver, so a collection's own type or list and a single resource's own type.
     *
     * @param  ValueExpressionResult  $receiver
     * @param  class-string  $resourceFqcn  the receiver's resource channel
     * @return ValueExpressionResult
     */
    private function resolvedBody(New_ $new, array $receiver, string $resourceFqcn, AnalysisScope $scope): array
    {
        $class = $new->class instanceof Name ? $this->scopeClassName($new->class, $scope) : null;
        $nested = $class !== null && is_a($class, ResourceCollection::class, true)
            ? resolve(ResourceCollectionBody::class)->nestedValue($class)
            : null;

        return $nested !== null
            ? [...$nested, 'optional' => $receiver['optional']]
            : [...$receiver, 'type' => JsonApiResources::instanceType($resourceFqcn)];
    }

    /**
     * The keys `resolve()` returns as Inertia sends them: R, or R's list, with the keys it sends otherwise restated.
     *
     * @param  ValueExpressionResult  $resolved
     * @return ValueExpressionResult
     */
    private function sentResolvedBody(array $resolved, ExpressionEngine $engine): array
    {
        $resource = $resolved['resourceFqcn'] ?? null;

        // Only Inertia walks the keys resolve() returns, and only a plain resource's: a collection's own body stays a
        // known gap, and a JSON:API resource object's attributes arrive as a stdClass Inertia's PropsResolver does not
        // walk, so json_encode() sends the resources in them bare.
        if ($engine->reading()->encodes()
            || $resource === null
            || ! is_a($resource, JsonResource::class, true)
            || is_a($resource, ResourceCollection::class, true)
            || JsonApiResources::is($resource)
        ) {
            return $resolved;
        }

        $name = TsNaming::resourceTypeName($resource);
        // A named collection keeps its keys by its own flag, not its items' class's, so either list spelling is R's.
        $keepsKeys = match ($resolved['type']) {
            ValueResult::collectionListType($name, false) => false,
            ValueResult::collectionListType($name, true) => true,
            default => null,
        };
        $sent = $resolved['type'] === $name || $keepsKeys !== null ? resolve(ResolvedResourceBody::class)->sent($resource) : null;

        if ($sent === null) {
            return $resolved;
        }

        return $keepsKeys === null
            // resolve() returns only the keys the resource sends, so one it may drop is unset, never a removed value.
            ? [...ObjectMembers::withOptionalKeysAbsent($sent), 'optional' => $resolved['optional'], 'resolvedFqcn' => $resource]
            : [...$sent, 'type' => ValueResult::collectionListType($sent['type'], $keepsKeys), 'optional' => $resolved['optional']];
    }

    /**
     * Whether a receiver holds one instance of the resource its result names: typed as that resource, or built as it
     * by `new`, `make()` or `toResource()` through any chain, which an Inertia prop types as the response it sends.
     *
     * @param  class-string  $resourceFqcn
     */
    private function holdsOneResource(Expr $receiver, string $type, string $resourceFqcn, AnalysisScope $scope): bool
    {
        $held = TsTypeString::withoutNullArm($type);

        if ($held === TsNaming::resourceTypeName($resourceFqcn) || $held === JsonApiResources::instanceType($resourceFqcn)) {
            return true;
        }

        return match (true) {
            $receiver instanceof New_ => $receiver->class instanceof Name
                && $this->scopeClassName($receiver->class, $scope) === $resourceFqcn,
            $receiver instanceof StaticCall => $receiver->class instanceof Name
                && $receiver->name instanceof Identifier
                && $receiver->name->toString() === 'make'
                && $this->builtClass($receiver, $this->scopeClassName($receiver->class, $scope), 'make', $scope) === $resourceFqcn,
            $receiver instanceof MethodCall => ($receiver->name instanceof Identifier && $receiver->name->toString() === 'toResource')
                || $this->holdsOneResource($receiver->var, $type, $resourceFqcn, $scope),
            default => false,
        };
    }

    /**
     * Analyze EnumResource::make($this->prop) — resolve the enum class from the model property, else from the payload.
     *
     * @return ValueExpressionResult
     */
    private function analyzeEnumResourceMake(StaticCall $call, string $className, AnalysisScope $scope, ExpressionEngine $engine): array
    {
        $payload = $this->resourcePayloadArguments($call, $className)->at(0)?->value;

        if ($payload === null) {
            return ValueResult::unknown();
        }

        return resolve(EnumWrapPayload::class)->value($payload, $scope, $engine) ?? ValueResult::unknown();
    }

    /**
     * Analyze EnumResource::collection($this->prop) — resolve the enum class and array-wrap it.
     *
     * A first-class callable carries no argument at the call site to resolve the enum from — the
     * value is supplied later by whichever conditional method invokes it — so it degrades to
     * unknown rather than guessing, matching analyzeEnumResourceMake()'s FCC bail-out.
     *
     * @return ValueExpressionResult
     */
    private function analyzeEnumResourceCollection(StaticCall $call, string $className, AnalysisScope $scope, ExpressionEngine $engine): array
    {
        $payload = $this->resourcePayloadArguments($call, $className)->at(0)?->value;

        return $payload === null
            ? ValueResult::unknown()
            : resolve(EnumWrapPayload::class)->collectionValue($payload, $scope, $engine) ?? ValueResult::unknown();
    }

    /**
     * Analyze a `$this->resource::staticMethod()` call against the classes `$this->resource` holds that declare it.
     *
     * @return ValueExpressionResult
     */
    private function analyzeStaticMethodOnResource(StaticCall $call, string $methodName, AnalysisScope $scope, ExpressionEngine $engine): array
    {
        return resolve(SubjectMethodTypeResolver::class)
            ->resolveForwarded($scope, $methodName, new CallSite($call, $scope, $engine)) ?? ValueResult::unknown();
    }
}
