<?php

declare(strict_types=1);

namespace AbeTwoThree\LaravelTsPublish\Ast\Values;

use AbeTwoThree\LaravelTsPublish\Ast\Analysis\AnalysisScope;
use AbeTwoThree\LaravelTsPublish\Ast\Analysis\DroppedUnionArms;
use AbeTwoThree\LaravelTsPublish\Ast\Concerns\InspectsAstNodes;
use AbeTwoThree\LaravelTsPublish\Ast\Contracts\ExpressionEngine;
use AbeTwoThree\LaravelTsPublish\Ast\Contracts\ExpressionHandler;
use AbeTwoThree\LaravelTsPublish\Ast\Enums\EnumValueTypes;
use AbeTwoThree\LaravelTsPublish\Ast\Receivers\DeclaredClasses;
use AbeTwoThree\LaravelTsPublish\Dtos\Contracts\Datable;
use AbeTwoThree\LaravelTsPublish\Facades\JsEmitter;
use AbeTwoThree\LaravelTsPublish\Facades\LaravelTsPublish;
use AbeTwoThree\LaravelTsPublish\Support\ClassTypeOverride;
use AbeTwoThree\LaravelTsPublish\Support\ImportMaps;
use AbeTwoThree\LaravelTsPublish\Support\PhpArrayKey;
use AbeTwoThree\LaravelTsPublish\Support\StringSerialization;
use AbeTwoThree\LaravelTsPublish\Support\TsTypeShape;
use AbeTwoThree\LaravelTsPublish\Support\TypeStrings\ArrayArms;
use BackedEnum;
use DateTimeInterface;
use Illuminate\Contracts\Support\Arrayable;
use Illuminate\Contracts\Support\Responsable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Collection;
use PhpParser\ConstExprEvaluationException;
use PhpParser\ConstExprEvaluator;
use PhpParser\Node\Arg;
use PhpParser\Node\Expr;
use PhpParser\Node\Expr\Array_;
use PhpParser\Node\Expr\ArrayItem;
use PhpParser\Node\Expr\ClassConstFetch;
use PhpParser\Node\Expr\ConstFetch;
use PhpParser\Node\Expr\FuncCall;
use PhpParser\Node\Expr\New_;
use PhpParser\Node\Expr\PropertyFetch;
use PhpParser\Node\Expr\StaticCall;
use PhpParser\Node\Identifier;
use PhpParser\Node\Name;
use PhpParser\Node\Scalar\Int_;
use PhpParser\Node\Scalar\String_;
use ReflectionClass;
use Throwable;
use UnitEnum;

/**
 * Resolves `SomeClass::CONSTANT` value expressions and `SomeClass::class` arguments via reflection, and types
 * any other constant expression, such as a parameter default, by evaluating it.
 *
 * @phpstan-import-type ValueExpressionResult from ExpressionHandler
 * @phpstan-import-type TypesImportMap from Datable
 *
 * @internal
 */
final class ValueResolver
{
    use InspectsAstNodes;

    /** Total-element cap for a class constant's array before it bails to unknown; see constantArrayWithinLimits(). */
    private const int MAX_CONSTANT_ARRAY_ELEMENTS = 200;

    /** Nesting-depth cap for a class constant's array before it bails to unknown; see constantArrayWithinLimits(). */
    private const int MAX_CONSTANT_ARRAY_DEPTH = 5;

    /**
     * Resolve a `SomeClass::class` argument node to its FQCN.
     */
    public function resolveClassConstArgument(Expr $expr): ?string
    {
        if ($expr instanceof ClassConstFetch
            && $expr->class instanceof Name
            && $expr->name instanceof Identifier
            && strtolower($expr->name->toString()) === 'class'
        ) {
            return $expr->class->toString();
        }

        return null;
    }

