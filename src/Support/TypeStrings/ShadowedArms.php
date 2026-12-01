<?php

declare(strict_types=1);

namespace AbeTwoThree\LaravelTsPublish\Support\TypeStrings;

use AbeTwoThree\LaravelTsPublish\Support\TsTypeShape;

/**
 * The values of a join that hold `unknown` one level down, where a fully typed value's arm covers them: each arm
 * holding `unknown` at a key path or list element is admitted, `unknown` read as `never`, by an arm of a value holding
 * no `unknown` that names each key it names and reaches each path it leaves `unknown` with more than a placeholder,
 * so dropping the value narrows only an `unknown` leaf. A value one that stays in the join admits whole is not
 * dropped. Only object literals, lists, parentheses, unions and types naming no `unknown` are read; any other type is
 * never dropped.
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
     * Whether a type says nothing of the value it stands for: `null`, `never[]`, or an object or list holding nothing
     * else at any depth, alone or in a union.
     */
    public static function isPlaceholder(string $type): bool
    {
        $arms = TsTypeShape::splitTopLevel(self::unwrapped($type), ['|']);

        return array_all($arms, static function (string $arm): bool {
            $arm = self::unwrapped($arm);
            $element = TsTypeShape::elementType($arm);
            $members = $element === null ? self::keyed($arm) : null;

            return match (true) {
                $arm === 'null', $arm === 'never[]' => true,
                $element !== null => trim($element) !== 'never' && self::isPlaceholder($element),
                default => $members !== null && $members !== []
                    && array_all($members, static fn (array $member): bool => self::isPlaceholder($member[0])),
            };
        });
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
     * Whether a type admits every value another may hold, in the subset of tsc's assignability assigns() reads: a
     * union arm by arm, a list by element, an object key by key, else equal text. A literal does not widen to its base,
     * an object naming keys beside an index signature admits no object, and a `Record` no list.
     */
    public static function admits(string $to, string $from): bool
    {
        return self::assigns($to, $from, false);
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

            $covers = static fn (string $covering): bool => self::assigns($covering, $arm, true) && array_all(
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
     * Whether a type admits every value another may hold, as tsc assigns one to the other: a union arm by arm, a list
     * by its element, an object key by key, any other type only where both spell it alike. A covering arm reads the
     * other's `unknown` as `never` and holds its keys as coveringMembers() says; a kept one as keptMembers() says.
     */
    private static function assigns(string $to, string $from, bool $covering): bool
    {
        [$to, $from] = [self::unwrapped($to), self::unwrapped($from)];

        if ($from === 'never' || ($covering ? $from === 'unknown' : $to === 'unknown')) {
            return true;
        }

        $fromArms = TsTypeShape::splitTopLevel($from, ['|']);

        if (count($fromArms) > 1) {
            return array_all($fromArms, static fn (string $arm): bool => self::assigns($to, $arm, $covering));
        }

        $toArms = TsTypeShape::splitTopLevel($to, ['|']);

        if (count($toArms) > 1) {
            return array_any($toArms, static fn (string $arm): bool => self::assigns($arm, $from, $covering));
        }

        $element = TsTypeShape::elementType($from);

        if ($element !== null) {
            $own = TsTypeShape::elementType($to);

            return $own !== null && self::assigns($own, $element, $covering);
        }

        $members = self::keyed($from);

        if ($members === null) {
            return $to === $from;
        }

        if ($covering) {
            $own = self::keyed($to);

            return $own !== null && self::coveringMembers($own, $members);
        }

        $index = self::indexValue($to);

        return $index !== null
            ? array_all($members, static fn (array $member): bool => self::assigns($index, $member[0], false))
            : self::keptMembers(self::keyed($to), $members);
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
                static fn (int $index): bool => array_any($kept, static fn (string $type): bool => self::assigns($type, $types[$index], false)),
                ARRAY_FILTER_USE_KEY,
            );
            $shadowed = array_diff_key($shadowed, $admitted);
        } while ($admitted !== []);

        return $shadowed;
    }

    /**
     * Whether a kept object's members hold another's, its `unknown` admitting any value: each key it requires is one
     * the other requires, each key both name holds the other's value, and a key only the other names is no bar.
     *
     * @param  KeyedMembers|null  $kept  each key's value and whether it is optional; null for a type read as no object
     * @param  KeyedMembers  $value
     */
    private static function keptMembers(?array $kept, array $value): bool
    {
        if ($kept === null) {
            return false;
        }

        foreach ($kept as $key => [$type, $optional]) {
            $held = isset($value[$key])
                ? ($optional || ! $value[$key][1]) && self::assigns($type, $value[$key][0], false)
                : $optional;

            if (! $held) {
                return false;
            }
        }

        return true;
    }

    /**
     * The value type a `Record<string, V>`, or an object that is one string index signature, gives every key; null for
     * any other type.
     */
    private static function indexValue(string $type): ?string
    {
        $record = TsTypeShape::recordArguments($type);

        if ($record !== null) {
            return trim($record[0]) === 'string' ? $record[1] : null;
        }

        $members = TsTypeShape::members($type) ?? [];

        return count($members) === 1 && preg_match('/^\[\w+: string\]$/', $members[0][0]) === 1 ? $members[0][1] : null;
    }

    /**
     * Whether a covering object's members admit another's: each key it requires is one the other names, it names each
     * key the other names, keeps optional each key the other makes optional unless its value is `unknown` alone, and
     * admits each value.
     *
     * @param  KeyedMembers  $covering  each key's value and whether it is optional
     * @param  KeyedMembers  $dropped
     */
    private static function coveringMembers(array $covering, array $dropped): bool
    {
        foreach ($covering as $key => [, $optional]) {
            if (! $optional && ! isset($dropped[$key])) {
                return false;
            }
        }

        foreach ($dropped as $key => [$value, $optional]) {
            $free = $optional && trim($value) === 'unknown';

            if (! isset($covering[$key]) || ($optional && ! $free && ! $covering[$key][1])
                || ! self::assigns($covering[$key][0], $value, true)) {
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
     * `never`, so `never[]` reaches none, and a leaf only where it is no placeholder, which says nothing of the value
     * the path holds.
     *
     * @param  TypePath  $path
     */
    private static function reaches(string $type, array $path): bool
    {
        $type = self::unwrapped($type);

        if ($path === []) {
            return ! self::isPlaceholder($type);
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
