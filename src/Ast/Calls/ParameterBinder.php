<?php

declare(strict_types=1);

namespace AbeTwoThree\LaravelTsPublish\Ast\Calls;

use AbeTwoThree\LaravelTsPublish\Ast\Analysis\AnalysisScope;
use AbeTwoThree\LaravelTsPublish\Ast\Analysis\DeclaredArms;
use AbeTwoThree\LaravelTsPublish\Ast\Analysis\SealLedger;
use AbeTwoThree\LaravelTsPublish\Ast\Arrays\Read\KeyMarks;
use AbeTwoThree\LaravelTsPublish\Ast\Contracts\ExpressionEngine;
use AbeTwoThree\LaravelTsPublish\Ast\Contracts\ExpressionHandler;
use AbeTwoThree\LaravelTsPublish\Ast\Docblocks\PropertyDocblockTypeReader;
use AbeTwoThree\LaravelTsPublish\Ast\Enums\EnumNames;
use AbeTwoThree\LaravelTsPublish\Ast\Receivers\DeclaredClasses;
use AbeTwoThree\LaravelTsPublish\Ast\Receivers\ReceiverClassResolver;
use AbeTwoThree\LaravelTsPublish\Ast\Receivers\ReceiverType;
use AbeTwoThree\LaravelTsPublish\Ast\Values\ReflectedTypeAcceptor;
use AbeTwoThree\LaravelTsPublish\Ast\Values\ValueResult;
use AbeTwoThree\LaravelTsPublish\Facades\LaravelTsPublish;
use AbeTwoThree\LaravelTsPublish\Facades\TsTypeString;
use AbeTwoThree\LaravelTsPublish\ModelAttributeResolver;
use AbeTwoThree\LaravelTsPublish\Support\ImportMaps;
use AbeTwoThree\LaravelTsPublish\Support\TsTypeShape;
use AbeTwoThree\LaravelTsPublish\Support\TypeStrings\ArrayArms;
use AbeTwoThree\LaravelTsPublish\Support\TypeStrings\VisibleGaps;
use Illuminate\Database\Eloquent\Collection as EloquentCollection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Support\Enumerable;
use PhpParser\Node;
use PhpParser\Node\Expr;
use PhpParser\Node\Expr\ArrowFunction;
use PhpParser\Node\Expr\Closure as ClosureExpr;
use PhpParser\Node\Expr\ConstFetch;
use PhpParser\Node\Expr\New_;
use PhpParser\Node\Expr\Variable;
use PhpParser\Node\Identifier;
use PhpParser\Node\Name;
use PhpParser\Node\Name\FullyQualified;
use PhpParser\Node\NullableType;
use PhpParser\Node\Param;
use PhpParser\Node\UnionType;
use ReflectionClass;
use ReflectionEnum;
use ReflectionMethod;
use ReflectionNamedType;
use ReflectionParameter;

/**
 * Binds the parameters of a method whose body is read apart from its call, such as a subject's helper: by the types
 * they declare, which hold for every call; and one whose declaration binds nothing, or an argument narrows or passes as
 * a model no row backs yet, by what that argument binds, which a value read's memos key on (CallSite::signature()).
 *
 * A body write that replaces a parameter with another class, or a collection's models with other values, ends its
 * binding there, and the parameter's own `$x = …;` the value it binds: the caller seeds the body (seedBody()) once its
 * parameters are bound.
 *
 * A callback's parameters bind to what its caller passes them: a collection's element (elementBinding()), the value
 * at their position (bindCallbackArgument()), each position in turn (bindCallbackArguments()), what its caller read in
 * its own scope (bindReadArguments()), or the relation whenLoaded() passes (loadedBinding()).
 *
 * @phpstan-import-type ValueExpressionResult from ExpressionHandler
 * @phpstan-import-type TypeScriptTypeInfo from \AbeTwoThree\LaravelTsPublish\LaravelTsPublish
 * @phpstan-import-type ParameterGuard from AnalysisScope
 * @phpstan-import-type CollectionBinding from AnalysisScope
 * @phpstan-import-type RelationTypeInfo from ModelAttributeResolver
 * @phpstan-import-type KeyKind from ReceiverType
 * @phpstan-import-type LeftOutWrite from ReceiverType
 *
 * @phpstan-type ReadArgument = array{value: ValueExpressionResult, receiver: ReceiverType|null}
 * @phpstan-type PassedBinding = array{model: class-string<Model>|null, classes: non-empty-list<class-string>|null,
 *     elementModel: class-string<Model>|null, value: ValueExpressionResult|null, unsaved: bool, refines: bool,
 *     declaredOnly: bool, guard: ParameterGuard|null, loaded?: true, key?: KeyKind,
 *     leftOut?: non-empty-list<LeftOutWrite>, sends?: bool, judgedOnly?: true}
 *
 * @internal
 */
final class ParameterBinder
{
    /** The TypeScript type each PHP scalar type a parameter can declare stands for. */
    private const array SCALAR_TYPES = [
        'int' => 'number',
        'float' => 'number',
        'string' => 'string',
        'bool' => 'boolean',
        'true' => 'true',
        'false' => 'false',
        'null' => 'null',
    ];

    /**
     * The class a closure parameter's type names, alone or beside `null`, with whether `null` is there: its native
     * type, else the `@param` $docComment gives it where it has none; null for any other type, or a name no class or
     * interface has. A native `self` or `parent` names the class the scope binds it to.
     *
     * @return array{class-string, bool}|null
     */
    public static function declaredClass(Param $param, AnalysisScope $scope, ?string $docComment = null): ?array
    {
        if ($param->type === null) {
            return $docComment === null ? null : self::documentedClass($param, $scope, $docComment);
        }

        [$type, $nullable] = self::classArm($param->type);
        $class = $type === null ? null : self::typeClassName($type, $scope);

        return $class !== null && DeclaredClasses::isValueClass($class) ? [$class, $nullable] : null;
    }

    /**
     * The one concrete model a closure parameter's non-null declaration names, natively or by `@param`; null for any
     * other declaration, or none.
     *
     * The instance declaredModel() reads a method parameter's.
     *
     * @return class-string<Model>|null
     */
    public static function declaredClosureModel(?Param $param, AnalysisScope $scope, ?string $docComment = null): ?string
    {
        $declared = $param === null ? null : self::declaredClass($param, $scope, $docComment);

        return $declared !== null && ! $declared[1] && ReceiverType::isConcreteModel($declared[0]) ? $declared[0] : null;
    }

    /**
     * Whether a closure parameter's type is `self` or `parent`, alone or beside `null`: the object may be any subclass.
     */
    public static function spellsRelativeClass(Param $param): bool
    {
        $type = $param->type === null ? null : self::classArm($param->type)[0];

        return $type !== null && $type->isSpecialClassName();
    }