    /**
     * Resolve `SomeClass::CONSTANT` or `SomeEnum::Case` as a value expression. Reads the constant via reflection and
     * feeds its PHP value through resolveConstantValue(), so a case types as its enum, as a constant holding one does.
     * Returns null for anything not a resolvable constant.
     *
     * A plain enum's case under AnalysisScope::$casesAsLiterals types as the value it sends instead, as
     * resolveConstantValue() says.
     *
     * @return ValueExpressionResult|null
     */
    public function resolveClassConstant(ClassConstFetch $expr, AnalysisScope $scope): ?array
    {
        if (! $expr->class instanceof Name || ! $expr->name instanceof Identifier) {
            return null; // @codeCoverageIgnore
        }

        $constName = $expr->name->toString();

        // `Foo::class`/`Foo::CLASS` (the keyword is case-insensitive) is a compile-time magic
        // constant, not a real declared one — reflection can't read it. It is a string at runtime.
        if (strtolower($constName) === 'class') {
            return ['type' => 'string', 'optional' => false];
        }

        $className = $this->constantClassName($expr->class, $scope);

        if ($className === null || ! DeclaredClasses::isValueClass($className)) {
            return null;
        }

        $classReflection = new ReflectionClass($className);

        if (! $classReflection->hasConstant($constName)) {
            return null;
        }

        $constantReflection = $classReflection->getReflectionConstant($constName);

        if ($constantReflection === false) {
            return null; // @codeCoverageIgnore
        }

        try {
            $value = $constantReflection->getValue();
        } catch (Throwable) {
            // The initializer can reference another undefined constant; PHP evaluates a class
            // constant's value lazily, so that only surfaces here, not at class-load time.
            return null;
        }

        return $this->resolveConstantValue($value, $scope->casesAsLiterals);
    }

    /**
     * Evaluate a constant expression, such as a parameter default, as PHP does, reading every constant and enum
     * property it names the way evaluateFallback() describes.
     *
     * @throws ConstExprEvaluationException for a value it cannot know, such as `new`, a magic constant or a variable
     */
    public function evaluateConstantExpression(Expr $expr, AnalysisScope $scope): mixed
    {
        $evaluator = null;
        $evaluator = new ConstExprEvaluator(function (Expr $node) use ($scope, &$evaluator): mixed {
            /** @var ConstExprEvaluator $evaluator */
            return $this->evaluateFallback($node, $scope, $evaluator);
        });

        return $evaluator->evaluateSilently($expr);
    }

    /**
     * Convert an evaluated constant value, such as a class constant's, into a TS type, recursing into arrays, or null
     * when it cannot be typed. A scalar leaf maps by its PHP type; a value that is another enum's case resolves to
     * that enum.
     *
     * With $casesAsLiterals, a case of an enum no override retypes types as what json_encode() writes it as instead, at
     * any depth, and a case it cannot write, a pure or a `JsonSerializable` enum's, as nothing.
     *
     * @return ValueExpressionResult|null
     */
    public function resolveConstantValue(mixed $value, bool $casesAsLiterals = false): ?array
    {
        if (is_array($value)) {
            return $this->analyzeConstantArrayValue($value, $casesAsLiterals);
        }

        if ($casesAsLiterals && $value instanceof UnitEnum && LaravelTsPublish::retypedEnumType($value::class) === null) {
            return EnumValueTypes::caseValue($value);
        }

        // A constant's initializer may itself be another class's enum case (`Status::Live`), which getValue() hands
        // back as the enum instance rather than a scalar. A case keeps its enum channel beside an override's import:
        // the channel names the enum for a receiver or a wrap, and a sink drops a name the type never spells.
        if ($value instanceof UnitEnum) {
            $info = LaravelTsPublish::toTsType($value::class);

            return [
                ...ValueResult::withAttributeChannels(['type' => $info['type'], 'optional' => false], $info),
                'directEnumFqcn' => $value::class,
            ];
        }

        return match (true) {
            is_null($value) => ['type' => 'null', 'optional' => false],
            is_bool($value) => ['type' => 'boolean', 'optional' => false],
            is_int($value), is_float($value) => ['type' => 'number', 'optional' => false],
            is_string($value) => ['type' => 'string', 'optional' => false],
            default => null,
        };
    }

