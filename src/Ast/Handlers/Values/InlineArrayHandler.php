<?php

declare(strict_types=1);

namespace AbeTwoThree\LaravelTsPublish\Ast\Handlers\Values;

use AbeTwoThree\LaravelTsPublish\Ast\Analysis\AnalysisScope;
use AbeTwoThree\LaravelTsPublish\Ast\Analysis\Fold\LiteralArms;
use AbeTwoThree\LaravelTsPublish\Ast\Analysis\Fold\LiteralWrites;
use AbeTwoThree\LaravelTsPublish\Ast\Analysis\Reading;
use AbeTwoThree\LaravelTsPublish\Ast\Analysis\SealLedger;
use AbeTwoThree\LaravelTsPublish\Ast\Arrays\Ops\ShapeSpread;
use AbeTwoThree\LaravelTsPublish\Ast\Arrays\Read\ArrayShapes;
use AbeTwoThree\LaravelTsPublish\Ast\Arrays\Read\KeyMarks;
use AbeTwoThree\LaravelTsPublish\Ast\Arrays\Shape\ArrayShape;
use AbeTwoThree\LaravelTsPublish\Ast\Arrays\Shape\SpreadClaims;
use AbeTwoThree\LaravelTsPublish\Ast\Concerns\InspectsAstNodes;
use AbeTwoThree\LaravelTsPublish\Ast\Contracts\ExpressionEngine;
use AbeTwoThree\LaravelTsPublish\Ast\Contracts\ExpressionHandler;
use AbeTwoThree\LaravelTsPublish\Ast\Receivers\ReceiverClassResolver;
use AbeTwoThree\LaravelTsPublish\Ast\Values\InlineObjectResult;
use AbeTwoThree\LaravelTsPublish\Ast\Values\ObjectMembers;
use AbeTwoThree\LaravelTsPublish\Ast\Values\ValueResolver;
use AbeTwoThree\LaravelTsPublish\Ast\Values\ValueResult;
use AbeTwoThree\LaravelTsPublish\Facades\TsNaming;
use AbeTwoThree\LaravelTsPublish\Facades\TsTypeString;
use AbeTwoThree\LaravelTsPublish\ModelAttributeResolver;
use AbeTwoThree\LaravelTsPublish\Support\PhpArrayKey;
use AbeTwoThree\LaravelTsPublish\Support\TsTypeShape;
use AbeTwoThree\LaravelTsPublish\Support\TypeStrings\VisibleGaps;
use Closure;
use Illuminate\Database\Eloquent\Model;
use PhpParser\Node\Expr;
use PhpParser\Node\Expr\Array_;
use PhpParser\Node\Expr\ArrayItem;
use PhpParser\Node\Expr\FuncCall;
use PhpParser\Node\Expr\MethodCall;
use PhpParser\Node\Expr\PropertyFetch;
use PhpParser\Node\Expr\StaticCall;
use PhpParser\Node\Expr\Variable;
use PhpParser\Node\Identifier;
use PhpParser\Node\Name;
use PhpParser\Node\Scalar\Int_;
use PhpParser\Node\Scalar\String_;

/**
 * An inline array literal: `['name' => $this->resource->name, 'value' => $this->maxSizeMb()]` becomes
 * `{ name: string; value: number }`, a list such as `[$a, $b]` a list type. Spreads of a bare named resource, a bound
 * model's or collection's toArray(), or any other value typed as one object fold into intersection arms.
 *
 * @phpstan-import-type ValueExpressionResult from ExpressionHandler
 * @phpstan-import-type InlineSpreadArm from InlineObjectResult
 * @phpstan-import-type ObjectSpreadArm from InlineObjectResult
 * @phpstan-import-type KeyedValues from ObjectMembers
 *
 * @phpstan-type ReadArm = array{
 *     arm: InlineSpreadArm|ObjectSpreadArm|null, inPlace: bool, map: ValueExpressionResult|null, mayBeEmpty: bool,
 *     value: ValueExpressionResult|null, claims: SpreadClaims,
 * }
 * @phpstan-type ClassifiedSpread = array{arm: InlineSpreadArm|ObjectSpreadArm|null, value: ValueExpressionResult|null}
 *
 * @internal
 */
