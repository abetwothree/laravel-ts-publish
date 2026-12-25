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
use AbeTwoThree\LaravelTsPublish\Ast\Arrays\Shape\ShapeObserver;
use AbeTwoThree\LaravelTsPublish\Ast\Arrays\Shape\ShapeSignature;
use AbeTwoThree\LaravelTsPublish\Ast\Arrays\Shape\ShapeWide;
use AbeTwoThree\LaravelTsPublish\Ast\Contracts\ExpressionHandler;
use AbeTwoThree\LaravelTsPublish\Ast\Values\ClassIdentity;
use AbeTwoThree\LaravelTsPublish\Ast\Values\ObjectMembers;
use AbeTwoThree\LaravelTsPublish\Ast\Values\ValueResult;
use AbeTwoThree\LaravelTsPublish\Facades\TsTypeString;
use AbeTwoThree\LaravelTsPublish\Support\PhpArrayKey;
use AbeTwoThree\LaravelTsPublish\Support\TsTypeShape;
use AbeTwoThree\LaravelTsPublish\Support\TypeStrings\IndexSignatureKey;
use AbeTwoThree\LaravelTsPublish\Support\TypeStrings\VisibleGaps;
use PhpParser\Node\Expr;

/**
 * Reads arrays as shapes: an analysis's rows, each with the channels it keeps under the key's name, what a spread value
 * writes, read once from its text: an object's keys or a map's value under any key, and the shape a lossy print
 * carries.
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
     * A spread value as a shape, read once from its text: the keys keys() reads, beside whether the value holds keys no
     * name names (holdsUnnamedKeys()'s Yes) and an opaque part at the spread where it reads open; else a map's value as
     * the extras it may write under any key (mapValue()). Its custom imports and carried classes are the shape's. Null
     * for any other value.
     *
     * The item loops read only a spread whose whole value they take (InlineArrayHandler::readsSpreadByValue()).
     *
     * @param  ValueExpressionResult  $value
     */
    public static function of(array $value, Expr $at, AnalysisScope $scope): ?ArrayShape
    {
        $value = ValueResult::unsplit($value);
        // No reader needs what the text loses yet, so the shape stays the text's.
        self::observeCarried($value);
        $keys = self::keys($value, $at, $scope);

        if ($keys !== null) {
            return new ArrayShape(
                self::ofKeys($keys)->entries,
                opaque: self::readsOpen($value)->yes() ? [new OpaquePart($at, OpaqueKind::OpenValue)] : [],
                wide: self::wideOf($value, self::holdsUnnamedKeys($value)->yes()),
            );
        }

        $mapValue = self::mapValue($value, $scope->carriesImports);

        if ($mapValue === null) {
            return null;
        }

        unset($mapValue['customImports'], $mapValue['carriedFqcns']);

        return new ArrayShape(
            extras: KeyValue::ofResult('value', [...$mapValue, 'optional' => true, 'absent' => true]),
            wide: self::wideOf($value, false),
        );
    }

    /**
     * The shape a value's print carried, while the value is still that print, with the facts the value records now laid
     * over it (withFactsOf()), handed to the ShapeObserver; null where it carries none or is no longer that print. A
     * split literal's one-object print carries it (ValueResult::unsplit()).
     *
     * @param  ValueExpressionResult  $value
     */
    public static function carried(array $value): ?ArrayShape
    {
        $value = ValueResult::unsplit($value);
        $channel = $value['shape'] ?? null;

        if ($channel === null || $channel['of'] !== $value['type']) {
            return null;
        }

        $shape = self::withFactsOf($channel['shape'], $value);
        resolve(ShapeObserver::class)->channelRead($value, $shape);

        return $shape;
    }

    /**
     * A value's keys read from its text alone, each with the type and presence its text and recorded facts say, beside
     * the value a map arm holds under any other key: what a lossy print that carries no shape still says. Null for any
     * text but an object or `Omit<Record<string, V>, K> & { … }`, and where V names a class, which text cannot place.
     *
     * @param  ValueExpressionResult  $value
     */
    public static function textShape(array $value): ?ArrayShape
    {
        $value = ValueResult::unsplit($value);
        $parts = TsTypeShape::intersectedObjects($value['type'], withRecords: true)
            ?? [[$value['type'], [], $value['type']]];
        $entries = [];
        $extras = null;

        foreach ($parts as [$object, $dropped]) {
            $record = TsTypeShape::recordArguments($object);

            if ($record !== null) {
                $named = TsTypeString::referencedTypeNames($record[1]) !== [];

                if ($record[0] !== 'string' || $extras !== null || $named) {
                    return null;
                }

                $extras = KeyValue::ofResult('value', ['type' => $record[1], 'optional' => true, 'absent' => true]);

                continue;
            }

            // An object `Omit<>`'d against the keys is a spread's arm, whose keys are its own, not the print's.
            $members = $dropped === [] ? ObjectMembers::writtenMembers([...$value, 'type' => $object]) : null;

            if ($members === null) {
                return null;
            }

            foreach ($members as [$name, $result]) {
                $entries[] = new ShapeKey($name, KeyValue::ofResult($name, $result), KeyPresence::fromValue($result));
            }
        }

        return new ArrayShape($entries, $extras);
    }

    /**
     * Keys a writer hands on, each with its value, as a shape's entries: each value as an analysis records it, present
     * as the value says, beside the custom imports and carried classes of the value they come from.
     *
     * @param  KeyedValues  $keys
     * @param  ValueExpressionResult|null  $value  the value the keys come from
     * @param  bool  $readsCompletely  whether each value was read, not stood in for by `unknown`
     */
    public static function ofKeys(array $keys, ?array $value = null, bool $readsCompletely = true): ArrayShape
    {
        $wide = $value === null ? new ShapeWide : self::wideOf($value, false);

        return new ArrayShape(array_map(static function (array $key): ShapeKey {
            [$name, $result] = $key;
            unset($result['customImports'], $result['carriedFqcns']);

            return new ShapeKey($name, KeyValue::ofResult($name, $result), KeyPresence::fromValue($key[1]));
        }, $keys), wide: $readsCompletely ? $wide : $wide->flagged(readsCompletely: false));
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
        $arms = self::armTexts($value['type']);
        $objects = self::objectArms($value);

        if ($objects === []) {
            return null;
        }

        $armKeys = [];

        foreach ($objects as $object) {
            $named = self::namedObject($object, $object['type']);
            $keys = $named === null ? null : ObjectMembers::seededWrittenMembers($named, $scope->carriesImports);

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
     * Whether an object's signature holds a class no named key does, under the name a named key prints for another: only
     * a print of the whole object then tells the two apart.
     *
     * @param  ValueExpressionResult  $value
     */
    public static function signatureHoldsNamesake(array $value): bool
    {
        $value = ValueResult::unsplit($value);

        return ClassIdentity::spellsTwoClassesAlike([$value]) && array_any(
            self::objectArms($value),
            static function (array $object): bool {
                $named = self::namedObject($object, $object['type']);
                $left = ['type' => $object['type'], 'optional' => false];

                foreach (['embeddedModelFqcns', 'embeddedResourceFqcns', 'embeddedEnumFqcns'] as $queue) {
                    $left[$queue] = array_values(array_diff($object[$queue] ?? [], $named[$queue] ?? []));
                }

                return $named !== null && ClassIdentity::namesAnother($left, $named);
            },
        );
    }

    /**
     * The value a spread of a map may write under any key, where its value reads as one map, maybe beside `[]`: a
     * `Record<string, …>`, or an object holding only a `[key: string]` signature; null for any other value.
     *
     * @param  ValueExpressionResult  $value
     * @return ValueExpressionResult|null the map's value, with the classes behind its tokens but no custom import
     */
    public static function mapValue(array $value, bool $carriesImports): ?array
    {
        $value = ValueResult::unsplit($value);
        $map = self::spreadObject($value);
        $mapValue = $map === null ? null : self::mapValueType($map);

        // Read as a one-key object's member, the value takes the classes behind its own tokens.
        $members = $mapValue === null
            ? null
            : ObjectMembers::seededMembers([...$value, 'type' => '{ value: '.$mapValue.' }'], $carriesImports);

        return $members === null ? null : $members[0][1];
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
     * The one arm of a spread's value that writes keys (spreadObjects()); null where the value holds two or none.
     *
     * @param  ValueExpressionResult  $value
     */
    public static function spreadObject(array $value): ?string
    {
        $objects = self::spreadObjects($value);

        return count($objects) === 1 ? $objects[0] : null;
    }

    /**
     * The arms of a spread's value that may write keys: `[]`, `null` and gap arms aside, which write none a rule names.
     *
     * @param  ValueExpressionResult  $value
     * @return list<string>
     */
    public static function spreadObjects(array $value): array
    {
        return array_values(array_diff(
            TsTypeString::splitTopLevelUnion(TsTypeString::withoutNullArm(VisibleGaps::aside($value['type'])[0])),
            ['never[]'],
        ));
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
     * Hands the shape a value's print carried to a ShapeObserver that checks it (carried()). A publish binds the null
     * one, which checks none, so a read there lays no facts over a shape no reader takes yet.
     *
     * @param  ValueExpressionResult  $value
     */
    private static function observeCarried(array $value): void
    {
        $current = ($value['shape']['of'] ?? null) === $value['type'];

        if ($current && resolve(ShapeObserver::class)->checksChannel()) {
            self::carried($value);
        }
    }

    /**
     * A carried shape with the facts its value records now laid over it, which writers set without the text: each
     * optional key's presence as the value's `keyPresence` for the printed text records it, every one absent under
     * `absentKeys`, and keys no name names under `unnamedKeys`.
     *
     * @param  ValueExpressionResult  $value
     */
    private static function withFactsOf(ArrayShape $shape, array $value): ArrayShape
    {
        $recorded = ObjectMembers::keyPresence($value, $value['type']);
        $everyAbsent = $value['absentKeys'] ?? false;
        $unnamed = ($value['unnamedKeys'] ?? false) && ! $shape->wide->holdsUnnamedKeys;

        if ($recorded === [] && ! $everyAbsent && ! $unnamed) {
            return $shape;
        }

        $entries = [];

        foreach ($shape->entries as $entry) {
            $facts = $everyAbsent ? ['absent' => true] : $recorded[$entry->writtenName()] ?? null;

            if (! $entry instanceof ShapeKey || ! $entry->presence->optional || $facts === null) {
                $entries[] = $entry;

                continue;
            }

            // As ObjectMembers::writtenMembers() reads one: removed alone stays removed, absent beside removed is both.
            $absent = isset($facts['absent']);
            $presence = new KeyPresence(true, $absent, ! $absent || isset($facts['removed']));
            $entries[] = new ShapeKey($entry->name, $entry->value->withPresence($presence), $presence, $entry->armOnly);
        }

        return new ArrayShape(
            $entries,
            $shape->extras,
            $shape->opaque,
            $shape->nonEmptyProof,
            $unnamed ? $shape->wide->flagged(holdsUnnamedKeys: true) : $shape->wide,
            $shape->presentUnlessEmpty,
            $shape->arms,
            $shape->list,
        );
    }

    /**
     * The custom imports and carried classes a spread value spells, beside whether it holds keys no name names.
     *
     * @param  ValueExpressionResult  $value
     */
    private static function wideOf(array $value, bool $holdsUnnamedKeys): ShapeWide
    {
        return new ShapeWide(
            customImports: $value['customImports'] ?? [],
            carried: $value['carriedFqcns'] ?? [],
            holdsUnnamedKeys: $holdsUnnamedKeys,
        );
    }

    /**
     * The value a map type holds under any string key, `undefined` aside: a `Record<string, …>`'s, or a
     * `[key: string]` signature's where that is the object's one member; null for any other type.
     */
    private static function mapValueType(string $type): ?string
    {
        $record = TsTypeShape::recordArguments($type);
        $members = $record === null ? VisibleGaps::members($type)[0] ?? null : null;
        $value = match (true) {
            $record !== null => $record[0] === 'string' ? $record[1] : null,
            $members !== null && count($members) === 1 => IndexSignatureKey::is($members[0][0])
                && str_ends_with($members[0][0], ': string]') ? $members[0][1] : null,
            default => null,
        };
        $arms = $value === null ? [] : array_diff(TsTypeString::splitTopLevelUnion($value), ['undefined']);

        return $arms === [] ? null : TsTypeString::hoistNull(array_values($arms));
    }

    /**
     * A type's arms, a gap arm and `null` left out.
     *
     * @return list<string>
     */
    private static function armTexts(string $type): array
    {
        return TsTypeString::splitTopLevelUnion(TsTypeString::withoutNullArm(VisibleGaps::aside($type)[0]));
    }

    /**
     * A value's arms but its empty array, each as a value of its own that holds the classes of its own tokens.
     *
     * @param  ValueExpressionResult  $value
     * @return list<ValueExpressionResult>
     */
    private static function objectArms(array $value): array
    {
        $textsOf = static fn (string $type): array => array_values(array_diff(self::armTexts($type), ['never[]']));
        $texts = $textsOf($value['type']);

        if (count($texts) === 1) {
            return [[...$value, 'type' => $texts[0]]];
        }

        $arms = [];

        foreach ($texts as $index => $text) {
            $arms[] = ClassIdentity::retyped($value, static fn (string $type): ?string => $textsOf($type)[$index] ?? null)
                ?? [...$value, 'type' => $text];
        }

        return $arms;
    }

    /**
     * A value as one of its objects, the index-signature members and open marker, whose keys no name names, left out of
     * its text and the presence facts kept under the text left; null where nothing named is left, or for no literal
     * object.
     *
     * @param  ValueExpressionResult  $value
     * @return ValueExpressionResult|null
     */
    private static function namedObject(array $value, string $object): ?array
    {
        $type = self::namedText($object);

        if ($type === null || $type === $object) {
            return $type === null ? null : [...$value, 'type' => $object];
        }

        $facts = ObjectMembers::keyPresence($value, $object);
        // A signature holds the class of each key it covers too, so that class goes with the signature's own token.
        $named = ClassIdentity::retyped([...$value, 'type' => $object], self::namedText(...)) ?? [...$value, 'type' => $type];

        return $facts === []
            ? $named
            : [...$named, 'keyPresence' => [...$value['keyPresence'] ?? [], VisibleGaps::stripped($type)[0] => $facts]];
    }

    /**
     * An object literal's text without its index signatures and open marker; null where nothing named is left, or for
     * no literal object.
     */
    private static function namedText(string $object): ?string
    {
        [$members, $open] = VisibleGaps::members($object) ?? [[], false];
        $named = array_filter($members, static fn (array $member): bool => ! IndexSignatureKey::is($member[0]));

        return match (true) {
            $named === [] => null,
            count($named) === count($members) && ! $open => $object,
            default => '{ '.implode('; ', array_map(static fn (array $member): string => $member[0].': '.$member[1], $named)).' }',
        };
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
            $absent = count($results) < count($arms) || array_any($results, self::mayLeaveUnset(...));
            $removed = array_any($results, self::mayRemove(...));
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
     * Whether an object arm's value for a key may leave the key unset.
     *
     * @param  ValueExpressionResult  $result
     */
    private static function mayLeaveUnset(array $result): bool
    {
        return $result['optional'] && ($result['absent'] ?? false);
    }

    /**
     * Whether an object arm's value for a key may remove the key: an optional one not only absent, or removed too.
     *
     * @param  ValueExpressionResult  $result
     */
    private static function mayRemove(array $result): bool
    {
        return $result['optional'] && (! ($result['absent'] ?? false) || ($result['removed'] ?? false));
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