    /**
     * Bind a closure parameter by the one class its declaration names, and say whether it bound a model, which stands
     * for its value too: a concrete model neither `null` nor an `= null` default lets be null in varModelBindings, and
     * any other class, a Request included, in varDeclaredBindings. A `self` or `parent` marks it in relativeParameters.
     */
    public static function bindClosureClass(Param $param, string $name, AnalysisScope $scope, ?string $docComment = null): bool
    {
        $declared = $param->variadic ? null : self::declaredClass($param, $scope, $docComment);

        if ($declared === null) {
            return false;
        }

        [$class, $nullable] = $declared;

        if (self::spellsRelativeClass($param)) {
            $scope->relativeParameters[$name] = true;
        } else {
            unset($scope->relativeParameters[$name]);
        }

        if (! $nullable && ! self::defaultsToNull($param) && ReceiverType::isConcreteModel($class)) {
            $scope->varModelBindings[$name] = $class;

            return true;
        }

        $scope->varDeclaredBindings[$name] = [$class];

        return false;
    }

    /**
     * How a callback's parameter binds a collection's element: by its model, or the concrete model a non-null native
     * declaration names where it names none or another, else by its value; null for neither. A bound model is guarded
     * where $unread or $guardsElement says so, and keeps the writes the join holding it left out.
     *
     * A parameter declaring no class also binds the classes $declaredElement says the array holds, guarded as it is.
     *
     * @param  class-string<Model>|null  $elementModel
     * @param  ValueExpressionResult|null  $elementValue
     * @param  string|null  $docComment  the callback's, whose `@param` declares a parameter with no native type
     * @param  list<LeftOutWrite>  $leftOut  the writes the join holding the element left out
     * @return PassedBinding|null
     */
    public static function elementBinding(
        ?string $elementModel,
        ?array $elementValue,
        ?Param $param,
        AnalysisScope $scope,
        bool $unread = false,
        bool $guardsElement = false,
        ?string $docComment = null,
        array $leftOut = [],
        ?ReceiverType $declaredElement = null,
    ): ?array {
        $declaredModel = self::declaredClosureModel($param, $scope, $docComment);
        $documented = $param?->type === null;
        $model = $elementModel !== null && ($declaredModel === null || $documented || is_a($elementModel, $declaredModel, true))
            ? $elementModel
            : $declaredModel;
        $classes = $model === null ? self::undeclaredElementClasses($param, $declaredElement, $scope, $docComment) : null;

        if ($model === null && $elementValue === null && $classes === null) {
            return null;
        }

        $binding = [
            'model' => $model,
            'classes' => $classes,
            'elementModel' => null,
            'value' => $model === null ? $elementValue : null,
            'unsaved' => false,
            'refines' => false,
            'declaredOnly' => $model !== null && $model !== $elementModel && $param !== null && self::spellsRelativeClass($param),
            'guard' => match (true) {
                $model === null => $classes !== null && $declaredElement?->guarded === true ? 'guarded' : null,
                $unread => 'unread',
                $guardsElement && $model !== $declaredModel => 'guarded',
                default => null,
            },
        ];

        return $leftOut === [] || $model === null || $model !== $elementModel ? $binding : [...$binding, 'leftOut' => $leftOut];
    }

    /**
     * Bind a callback's parameter at $position to what its caller passes there: an expression as itself, a typed value
     * as its value, and for a variadic parameter the list it collects. A `$filled` argument is never null.
     *
     * @param  Expr|ValueExpressionResult  $argument
     */
    public static function bindCallbackArgument(
        ArrowFunction|ClosureExpr $callback,
        int $position,
        Expr|array $argument,
        AnalysisScope $scope,
        ExpressionEngine $engine,
        bool $filled = false,
    ): void {
        $param = $callback->params[$position] ?? null;

        if ($param === null || ! $param->var instanceof Variable || ! is_string($param->var->name)) {
            return;
        }

        $name = $param->var->name;

        if ($param->variadic) {
            $element = self::coercedValue($param, $argument instanceof Expr ? $engine->resolve($argument) : $argument);
            $element = $filled ? [...$element, 'type' => TsTypeString::withoutNullArm($element['type'])] : $element;

            if ($element['type'] !== 'unknown') {
                $scope->bindValue($name, [...$element, 'type' => ValueResult::arrayWrapType($element['type']), 'optional' => false]);
            }

            return;
        }

        if ($filled) {
            $scope->nonNullReads[$name][] = ['read' => $param->var, 'after' => null, 'before' => null];
        }

        // A scalar parameter holds what PHP converts the value to, which only the value's own type says.
        if ($argument instanceof Expr && self::declaresScalar($param)) {
            $argument = $engine->resolve($argument);
            $argument = $filled ? [...$argument, 'type' => TsTypeString::withoutNullArm($argument['type'])] : $argument;
        }

        if ($argument instanceof Expr) {
            $scope->closureParamExprBindings[$name] = $argument;
        } elseif ($argument['type'] !== 'unknown') {
            $scope->bindValue($name, self::coercedValue($param, $argument));
        }
    }

    /**
     * Bind a callback's parameters by position to what its caller passes, each as bindCallbackArgument() binds it; or,
     * where $elements says the values are an array's elements, each typed one as elementBinding() binds it, so a model
     * a parameter declares binds, the first with $firstElementModel and the guards. A variadic one collects the rest.
     *
     * @param  list<Expr|ValueExpressionResult>  $passed
     * @param  class-string<Model>|null  $firstElementModel
     * @param  list<LeftOutWrite>  $leftOut  the writes the join holding the first element left out
     * @param  array<int, ReceiverType>  $declaredElements  each array's declared element classes, by position
     */
    public static function bindCallbackArguments(
        ArrowFunction|ClosureExpr $callback,
        array $passed,
        AnalysisScope $scope,
        ExpressionEngine $engine,
        ?string $firstElementModel = null,
        bool $elements = false,
        bool $unread = false,
        bool $guardsElement = false,
        array $leftOut = [],
        array $declaredElements = [],
    ): void {
        foreach ($passed as $position => $argument) {
            $param = $callback->params[$position] ?? null;

            if ($param !== null && $param->variadic) {
                self::bindCallbackArgument($callback, $position, self::collectedValue(array_slice($passed, $position), $engine), $scope, $engine);

                return;
            }

            $scalar = $param !== null && self::declaresScalar($param);

            if (! $elements || $argument instanceof Expr || $param === null
                || ! $param->var instanceof Variable || ! is_string($param->var->name)
                || ($scalar && $argument['type'] !== 'unknown')
            ) {
                self::bindCallbackArgument($callback, $position, $argument, $scope, $engine);

                continue;
            }

            // A scalar parameter holds what PHP converts an element to, never the model it is.
            if ($scalar && $position === 0 && $firstElementModel !== null) {
                $model = ['type' => class_basename($firstElementModel), 'optional' => false];
                self::bindCallbackArgument($callback, $position, $model, $scope, $engine);

                continue;
            }

            // An element nothing types binds nothing, so the parameter's own declaration binds it.
            $value = $argument['type'] === 'unknown' ? null : self::coercedValue($param, $argument);
            $docComment = (string) $callback->getDocComment();
            $declared = $declaredElements[$position] ?? null;
            $binding = $position === 0
                ? self::elementBinding($firstElementModel, $value, $param, $scope, $unread, $guardsElement, $docComment, $leftOut, $declared)
                : self::elementBinding(null, $value, $param, $scope, docComment: $docComment, declaredElement: $declared);

            if ($binding !== null) {
                resolve(self::class)->bindPassed([$param->var->name => $binding], $scope);
            }
        }
    }