final class InlineArrayHandler implements ExpressionHandler
{
    use InspectsAstNodes;

    /**
     * Classify a spread's value expression as a bare named resource, a bound model's or collection's toArray(), or
     * any other value typed as one object: the arms an inline array's intersection is built from. Shared with
     * ResourceAstAnalyzer's top-level flatten path, so the two never diverge on the same shape.
     *
     * @return InlineSpreadArm|ObjectSpreadArm|null
     */
    public static function classifySpreadArm(Expr $expr, AnalysisScope $scope, ExpressionEngine $engine): ?array
    {
        return self::classifiedSpread($expr, $scope, $engine)['arm'];
    }

    /**
     * classifySpreadArm()'s arm for a spread's value, beside the value it resolved the spread to, where it resolved it.
     *
     * @return ClassifiedSpread
     */
    public static function classifiedSpread(Expr $expr, AnalysisScope $scope, ExpressionEngine $engine): array
    {
        $modelFqcn = self::spreadModelToArrayFqcn($expr, $scope);

        if ($modelFqcn !== null) {
            return ['arm' => ['fqcn' => $modelFqcn, 'isModel' => true, 'isCollection' => false], 'value' => null];
        }

        $collectionFqcn = self::spreadCollectionToArrayFqcn($expr, $scope);

        if ($collectionFqcn !== null) {
            return ['arm' => ['fqcn' => $collectionFqcn, 'isModel' => true, 'isCollection' => true], 'value' => null];
        }

        $chain = self::spreadRelationChainFqcn($expr, $scope);

        if ($chain !== null) {
            return ['arm' => ['fqcn' => $chain['fqcn'], 'isModel' => true, 'isCollection' => $chain['isCollection']], 'value' => null];
        }

        $spreadResult = ValueResult::unsplit($engine->resolve($expr));

        if (isset($spreadResult['resourceFqcn'])
            && $spreadResult['type'] === TsNaming::resourceTypeName($spreadResult['resourceFqcn'])) {
            return ['arm' => ['fqcn' => $spreadResult['resourceFqcn'], 'isModel' => false, 'isCollection' => false], 'value' => $spreadResult];
        }

        // Spreading null throws, so a null arm sets no key, and a gap arm names none. A class no generated file exports
        // would be a token with no import behind it. A resolved resource's restated keys are one object, though an
        // intersection.
        $type = TsTypeString::withoutNullArm(VisibleGaps::aside($spreadResult['type'])[0]);
        $arm = (self::isObjectType($type) || isset($spreadResult['resolvedFqcn'])) && ValueResult::namesOnlyExportedClasses($spreadResult)
            ? ['type' => $type, 'result' => $spreadResult]
            : null;

        return ['arm' => $arm, 'value' => $spreadResult];
    }

    /**
     * An array literal's items with each spread of a literal keyed only by names PHP keeps strings replaced by that
     * literal's own items, which PHP writes where the spread stands. A spread of any other value stays, as does a
     * literal $staysSpread takes by its index.
     *
     * @param  array<ArrayItem>  $items
     * @param  (Closure(int): bool)|null  $staysSpread
     * @return list<ArrayItem>
     */
    public static function withNamedLiteralSpreadsInlined(array $items, ?Closure $staysSpread = null): array
    {
        $inlined = [];

        foreach (array_values($items) as $index => $item) {
            if ($item->unpack && $item->value instanceof Array_ && self::namesEveryKey($item->value)
                && ($staysSpread === null || ! $staysSpread($index))) {
                array_push($inlined, ...$item->value->items);

                continue;
            }

            $inlined[] = $item;
        }

        return $inlined;
    }

    /**
     * Whether the item loops read a spread by the value it holds: not a `$this->`, `self::`, `static::` or `parent::`
     * call nor a call of the class's own method they flatten themselves, a model's or collection's toArray() whose arm
     * the print names, nor the keys a returned variable's walk holds already. A PHP function's value is read.
     */
    public static function readsSpreadByValue(Expr $value, AnalysisScope $scope): bool
    {
        $relative = $value instanceof StaticCall && $value->class instanceof Name
            && in_array($value->class->toLowerString(), ['self', 'static', 'parent'], true);
        $ownCall = $value instanceof FuncCall
            && (! $value->name instanceof Name || $scope->declaringClass->hasMethod($value->name->getLast()));

        return ! AnalysisScope::isWalkAlias($value) && ! $relative && ! $ownCall
            && ! ($value instanceof MethodCall && $value->var instanceof Variable && $value->var->name === 'this')
            && self::spreadModelToArrayFqcn($value, $scope) === null
            && self::spreadCollectionToArrayFqcn($value, $scope) === null
            && self::spreadRelationChainFqcn($value, $scope) === null;
    }

