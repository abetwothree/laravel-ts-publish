<?php

declare(strict_types=1);

namespace AbeTwoThree\LaravelTsPublish\Ast\Arrays\Read;

use AbeTwoThree\LaravelTsPublish\Ast\Analysis\AnalysisMemo;
use AbeTwoThree\LaravelTsPublish\Ast\Analysis\AnalysisScope;
use AbeTwoThree\LaravelTsPublish\Ast\Analysis\DroppedUnionArms;
use AbeTwoThree\LaravelTsPublish\Ast\Analysis\MethodAnalysis;
use AbeTwoThree\LaravelTsPublish\Ast\Arrays\Shape\ArrayShape;
use AbeTwoThree\LaravelTsPublish\Ast\Arrays\Shape\Certainty;
use AbeTwoThree\LaravelTsPublish\Ast\Arrays\Shape\KeyPresence;
use AbeTwoThree\LaravelTsPublish\Ast\Arrays\Shape\KeyValue;
use AbeTwoThree\LaravelTsPublish\Ast\Arrays\Shape\OpaqueKind;
use AbeTwoThree\LaravelTsPublish\Ast\Arrays\Shape\OpaquePart;
use AbeTwoThree\LaravelTsPublish\Ast\Arrays\Shape\ShapeArm;
use AbeTwoThree\LaravelTsPublish\Ast\Arrays\Shape\ShapeKey;
use AbeTwoThree\LaravelTsPublish\Ast\Arrays\Shape\ShapeSignature;
use AbeTwoThree\LaravelTsPublish\Ast\Arrays\Shape\ShapeWide;
use AbeTwoThree\LaravelTsPublish\Ast\Contracts\ExpressionHandler;
use AbeTwoThree\LaravelTsPublish\Ast\Values\ObjectMembers;
use AbeTwoThree\LaravelTsPublish\Ast\Values\ValueResult;
use AbeTwoThree\LaravelTsPublish\Facades\TsTypeString;
use AbeTwoThree\LaravelTsPublish\Support\PhpArrayKey;
use AbeTwoThree\LaravelTsPublish\Support\TypeStrings\IndexSignatureKey;
use AbeTwoThree\LaravelTsPublish\Support\TypeStrings\VisibleGaps;
use PhpParser\Node\Expr;

/**
 * Reads arrays as shapes: an analysis's rows, each with the channels it keeps under the key's name, and the keys a
 * spread value writes, read once from its text.
 *
 * @phpstan-import-type ValueExpressionResult from ExpressionHandler
 * @phpstan-import-type KeyedValues from ObjectMembers
 * @phpstan-import-type LooseMaps from ShapeWide
 * @phpstan-import-type MapOrder from ShapeWide
 *
 * @internal
 */
final class ArrayShapes
{
    /**
     * An analysis's rows lifted into a shape, each row one entry in its order, every channel and flag kept.
     */
    public static function ofAnalysis(MethodAnalysis $analysis): ArrayShape
    {
        $entries = [];
        $owned = [];

        foreach ($analysis->properties as $row) {
            $name = $row['name'];
            $owned[$name] = true;
            $value = KeyValue::of($analysis, $row);
            $entries[] = IndexSignatureKey::is($name)
                ? new ShapeSignature($name, $value)
                : new ShapeKey($name, $value, KeyPresence::ofRow($row));
        }

        [$order, $loose] = self::mapsBeside($analysis, $owned);

        return new ArrayShape($entries, wide: new ShapeWide(
            customImports: $analysis->customImports,
            carried: $analysis->carried,
            readsCompletely: $analysis->readsCompletely,
            holdsUnreadKeys: $analysis->holdsUnreadKeys,
            holdsUnnamedKeys: $analysis->holdsUnnamedKeys,
            flatTypeAlias: $analysis->flatTypeAlias,
            flatTypeAliasFqcn: $analysis->flatTypeAliasFqcn,
            variants: $analysis->variants,
            order: $order,
            loose: $loose,
        ), arms: array_map(static fn (array $arm): ShapeArm => new ShapeArm($arm), $analysis->spreadArms()));
    }

    /**
     * A spread value's keys as a shape, read once from its text (keys()). Beside them, whether the value holds keys no
     * name names (holdsUnnamedKeys()'s Yes), and an opaque part at the spread where it reads open. Null where keys()
     * reads none.
     *
     * The item loops read only a spread whose whole value they take (InlineArrayHandler::readsSpreadByValue()).
     *
     * @param  ValueExpressionResult  $value
     */
    public static function of(array $value, Expr $at, AnalysisScope $scope): ?ArrayShape
    {
        $value = ValueResult::unsplit($value);
        $keys = self::keys($value, $at, $scope);

        if ($keys === null) {
            return null;
        }

        return new ArrayShape(
            self::ofKeys($keys)->entries,
            opaque: self::readsOpen($value)->yes() ? [new OpaquePart($at, OpaqueKind::OpenValue)] : [],
            wide: new ShapeWide(holdsUnnamedKeys: self::holdsUnnamedKeys($value)->yes()),
        );
    }

