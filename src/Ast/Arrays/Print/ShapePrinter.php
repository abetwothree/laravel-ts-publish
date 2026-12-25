<?php

declare(strict_types=1);

namespace AbeTwoThree\LaravelTsPublish\Ast\Arrays\Print;

use AbeTwoThree\LaravelTsPublish\Ast\Analysis\MethodAnalysis;
use AbeTwoThree\LaravelTsPublish\Ast\Arrays\Shape\ArrayShape;
use AbeTwoThree\LaravelTsPublish\Ast\Arrays\Shape\KeyValue;
use AbeTwoThree\LaravelTsPublish\Ast\Arrays\Shape\ShapeArm;
use AbeTwoThree\LaravelTsPublish\Ast\Contracts\ExpressionHandler;
use AbeTwoThree\LaravelTsPublish\Ast\Enums\EnumNames;
use AbeTwoThree\LaravelTsPublish\Ast\Enums\EnumWrapImports;
use AbeTwoThree\LaravelTsPublish\Ast\Values\ClassIdentity;
use AbeTwoThree\LaravelTsPublish\Ast\Values\InlineObjectResult;
use AbeTwoThree\LaravelTsPublish\Ast\Values\TokenKind;
use AbeTwoThree\LaravelTsPublish\Ast\Values\ValueResult;
use AbeTwoThree\LaravelTsPublish\Facades\JsEmitter;
use AbeTwoThree\LaravelTsPublish\Facades\TsNaming;
use AbeTwoThree\LaravelTsPublish\Facades\TsTypeString;
use AbeTwoThree\LaravelTsPublish\Support\ClassTokenQueue;
use AbeTwoThree\LaravelTsPublish\Support\TsTypeShape;
use AbeTwoThree\LaravelTsPublish\Support\TypeStrings\VisibleGaps;

/**
 * Prints an array shape as the inline object type it publishes, carrying the import channels of every class it names.
 * Its steps, in order: no key and no arm print as a `Record` (P1); the keys print as one object, open in the gap mode
 * where it may hold keys no name names (P2); each arm is `Omit<>`'d against what a later arm or key overwrites (P3); a
 * literal's maps join into one arm, kept only where its keys fit (P4); each variant prints its own object (P10); and a
 * print whose text loses a fact carries its shape (P11).
 *
 * @phpstan-import-type ValueExpressionResult from ExpressionHandler
 * @phpstan-import-type ObjectPrint from ExpressionHandler
 * @phpstan-import-type PresenceFacts from MethodAnalysis
 * @phpstan-import-type AnalyzedProperty from MethodAnalysis
 * @phpstan-import-type InlineSpreadArm from InlineObjectResult
 * @phpstan-import-type ObjectSpreadArm from InlineObjectResult
 * @phpstan-import-type MapArm from ShapeArm
 * @phpstan-import-type PrintedArm from ShapeArm
 * @phpstan-import-type KeyChannels from KeyValue
 *
 * @phpstan-type PrintedMapArm = array{arm: InlineSpreadArm|ObjectSpreadArm, map: MapArm}
 * @phpstan-type ArmPrints = array{
 *      types: list<string>,
 *      models: list<class-string>,
 *      resources: list<class-string>,
 *      classes: list<class-string>,
 *      ordered: bool,
 *      enums: list<class-string>,
 *      wrapConsts: list<class-string>,
 * }
 * @phpstan-type MemberClasses = array{
 *      models: list<class-string>,
 *      resources: list<class-string>,
 *      classes: list<class-string>,
 *      ordered: bool,
 * }
 *
 * @internal
 */
final class ShapePrinter
{
    /**
     * A shape as the inline object type it publishes (P10): one object per variant where the fold read its groups,
     * their union carrying the one object a reader takes the keys back from (ValueResult::unsplit()).
     *
     * @param  bool  $showsGaps  whether the gap mode is on, read once by the caller
     * @param  list<ArrayShape>  $variants  each variant's shape, lifted by the caller
     * @return ValueExpressionResult
     */
    public static function inline(ArrayShape $shape, bool $showsGaps, array $variants = []): array
    {
        if ($variants === []) {
            return self::object($shape, $showsGaps);
        }

        $union = ValueResult::unionResults(array_map(
            static fn (ArrayShape $variant): array => self::object($variant, $showsGaps),
            $variants,
        ));

        return [...$union, 'unsplit' => ['of' => $union['type'], 'print' => self::object($shape, $showsGaps)]];
    }