    /**
     * The TypeScript type of a constant expression, or null for any other.
     */
    public function constantType(Expr $value, AnalysisScope $scope): ?string
    {
        try {
            return $this->resolveConstantValue($this->evaluateConstantExpression($value, $scope))['type'] ?? null;
        } catch (ConstExprEvaluationException) {
            return null;
        }
    }

    /**
     * Type an array literal json_encode() writes as a list, keyless or keyed 0 to n-1, as that list; null for an empty
     * one, one with any other keys or a by-ref item, or one spreading anything but a list. A constant one is typed as a
     * parameter default is.
     *
     * @return ValueExpressionResult|null
     */
    public function resolveListLiteral(Array_ $list, AnalysisScope $scope, ExpressionEngine $engine): ?array
    {
        $items = $this->listItems($list->items);

        if ($items === null) {
            return null;
        }

        try {
            $value = $this->evaluateConstantExpression($list, $scope);
            $constant = is_array($value) && array_is_list($value)
                ? $this->resolveConstantValue($value, $scope->casesAsLiterals)
                : null;

            if ($constant !== null) {
                return [...$constant, 'listKeys' => true];
            }
        } catch (ConstExprEvaluationException) {
        }

        // A literal that is no list is read again as an object, so this read keeps no drop, warning or audit entry.
        return DroppedUnionArms::provisional(
            fn (): ?array => $this->listedElements($items, $engine),
            static fn (?array $list): bool => $list !== null,
        );
    }

    /**
     * The keys an array literal holds, as PHP stores them, where no item unpacks and each key a constant expression
     * names: a keyless item numbered past the largest int key, a decimal-integer string as an int. Null otherwise.
     *
     * @return list<int|string>|null
     */
    public function literalKeys(Array_ $array, AnalysisScope $scope): ?array
    {
        $keys = [];

        try {
            foreach ($array->items as $item) {
                if ($item->unpack || ($item->key === null && array_key_exists(PHP_INT_MAX, $keys))) {
                    return null;
                }

                if ($item->key === null) {
                    $keys[] = true;

                    continue;
                }

                $key = $this->evaluateConstantExpression($item->key, $scope);

                if (! is_int($key) && ! is_string($key)) {
                    return null;
                }

                $keys[$key] = true;
            }
        } catch (ConstExprEvaluationException) {
            return null;
        }

        return array_keys($keys);
    }

    /**
     * Type `new X(...)` of a class that is not a resource as json_encode() writes X, or null where that is not known,
     * as resolveSerializedObject() reads X.
     *
     * @return ValueExpressionResult|null
     */
    public function resolveSerializedNew(New_ $new): ?array
    {
        return $new->class instanceof Name ? $this->resolveSerializedObject($new->class->toString()) : null;
    }

    /**
     * Type an object of a class that is not a resource as json_encode() writes it, or null where that is not known.
     *
     * The class's override answers first, whoever serializes it, unless it is a model, whose JSON depends on its
     * runtime attributes, casts and hidden fields, or an API resource, which publishes as itself.
     *
     * Otherwise a model declines, and so does a class Inertia sends by its toArray(), toResponse() or
     * toInertiaProperty(), none of which json_encode() calls. The value is an object, which an API resource's filter
     * never enters, so it keeps its keys, and which Inertia replaces under a dotted key unless it is `Arrayable`.
     *
     * @return ValueExpressionResult|null
     */
    public function resolveSerializedObject(string $class): ?array
    {
        $result = ClassTypeOverride::appliesToNew($class)
            ? resolve(ReflectedTypeAcceptor::class)->accept(LaravelTsPublish::toTsType($class))
            : ($this->resolveStringSerializedObject($class) ?? $this->resolveClassSerializedObject($class));

        if ($result === null) {
            return null;
        }

        $result = [...$result, 'keepsKeys' => true];

        return is_a($class, Arrayable::class, true) ? $result : ValueResult::closeToDottedKeys($result);
    }