    /**
     * Bind a callback's parameters by position to what its caller read in its own scope, each as a method's parameter
     * binds the argument passed it (passedBinding()), so nothing the callback's own body writes changes them. A
     * variadic one collects the rest of the values, as bindCallbackArgument() does.
     *
     * @param  list<ReadArgument>  $passed
     */
    public static function bindReadArguments(ArrowFunction|ClosureExpr $callback, array $passed, AnalysisScope $scope, ExpressionEngine $engine): void
    {
        $binder = resolve(self::class);

        foreach ($passed as $position => $argument) {
            $param = $callback->params[$position] ?? null;

            if ($param === null || ! $param->var instanceof Variable || ! is_string($param->var->name)) {
                return;
            }

            if ($param->variadic) {
                $values = array_column(array_slice($passed, $position), 'value');
                self::bindCallbackArgument($callback, $position, self::collectedValue($values, $engine), $scope, $engine);

                return;
            }

            $value = self::coercedValue($param, $argument['value']);
            // A value PHP converts to the parameter's scalar type is no longer the object the receiver names.
            $binding = $binder->passedBinding($value, $value === $argument['value'] ? $argument['receiver'] : null);

            if ($binding !== null) {
                $binder->bindPassed([$param->var->name => $binding], $scope);
            }
        }
    }

    /**
     * A value as a parameter of a native scalar type receives it in coercive mode, as Laravel's own code and PHP's
     * functions call a callback: each arm the type admits kept as it is, an enum's alias or a type the app declares
     * included, and every other arm read as the type PHP converts it to. Any other type, or `unknown`, keeps the value.
     *
     * A gap arm, which no rule typed, is no arm to convert: it stays beside the arms converted.
     *
     * @param  ValueExpressionResult  $value
     * @return ValueExpressionResult
     */
    public static function coercedValue(Param $param, array $value): array
    {
        return ValueResult::gapTransparent($value, static fn (array $value): array => self::coercedArms($param, $value)) ?? $value;
    }

    /**
     * Whether a parameter declares a native scalar type, so it holds what PHP converts a passed value to.
     */
    public static function declaresScalar(Param $param): bool
    {
        return self::declaredScalars($param) !== null;
    }

    /**
     * How a whenLoaded() callback's first parameter binds the relation Laravel passes it: its one model; its whole
     * collection by the element, which binds no value of its own; or a morphTo's targets, any one of which it may hold.
     *
     * @param  RelationTypeInfo  $relation
     * @return PassedBinding|null
     */
    public static function loadedBinding(array $relation): ?array
    {
        $binding = [
            'model' => null,
            'classes' => null,
            'elementModel' => null,
            'value' => null,
            'unsaved' => false,
            'refines' => false,
            'declaredOnly' => false,
            'guard' => null,
            'loaded' => true,
        ];
        $model = $relation['modelFqcn'];

        return match (true) {
            $model !== null && str_ends_with($relation['type'], '[]') => [
                ...$binding,
                'classes' => [EloquentCollection::class],
                'elementModel' => $model,
                'value' => ['type' => $relation['type'], 'optional' => false],
            ],
            $model !== null => [...$binding, 'model' => $model],
            $relation['morphFqcns'] !== [] => [...$binding, 'classes' => $relation['morphFqcns']],
            default => null,
        };
    }

    /**
     * The one type a native declaration spells, alone or beside `null`, with whether `null` is there; null for any
     * other type, a lone `null` included.
     *
     * @return array{Node, bool}|null
     */
    public static function nativeArm(Node $type): ?array
    {
        if ($type instanceof NullableType) {
            return [$type->type, true];
        }

        $arms = $type instanceof UnionType ? $type->types : [$type];
        $named = array_values(array_filter(
            $arms,
            static fn (Node $arm): bool => ! $arm instanceof Identifier || $arm->toLowerString() !== 'null',
        ));

        return count($named) === 1 ? [$named[0], count($arms) > 1] : null;
    }

    /**
     * Bind a method's parameters for a read of its body: by what each declares, then by what its call passes.
     *
     * @param  array<string, PassedBinding>  $passed  each parameter's binding, from passedBinding()
     */
    public function bindCall(ReflectionMethod $method, array $passed, AnalysisScope $scope): void
    {
        $this->bindDeclared($method, $scope);
        $this->bindPassed($passed, $scope);
    }

    /**
     * Bind a closure's parameters for a read of its body by what each declares, as bindDeclared() binds a method's: no
     * call is read, so an untyped parameter binds nothing.
     */
    public function bindClosure(ArrowFunction|ClosureExpr $closure, AnalysisScope $scope): void
    {
        $docComment = (string) $closure->getDocComment();

        foreach ($closure->params as $param) {
            if ($param->var instanceof Variable && is_string($param->var->name)) {
                $this->bindClosureParameter($param, $param->var->name, $docComment, $scope);
            }
        }
    }

    /**
     * Bind one closure parameter by what it declares, natively or by the `@param` $docComment gives it: the class
     * bindClosureClass() binds, the element a collection generic names, and its value. A by-reference one is marked in
     * referenceParameters.
     */
    public function bindClosureParameter(Param $param, string $name, string $docComment, AnalysisScope $scope): void
    {
        if ($param->byRef) {
            $scope->referenceParameters[$name] = true;
        }

        if (self::bindClosureClass($param, $name, $scope, $docComment)) {
            return;
        }

        $native = $this->closureTypeInfo($param, $scope);
        $value = $this->heldValue(
            $native === null ? null : resolve(ReflectedTypeAcceptor::class)->accept($native),
            $name,
            $param->variadic,
            $docComment,
            $scope->declaringFileClass,
        );
        $nativeClasses = $param->type === null ? null : $scope->varDeclaredBindings[$name] ?? null;
        $collection = $value === null || $param->variadic || ($param->type !== null && $nativeClasses === null)
            ? null
            : $this->declaredCollection($docComment, $name, $scope->declaringFileClass, $nativeClasses, $value);

        if ($collection !== null) {
            unset($scope->varDeclaredBindings[$name]);
            $scope->varCollectionBindings[$name] = $collection;
        }

        if ($value !== null) {
            $scope->bindDeclared($name, $value);
        }
    }