    /**
     * The arms a literal's print keeps, in item order (P4): every map's joined into the last map's, in its place, and
     * a map after another item kept only where each named key fits its value, as no `Omit<>` can drop a key from a
     * signature. A map that may be `[]` prints only joined into a map that is not.
     *
     * @param  array<int, PrintedArm>  $arms  the recorded arms, by item order
     * @param  array<array-key, string>  $types  each named key's type, by name
     * @param  array<int, ArrayShape>  $members  an arm's members, by its index in $arms, where its spread read them
     * @return list<ShapeArm>
     */
    public static function arms(array $arms, array $types, array $members = []): array
    {
        $kept = array_filter(
            self::joinedArms($arms),
            static fn (array $arm): bool => $arm['map'] === null || ! $arm['map']['checksKeys']
                || self::keysFitMapValue($types, $arm['map']['value']['type']),
        );
        $printed = [];

        foreach ($kept as $index => $arm) {
            $printed[] = new ShapeArm($arm['arm'], $arm['map'], $members[$index] ?? null);
        }

        return $printed;
    }

    /**
     * A shape as the one inline object type its entries and arms print (P1–P3), carrying the import channels of every
     * class it names.
     *
     * @return ObjectPrint
     */
    private static function object(ArrayShape $shape, bool $showsGaps): array
    {
        $arms = array_map(static fn (ShapeArm $arm): array => $arm->arm, $shape->arms);

        if ($shape->entries === [] && $arms === []) {
            return ['type' => 'Record<string, unknown>', 'optional' => false];
        }

        $rows = array_map(ShapeLowering::rowOf(...), $shape->entries);
        $channels = [];

        // A later entry of a name lays each channel it holds over the earlier one's, as the lowering does.
        foreach ($shape->entries as $index => $entry) {
            $name = $rows[$index]['name'];
            $channels[$name] = array_replace($channels[$name] ?? [], $entry->value->channels);
        }

        $armPrints = self::armPrints($arms, array_values(array_unique(array_column($rows, 'name'))));
        // In the gap mode, an object that may hold keys no name names carries the open marker, which a merge fills; a
        // string-keyed Record beside it already types every key.
        $open = $showsGaps && ($shape->wide->holdsUnnamedKeys || $shape->list !== null || $shape->wide->holdsUnreadKeys)
            && ! array_any($armPrints['types'], self::isStringMap(...));
        $object = static fn (): string => VisibleGaps::opened(self::objectType($rows), $open);
        $type = match (true) {
            $arms === [] => $object(),
            $rows === [] => implode(' & ', [...$armPrints['types'], ...($open ? ['{ '.VisibleGaps::MARKER.' }'] : [])]),
            default => implode(' & ', [...$armPrints['types'], $object()]),
        };
        $result = ['type' => $type, 'optional' => false];
        $presence = self::keyPresence($rows);

        if ($presence !== [] && $arms === []) {
            $result['keyPresence'] = [VisibleGaps::stripped($type)[0] => $presence];
        }

        if ($arms === [] && self::keepsMemberKeys($rows)) {
            $result['keepsKeys'] = true;
        }

        // Never deduped: aliasPropertyType() walks each queue positionally against the left-to-right occurrences of
        // each name in the rendered type, so a real repeat must survive. Arms lead the type, so their tokens lead.
        $memberClasses = self::memberClasses($rows, $channels);
        $embeddedModelFqcns = [...$armPrints['models'], ...$memberClasses['models']];
        $embeddedResourceFqcns = [...$armPrints['resources'], ...$memberClasses['resources']];
        // An enum none of whose names occurs in the final type must not claim an import the transformer would then emit
        // unused; a `…Kind` is one of them.
        $embeddedEnumFqcns = array_values(array_filter(
            [...$armPrints['enums'], ...self::memberEnumFqcns($rows, $channels)],
            static fn (string $fqcn): bool => array_any(
                EnumNames::names($fqcn),
                static fn (string $name): bool => TsTypeString::typeNameOccursIn($name, $type),
            ),
        ));

        if ($embeddedEnumFqcns !== []) {
            $result['embeddedEnumFqcns'] = $embeddedEnumFqcns;
        }

        // A member's own cast may have displaced a wrap, whose const the outer queue must not name.
        $embeddedEnumResourceFqcns = EnumWrapImports::written($type, [
            ...$armPrints['wrapConsts'],
            ...self::memberWrapConsts($rows, $channels),
        ]);

        if ($embeddedEnumResourceFqcns !== []) {
            $result['embeddedEnumResourceFqcns'] = $embeddedEnumResourceFqcns;
        }

        $wrapped = array_values(array_unique([
            ...array_merge([], ...array_map(
                static fn (array $arm): array => isset($arm['result']) ? $arm['result']['wrappedEnumFqcns'] ?? [] : [],
                $arms,
            )),
            ...array_merge([], ...array_values(ShapeLowering::queueMap($shape, 'wrappedEnums'))),
        ]));

        if ($wrapped !== []) {
            $result['wrappedEnumFqcns'] = $wrapped;
        }

        if ($embeddedModelFqcns !== []) {
            $result['embeddedModelFqcns'] = $embeddedModelFqcns;
        }

        if ($embeddedResourceFqcns !== []) {
            $result['embeddedResourceFqcns'] = $embeddedResourceFqcns;
        }

        // A member or arm that holds a model and a resource of one name without saying whose each token is leaves the
        // object's order unknown too.
        $alike = $armPrints['ordered'] && $memberClasses['ordered'] ? ClassIdentity::alikeRecord(
            $embeddedModelFqcns,
            $embeddedResourceFqcns,
            [...$armPrints['classes'], ...$memberClasses['classes']],
        ) : [];

        if ($alike !== []) {
            $result['alikeClassFqcns'] = $alike;
        }

        if ($shape->wide->customImports !== []) {
            $result['customImports'] = $shape->wide->customImports;
        }

        // A member's carried class travels on its own, never queued: only a text with no class of its name keeps it.
        if ($shape->wide->carried !== []) {
            $result['carriedFqcns'] = $shape->wide->carried;
        }

        $carried = self::carried($shape, $arms, $rows !== [], $presence !== []);

        if ($carried !== null) {
            $result['shape'] = ['of' => $type, 'shape' => $carried];
        }

        return $result;
    }