    /**
     * The keys a spread writes where it stands, each with its value, as ArrayShapes::keys() reads them, where the item
     * loops read its whole value; null for any other spread, and for one whose signature holds a key's namesake, which
     * planArms() keeps an arm for. The item loop writes these keys over the keys before the spread, so no arm holds them.
     *
     * @param  ValueExpressionResult  $result  the spread's value
     * @return KeyedValues|null
     */
    public static function spreadKeys(Expr $value, array $result, AnalysisScope $scope): ?array
    {
        $result = ValueResult::unsplit($result);

        return self::readsWholeObject($value, $result, $scope) && ! ArrayShapes::signatureHoldsNamesake($result)
            ? ArrayShapes::keys($result, $value, $scope)
            : null;
    }

    /**
     * The value a spread may write under any key, as ArrayShapes::mapValue() reads it, where the item loops read its
     * whole value; null for any other spread.
     *
     * @param  ValueExpressionResult  $result  the spread's value
     * @return ValueExpressionResult|null the map's value, with the classes behind its tokens but no custom import
     */
    public static function spreadSignature(Expr $value, array $result, AnalysisScope $scope): ?array
    {
        $result = ValueResult::unsplit($result);

        return ArrayShapes::spreadObject($result) !== null && self::readsWholeValue($value, $result, $scope)
            ? ArrayShapes::mapValue($result, $scope->carriesImports)
            : null;
    }

    /**
     * A spread's value as the shape its item loop records, an object's keys or a map's extras (ArrayShapes::of()),
     * where the item loops read its whole value; null for any other spread, and for a planned arm spreadKeys() leaves.
     *
     * @param  ValueExpressionResult  $result  the spread's value
     */
    public static function spreadShape(Expr $value, array $result, AnalysisScope $scope, bool $printsArm = false): ?ArrayShape
    {
        $result = ValueResult::unsplit($result);

        return self::readsWholeObject($value, $result, $scope) && ! ($printsArm && ArrayShapes::signatureHoldsNamesake($result))
            ? ArrayShapes::of($result, $value, $scope)
            : null;
    }

    /**
     * Record the keys a keyless spread writes where it stands, or each held key a map may write, read once
     * (spreadShape()) and recorded through ShapeSpread; true where the keys were recorded in place.
     *
     * @param  ValueExpressionResult  $result  the spread's value
     */
    public static function recordSpread(
        LiteralWrites $writes,
        Expr $value,
        array $result,
        AnalysisScope $scope,
        int $position,
        bool $printedArm = false,
    ): bool {
        $shape = self::spreadShape($value, $result, $scope);

        if ($shape === null) {
            return false;
        }

        ShapeSpread::onto($writes, $shape, $position, $value, $printedArm);

        return $shape->extras === null;
    }

    /** @return list<class-string<Expr>> */
    public function nodeClasses(): array
    {
        return [Array_::class];
    }

    /** @return ValueExpressionResult|null */
    public function resolve(Expr $expr, AnalysisScope $scope, ExpressionEngine $engine): ?array
    {
        if ($expr instanceof Array_) {
            return $this->analyzeInlineArray($expr, $scope, $engine);
        }

        return null;
    }