    /**
     * Bind each parameter the scope leaves unbound as its argument binds it: a model in varModelBindings, an Eloquent
     * collection of one model in varCollectionBindings, other classes in varDeclaredBindings, and its value.
     *
     * A model no row may back yet binds as a `new` of it, which the receiver resolver reads again with that mark, in
     * place of a declared concrete model's binding, as a narrower argument replaces a declared abstract class's,
     * interface's or union's. A closure's parameters bind here too, having no method for bindCall().
     *
     * An argument spelled `self`, `static` or `parent` marks the parameter in relativeParameters: it may be a subclass.
     * One a guarded receiver binds keeps its guard in guardedParameters; an `unread` one replaces a declared binding,
     * and a refining one a declared collection binding too.
     *
     * A relation whenLoaded() passes binds a morphTo's targets in varClassBindings, and no value of its own.
     *
     * The verdict on what the argument sends from a Collection (CallSite::passedTo()) is kept in argumentSends, beside
     * whatever binds the parameter, a declaration's own binding included; a binding carrying only it binds nothing.
     *
     * @param  array<string, PassedBinding>  $passed  each parameter's binding, from passedBinding()
     */
    public function bindPassed(array $passed, AnalysisScope $scope): void
    {
        foreach ($passed as $name => $binding) {
            if (isset($binding['sends'])) {
                $scope->argumentSends[$name] = $binding['sends'];
            } else {
                unset($scope->argumentSends[$name]);
            }

            if ($binding['judgedOnly'] ?? false) {
                continue;
            }

            ['model' => $model, 'classes' => $classes, 'elementModel' => $elementModel, 'value' => $value, 'unsaved' => $unsaved, 'refines' => $refines, 'declaredOnly' => $declaredOnly, 'guard' => $guard] = $binding;
            $loaded = $binding['loaded'] ?? false;
            $declaredModel = $scope->varModelBindings[$name] ?? null;

            if ($refines && (isset($scope->varDeclaredBindings[$name]) || isset($scope->varCollectionBindings[$name]))) {
                unset(
                    $scope->varDeclaredBindings[$name],
                    $scope->varCollectionBindings[$name],
                    $scope->varValueBindings[$name],
                    $scope->sealTemplates[$name],
                    $scope->writtenTemplates[$name],
                );
            } elseif ($unsaved && $classes !== null && $declaredModel !== null && is_a($classes[0], $declaredModel, true)) {
                // A declared concrete model binds as a saved row, so a passed one no row backs yet replaces it.
                unset($scope->varModelBindings[$name]);
            } elseif ($scope->bindsName($name) && ! ($refines && $guard === 'unread')) {
                continue;
            }

            if ($declaredOnly) {
                $scope->relativeParameters[$name] = true;
            } else {
                unset($scope->relativeParameters[$name]);
            }

            if ($guard !== null) {
                $scope->guardedParameters[$name] = $guard;
            } else {
                unset($scope->guardedParameters[$name]);
            }

            if (isset($binding['leftOut'])) {
                $scope->leftOutParameters[$name] = $binding['leftOut'];
            } else {
                unset($scope->leftOutParameters[$name]);
            }

            if ($model !== null) {
                $scope->varModelBindings[$name] = $model;

                continue;
            }

            if ($classes !== null && $unsaved) {
                $scope->closureParamExprBindings[$name] = new New_(new FullyQualified($classes[0]), [], [ReceiverClassResolver::HOLDS_ATTRIBUTES => true]);
            } elseif ($elementModel !== null) {
                $scope->varCollectionBindings[$name] = [
                    'type' => $value['type'] ?? ValueResult::arrayWrapType(class_basename($elementModel)),
                    'modelFqcn' => $elementModel,
                    ...($classes === null || $classes === [EloquentCollection::class] ? [] : ['classes' => $classes]),
                    ...(isset($binding['key']) ? ['key' => $binding['key']] : []),
                ];
            } elseif ($classes !== null && $loaded) {
                $scope->varClassBindings[$name] = $classes;
            } elseif ($classes !== null) {
                $scope->varDeclaredBindings[$name] = $classes;
            }

            if ($value !== null && ! $loaded) {
                // The template takes the argument's claim and owes over, and each read of it carries fresh ids.
                SealLedger::retire([...KeyMarks::seals($value), ...KeyMarks::owes($value)], bound: true);
                $scope->bindValue($name, $value, template: true);
            }
        }
    }

    /**
     * How an argument binds the parameter it is passed: the one concrete model it holds, never null, by its class;
     * other classes and its value otherwise; null when it binds nothing. A `?->` can end it as null: no class binds.
     *
     * A binding that refines a declared class names a class, or is null, since its value alone would lose the class.
     * The receiver's guard, and its element's, ride along.
     *
     * @param  ValueExpressionResult  $value
     * @return PassedBinding|null
     */
    public function passedBinding(array $value, ?ReceiverType $receiver, bool $refines = false): ?array
    {
        $held = $receiver === null || $receiver->shortCircuits ? null : $receiver;
        $unsaved = $held !== null && $held->unsaved && $held->models() !== [];
        // Only a `new` of one class carries a model's unsaved mark into the body: a copy that may be more binds none.
        $classes = $held === null || ($unsaved && count($held->classes) !== 1) ? null : $held->classes;
        $unsaved = $unsaved && $classes !== null;
        $model = $classes !== null && count($classes) === 1 && ReceiverType::isConcreteModel($classes[0]) ? $classes[0] : null;
        // A listed Eloquent collection keeps its items' model, which the receiver rules read for first() and the rest.
        $elementModel = $classes === [EloquentCollection::class] && ! $held->keyed ? $held->elementModel : null;
        $declaredOnly = $classes !== null && $held->declaredOnly;
        $guard = match (true) {
            $classes !== null && $held->guarded => 'guarded',
            $elementModel !== null && $held->guardsElement => 'element',
            default => null,
        };

        // A value that may be null keeps its `null` arm for a bare read, as a nullable declared parameter does.
        if ($model !== null && ! $unsaved && ! TsTypeString::hasNullArm($value['type'])) {
            return ['model' => $model, 'classes' => null, 'elementModel' => null, 'value' => null, 'unsaved' => false, 'refines' => $refines, 'declaredOnly' => $declaredOnly, 'guard' => $guard];
        }

        // The parameter holds the value alone: whether the caller's key may be absent, and `??` fills it, stays there.
        unset($value['absentReadsNull']);
        $value = $value['type'] === 'unknown' ? null : [...$value, 'optional' => false];

        return $classes === null && ($value === null || $refines)
            ? null
            : ['model' => null, 'classes' => $classes, 'elementModel' => $elementModel, 'value' => $value, 'unsaved' => $unsaved, 'refines' => $refines, 'declaredOnly' => $declaredOnly, 'guard' => $guard];
    }