    /**
     * The shape a print carries where its text loses a fact (P11): a map arm or extras beside named keys, a list part,
     * or a key's presence a `?` cannot say; null where the text says it all. A map arm becomes the shape's extras.
     *
     * @param  list<InlineSpreadArm|ObjectSpreadArm>  $arms
     */
    private static function carried(ArrayShape $shape, array $arms, bool $named, bool $presence): ?ArrayShape
    {
        $map = self::mapArm($arms);

        if (! $presence && $shape->list === null && ! ($named && ($shape->extras !== null || $map !== null))) {
            return null;
        }

        if ($map === null || $shape->extras !== null) {
            return $shape;
        }

        [$index, $value] = $map;
        $kept = $shape->arms;
        unset($kept[$index]);

        return new ArrayShape(
            $shape->entries,
            KeyValue::ofResult('value', [...$value, 'optional' => true, 'absent' => true]),
            $shape->opaque,
            $shape->nonEmptyProof,
            $shape->wide,
            $shape->presentUnlessEmpty,
            array_values($kept),
            $shape->list,
        );
    }

    /**
     * The first arm that prints a string-keyed map, by its index, with the value it holds under any key and the
     * classes behind that value's tokens; null where no arm does.
     *
     * @param  list<InlineSpreadArm|ObjectSpreadArm>  $arms
     * @return array{int, ValueExpressionResult}|null
     */
    private static function mapArm(array $arms): ?array
    {
        foreach ($arms as $index => $arm) {
            $record = isset($arm['result']) ? TsTypeShape::recordArguments($arm['type']) : null;

            if ($record !== null && $record[0] === 'string') {
                return [$index, [...$arm['result'], 'type' => $record[1]]];
            }
        }

        return null;
    }

    /**
     * Rows as one inline TypeScript object literal type. A re-declared key keeps its first position and last value, as
     * PHP does; emitting both is TS2300.
     *
     * @param  list<AnalyzedProperty>  $rows
     */
    private static function objectType(array $rows): string
    {
        if ($rows === []) {
            return 'Record<string, unknown>';
        }

        $collapsed = [];

        foreach ($rows as $row) {
            $collapsed[$row['name']] = $row;
        }

        $parts = array_map(static function (array $row): string {
            $name = (string) $row['name'];
            $key = JsEmitter::validJsObjectKey($name, allowIndexSignature: true);

            return $row['optional'] && ! JsEmitter::isIndexSignatureKey($name)
                ? "{$key}?: {$row['type']}"
                : "{$key}: {$row['type']}";
        }, array_values($collapsed));

        return '{ '.implode('; ', $parts).' }';
    }