    /**
     * The `collect($items)` call `new Collection($items)` encodes as, or null for any other `new`.
     */
    public function collectCall(New_ $new): ?FuncCall
    {
        if (! $new->class instanceof Name || $new->class->toString() !== Collection::class || count($new->args) !== 1) {
            return null;
        }

        $arg = $new->args[0];

        // Passed by position: a named argument is `items:` here, but `value:` to collect().
        return $arg instanceof Arg && ! $arg->unpack
            ? new FuncCall(new Name('collect'), [new Arg($arg->value)], $new->getAttributes())
            : null;
    }

    /**
     * Type an object of a class by the string json_encode() writes it as, whatever TS name the package publishes the
     * class under: `string`, or `string | null` for a nullable one; null for any other class. A date takes
     * `toTsType()`'s type.
     *
     * @return ValueExpressionResult|null
     */
    private function resolveStringSerializedObject(string $class): ?array
    {
        $type = StringSerialization::jsonStringType($class);

        if ($type === null) {
            return null;
        }

        // So timestamps_as_date publishes a Carbon date here as `Date`, as it does everywhere else.
        return [
            'type' => is_a($class, DateTimeInterface::class, true) ? LaravelTsPublish::toTsType($class)['type'] : $type,
            'optional' => false,
        ];
    }

    /**
     * Type an object of a class as toTsType() reads the class, or null for a class resolveSerializedObject() declines.
     *
     * @return ValueExpressionResult|null
     */
    private function resolveClassSerializedObject(string $class): ?array
    {
        if (! class_exists($class)
            || is_a($class, Model::class, true)
            || is_a($class, Arrayable::class, true)
            || is_a($class, Responsable::class, true)
            || is_a($class, 'Inertia\\ProvidesInertiaProperty', true)
        ) {
            return null;
        }

        return resolve(ReflectedTypeAcceptor::class)->accept(LaravelTsPublish::toTsType($class));
    }

    /**
     * Convert a reflected constant's array value into a TS shape: empty stays `never[]`, a keyed
     * array becomes an inline object, a plain list becomes an element array, and either bails to
     * unknown when the array exceeds constantArrayWithinLimits().
     *
     * @param  array<array-key, mixed>  $value
     * @return ValueExpressionResult|null
     */
    private function analyzeConstantArrayValue(array $value, bool $casesAsLiterals): ?array
    {
        if ($value === []) {
            return ['type' => 'never[]', 'optional' => false];
        }

        if (! $this->constantArrayWithinLimits($value)) {
            return null;
        }

        return array_is_list($value)
            ? $this->analyzeConstantListValue($value, $casesAsLiterals)
            : $this->analyzeConstantRecordValue($value, $casesAsLiterals);
    }

    /**
     * Convert a plain-list constant array into an element type: `T[]` when every element agrees,
     * `(A | B)[]` when they don't, or null (unknown) when any element can't itself be resolved.
     *
     * @param  list<mixed>  $value
     * @return ValueExpressionResult|null
     */
    private function analyzeConstantListValue(array $value, bool $casesAsLiterals): ?array
    {
        /** @var array<string, string> $types identity => type */
        $types = [];
        $embeddedEnumFqcns = [];
        /** @var TypesImportMap $customImports */
        $customImports = [];

        foreach ($value as $item) {
            $itemResult = $this->resolveConstantValue($item, $casesAsLiterals);

            if ($itemResult === null || $itemResult['type'] === 'unknown') {
                return null;
            }

            // An element repeats another only when the enums behind its tokens match too: two enums share a type name.
            $itemFqcns = $this->collectConstantEnumFqcns($itemResult);
            $identity = implode("\0", [$itemResult['type'], ...$itemFqcns]);

            if (isset($types[$identity])) {
                continue;
            }

            $types[$identity] = $itemResult['type'];
            $embeddedEnumFqcns = [...$embeddedEnumFqcns, ...$itemFqcns];
            $customImports = ImportMaps::merge($customImports, $itemResult['customImports'] ?? []);
        }

        // Joined first, since listType() would keep one of two elements that print alike.
        $result = ['type' => TsTypeShape::listType([implode(' | ', $types)]), 'optional' => false];

        if ($embeddedEnumFqcns !== []) {
            // One entry per token of the kept elements, in order: aliasPropertyType() walks this list positionally.
            $result['embeddedEnumFqcns'] = $embeddedEnumFqcns;
        }

        return $customImports === [] ? $result : [...$result, 'customImports' => $customImports];
    }