    /**
     * Whether any parameter of a method takes what its call passes, so a read of its body depends on the call: one
     * whose declaration binds nothing, one a narrower argument refines, a declared model, or a `@param` collection,
     * whose element a known argument outranks.
     */
    public function takesPassedValues(ReflectionMethod $method): bool
    {
        return array_any(
            $method->getParameters(),
            fn (ReflectionParameter $parameter): bool => $this->takesPassedValue($parameter, $method)
                || $this->narrowableClasses($parameter) !== null
                || $this->declaredModel($parameter) !== null
                || $this->documentedCollection($parameter, $method) !== null,
        );
    }

    /**
     * The collection a method parameter's `@param` generic declares, as bindDeclared() binds it; null for none.
     *
     * @return CollectionBinding|null
     */
    public function documentedCollection(ReflectionParameter $parameter, ReflectionMethod $method): ?array
    {
        $context = LaravelTsPublish::methodDeclaringFileClass($method);
        $docComment = (string) $method->getDocComment();
        $classes = $parameter->isVariadic() ? null : $this->nativeClasses($parameter);
        $value = $this->declaredValue($parameter, $docComment, $context);

        return $this->parameterCollection($parameter, $classes, $docComment, $context, $value);
    }

    /**
     * How an argument binds a parameter a `@param` collection generic declares: by the collection it holds, its keys
     * and value, the declaration naming only an element or keys it leaves unknown, and narrowing a class a method only
     * declares ($bounded); null where it names no collection, may end as null, or is guarded and not `unread`.
     *
     * @param  CollectionBinding  $declared
     * @param  ValueExpressionResult  $value
     * @return PassedBinding|null
     */
    public function passedCollection(
        ReflectionParameter $parameter,
        array $declared,
        array $value,
        ?ReceiverType $receiver,
        bool $unread = false,
        bool $bounded = false,
    ): ?array {
        if ($receiver === null
            || $receiver->shortCircuits
            || ($receiver->guarded && ! $unread)
            || ! $receiver->within([Enumerable::class])
        ) {
            return null;
        }

        unset($value['absentReadsNull']);
        $declaredKey = $declared['key'] ?? null;
        $known = self::argumentKey($value['type'], $receiver);
        // Where nothing names the keys, the declaration spells them, for the value and the receiver alike.
        $key = $known === false ? ($declaredKey === 'int' ? null : $declaredKey) : self::keyKind($known, $declaredKey);
        $element = $receiver->elementModel ?? $declared['modelFqcn'];
        $classes = $bounded ? self::narrowest($receiver->classes, $declared['classes'] ?? [EloquentCollection::class]) : $receiver->classes;
        $native = $this->nativeClasses($parameter);

        return [
            'model' => null,
            'classes' => $native === null || new ReceiverType($classes)->within($native) ? $classes : $native,
            'elementModel' => $element,
            'value' => self::keyedValue($value, $key) ?? self::listedValue($declared, $element, $key) ?? self::readValue($value),
            'unsaved' => false,
            'refines' => true,
            'declaredOnly' => $receiver->declaredOnly,
            'guard' => match (true) {
                $unread => 'unread',
                $receiver->guardsElement => 'element',
                default => null,
            },
            ...($key === null ? [] : ['key' => $key]),
        ];
    }

    /**
     * The abstract class, interface or union of classes a parameter declares, which a narrower argument refines; null
     * for any other declaration, such as one concrete class, a Request or a variadic list.
     *
     * @return non-empty-list<class-string>|null
     */
    public function narrowableClasses(ReflectionParameter $parameter): ?array
    {
        $classes = $parameter->isVariadic() ? null : $this->nativeClasses($parameter);

        if ($classes === null || array_any($classes, fn (string $class): bool => is_a($class, Request::class, true))) {
            return null;
        }

        $reflection = new ReflectionClass($classes[0]);

        return count($classes) > 1 || $reflection->isAbstract() || $reflection->isInterface() ? $classes : null;
    }

    /**
     * The one concrete model a parameter declares, which binds as a row that exists unless its call passes one no row
     * backs yet; null for any other declaration.
     *
     * @return class-string<Model>|null
     */
    public function declaredModel(ReflectionParameter $parameter): ?string
    {
        $classes = $parameter->isVariadic() ? null : $this->nativeClasses($parameter);

        return $classes !== null && count($classes) === 1 && ReceiverType::isConcreteModel($classes[0]) ? $classes[0] : null;
    }

    /**
     * Whether an argument holds narrower classes than a parameter declares: each within a declared one, and not every
     * declared class within them. A `?->` can end it as null, so it narrows nothing.
     *
     * @param  non-empty-list<class-string>  $declared
     */
    public function narrows(array $declared, ?ReceiverType $receiver): bool
    {
        return $receiver !== null
            && ! $receiver->shortCircuits
            && $receiver->within($declared)
            && ! new ReceiverType($declared)->within($receiver->classes);
    }

    /**
     * Whether a parameter's declaration binds nothing, so only the value its call passes can: no class, no type precise
     * enough to publish, natively or by `@param`. A variadic parameter collects its arguments, never holding one.
     */
    public function takesPassedValue(ReflectionParameter $parameter, ReflectionMethod $method): bool
    {
        return ! $parameter->isVariadic()
            && $this->nativeClasses($parameter) === null
            && $this->declaredValue(
                $parameter,
                (string) $method->getDocComment(),
                LaravelTsPublish::methodDeclaringFileClass($method),
            ) === null;
    }