    /**
     * Each arm's text and the classes its tokens name (P3), in one pass in arm order: the text `Omit<>`'d against every
     * key a later arm or a named key overwrites at runtime, each distinct text once, and one queue entry per arm.
     *
     * `Omit<T, K>` does not require `K extends keyof T`, so a later arm's own shape never has to be resolved, only its
     * name. A named arm queues its class on its kind's import channel; an object arm queues what its value carries.
     *
     * @param  list<InlineSpreadArm|ObjectSpreadArm>  $arms
     * @param  list<string>  $names  each named key once
     * @return ArmPrints
     */
    private static function armPrints(array $arms, array $names): array
    {
        $literals = array_map(static fn (string $key): string => "'{$key}'", $names);
        $spelled = array_map(self::armName(...), $arms);
        // Spreading a collection renumbers its elements 0..n, so a collection arm holds only numeric keys: nothing
        // string-keyed can overwrite it, and it overwrites nothing.
        $overwriting = array_filter($spelled, static fn (int $index): bool => ! ($arms[$index]['isCollection'] ?? false), ARRAY_FILTER_USE_KEY);
        $prints = ['types' => [], 'models' => [], 'resources' => [], 'classes' => [], 'ordered' => true, 'enums' => [], 'wrapConsts' => []];

        foreach ($arms as $index => $arm) {
            $later = array_unique(array_filter($overwriting, static fn (int $at): bool => $at > $index, ARRAY_FILTER_USE_KEY));
            $excluded = [...$literals, ...array_map(static fn (string $name): string => "keyof {$name}", array_values($later))];
            $prints['types'][] = match (true) {
                $arm['isCollection'] ?? false => "Record<number, {$spelled[$index]}>",
                $excluded === [] => $spelled[$index],
                default => 'Omit<'.$spelled[$index].', '.implode(' | ', $excluded).'>',
            };

            if (! isset($arm['result'])) {
                $prints[$arm['isModel'] ? 'models' : 'resources'][] = $arm['fqcn'];
                $prints['classes'][] = $arm['fqcn'];

                continue;
            }

            $result = $arm['result'];
            $models = self::channelFqcns($result['modelFqcn'] ?? null, $result['embeddedModelFqcns'] ?? []);
            $resources = self::channelFqcns($result['resourceFqcn'] ?? null, $result['embeddedResourceFqcns'] ?? []);
            $alike = $result['alikeClassFqcns'] ?? [];
            array_push($prints['models'], ...$models);
            array_push($prints['resources'], ...$resources);
            array_push($prints['classes'], ...ClassIdentity::queueByToken([...$models, ...$resources], $alike));
            $prints['ordered'] = $prints['ordered'] && ClassIdentity::ordersAlike([...$models, ...$resources], $alike);
            array_push($prints['enums'], ...self::channelFqcns($result['directEnumFqcn'] ?? null, $result['embeddedEnumFqcns'] ?? []));
            array_push($prints['wrapConsts'], ...($result['embeddedEnumResourceFqcns'] ?? []));
        }

        $prints['types'] = array_values(array_unique($prints['types']));

        return $prints;
    }

    /**
     * The type an arm is spelled with: a named arm's class, or an object arm's own type.
     *
     * @param  InlineSpreadArm|ObjectSpreadArm  $arm
     */
    private static function armName(array $arm): string
    {
        return $arm['type'] ?? TsNaming::resourceTypeName($arm['fqcn']);
    }

    /**
     * Whether an arm prints a string-keyed Record, which types every key.
     */
    private static function isStringMap(string $arm): bool
    {
        return (TsTypeShape::recordArguments($arm)[0] ?? null) === 'string';
    }

    /**
     * A result's classes of one kind: its single-entry import channel's class, then its embedded queue.
     *
     * @param  class-string|null  $single
     * @param  list<class-string>  $embedded
     * @return list<class-string>
     */
    private static function channelFqcns(?string $single, array $embedded): array
    {
        return [...($single !== null ? [$single] : []), ...$embedded];
    }