    /**
     * Convert a keyed constant array into an inline object, formatted the same way
     * analyzeInlineArray() builds one. A member that can't itself be resolved types as `unknown`
     * rather than failing the whole shape, matching analyzeReturnArray()'s per-property behaviour.
     *
     * An int key, as in `[200 => 'OK', 404 => 'Not Found']`, prints as the key `json_encode()` writes, `"200"`.
     *
     * @param  array<array-key, mixed>  $value
     * @return ValueExpressionResult
     */
    private function analyzeConstantRecordValue(array $value, bool $casesAsLiterals): array
    {
        $parts = [];
        $embeddedEnumFqcns = [];
        /** @var TypesImportMap $customImports */
        $customImports = [];

        foreach ($value as $key => $item) {
            $itemResult = $this->resolveConstantValue($item, $casesAsLiterals) ?? ValueResult::unknown();
            $formattedKey = JsEmitter::validJsObjectKey((string) $key);
            $parts[] = "{$formattedKey}: {$itemResult['type']}";
            $embeddedEnumFqcns = [...$embeddedEnumFqcns, ...$this->collectConstantEnumFqcns($itemResult)];
            $customImports = ImportMaps::merge($customImports, $itemResult['customImports'] ?? []);
        }

        $result = ['type' => '{ '.implode('; ', $parts).' }', 'optional' => false];

        if ($embeddedEnumFqcns !== []) {
            // Never deduped: each key has its own slot in the rendered object, so a repeated enum
            // is a real repeat aliasPropertyType() must walk positionally, same as an inline array.
            $result['embeddedEnumFqcns'] = $embeddedEnumFqcns;
        }

        return $customImports === [] ? $result : [...$result, 'customImports' => $customImports];
    }

    /**
     * Gather the enum FQCNs a resolved constant element carries — its own directEnumFqcn (a bare
     * enum-case leaf) plus any already-embedded ones (a nested list/record containing one) — so
     * analyzeConstantListValue()/analyzeConstantRecordValue() can propagate them to their caller via
     * the same embeddedEnumFqcns channel analyzeInlineArray() uses to make the import land.
     *
     * @param  ValueExpressionResult  $itemResult
     * @return list<class-string>
     */
    private function collectConstantEnumFqcns(array $itemResult): array
    {
        /** @var list<class-string> $fqcns */
        $fqcns = $itemResult['embeddedEnumFqcns'] ?? [];

        if (isset($itemResult['directEnumFqcn'])) {
            $fqcns[] = $itemResult['directEnumFqcn'];
        }

        return $fqcns;
    }

