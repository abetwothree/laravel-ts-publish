<?php

declare(strict_types=1);

namespace AbeTwoThree\LaravelTsPublish\Support\TypeStrings;

use AbeTwoThree\LaravelTsPublish\Support\TsTypeShape;

/**
 * The values of a join that hold `unknown` one level down, where a fully typed value's arm covers them: each arm
 * holding `unknown` at a key path or list element is admitted, `unknown` read as `never`, by an arm of a value holding
 * no `unknown` that names each key it names and reaches each path it leaves `unknown` with more than `null` or
 * `never[]`, so dropping the value narrows only an `unknown` leaf. A value one that stays in the join admits whole is
 * not dropped. Only object literals, lists, parentheses, unions and types naming no `unknown` are read; any other type
 * is never dropped.
 *
 * @phpstan-type TypePath = list<string|null>
 * @phpstan-type KeyedMembers = array<string, array{string, bool}>
 *
 * @internal
 */
final class ShadowedArms
{
    /**
     * Each value covered this way, by its index, beside the first path at which it holds `unknown`, `null` standing
     * for a list's element; none where a value spells a gap or a mark.
     *
     * @param  list<string>  $types  each value's type
     * @return array<int, TypePath>
     */
    public static function of(array $types): array
    {
        if (! array_any($types, self::namesUnknown(...)) || array_any($types, VisibleGaps::holds(...))) {
            return [];
        }

        $typing = [];

        foreach ($types as $type) {
            if (! self::namesUnknown($type)) {
                array_push($typing, ...TsTypeShape::splitTopLevel($type, ['|']));
            }
        }

        $shadowed = [];

        foreach ($typing === [] ? [] : $types as $index => $type) {
            $path = trim($type) === 'unknown' || ! self::namesUnknown($type) ? null : self::coveredPath($type, $typing);

            if ($path !== null) {
                $shadowed[$index] = $path;
            }
        }

        return self::withoutAdmitted($shadowed, $types);
    }

    /**
     * Whether a type names the `unknown` type anywhere, its literals and its keys named `unknown` aside.
     */
    public static function namesUnknown(string $type): bool
    {
        return str_contains($type, 'unknown')
            && preg_match('/(?<![\w$.])unknown(?![\w$])(?!\s*\??\s*:)/', TypeScanner::maskLiterals($type)) === 1;
    }

    /**
     * A path printed as a warning names it: keys joined by dots, `[]` after a list.
     *
     * @param  TypePath  $path
     */
    public static function printed(array $path): string
    {
        $printed = '';

        foreach ($path as $step) {
            $printed .= $step === null ? '[]' : ($printed === '' ? $step : '.'.$step);
        }

        return $printed;
    }

    /**
     * The first path at which a value holds `unknown` where each of its arms is a typing arm or one a typing arm
     * admits; null where an arm is neither.
     *
     * @param  list<string>  $typing  the arms of the values holding no `unknown`
     * @return TypePath|null
     */
    private static function coveredPath(string $type, array $typing): ?array
    {
        $first = null;

        foreach (TsTypeShape::splitTopLevel($type, ['|']) as $arm) {
            if (in_array($arm, $typing, true)) {
                continue;
            }

            $unknown = [];

            if (! self::read($arm, [], $unknown) || $unknown === [] || in_array([], $unknown, true)) {
                return null;
            }

            $covers = static fn (string $covering): bool => self::admits($covering, $arm) && array_all(
                $unknown,
                static fn (array $path): bool => self::reaches($covering, $path),
            );

            if (! array_any($typing, $covers)) {
                return null;
            }

            $first ??= $unknown[0];
        }

        return $first;
    }

    /**
     * Whether a type admits every value another may hold, `unknown` read as `never`, as tsc would assign one to the
     * other, and names each key the other names: a union arm by arm, a list by its element, an object key by key, with
     * each key it requires one the other holds required, and each key the other makes optional optional, unless its
     * value is `unknown` alone; any other type only where both spell it alike.
     */
    private static function admits(string $covering, string $dropped): bool
    {
        [$covering, $dropped] = [self::unwrapped($covering), self::unwrapped($dropped)];

        if ($dropped === 'unknown' || $dropped === 'never') {
            return true;
        }

        $droppedArms = TsTypeShape::splitTopLevel($dropped, ['|']);

        if (count($droppedArms) > 1) {
            return array_all($droppedArms, static fn (string $arm): bool => self::admits($covering, $arm));
        }

        $coveringArms = TsTypeShape::splitTopLevel($covering, ['|']);

        if (count($coveringArms) > 1) {
            return array_any($coveringArms, static fn (string $arm): bool => self::admits($arm, $dropped));
        }

        $element = TsTypeShape::elementType($dropped);

        if ($element !== null) {
            $own = TsTypeShape::elementType($covering);

            return $own !== null && self::admits($own, $element);
        }

        $members = self::keyed($dropped);

        if ($members === null) {
            return $covering === $dropped;
        }

        $own = self::keyed($covering);

        return $own !== null && self::admitsMembers($own, $members);
    }

    /**
     * The covered values a value staying in the join admits whole, its `unknown` admitting any value, kept: dropping
     * one would leave out nothing the join publishes. Each value kept that way stays for the next; a value that is
     * `unknown` alone is the join's own drop, so it stays for none.
     *
     * @param  array<int, TypePath>  $shadowed
     * @param  list<string>  $types
     * @return array<int, TypePath>
     */
    private static function withoutAdmitted(array $shadowed, array $types): array
    {
        do {
            $kept = array_filter(array_diff_key($types, $shadowed), static fn (string $type): bool => trim($type) !== 'unknown');
            $admitted = array_filter(
                $shadowed,
                static fn (int $index): bool => array_any($kept, static fn (string $type): bool => self::holds($type, $types[$index])),
                ARRAY_FILTER_USE_KEY,
            );
            $shadowed = array_diff_key($shadowed, $admitted);
        } while ($admitted !== []);

        return $shadowed;
    }