    /**
     * The model and the resource behind each token of the members' types, in the order the object spells them: per
     * kind, and as one queue in token order across the two (ClassIdentity::queueByToken()). Each key is walked once, as
     * the object keeps a key declared twice at its first position with its last value.
     *
     * @param  list<AnalyzedProperty>  $rows
     * @param  array<array-key, KeyChannels>  $channels  each key's channels, by name
     * @return MemberClasses
     */
    private static function memberClasses(array $rows, array $channels): array
    {
        $classes = ['models' => [], 'resources' => [], 'classes' => [], 'ordered' => true];
        $types = array_column($rows, 'type', 'name');

        foreach (array_unique(array_column($rows, 'name')) as $name) {
            $own = $channels[$name] ?? [];
            $models = self::channelFqcns($own['modelFqcns'] ?? null, $own['inlineModelFqcns'] ?? []);
            $resources = self::channelFqcns($own['nestedResources'] ?? null, $own['inlineResourceFqcns'] ?? []);
            // A name queued on both channels says which token is whose only while each keeps the entries it came with.
            $shared = array_values(array_intersect(
                array_map(TokenKind::Model->nameOf(...), $models),
                array_map(TokenKind::Resource->nameOf(...), $resources),
            ));
            $models = ClassTokenQueue::perToken($models, $types[$name], TokenKind::Model->nameOf(...), $shared);
            $resources = ClassTokenQueue::perToken($resources, $types[$name], TokenKind::Resource->nameOf(...), $shared);
            $alike = $own['alikeClassFqcns'] ?? [];
            array_push($classes['models'], ...$models);
            array_push($classes['resources'], ...$resources);
            array_push($classes['classes'], ...ClassIdentity::queueByToken([...$models, ...$resources], $alike));
            $classes['ordered'] = $classes['ordered'] && ClassIdentity::ordersAlike([...$models, ...$resources], $alike);
        }

        return $classes;
    }

    /**
     * The enum behind each enum token of the members' types, member by member in the order the object spells them. A
     * member whose cast moved its enum to an inline queue keeps its place, as aliasing reads each queue in order.
     *
     * @param  list<AnalyzedProperty>  $rows
     * @param  array<array-key, KeyChannels>  $channels  each key's channels, by name
     * @return list<class-string>
     */
    private static function memberEnumFqcns(array $rows, array $channels): array
    {
        $fqcns = [];
        $types = array_column($rows, 'type', 'name');

        foreach (array_unique(array_column($rows, 'name')) as $name) {
            $enums = self::channelFqcns($channels[$name]['directEnumFqcns'] ?? null, $channels[$name]['inlineEnumFqcns'] ?? []);
            array_push($fqcns, ...ClassTokenQueue::perToken(
                $enums,
                $types[$name],
                TokenKind::Enum->nameOf(...),
                alsoSpelledAs: TokenKind::Enum->siblingNames(...),
            ));
        }

        return $fqcns;
    }

    /**
     * The enum behind each const the members' types spell after `typeof`, member by member in the order the object
     * spells them. Each queue is read by its own member's type, as a wrap a cast displaced names no token.
     *
     * @param  list<AnalyzedProperty>  $rows
     * @param  array<array-key, KeyChannels>  $channels  each key's channels, by name
     * @return list<class-string>
     */
    private static function memberWrapConsts(array $rows, array $channels): array
    {
        $fqcns = [];

        foreach (array_column($rows, 'type', 'name') as $name => $type) {
            array_push($fqcns, ...EnumWrapImports::written($type, $channels[$name]['inlineEnumResourceFqcns'] ?? []));
        }

        return $fqcns;
    }

    /**
     * Why each optional key may be left out, where a body says only one of the two: unset on some path, or a value
     * Laravel may remove. A spread of the object reads it back (ObjectMembers::writtenMembers()).
     *
     * @param  list<AnalyzedProperty>  $rows
     * @return array<string, PresenceFacts>
     */
    private static function keyPresence(array $rows): array
    {
        $written = [];

        foreach ($rows as $row) {
            if (! JsEmitter::isIndexSignatureKey($row['name'])) {
                $written[$row['name']] = $row;
            }
        }

        $presence = [];

        foreach ($written as $row) {
            $absent = $row['absent'] ?? false;
            $removed = $row['removed'] ?? false;

            if ($row['optional'] && $absent !== $removed) {
                $presence[$row['name']] = MethodAnalysis::presenceFacts($absent, $removed);
            }
        }

        return $presence;
    }