    /**
     * A list literal's items read as the list json_encode() writes; null where one spreads anything but a list.
     *
     * @param  list<ArrayItem>  $items
     * @return ValueExpressionResult|null
     */
    private function listedElements(array $items, ExpressionEngine $engine): ?array
    {
        $elements = [];
        $listed = true;

        foreach ($items as $item) {
            $element = $engine->reading()->arrayValue($engine->resolve($item->value));

            // A spread copies the string keys of an array keyed by anything, such as PHPDoc's `T[]`, into this one.
            $listed = $listed && (! $item->unpack || ($element['listKeys'] ?? false) || ! ArrayArms::holdsList($element['type']));

            if ($item->unpack) {
                $elementType = $this->spreadListElementType($element['type']);

                if ($elementType === null) {
                    return null;
                }

                // A spread copies a collection's items into this array, where a resource's filter enters each one.
                unset($element['keepsKeys']);
                $element = [...$element, 'type' => $elementType];
            }

            $elements[] = $element;
        }

        // Every element is present in every response, so one no rule types cannot be left out as a union arm is.
        if (array_any($elements, fn (array $element): bool => $element['type'] === 'unknown')) {
            return ['type' => 'unknown[]', 'optional' => false, ...($listed ? ['listKeys' => true] : [])];
        }

        // A missing when*() element drops its `optional`: an API resource removes it and re-indexes the rest.
        $union = ValueResult::unionResults($elements);

        unset($union['listKeys']);

        return [...$union, 'type' => ValueResult::arrayWrapType($union['type']), 'optional' => false, ...($listed ? ['listKeys' => true] : [])];
    }

    /**
     * The items of a literal json_encode() writes as a list, or null for any other literal.
     *
     * A keyless item takes the next int key, as PHP gives it, and a key written twice keeps its first position with its
     * last value. A spread's keys are unknown, so only a keyless literal may hold one.
     *
     * @param  array<ArrayItem>  $items
     * @return list<ArrayItem>|null
     */
    private function listItems(array $items): ?array
    {
        if ($items === [] || array_any($items, fn (ArrayItem $item): bool => $item->byRef)) {
            return null;
        }

        if (array_all($items, fn (ArrayItem $item): bool => $item->key === null)) {
            return array_values($items);
        }

        $stored = [];
        $next = 0;

        foreach ($items as $item) {
            $key = match (true) {
                $item->key === null => $next,
                $item->key instanceof Int_ => $item->key->value,
                $item->key instanceof String_ => PhpArrayKey::storedInt($item->key->value),
                default => null,
            };

            if ($key === null || $item->unpack) {
                return null;
            }

            $stored[$key] = $item;
            $next = max($next, $key + 1);
        }

        return array_is_list($stored) ? $stored : null;
    }

    /**
     * The element type of the list a spread adds, or null for any other type.
     *
     * A reflected `array` reads as `unknown[]` whatever its keys, so its string keys could survive the spread.
     */
    private function spreadListElementType(string $type): ?string
    {
        $element = count(TsTypeShape::splitTopLevel($type, ['|', '&'])) === 1 ? TsTypeShape::elementType($type) : null;

        return $element === 'unknown' ? null : $element;
    }

    /**
     * Guard a constant array against inlining an unreadable type: too many total elements or nested too deep. Both
     * limits are generous for a config-shaped constant, such as a nested array two levels deep with about a dozen
     * elements, while blocking a large external lookup table from bloating every resource that references it.
     *
     * @param  array<array-key, mixed>  $value
     */
    private function constantArrayWithinLimits(array $value): bool
    {
        // A flat list types as one `T[]` however long, so only an array that inlines a shape per element is capped.
        if (count($value, COUNT_RECURSIVE) > self::MAX_CONSTANT_ARRAY_ELEMENTS
            && ! (array_is_list($value) && array_all($value, fn (mixed $item): bool => ! is_array($item)))
        ) {
            return false;
        }

        return $this->constantArrayDepth($value) <= self::MAX_CONSTANT_ARRAY_DEPTH;
    }

    /**
     * Compute the deepest nesting level of an array, counting the array itself as depth 1.
     *
     * @param  array<array-key, mixed>  $value
     */
    private function constantArrayDepth(array $value, int $depth = 1): int
    {
        $deepest = $depth;

        foreach ($value as $item) {
            if (is_array($item)) {
                $deepest = max($deepest, $this->constantArrayDepth($item, $depth + 1));
            }
        }

        return $deepest;
    }