    /**
     * What coercedValue() makes of a value with no gap arm.
     *
     * @param  ValueExpressionResult  $value
     * @return ValueExpressionResult
     */
    private static function coercedArms(Param $param, array $value): array
    {
        $scalars = $value['type'] === 'unknown' ? null : self::declaredScalars($param);
        $converted = $scalars === null ? [] : array_values(array_unique(array_diff_key($scalars, ['null' => true])));

        if ($scalars === null || $converted === []) {
            return $value;
        }

        $direct = $value['directEnumFqcn'] ?? null;
        $enums = array_values(array_unique([...($direct === null ? [] : [$direct]), ...($value['embeddedEnumFqcns'] ?? [])]));
        // A type the app declares for a class names nothing the binder can test against the scalar, so it stays.
        $declared = ImportMaps::localNames($value['customImports'] ?? []);
        $arms = [];
        $kept = [];
        $keepsDeclared = false;

        foreach (TsTypeString::splitTopLevelUnion($value['type']) as $arm) {
            $enum = array_find($enums, static fn (string $enum): bool => self::enumArmFits($arm, $enum, $scalars));
            $kept = $enum === null ? $kept : [...$kept, $enum];
            $keepsDeclared = $keepsDeclared || in_array($arm, $declared, true);
            array_push($arms, ...($enum !== null || in_array($arm, $declared, true) || self::fitsScalars($arm, $scalars) ? [$arm] : $converted));
        }

        $type = implode(' | ', array_values(array_unique($arms)));

        if ($type === $value['type']) {
            return $value;
        }

        // An enum's alias or a declared type the parameter takes as it is keeps the channel that imports it.
        return [
            ...ValueResult::unknown(),
            'type' => $type,
            ...($direct !== null && in_array($direct, $kept, true) ? ['directEnumFqcn' => $direct] : []),
            ...(array_diff($kept, [$direct]) === [] ? [] : ['embeddedEnumFqcns' => array_values(array_unique(array_diff($kept, [$direct])))]),
            ...($keepsDeclared ? ['customImports' => $value['customImports'] ?? []] : []),
        ];
    }

    /**
     * The classes an array declares its element as, for a parameter with no native type whose `@param` names no class
     * or one they narrow; null for a model, which binds by the model the element carries, and for any other
     * declaration, which ClosureHandler binds instead.
     *
     * @return non-empty-list<class-string>|null
     */
    private static function undeclaredElementClasses(?Param $param, ?ReceiverType $declared, AnalysisScope $scope, ?string $docComment): ?array
    {
        if ($declared === null || $param === null || $param->type !== null) {
            return null;
        }

        $documented = self::declaredClass($param, $scope, $docComment)[0] ?? null;
        $narrows = $documented === null
            || ($declared->within([$documented]) && ! new ReceiverType([$documented])->within($declared->classes));

        return ! $narrows || array_any($declared->classes, static fn (string $class): bool => is_a($class, Model::class, true))
            ? null
            : $declared->classes;
    }

    /**
     * The value each item of a variadic parameter's list holds: the one value passed, or the union of every value
     * passed, `unknown` where any value is.
     *
     * @param  list<Expr|ValueExpressionResult>  $values
     * @return Expr|ValueExpressionResult
     */
    private static function collectedValue(array $values, ExpressionEngine $engine): Expr|array
    {
        if (count($values) === 1) {
            return $values[0];
        }

        $resolved = array_map(static fn (Expr|array $value): array => $value instanceof Expr ? $engine->resolve($value) : $value, $values);

        return array_any($resolved, static fn (array $value): bool => $value['type'] === 'unknown')
            ? ValueResult::unknown()
            : ValueResult::unionResults($resolved);
    }

    /**
     * The TypeScript type each PHP scalar a parameter's native type names stands for, keyed by that scalar, `null`
     * included where the type or a `= null` default admits it; null where the type names anything else, or nothing.
     *
     * @return array<string, string>|null
     */
    private static function declaredScalars(Param $param): ?array
    {
        $type = $param->type;
        $members = match (true) {
            $type instanceof Identifier => [$type],
            $type instanceof NullableType => [$type->type, new Identifier('null')],
            $type instanceof UnionType => $type->types,
            default => [],
        };
        $scalars = self::defaultsToNull($param) ? ['null' => 'null'] : [];

        foreach ($members as $member) {
            $name = $member instanceof Identifier ? $member->toLowerString() : '';
            $scalar = self::SCALAR_TYPES[$name] ?? null;

            if ($scalar === null) {
                return null;
            }

            $scalars[$name] = $scalar;
        }

        return $members === [] ? null : $scalars;
    }

    /**
     * Whether a TypeScript arm is a value a parameter of those PHP scalars takes as it is: a number for `int` or
     * `float`, a string for `string`, a boolean for `bool` or its literal for `true` and `false`, and null for `null`.
     *
     * @param  array<string, string>  $scalars
     */
    private static function fitsScalars(string $arm, array $scalars): bool
    {
        return match (true) {
            $arm === 'number', is_numeric($arm) => isset($scalars['int']) || isset($scalars['float']),
            $arm === 'string', preg_match('/^([\'"`]).*\1$/s', $arm) === 1 => isset($scalars['string']),
            $arm === 'boolean' => isset($scalars['bool']),
            $arm === 'true', $arm === 'false' => isset($scalars['bool']) || isset($scalars[$arm]),
            default => isset($scalars[$arm]) && $arm === 'null',
        };
    }

    /**
     * Whether an arm is an enum's value alias a parameter takes as it is, as its backing scalar fits the parameter, or
     * its case-name alias, a string.
     *
     * @param  array<string, string>  $scalars
     */
    private static function enumArmFits(string $arm, string $enum, array $scalars): bool
    {
        if ($arm === EnumNames::kindName($enum)) {
            return isset($scalars['string']);
        }

        $backing = $arm === EnumNames::typeName($enum) && enum_exists($enum)
            ? new ReflectionEnum($enum)->getBackingType()?->getName()
            : null;

        return match ($backing) {
            'int' => isset($scalars['int']) || isset($scalars['float']),
            'string' => isset($scalars['string']),
            default => false,
        };
    }

    /**
     * Whether a parameter's default is `null`, which makes its declared type nullable.
     */
    private static function defaultsToNull(Param $param): bool
    {
        return $param->default instanceof ConstFetch && $param->default->name->toLowerString() === 'null';
    }

    /**
     * The keys an argument is known to hold: `string` for string keys, `moved` for keys off 0..n-1 of either kind,
     * `list` for keys 0..n-1, as its receiver, an element it names, or a value spelled only as lists or records says;
     * false where nothing names them.
     */
    private static function argumentKey(string $type, ReceiverType $receiver): string|false
    {
        $arms = array_values(array_diff(TsTypeShape::splitTopLevel(VisibleGaps::aside($type)[0], ['|']), ['null']));
        $lists = $arms !== [] && array_all($arms, fn (string $arm): bool => ArrayArms::listElement($arm) !== null);
        $records = $arms !== [] && array_all($arms, ArrayArms::isKeyed(...));

        return match (true) {
            $receiver->stringKeyed => 'string',
            $receiver->keyed || ($receiver->elementModel === null && $records) => 'moved',
            $receiver->elementModel !== null || $lists => 'list',
            default => false,
        };
    }