    /**
     * Plan which spreads of a nested literal its print keeps as arms, each classified once: one whose keys the item
     * loop writes in place, or a literal one, only where a later arm follows, as the print places every arm before the
     * keys. The value each classifying read resolved goes with the plan, for the claims it made.
     *
     * @param  array<ArrayItem>  $items  the literal's items
     * @param  (Closure(ArrayItem, bool): SpreadClaims)|null  $past  what a spread past an item may claim, given whether
     *                                                               the item stands before it here
     */
    public function planArms(
        array $items,
        AnalysisScope $scope,
        ExpressionEngine $engine,
        ?Closure $past = null,
    ): LiteralArms {
        $past = $past === null ? null : self::askedOnce($past);
        $read = [];

        // A literal naming every key is inlined, or stays a spread only where a later arm follows it too.
        foreach (array_values($items) as $index => $item) {
            if ($this->mayPrintAsArm($item) && ! ($item->value instanceof Array_ && self::namesEveryKey($item->value))) {
                $read[spl_object_id($item)] = self::readArmPast($item, array_slice($items, 0, $index), $past, $scope, $engine);
            }
        }

        $staysArm = array_map(static fn (array $spread): bool => $spread['arm'] !== null
            && (! isset($spread['arm']['result']) || (! $spread['inPlace'] && $spread['map'] === null)), $read);
        $followsOriginal = self::armsFollow(array_values($items), $staysArm);
        $inlined = self::withNamedLiteralSpreadsInlined($items, static fn (int $index): bool => $followsOriginal[$index]);
        $follows = self::armsFollow($inlined, $staysArm);
        $arms = [];
        $values = [];
        $printed = [];
        $claims = [];

        foreach ($inlined as $index => $item) {
            $claims[spl_object_id($item)] = self::claimsPast([], LiteralArms::laidBefore($item), $past);

            if (! $this->mayPrintAsArm($item)) {
                continue;
            }

            $spread = $read[spl_object_id($item)]
                ?? self::readArmPast($item, array_slice($inlined, 0, $index), $past, $scope, $engine);
            $arms[$index] = $spread['arm'];
            $values[$index] = $spread['value'];
            $claims[spl_object_id($item)] = SpreadClaims::least($claims[spl_object_id($item)], $spread['claims']);

            if ($spread['arm'] === null || ($spread['inPlace'] && ! $follows[$index])) {
                continue;
            }

            // After another item, the fold leaves a map's arm out where a key does not fit its value.
            $printed[$index] = [
                'arm' => $spread['arm'],
                'map' => $spread['map'] === null ? null : [
                    'value' => $spread['map'],
                    'checksKeys' => $index > 0,
                    'mayBeEmpty' => $spread['mayBeEmpty'],
                ],
            ];
        }

        return new LiteralArms($inlined, $follows, $arms, $printed, $values, $claims);
    }

    /**
     * Resolve `$var->toArray()` to the name of `$var`, or null when the expression is not that shape, or `$var` is read
     * past the write that ended its parameter binding, which then names no model `$var` holds.
     *
     * `$this->toArray()` is the resource's own method and is handled elsewhere, so it is excluded
     * by name — `$this` parses as a `Variable` too, which would otherwise match incidentally.
     */
    private static function spreadToArrayVarName(Expr $expr, AnalysisScope $scope): ?string
    {
        if (! $expr instanceof MethodCall
            || ! $expr->name instanceof Identifier
            || $expr->name->toString() !== 'toArray'
            || ! $expr->var instanceof Variable
            || ! is_string($expr->var->name)
            || $expr->var->name === 'this'
            || ! $scope->holdsBinding($expr->var)) {
            return null;
        }

        return $expr->var->name;
    }

    /**
     * Resolve `$var->toArray()`, where `$var` holds one model, to that model's FQCN: a closure-bound one, else the one
     * the receiver resolver names, such as a local's, but a `new` model's, which has no attributes to spread.
     *
     * @return class-string<Model>|null
     */
    private static function spreadModelToArrayFqcn(Expr $expr, AnalysisScope $scope): ?string
    {
        $varName = self::spreadToArrayVarName($expr, $scope);

        if ($varName === null || ! $expr instanceof MethodCall || ! $expr->var instanceof Variable) {
            return null;
        }

        $receivers = resolve(ReceiverClassResolver::class);
        $bound = $receivers->boundModel($expr->var, $scope);

        if ($bound !== null) {
            return $bound;
        }

        // A to-many whenLoaded param holds the whole collection, whose toArray() spreadCollectionToArrayFqcn() reads,
        // and a parameter bound to a value holds that value: neither spreads one model's shape.
        if (isset($scope->varCollectionBindings[$varName]) || isset($scope->varValueBindings[$varName])) {
            return null;
        }

        $held = $receivers->resolve($expr->var, $scope);

        if ($held === null || $held->attributeless || count($held->classes) !== 1 || $held->models() !== $held->classes) {
            return null;
        }

        $model = $held->models()[0];

        return ValueResult::namesOnlyPublishedModels([...ValueResult::unknown(), 'modelFqcn' => $model]) ? $model : null;
    }