    /**
     * Whether an API resource's re-index leaves the object as it is: a key that is not a number keeps every key, and
     * each member holding an object keeps its own.
     *
     * @param  list<AnalyzedProperty>  $rows
     */
    private static function keepsMemberKeys(array $rows): bool
    {
        // Keyed by name, a later member replacing an earlier one, as objectType() prints them.
        $members = array_column($rows, null, 'name');

        return ! array_all(array_keys($members), static fn (int|string $name): bool => TsTypeShape::isNumericKey((string) $name))
            && array_all($members, static fn (array $member): bool => ($member['keepsKeys'] ?? false)
                || ! TsTypeShape::holdsKeyedObject($member['type']));
    }

    /**
     * The recorded arms with every map's taken into the last map's, in its place: `keyof` a map is every key, so the
     * print would keep the last map alone, though a key an earlier map wrote holds either map's value.
     *
     * @param  array<int, PrintedArm>  $arms
     * @return array<int, PrintedArm>
     */
    private static function joinedArms(array $arms): array
    {
        $maps = [];

        foreach ($arms as $index => $arm) {
            if ($arm['map'] !== null) {
                $maps[$index] = $arm;
            }
        }

        // A map that may be `[]` printed alone would also cover the keys of a resource's arm beside it.
        if (array_all($maps, static fn (array $map): bool => $map['map']['mayBeEmpty'])) {
            return array_diff_key($arms, $maps);
        }

        if (count($maps) < 2) {
            return $arms;
        }

        $joined = array_diff_key($arms, $maps);
        $joined[(int) array_key_last($maps)] = self::joinedMaps(array_values($maps));
        ksort($joined);

        return $joined;
    }

    /**
     * One map's arm for several map spreads: their values joined in one union, so a class two of them hold is one
     * member, and an `unknown` one leaves the value unknown.
     *
     * @param  non-empty-list<PrintedMapArm>  $maps
     * @return PrintedArm
     */
    private static function joinedMaps(array $maps): array
    {
        $values = array_map(self::mapValue(...), $maps);
        $value = array_any($values, static fn (array $value): bool => $value['type'] === 'unknown')
            ? ValueResult::unknown()
            : ValueResult::unionResults($values);
        $type = 'Record<string, '.$value['type'].'>';

        // The joined map stands where the last map does, after another item, so every key must fit its value.
        return [
            'arm' => ['type' => $type, 'result' => [...$value, 'type' => $type]],
            'map' => ['value' => $value, 'checksKeys' => true, 'mayBeEmpty' => false],
        ];
    }

    /**
     * A map arm's value, with the custom imports and carried classes its spread carries, which the arm's text needs.
     *
     * @param  PrintedMapArm  $arm
     * @return ValueExpressionResult
     */
    private static function mapValue(array $arm): array
    {
        $value = $arm['map']['value'];
        $spread = $arm['arm']['result'] ?? null;

        if (isset($spread['customImports'])) {
            $value['customImports'] = $spread['customImports'];
        }

        if (isset($spread['carriedFqcns'])) {
            $value['carriedFqcns'] = $spread['carriedFqcns'];
        }

        return $value;
    }

    /**
     * Whether every named key fits a map's value, a literal fitting its primitive: no `Omit<>` can drop a key from the
     * map's signature, so a key it does not fit would read as the map's value.
     *
     * @param  array<array-key, string>  $types  each key's type, by name
     */
    private static function keysFitMapValue(array $types, string $mapValue): bool
    {
        $fits = TsTypeString::splitTopLevelUnion(VisibleGaps::stripped($mapValue)[0]);

        if (in_array('unknown', $fits, true)) {
            return true;
        }

        foreach ($types as $name => $type) {
            $arms = JsEmitter::isIndexSignatureKey((string) $name) ? [] : TsTypeString::splitTopLevelUnion(VisibleGaps::stripped($type)[0]);

            foreach ($arms as $arm) {
                $primitive = match (true) {
                    $arm === 'true' || $arm === 'false' => 'boolean',
                    is_numeric($arm) => 'number',
                    TsTypeShape::isScalar($arm) && ! in_array($arm, ['number', 'string', 'boolean'], true) => 'string',
                    default => $arm,
                };

                if (! in_array($arm, $fits, true) && ! in_array($primitive, $fits, true)) {
                    return false;
                }
            }
        }

        return true;
    }
}