    /**
     * Whether a type admits every value another may hold, as tsc assigns one to the other: its `unknown` admits any
     * value, and a key the other names beside its own is no bar.
     */
    private static function holds(string $kept, string $value): bool
    {
        [$kept, $value] = [self::unwrapped($kept), self::unwrapped($value)];

        if ($kept === 'unknown' || $value === 'never') {
            return true;
        }

        $valueArms = TsTypeShape::splitTopLevel($value, ['|']);

        if (count($valueArms) > 1) {
            return array_all($valueArms, static fn (string $arm): bool => self::holds($kept, $arm));
        }

        $keptArms = TsTypeShape::splitTopLevel($kept, ['|']);

        if (count($keptArms) > 1) {
            return array_any($keptArms, static fn (string $arm): bool => self::holds($arm, $value));
        }

        $element = TsTypeShape::elementType($value);

        if ($element !== null) {
            $own = TsTypeShape::elementType($kept);

            return $own !== null && self::holds($own, $element);
        }

        [$own, $members] = [self::keyed($kept), self::keyed($value)];

        if ($own === null || $members === null) {
            return $kept === $value;
        }

        foreach ($own as $key => [$type, $optional]) {
            if (isset($members[$key]) ? ($members[$key][1] && ! $optional) || ! self::holds($type, $members[$key][0]) : ! $optional) {
                return false;
            }
        }

        return true;
    }

    /**
     * Whether an object's members admit another's, as admits() reads two objects.
     *
     * @param  KeyedMembers  $covering  each key's value and whether it is optional
     * @param  KeyedMembers  $dropped
     */
    private static function admitsMembers(array $covering, array $dropped): bool
    {
        foreach ($covering as $key => [, $optional]) {
            if (! $optional && ! isset($dropped[$key])) {
                return false;
            }
        }

        foreach ($dropped as $key => [$value, $optional]) {
            $free = $optional && trim($value) === 'unknown';

            if (! isset($covering[$key]) || ($optional && ! $free && ! $covering[$key][1])
                || ! self::admits($covering[$key][0], $value)) {
                return false;
            }
        }

        return true;
    }

    /**
     * An object literal's members by key, each value beside whether the key is optional; null for any other type or
     * one with a key no printed name decodes, such as an index signature or the open marker.
     *
     * @return KeyedMembers|null
     */
    private static function keyed(string $type): ?array
    {
        $members = TsTypeShape::members($type);

        if ($members === null) {
            return null;
        }

        $keyed = [];

        foreach ($members as [$printed, $value]) {
            $key = PrintedKey::decode($printed);

            if ($key === null) {
                return null;
            }

            $keyed[$key] = [$value, str_ends_with($printed, '?')];
        }

        return $keyed;
    }

    /**
     * Read a type the class reads, gathering each path it holds `unknown` at; false for a type it does not read: an
     * index signature, the open marker, or another type that names `unknown`.
     *
     * @param  TypePath  $path
     * @param  list<TypePath>  $unknown
     */
    private static function read(string $type, array $path, array &$unknown): bool
    {
        $type = self::unwrapped($type);

        if ($type === 'unknown') {
            $unknown[] = $path;

            return true;
        }

        $arms = TsTypeShape::splitTopLevel($type, ['|']);

        if (count($arms) > 1) {
            return array_all($arms, static function (string $arm) use ($path, &$unknown): bool {
                return self::read($arm, $path, $unknown);
            });
        }

        $element = TsTypeShape::elementType($type);

        if ($element !== null) {
            return self::read($element, [...$path, null], $unknown);
        }

        $members = self::keyed($type);

        if ($members === null) {
            return ! str_starts_with($type, '{') && ! self::namesUnknown($type);
        }

        foreach ($members as $key => [$value]) {
            if (! self::read($value, [...$path, $key], $unknown)) {
                return false;
            }
        }

        return true;
    }

    /**
     * Whether some arm of a type reaches a path where it can hold a value: a list's element only where it is no
     * `never`, so `never[]` reaches none, and a leaf only where it is more than `null` and/or `never[]`, which say
     * nothing of the value the path holds.
     *
     * @param  TypePath  $path
     */
    private static function reaches(string $type, array $path): bool
    {
        $type = self::unwrapped($type);

        if ($path === []) {
            return array_diff(TsTypeShape::splitTopLevel($type, ['|']), ['null', 'never[]']) !== [];
        }

        $arms = TsTypeShape::splitTopLevel($type, ['|']);

        if (count($arms) > 1) {
            return array_any($arms, static fn (string $arm): bool => self::reaches($arm, $path));
        }

        $rest = array_slice($path, 1);

        if ($path[0] === null) {
            $element = TsTypeShape::elementType($type);

            return $element !== null && trim($element) !== 'never' && self::reaches($element, $rest);
        }

        $members = self::keyed($type) ?? [];

        return isset($members[$path[0]]) && self::reaches($members[$path[0]][0], $rest);
    }

    /**
     * A type trimmed, with each pair of parentheses around the whole of it read through.
     */
    private static function unwrapped(string $type): string
    {
        $type = trim($type);

        while (TsTypeShape::isWrapped($type, '(', ')')) {
            $type = trim(substr($type, 1, -1));
        }

        return $type;
    }
}