    /**
     * Resolve `$var->toArray()`, where `$var` is a closure-bound relation collection, to its
     * element model's FQCN.
     *
     * @return class-string<Model>|null
     */
    private static function spreadCollectionToArrayFqcn(Expr $expr, AnalysisScope $scope): ?string
    {
        return self::spreadToArrayVarName($expr, $scope) !== null && $expr instanceof MethodCall && $expr->var instanceof Variable
            ? resolve(ReceiverClassResolver::class)->boundElementModel($expr->var, $scope)
            : null;
    }

    /**
     * Resolve `$this->relation[->relation...]->toArray()`, where every hop is a real relation on
     * the previous hop's model, to the terminal relation's element FQCN and its to-many-ness.
     *
     * @return array{fqcn: class-string<Model>, isCollection: bool}|null
     */
    private static function spreadRelationChainFqcn(Expr $expr, AnalysisScope $scope): ?array
    {
        if (! $expr instanceof MethodCall
            || ! $expr->name instanceof Identifier
            || $expr->name->toString() !== 'toArray'
            || $expr->isFirstClassCallable()
            || $expr->getArgs() !== []) {
            return null;
        }

        $segments = self::relationChainSegments($expr->var);

        if ($segments === null || $segments === [] || $scope->modelClass === null) {
            return null;
        }

        $resolver = resolve(ModelAttributeResolver::class);
        /** @var class-string<Model> $modelFqcn */
        $modelFqcn = $scope->modelClass;
        $isCollection = false;

        foreach ($segments as $segment) {
            // A hop past an already-to-many relation has no single model left to resolve against
            // (Post::tags() has no further relation to walk) — decline rather than guess.
            if ($isCollection) {
                return null;
            }

            $info = $resolver->resolveRelation($modelFqcn, $segment);

            if ($info['modelFqcn'] === null) {
                return null;
            }

            $modelFqcn = $info['modelFqcn'];
            $isCollection = str_ends_with($info['type'], '[]');
        }

        return ['fqcn' => $modelFqcn, 'isCollection' => $isCollection];
    }

    /**
     * Walk a `$this->a->b->c` property-fetch chain into its segment names, outermost first. Any
     * shape but a chain rooted at `$this` — a computed name, a non-`this` root — declines.
     *
     * @return list<string>|null
     */
    private static function relationChainSegments(Expr $expr): ?array
    {
        $segments = [];

        while ($expr instanceof PropertyFetch) {
            if (! $expr->name instanceof Identifier) {
                return null;
            }

            array_unshift($segments, $expr->name->toString());
            $expr = $expr->var;
        }

        return $expr instanceof Variable && is_string($expr->name) && $expr->name === 'this' ? $segments : null;
    }

    /**
     * Whether a type is one object: an object literal, a `Record`, or a `Pick<>` of a model.
     */
    private static function isObjectType(string $type): bool
    {
        return count(TsTypeString::splitTopLevelUnion($type)) === 1
            && (TsTypeShape::isObjectLike($type) || (str_starts_with($type, 'Pick<') && str_ends_with($type, '>')));
    }

    /**
     * Whether every item of a literal writes a key PHP keeps a string: a spread would renumber an int key, and add keys
     * no name names.
     */
    private static function namesEveryKey(Array_ $array): bool
    {
        return array_all($array->items, static fn (ArrayItem $item): bool => ! $item->unpack && ! $item->byRef
            && $item->key instanceof String_ && PhpArrayKey::storedInt($item->key->value) === null);
    }

    /**
     * The arm of a spread whose value is one map beside `[]`, which writes no key: the map's own, for a map beside it
     * to join; null for any other value.
     *
     * @param  ValueExpressionResult|null  $value  the spread's value
     * @return ObjectSpreadArm|null
     */
    private static function maybeEmptyMapArm(Expr $expr, ?array $value, AnalysisScope $scope): ?array
    {
        if ($value === null) {
            return null;
        }

        $map = ArrayShapes::spreadObject($value);

        return $map !== null && ValueResult::namesOnlyExportedClasses($value) && self::spreadSignature($expr, $value, $scope) !== null
            ? ['type' => $map, 'result' => [...$value, 'type' => $map]]
            : null;
    }