    /**
     * Keys a writer hands on, each with its value, as a shape's entries: each value as an analysis records it, present
     * as the value says.
     *
     * @param  KeyedValues  $keys
     */
    public static function ofKeys(array $keys): ArrayShape
    {
        return new ArrayShape(array_map(static function (array $key): ShapeKey {
            [$name, $result] = $key;
            unset($result['customImports'], $result['carriedFqcns']);

            return new ShapeKey($name, KeyValue::ofResult($name, $result), KeyPresence::fromValue($key[1]));
        }, $keys));
    }

    /**
     * The keys a spread of a value writes where it stands, each with its value: where the value reads as one object, or
     * as a union of objects, whose named keys the engine reads, maybe beside `[]`, each key then one it may leave
     * unset; null for any other value, or where PHP would store a key as an int.
     *
     * An open value's named keys are written too. A union writes per key its arms' union (D15); a `?` member reads as
     * ObjectMembers::writtenMembers() has it. A gap arm, which no rule typed, names no key and leaves none unset. A
     * literal printed one object per variant writes the keys of its one object (ValueResult::unsplit()).
     *
     * @param  ValueExpressionResult  $value
     * @return KeyedValues|null
     */
    public static function keys(array $value, Expr $at, AnalysisScope $scope): ?array
    {
        $value = ValueResult::unsplit($value);
        $arms = TsTypeString::splitTopLevelUnion(TsTypeString::withoutNullArm(VisibleGaps::aside($value['type'])[0]));
        $objects = array_values(array_diff($arms, ['never[]']));

        if ($objects === []) {
            return null;
        }

        $armKeys = [];

        foreach ($objects as $object) {
            $named = self::namedObject($object);
            $keys = $named === null
                ? null
                : ObjectMembers::seededWrittenMembers([...$value, 'type' => $named], $scope->carriesImports);

            // PHP renumbers a key it stores as an int, so the spread writes it under another key.
            if ($keys === null || array_any($keys, static fn (array $key): bool => PhpArrayKey::storedInt($key[0]) !== null)) {
                return null;
            }

            $armKeys[] = $keys;
        }

        $keys = count($armKeys) === 1 ? $armKeys[0] : self::unionKeys($armKeys, $at, $scope);

        return count($objects) === count($arms) ? $keys : ObjectMembers::eachOptional($keys);
    }

    /**
     * Whether a spread value holds keys no name names, which PHP writes into the literal it is spread into: yes where
     * it reads open or the marker opens its one object, no where that object names every key, and maybe where it holds
     * no one object, such as a union of objects, or only a signature. A gap arm beside the object opens nothing.
     *
     * The analyzer asks ObjectMembers::isClosed() instead, which reads the text alone, not the `unnamedKeys` flag.
     *
     * @param  ValueExpressionResult  $value
     */
    public static function holdsUnnamedKeys(array $value): Certainty
    {
        $object = self::spreadObject($value);
        [$members, $opened] = ($object === null ? null : VisibleGaps::members($object)) ?? [null, false];

        return match (true) {
            self::readsOpen($value)->yes() || $opened => Certainty::Yes,
            $members === null || array_any(array_column($members, 0), IndexSignatureKey::is(...)) => Certainty::Maybe,
            default => Certainty::No,
        };
    }

    /**
     * The one arm of a spread's value that writes keys, `[]`, `null` and gap arms aside, which write none a rule
     * names; null where the value holds two or none.
     *
     * @param  ValueExpressionResult  $value
     */
    public static function spreadObject(array $value): ?string
    {
        $arms = array_values(array_diff(
            TsTypeString::splitTopLevelUnion(TsTypeString::withoutNullArm(VisibleGaps::aside($value['type'])[0])),
            ['never[]'],
        ));

        return count($arms) === 1 ? $arms[0] : null;
    }

    /**
     * Whether a spread value reads as holding keys no name names: an open literal, or a signature beside a named key;
     * maybe where it holds no one object.
     *
     * @param  ValueExpressionResult  $value
     */
    private static function readsOpen(array $value): Certainty
    {
        $object = self::spreadObject($value);
        $open = $object !== null && ObjectMembers::isOpen([...$value, 'type' => $object]);

        return match (true) {
            $open || ($value['unnamedKeys'] ?? false) => Certainty::Yes,
            $object === null => Certainty::Maybe,
            default => Certainty::No,
        };
    }

    /**
     * An object's text with its index-signature members and open marker left out, whose keys no name names; null where
     * nothing named is left, or the object is no literal object.
     */
    private static function namedObject(string $object): ?string
    {
        [$members, $open] = VisibleGaps::members($object) ?? [null, false];

        if ($members === null) {
            return null;
        }

        $named = array_filter($members, static fn (array $member): bool => ! IndexSignatureKey::is($member[0]));

        if ($named === []) {
            return null;
        }

        return count($named) === count($members) && ! $open
            ? $object
            : '{ '.implode('; ', array_map(static fn (array $member): string => $member[0].': '.$member[1], $named)).' }';
    }