    /**
     * The kind of key known keys bind: a list none, string keys `string`, moved keys `string` where the declaration
     * names that kind, else either kind.
     *
     * @param  KeyKind  $declared
     * @return KeyKind
     */
    private static function keyKind(string $known, ?string $declared): ?string
    {
        return match ($known) {
            'list' => null,
            'string' => 'string',
            default => $declared === 'string' ? 'string' : 'array-key',
        };
    }

    /**
     * The classes the narrower of two names, the first where neither is within the other.
     *
     * @param  non-empty-list<class-string>  $first
     * @param  non-empty-list<class-string>  $second
     * @return non-empty-list<class-string>
     */
    private static function narrowest(array $first, array $second): array
    {
        return new ReceiverType($second)->within($first) ? $second : $first;
    }

    /**
     * An argument's value where its spelling holds the keys bound: a list for a list, no list arm for a `string` key,
     * not only lists for either kind; null for a vague value or another spelling.
     *
     * @param  ValueExpressionResult  $value
     * @param  KeyKind  $key
     * @return ValueExpressionResult|null
     */
    private static function keyedValue(array $value, ?string $key): ?array
    {
        $type = VisibleGaps::aside($value['type'])[0];
        $lists = ArrayArms::holdsList($type) && array_all(
            array_diff(TsTypeShape::splitTopLevel($type, ['|']), ['null']),
            fn (string $arm): bool => ArrayArms::listElement($arm) !== null,
        );
        $fits = match ($key) {
            null => $lists,
            'string' => ! ArrayArms::holdsList($type),
            default => ! $lists,
        };

        return $fits && ! TsTypeString::isVagueTsType($type) ? [...$value, 'optional' => false] : null;
    }

    /**
     * An argument's value as it reads, where it is not vague.
     *
     * @param  ValueExpressionResult  $value
     * @return ValueExpressionResult|null
     */
    private static function readValue(array $value): ?array
    {
        return TsTypeString::isVagueTsType($value['type']) ? null : [...$value, 'optional' => false];
    }

    /**
     * The value a collection of one element reads as under the given keys: the declaration's element type where it
     * names the element, else the element model's own; null where neither spells one type.
     *
     * @param  CollectionBinding  $declared
     * @param  class-string<Model>  $element
     * @param  KeyKind  $key
     * @return ValueExpressionResult|null
     */
    private static function listedValue(array $declared, string $element, ?string $key): ?array
    {
        $types = $element === $declared['modelFqcn']
            ? array_values(array_unique(array_filter(
                ArrayArms::arms($declared['type'], ArrayArms::elementOf(...)) ?? [],
                fn (string $type): bool => $type !== 'never',
            )))
            : [LaravelTsPublish::toTsType($element)['type']];

        if (count($types) !== 1 || $types[0] === 'unknown') {
            return null;
        }

        $list = TsTypeShape::listType($types);

        return [...ValueResult::unknown(), 'type' => match ($key) {
            'string' => "Record<string, {$types[0]}>",
            'array-key' => ArrayArms::keyedList($list),
            default => $list,
        }, 'optional' => false, 'modelFqcn' => $element];
    }

    /**
     * The one class name a native type spells, alone or beside `null`, with whether `null` is there; a null name for
     * any other type.
     *
     * @return array{Name|null, bool}
     */
    private static function classArm(Node $type): array
    {
        [$arm, $nullable] = self::nativeArm($type) ?? [null, false];

        return $arm instanceof Name ? [$arm, $nullable] : [null, false];
    }

    /**
     * The class a closure parameter's `@param` names, alone or beside `null`, read against the scope's declaring file,
     * with whether `null` is there; null for a tag the local gate refuses, any other type, or a `self`, `static`,
     * `parent` or `$this`, which may be a subclass.
     *
     * @return array{class-string, bool}|null
     */
    private static function documentedClass(Param $param, AnalysisScope $scope, string $docComment): ?array
    {
        $name = $param->var instanceof Variable && is_string($param->var->name) ? $param->var->name : null;
        $context = $scope->declaringFileClass;
        $tag = $name === null
            ? null
            : resolve(PropertyDocblockTypeReader::class)->extractParamTag($docComment, $name, $context, namesReceiver: true);

        if ($tag === null || preg_match('/(?<![\\w\\\\$])(?:self|static|parent|\\$this)(?![\\w\\\\])/i', $tag) === 1) {
            return null;
        }

        $arms = DeclaredClasses::docblockArms($tag, $context, $context->getName(), $context->getName());

        return $arms['named'] && count($arms['classes']) === 1 && $arms['intersections'] === []
            ? [$arms['classes'][0], $arms['nullable']]
            : null;
    }

    /**
     * The class a closure parameter's type spells: for `self` and `parent` the class the scope binds it to, none for a
     * `parent` the declaring class lacks, and any other name as written.
     */
    private static function typeClassName(Name $name, AnalysisScope $scope): ?string
    {
        return $name->isSpecialClassName() ? $scope->relativeClass($name)?->getName() : $name->toString();
    }

    /**
     * Bind each parameter by its declaration: a model, a collection, any other class-only type, and its value from the
     * native type, else a `@param` where that is too vague.
     *
     * A Request parameter binds as a request, except in an API resource; a by-reference one is marked.
     */
    private function bindDeclared(ReflectionMethod $method, AnalysisScope $scope): void
    {
        $parameters = $method->getParameters();

        if ($parameters === []) {
            return;
        }

        $context = LaravelTsPublish::methodDeclaringFileClass($method);
        $docComment = (string) $method->getDocComment();
        $bindsRequests = ! is_a($scope->subjectReflection->getName(), JsonResource::class, true);

        foreach ($parameters as $parameter) {
            $name = $parameter->getName();

            if ($parameter->isPassedByReference()) {
                $scope->referenceParameters[$name] = true;
            }

            if ($scope->bindsName($name)) {
                continue;
            }

            $request = $this->requestClass($parameter);

            if ($request !== null) {
                if ($bindsRequests) {
                    $scope->requestVarNames[$name] = $request;
                }

                continue;
            }

            $classes = $parameter->isVariadic() ? null : $this->nativeClasses($parameter);

            if ($classes !== null && array_any($classes, fn (string $class): bool => is_a($class, Request::class, true))) {
                continue;
            }

            $model = $classes !== null && count($classes) === 1 && ReceiverType::isConcreteModel($classes[0]) ? $classes[0] : null;

            if ($model !== null && ! ($parameter->getType()?->allowsNull() ?? true)) {
                $scope->varModelBindings[$name] = $model;

                continue;
            }

            $value = $this->declaredValue($parameter, $docComment, $context);
            $collection = $this->parameterCollection($parameter, $classes, $docComment, $context, $value);

            if ($collection !== null) {
                $scope->varCollectionBindings[$name] = $collection;
            } elseif ($classes !== null) {
                $scope->varDeclaredBindings[$name] = $classes;
            }

            if ($value !== null) {
                $scope->bindDeclared($name, $value);
            }
        }
    }