    /**
     * ConstExprEvaluator's fallback: a class constant or enum case through reflection, a global constant as defined
     * where the types are published, an enum case's `->name` or `->value`, or the cases an enum's `cases()` lists.
     *
     * @throws ConstExprEvaluationException for any other node
     */
    private function evaluateFallback(Expr $expr, AnalysisScope $scope, ConstExprEvaluator $evaluator): mixed
    {
        return match (true) {
            $expr instanceof ClassConstFetch => $this->evaluateClassConstFetch($expr, $scope),
            $expr instanceof ConstFetch => $this->evaluateGlobalConstant($expr),
            $expr instanceof PropertyFetch => $this->evaluateEnumProperty($expr, $evaluator),
            $expr instanceof StaticCall => $this->evaluateEnumCases($expr, $scope),
            default => throw new ConstExprEvaluationException("Expression of type {$expr->getType()} cannot be evaluated"),
        };
    }

    /**
     * The value of the class constant or enum case a constant expression names, read through reflection since a
     * default may name a constant only its own class can see.
     *
     * @throws ConstExprEvaluationException for a computed name, or a constant that cannot be read
     */
    private function evaluateClassConstFetch(ClassConstFetch $expr, AnalysisScope $scope): mixed
    {
        if (! $expr->class instanceof Name || ! $expr->name instanceof Identifier) {
            throw new ConstExprEvaluationException('A computed class constant cannot be evaluated');
        }

        $className = $this->constantClassName($expr->class, $scope);
        $constName = $expr->name->toString();

        if ($className !== null && strtolower($constName) === 'class') {
            return $className;
        }

        $constant = $className !== null && DeclaredClasses::isValueClass($className)
            ? new ReflectionClass($className)->getReflectionConstant($constName)
            : false;

        if ($constant === false) {
            throw new ConstExprEvaluationException("Constant {$className}::{$constName} cannot be read");
        }

        return $constant->getValue();
    }

    /**
     * The value of a global constant, looked up in the namespace PHP would try first, then globally.
     *
     * @throws ConstExprEvaluationException when neither is defined
     */
    private function evaluateGlobalConstant(ConstFetch $expr): mixed
    {
        $namespaced = $expr->name->getAttribute('namespacedName');

        foreach ([$namespaced instanceof Name ? $namespaced->toString() : null, $expr->name->toString()] as $name) {
            if ($name !== null && defined($name)) {
                return constant($name);
            }
        }

        throw new ConstExprEvaluationException("Constant {$expr->name->toString()} is not defined");
    }

    /**
     * The cases `E::cases()`, `self::cases()` or `static::cases()` lists, in declaration order.
     *
     * @return list<UnitEnum>
     *
     * @throws ConstExprEvaluationException for any other static call
     */
    private function evaluateEnumCases(StaticCall $call, AnalysisScope $scope): array
    {
        $className = $call->class instanceof Name ? $this->constantClassName($call->class, $scope) : null;

        if ($className === null
            || ! enum_exists($className)
            || ! $call->name instanceof Identifier
            || $call->name->toLowerString() !== 'cases'
            || $call->args !== []
        ) {
            throw new ConstExprEvaluationException('Only an enum\'s cases() can be evaluated');
        }

        return $className::cases();
    }

    /**
     * The `->name` or `->value` of the enum case a constant expression reads.
     *
     * @throws ConstExprEvaluationException for any other property, or a receiver that is not an enum case
     */
    private function evaluateEnumProperty(PropertyFetch $expr, ConstExprEvaluator $evaluator): int|string
    {
        $case = $expr->name instanceof Identifier ? $evaluator->evaluateDirectly($expr->var) : null;
        $property = $expr->name instanceof Identifier ? $expr->name->toString() : '';

        return match (true) {
            $case instanceof UnitEnum && $property === 'name' => $case->name,
            $case instanceof BackedEnum && $property === 'value' => $case->value,
            default => throw new ConstExprEvaluationException("Property {$property} of an enum case cannot be read"),
        };
    }
}