    /**
     * How the item loop reads a spread a print may keep as an arm, read once: the arm it classifies as, whether its
     * keys are written in place, else the value a map it holds may write under any key, the value it resolved, and
     * what it may claim (readArmPast()).
     *
     * @return ReadArm
     */
    private static function readArm(ArrayItem $item, AnalysisScope $scope, ExpressionEngine $engine): array
    {
        $classified = self::classifiedSpread($item->value, $scope, $engine);
        $arm = $classified['arm'] ?? self::maybeEmptyMapArm($item->value, $classified['value'], $scope);
        $inPlace = isset($arm['result']) && self::spreadKeys($item->value, $arm['result'], $scope) !== null;
        $map = isset($arm['result']) && ! $inPlace ? self::spreadSignature($item->value, $arm['result'], $scope) : null;

        return [
            'arm' => $arm,
            'inPlace' => $inPlace,
            'map' => $map,
            'mayBeEmpty' => $classified['arm'] === null && $arm !== null,
            'value' => $classified['value'],
            'claims' => SpreadClaims::All,
        ];
    }

    /**
     * readArm() past the items before a spread. With no joins, no claim both the plan and the item loop read is ever
     * delivered, so where filter() may renumber the spread's keys, an arm that claims reads again unsealed.
     *
     * @param  array<ArrayItem>  $before
     * @param  (Closure(ArrayItem, bool): SpreadClaims)|null  $past
     * @return ReadArm
     */
    private static function readArmPast(ArrayItem $item, array $before, ?Closure $past, AnalysisScope $scope, ExpressionEngine $engine): array
    {
        $read = static fn (): array => self::readArm($item, $scope, $engine);
        $keyless = array_values(array_filter($before, static fn (ArrayItem $at): bool => $at->key === null));
        $laid = LiteralArms::laidBefore($item);

        return $past === null || ($keyless === [] && $laid === []) ? $read() : SealLedger::unit(
            'part',
            static function () use ($read, $keyless, $laid, $past): array {
                $mark = SealLedger::mark();
                $arm = $read();
                $seals = SealLedger::since($mark);

                return [$arm, $seals === [] || self::claimsPast($keyless, $laid, $past) === SpreadClaims::All ? $seals : []];
            },
            static fn (array $sealed): array => $sealed[1],
            static fn (): array => [[...$read(), 'claims' => SpreadClaims::None], []],
        )[0];
    }

    /**
     * What $past says of each item, asked once at each step of a unit, as every spread past an item asks at each.
     *
     * @param  Closure(ArrayItem, bool): SpreadClaims  $past
     * @return Closure(ArrayItem, bool): SpreadClaims
     */
    private static function askedOnce(Closure $past): Closure
    {
        $asked = [];

        return static function (ArrayItem $item, bool $stands) use ($past, &$asked): SpreadClaims {
            return $asked[spl_object_id($item)][(int) $stands][SealLedger::step()] ??= $past($item, $stands);
        };
    }

    /**
     * What a spread past these items may claim: the least any of them lets it, all where $past is null.
     *
     * @param  list<ArrayItem>  $before  the items that stand before it in its literal
     * @param  list<ArrayItem>  $laid  the items PHP lays before it that stand after it there
     * @param  (Closure(ArrayItem, bool): SpreadClaims)|null  $past
     */
    private static function claimsPast(array $before, array $laid, ?Closure $past): SpreadClaims
    {
        return $past === null ? SpreadClaims::All : SpreadClaims::least(
            ...array_map(static fn (ArrayItem $item): SpreadClaims => $past($item, true), $before),
            ...array_map(static fn (ArrayItem $item): SpreadClaims => $past($item, false), $laid),
        );
    }

    /**
     * Per item, whether a later one stays an arm, as $staysArm says by the item's object id.
     *
     * @param  list<ArrayItem>  $items
     * @param  array<int, bool>  $staysArm
     * @return list<bool>
     */
    private static function armsFollow(array $items, array $staysArm): array
    {
        $follows = [];
        $later = false;

        foreach (array_reverse($items) as $item) {
            $follows[] = $later;
            $later = $later || ($staysArm[spl_object_id($item)] ?? false);
        }

        return array_reverse($follows);
    }