    /**
     * The request class a parameter's named type declares, nullable or not, else null.
     *
     * @return class-string<Request>|null
     */
    private function requestClass(ReflectionParameter $parameter): ?string
    {
        $type = $parameter->getType();
        $class = $type instanceof ReflectionNamedType ? $type->getName() : null;

        return $class !== null && is_a($class, Request::class, true) ? $class : null;
    }

    /**
     * The classes a parameter's native type names when every arm but `null` is a loadable class, `self` and `parent`
     * read against the class that declares it, as PHP 8.4 and a trait's method leave them as written; else null.
     *
     * @return non-empty-list<class-string>|null
     */
    private function nativeClasses(ReflectionParameter $parameter): ?array
    {
        $declaring = $parameter->getDeclaringClass()?->getName() ?? '';

        return DeclaredClasses::nativeClasses($parameter->getType(), $declaring, $declaring);
    }

    /**
     * The collection a method parameter's `@param` generic declares over its native classes and the value it reads as;
     * null for a variadic one, a native type naming no class, or a value that does not read.
     *
     * @param  non-empty-list<class-string>|null  $classes  the classes the native type names
     * @param  ReflectionClass<object>  $context
     * @param  ValueExpressionResult|null  $value
     * @return CollectionBinding|null
     */
    private function parameterCollection(
        ReflectionParameter $parameter,
        ?array $classes,
        string $docComment,
        ReflectionClass $context,
        ?array $value,
    ): ?array {
        return $value === null || $parameter->isVariadic() || ($parameter->hasType() && $classes === null)
            ? null
            : $this->declaredCollection($docComment, $parameter->getName(), $context, $classes, $value);
    }

    /**
     * The collection a parameter's `@param` generic declares, as `Collection<int, Comment>` does: its classes, narrowed
     * to the native ones where those are narrower, its element, a concrete model the run publishes, its kind of key and
     * the value it reads as; null for any other `@param`, or a native type that is no collection of it.
     *
     * @param  ReflectionClass<object>  $context  the class or trait whose file's imports resolve the `@param`
     * @param  non-empty-list<class-string>|null  $native  the classes the native type names, null where it has none
     * @param  ValueExpressionResult  $value
     * @return CollectionBinding|null
     */
    private function declaredCollection(string $docComment, string $name, ReflectionClass $context, ?array $native, array $value): ?array
    {
        $tag = resolve(PropertyDocblockTypeReader::class)->extractParamTag($docComment, $name, $context);
        $generic = $tag === null ? null : DeclaredClasses::collectionGeneric($tag, $context);
        $documented = $tag === null ? null : DeclaredClasses::docblockClasses($tag, $context, $context->getName(), $context->getName());

        if ($generic === null
            || $generic['element'] === null
            || $documented === null
            || ! ValueResult::everyModelPublished([$generic['element']])
        ) {
            return null;
        }

        $classes = match (true) {
            $native === null || new ReceiverType($documented)->within($native) => $documented,
            new ReceiverType($native)->within($documented) => $native,
            default => null,
        };

        return $classes !== null && new ReceiverType($classes)->within([Enumerable::class])
            ? ['type' => $value['type'], 'modelFqcn' => $generic['element'], 'classes' => $classes, 'key' => $generic['key']]
            : null;
    }

    /**
     * The value a parameter holds by its declaration, a list of it for a variadic one; null when the declaration is
     * too vague to publish or names a model with no published file.
     *
     * @param  ReflectionClass<object>  $context
     * @return ValueExpressionResult|null
     */
    private function declaredValue(ReflectionParameter $parameter, string $docComment, ReflectionClass $context): ?array
    {
        return $this->heldValue(
            resolve(ReflectedTypeAcceptor::class)->accept(
                LaravelTsPublish::resolveReflectionType($parameter->getType(), $parameter->getDeclaringClass()),
            ),
            $parameter->getName(),
            $parameter->isVariadic(),
            $docComment,
            $context,
        );
    }

    /**
     * The value a parameter holds by its native type, else by its `@param` where that is too vague, a list of it for a
     * variadic one; null when neither is precise enough to publish or it names a model with no published file.
     *
     * @param  ValueExpressionResult|null  $native
     * @param  ReflectionClass<object>  $context  the class or trait whose file's imports resolve the `@param`
     * @return ValueExpressionResult|null
     */
    private function heldValue(?array $native, string $name, bool $variadic, string $docComment, ReflectionClass $context): ?array
    {
        $value = $native;

        if ($value === null || TsTypeString::isVagueTsType($value['type'])) {
            $reader = resolve(PropertyDocblockTypeReader::class);
            $tag = $reader->extractParamTag($docComment, $name, $context);
            $documented = $tag === null ? null : $reader->readDeclared($tag, $context);
            $value = $documented !== null && TsTypeString::documentedWins($value['type'] ?? 'unknown', $documented['type'])
                ? $documented
                : $value;
        }

        if (! ValueResult::isPublishableReading($value)) {
            return null;
        }

        return $variadic
            ? [...$value, 'type' => ValueResult::arrayWrapType(DeclaredArms::markedNull($value['type'])), 'optional' => false]
            : [...$value, 'type' => DeclaredArms::markedNull($value['type']), 'optional' => false];
    }

    /**
     * What a closure parameter's native type names, read as resolveReflectionType() reads a method parameter's, an
     * `= null` default adding `null` as PHP does, `self` and `parent` as the classes the scope binds them to; null for
     * no type, an intersection, or a `parent` the declaring class lacks.
     *
     * @return TypeScriptTypeInfo|null
     */
    private function closureTypeInfo(Param $param, AnalysisScope $scope): ?array
    {
        $type = $param->type;
        $arms = match (true) {
            $type instanceof NullableType => [$type->type],
            $type instanceof UnionType => $type->types,
            $type instanceof Identifier, $type instanceof Name => [$type],
            default => [],
        };
        $infos = [];

        foreach ($arms as $arm) {
            $name = match (true) {
                $arm instanceof Identifier => $arm->toString(),
                $arm instanceof Name => self::typeClassName($arm, $scope),
                default => null,
            };

            if ($name === null) {
                return null;
            }

            $infos[] = LaravelTsPublish::toTsType($name);
        }

        if ($infos === []) {
            return null;
        }

        $info = count($infos) === 1 ? $infos[0] : LaravelTsPublish::mergeTypeScriptInfos($infos);

        return $type instanceof NullableType || self::defaultsToNull($param)
            ? [...$info, 'type' => TsTypeString::withNullArm($info['type'])]
            : $info;
    }
}