    /**
     * The keys a union of objects writes (D15): per key the arms' values as one union, a key some arm lacks one the
     * spread may leave unset, one an arm's value may remove one it may remove. In the gap mode, a value the union left
     * out, which no rule typed, leaves a gap arm at the spread in its place.
     *
     * @param  non-empty-list<KeyedValues>  $arms  each object arm's keys
     * @return KeyedValues
     */
    private static function unionKeys(array $arms, Expr $at, AnalysisScope $scope): array
    {
        $gaps = resolve(AnalysisMemo::class)->showsGaps();

        $values = [];

        foreach ($arms as $keys) {
            foreach ($keys as [$name, $result]) {
                $values[$name][] = $result;
            }
        }

        $union = [];

        foreach ($values as $name => $results) {
            $absent = count($results) < count($arms) || array_any($results, static fn (array $result): bool => $result['optional'] && ($result['absent'] ?? false));
            $removed = array_any($results, static fn (array $result): bool => $result['optional'] && (! ($result['absent'] ?? false) || ($result['removed'] ?? false)));
            $joined = ValueResult::unionResults($results);
            unset($joined['absent'], $joined['removed']);

            if ($gaps && $joined['type'] !== 'unknown' && in_array('unknown', array_column($results, 'type'), true)) {
                $joined['type'] = VisibleGaps::withArm($joined['type'], DroppedUnionArms::gap($scope, 'union-spread-key', $at, $joined['type']));
            }

            $union[] = [(string) $name, [
                ...$joined,
                'optional' => $absent || $removed,
                ...($absent ? ['absent' => true] : []),
                ...($absent && $removed ? ['removed' => true] : []),
            ]];
        }

        return $union;
    }

    /**
     * Each channel map's key order, and its entries under a key no row names.
     *
     * @param  array<array-key, true>  $owned  each row's name
     * @return array{MapOrder, LooseMaps}
     */
    private static function mapsBeside(MethodAnalysis $analysis, array $owned): array
    {
        $order = [];
        $loose = [];

        if ($analysis->nestedResources !== []) {
            $order['nestedResources'] = array_keys($analysis->nestedResources);
            $loose['nestedResources'] = array_diff_key($analysis->nestedResources, $owned);
        }

        if ($analysis->directEnumFqcns !== []) {
            $order['directEnumFqcns'] = array_keys($analysis->directEnumFqcns);
            $loose['directEnumFqcns'] = array_diff_key($analysis->directEnumFqcns, $owned);
        }

        if ($analysis->modelFqcns !== []) {
            $order['modelFqcns'] = array_keys($analysis->modelFqcns);
            $loose['modelFqcns'] = array_diff_key($analysis->modelFqcns, $owned);
        }

        if ($analysis->inlineEnumFqcns !== []) {
            $order['inlineEnumFqcns'] = array_keys($analysis->inlineEnumFqcns);
            $loose['inlineEnumFqcns'] = array_diff_key($analysis->inlineEnumFqcns, $owned);
        }

        if ($analysis->inlineModelFqcns !== []) {
            $order['inlineModelFqcns'] = array_keys($analysis->inlineModelFqcns);
            $loose['inlineModelFqcns'] = array_diff_key($analysis->inlineModelFqcns, $owned);
        }

        if ($analysis->inlineResourceFqcns !== []) {
            $order['inlineResourceFqcns'] = array_keys($analysis->inlineResourceFqcns);
            $loose['inlineResourceFqcns'] = array_diff_key($analysis->inlineResourceFqcns, $owned);
        }

        if ($analysis->inlineEnumResourceFqcns !== []) {
            $order['inlineEnumResourceFqcns'] = array_keys($analysis->inlineEnumResourceFqcns);
            $loose['inlineEnumResourceFqcns'] = array_diff_key($analysis->inlineEnumResourceFqcns, $owned);
        }

        if ($analysis->wrappedEnums !== []) {
            $order['wrappedEnums'] = array_keys($analysis->wrappedEnums);
            $loose['wrappedEnums'] = array_diff_key($analysis->wrappedEnums, $owned);
        }

        if ($analysis->casts !== []) {
            $order['casts'] = array_keys($analysis->casts);
            $loose['casts'] = array_diff_key($analysis->casts, $owned);
        }

        if ($analysis->declaredTokenFqcns !== []) {
            $order['declaredTokenFqcns'] = array_keys($analysis->declaredTokenFqcns);
            $loose['declaredTokenFqcns'] = array_diff_key($analysis->declaredTokenFqcns, $owned);
        }

        if ($analysis->alikeClassFqcns !== []) {
            $order['alikeClassFqcns'] = array_keys($analysis->alikeClassFqcns);
            $loose['alikeClassFqcns'] = array_diff_key($analysis->alikeClassFqcns, $owned);
        }

        if ($analysis->heldObjectKeys !== []) {
            $order['heldObjectKeys'] = array_keys($analysis->heldObjectKeys);
            $loose['heldObjectKeys'] = array_diff_key($analysis->heldObjectKeys, $owned);
        }

        if ($analysis->closedToDottedKeys !== []) {
            $order['closedToDottedKeys'] = array_keys($analysis->closedToDottedKeys);
            $loose['closedToDottedKeys'] = array_diff_key($analysis->closedToDottedKeys, $owned);
        }

        return [$order, $loose];
    }
}