    /**
     * Whether the item loops read a spread's whole value: one readsSpreadByValue() takes, and no resource's, whose arm
     * the print names.
     *
     * @param  ValueExpressionResult  $result
     */
    private static function readsWholeValue(Expr $value, array $result, AnalysisScope $scope): bool
    {
        return ! isset($result['resourceFqcn']) && ! isset($result['resolvedFqcn']) && self::readsSpreadByValue($value, $scope);
    }

    /**
     * Whether the item loops read a spread's whole value (readsWholeValue()) where it holds an arm that may write keys;
     * a value holding none never reaches the gate, whose first read of a receiver may warn.
     *
     * @param  ValueExpressionResult  $result
     */
    private static function readsWholeObject(Expr $value, array $result, AnalysisScope $scope): bool
    {
        return ArrayShapes::spreadObjects($result) !== [] && self::readsWholeValue($value, $result, $scope);
    }

    /**
     * Analyze an inline array literal and produce an inline TypeScript object type, or a list type for a list.
     *
     * e.g. `['name' => $this->resource->name, 'value' => $this->maxSizeMb()]`
     * becomes `{ name: string; value: number }`, and `[1, 2]` becomes `number[]`.
     *
     * @return ValueExpressionResult
     */
    private function analyzeInlineArray(Array_ $array, AnalysisScope $scope, ExpressionEngine $engine): array
    {
        // `json_encode([])` emits `[]`, not `{}` — only an array whose keys we failed to resolve is
        // honestly a record. `never[]` says the literal can hold nothing, which is what `[]` means.
        if ($array->items === []) {
            return ['type' => 'never[]', 'optional' => false];
        }

        $merges = $engine->reading() !== Reading::EncodedUnfiltered && $this->holdsMergeCall($array);
        $list = $merges ? null : new ValueResolver()->resolveListLiteral($array, $scope, $engine);

        if ($list !== null) {
            return $list;
        }

        $analysis = $engine->returnArrayAnalysis($array);
        $result = new InlineObjectResult()->of($analysis, $analysis->spreadArms());
        $mark = KeyMarks::ofAnalysis($analysis);

        // The literal's mark, bound to the type it prints as, paid as the literal's own rows decided.
        if ($mark !== null) {
            $result = KeyMarks::onValueAs($result, $mark, $mark->paid);
        }

        // The object names only the keys written as a string or an int, so array_keys() may find others in it.
        return array_all($array->items, static fn (ArrayItem $item): bool => ! $item->unpack && ($item->key instanceof String_ || $item->key instanceof Int_))
            ? $result
            : [...$result, 'unnamedKeys' => true];
    }

    /**
     * Whether a keyless item is a `$this->merge()`, `mergeWhen()` or `mergeUnless()` call, whose keys an API resource
     * merges into the array instead of listing the call's value; in a response's `with()` or `additional()`, the value
     * is listed.
     */
    private function holdsMergeCall(Array_ $array): bool
    {
        return array_any($array->items, fn (ArrayItem $item): bool => $item->key === null
            && ($this->isThisMethodCall($item->value, 'merge')
                || $this->isThisMethodCall($item->value, 'mergeWhen')
                || $this->isThisMethodCall($item->value, 'mergeUnless')));
    }

    /**
     * Whether an item is a spread a print may keep as an arm: none the item loop flattens itself.
     */
    private function mayPrintAsArm(ArrayItem $item): bool
    {
        return $item->key === null && $item->unpack && ! $this->isKnownArraySpreadShape($item->value);
    }

    /**
     * Whether a spread's value matches one of the four shapes ExpressionEngine::returnArrayAnalysis()'s
     * item loop already flattens into named properties (parent::toArray(), ->only()/->except(), a bare
     * `$this->method()`, or a bare function call) — already handled, so not a resource candidate.
     */
    private function isKnownArraySpreadShape(Expr $value): bool
    {
        if ($this->isParentCallTo($value)) {
            return true;
        }

        if ($value instanceof MethodCall && $value->var instanceof Variable && $value->var->name === 'this') {
            return true;
        }

        return $value instanceof FuncCall;
    }
}
