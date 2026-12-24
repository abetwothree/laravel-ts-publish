<?php

declare(strict_types=1);

namespace AbeTwoThree\LaravelTsPublish\Support\TypeStrings;

use AbeTwoThree\LaravelTsPublish\Facades\JsEmitter;
use AbeTwoThree\LaravelTsPublish\Facades\TsTypeString;
use AbeTwoThree\LaravelTsPublish\Support\TsTypeShape;

/**
 * Whether `tsc --strict` is sure to reject one printed type where another is expected.
 *
 * It names the misfits its texts and the classes behind their names settle. Every other pair, one with a type it does
 * not recognise included, is no certain misfit, so a warning built on it never names a type that compiles.
 *
 * @phpstan-import-type AliasLiterals from RedundantArms
 *
 * @phpstan-type SpelledNames = array{
 *     models: array<string, list<class-string>>,
 *     resources: list<string>,
 *     enums: AliasLiterals,
 * }
 * @phpstan-type Shape = 'string'|'number'|'boolean'|'bigint'|'symbol'|'null'|'undefined'|'list'|'model'|'date'|'record'
 *     |'literal'|'partial'|'object'|'opaque'
 *
 * @internal
 */
final class CertainMisfit
{
    private const array PRIMITIVES = ['string', 'number', 'boolean', 'bigint', 'symbol', 'null', 'undefined'];

    /** What has no key of data but `length`, and what no method fits. */
    private const array KEYLESS = [...self::PRIMITIVES, 'list', 'date'];

    /** An arm that is one generic object, and the name it reads the keys of. */
    private const string GENERIC_OBJECT = '/^(?:(?:Partial|Pick|Omit)<(\w+)\b|AsEnum<)[^&]*>$/D';

    /**
     * Whether some arm of a value fits no arm of the type expected.
     *
     * @param  SpelledNames  $valueNames  what the value's names stand for
     * @param  SpelledNames  $expectedNames  what the expected type's names stand for
     */
    public static function between(string $value, array $valueNames, string $expected, array $expectedNames): bool
    {
        $held = self::arms($value, $valueNames['enums']);
        $taken = self::arms($expected, $expectedNames['enums']);

        if (in_array('any', $held, true) || array_intersect(['any', 'unknown'], $taken) !== []) {
            return false;
        }

        if (in_array('unknown', $held, true)) {
            // Together these three are every value.
            return array_diff(['{}', 'null', 'undefined'], $taken) !== [];
        }

        // TypeScript splits a literal's own unions over several expected literals, so none of them alone rejects it.
        $splits = count(array_filter($taken, static fn (string $arm): bool => self::plainMembers($arm) !== null)) > 1;

        return array_any(
            $held,
            static fn (string $arm): bool => ! ($splits && self::plainMembers($arm) !== null) && array_all(
                $taken,
                static fn (string $other): bool => self::armMisfits($arm, $valueNames, $other, $expectedNames),
            ),
        );
    }

    /**
     * Whether one arm of a value cannot be one arm of the type expected.
     *
     * @param  SpelledNames  $valueNames
     * @param  SpelledNames  $expectedNames
     */
    private static function armMisfits(string $value, array $valueNames, string $expected, array $expectedNames): bool
    {
        $from = self::shape($value, $valueNames);
        $to = self::shape($expected, $expectedNames);

        if ($from === null || $to === null) {
            return false;
        }

        return match ($to) {
            // A resource may publish as an alias of a list, and a tuple may be a list.
            'opaque' => false,
            'list' => $from === 'list' ? self::between(
                (string) TsTypeShape::elementType($value),
                $valueNames,
                (string) TsTypeShape::elementType($expected),
                $expectedNames,
            ) : $from !== 'opaque',
            'model' => $from === 'model'
                ? self::unrelated($valueNames['models'][$value], $expectedNames['models'][$expected])
                : in_array($from, [...self::KEYLESS, 'record', 'partial'], true),
            'date' => $from !== 'date',
            'record' => self::entryMisfits($from, $value, $valueNames, (string) self::entryType($expected), $expectedNames),
            'literal' => self::memberMisfits($from, $value, $valueNames, $expected, $expectedNames),
            // Its keys may all be optional, or ones another object or a scalar has.
            'object', 'partial' => $from === 'null' || $from === 'undefined',
            default => $from !== $to || self::isAnotherLiteral($value, $expected),
        };
    }

    /**
     * Whether some key of a value cannot be an entry of a record: TypeScript reads the entries of a literal or another
     * record, and gives an interface's keys to no record but one of `any`.
     *
     * @param  Shape  $from
     * @param  SpelledNames  $valueNames
     * @param  SpelledNames  $expectedNames
     */
    private static function entryMisfits(
        string $from,
        string $value,
        array $valueNames,
        string $entry,
        array $expectedNames,
    ): bool {
        return match ($from) {
            'opaque', 'object', 'partial' => false,
            'record' => self::between((string) self::entryType($value), $valueNames, $entry, $expectedNames),
            'literal' => array_any(
                self::plainMembers($value) ?? [],
                static fn (array $member): bool => self::between($member[0], $valueNames, $entry, $expectedNames),
            ),
            'list', 'model', 'date' => ! in_array('any', self::arms($entry, $expectedNames['enums']), true),
            default => true,
        };
    }

    /**
     * Whether a value lacks a key an object literal requires, or holds one that does not fit there.
     *
     * @param  Shape  $from
     * @param  SpelledNames  $valueNames
     * @param  SpelledNames  $expectedNames
     */
    private static function memberMisfits(
        string $from,
        string $value,
        array $valueNames,
        string $expected,
        array $expectedNames,
    ): bool {
        if ($from === 'null' || $from === 'undefined') {
            return true;
        }

        $held = $from === 'literal' ? self::plainMembers($value) ?? [] : [];

        return ! in_array($from, ['opaque', 'object', 'model'], true) && array_any(
            self::plainMembers($expected) ?? [],
            static function (array $member, int|string $key) use ($from, $held, $valueNames, $expectedNames): bool {
                [$type, $optional] = $member;

                if (isset($held[$key])) {
                    return self::between(
                        $held[$key][1] ? TsTypeString::orUndefined($held[$key][0]) : $held[$key][0],
                        $valueNames,
                        $optional ? TsTypeString::orUndefined($type) : $type,
                        $expectedNames,
                    );
                }

                if ($from === 'partial') {
                    return ! $optional;
                }

                // Every value has methods, whose names a key may repeat, and a string and a list have a `length`.
                return ! $optional && $key !== 'length' && self::holdsNoMethod($type, $expectedNames);
            },
        );
    }

    /**
     * Whether a type is made only of scalars, lists, models and dates, none of which a method fits.
     *
     * @param  SpelledNames  $names
     */
    private static function holdsNoMethod(string $type, array $names): bool
    {
        return array_all(
            self::arms($type, $names['enums']),
            static fn (string $arm): bool => in_array(self::shape($arm, $names), [...self::KEYLESS, 'model'], true),
        );
    }

    /**
     * What an arm surely is; null for one these rules do not recognise.
     *
     * @param  SpelledNames  $names
     * @return Shape|null
     */
    private static function shape(string $arm, array $names): ?string
    {
        $literal = LiteralArm::value($arm);

        return match (true) {
            TsTypeShape::elementType($arm) !== null => 'list',
            is_string($literal), str_starts_with($arm, '`') => 'string',
            is_bool($literal) => 'boolean',
            $literal !== null => 'number',
            in_array($arm, self::PRIMITIVES, true) => $arm,
            isset($names['models'][$arm]) => 'model',
            in_array($arm, $names['resources'], true), TsTypeShape::isWrapped($arm, '[', ']') => 'opaque',
            $arm === 'Date' => 'date',
            self::entryType($arm) !== null => 'record',
            self::plainMembers($arm) !== null => 'literal',
            self::isObject($arm, $names) => str_starts_with($arm, 'Partial<') ? 'partial' : 'object',
            default => null,
        };
    }

    /**
     * The type of every entry of a record keyed by any string, or null for any other arm. `object` is one of `any`.
     */
    private static function entryType(string $arm): ?string
    {
        [$key, $entry] = TsTypeShape::recordArguments($arm) ?? [null, null];
        $members = TsTypeShape::members($arm) ?? [];

        return match (true) {
            $arm === 'object' => 'any',
            $key === 'string' => $entry,
            count($members) === 1 && str_starts_with($members[0][0], '[') && str_ends_with($members[0][0], ': string]') => $members[0][1],
            default => null,
        };
    }

    /**
     * Each key of an object literal with its type and whether it is optional; null for any other arm, and for a literal
     * with a member that is no plain key.
     *
     * @return array<array-key, array{string, bool}>|null
     */
    private static function plainMembers(string $arm): ?array
    {
        $plain = [];

        foreach (TsTypeShape::members($arm) ?? [['', '']] as [$printed, $type]) {
            $key = PrintedKey::decode($printed);

            if ($key === null) {
                return null;
            }

            $plain[$key] = [$type, str_ends_with($printed, '?')];
        }

        return $plain;
    }

    /**
     * Whether an arm is another object literal, another record, a wrapped enum, or a generic object over a known model.
     *
     * @param  SpelledNames  $names
     */
    private static function isObject(string $arm, array $names): bool
    {
        if (TsTypeShape::members($arm) !== null || TsTypeShape::recordArguments($arm) !== null) {
            return true;
        }

        return preg_match(self::GENERIC_OBJECT, $arm, $generic) === 1
            && (! isset($generic[1]) || isset($names['models'][$generic[1]]));
    }

    /**
     * Whether no model of one list is, extends or is extended by one of the other.
     *
     * @param  list<class-string>  $models
     * @param  list<class-string>  $others
     */
    private static function unrelated(array $models, array $others): bool
    {
        return array_all($models, static fn (string $model): bool => array_all(
            $others,
            static fn (string $other): bool => ! is_a($model, $other, true) && ! is_a($other, $model, true),
        ));
    }

    /**
     * Whether an expected arm is a literal that a value's arm of the same primitive is not. A template literal may
     * spell that literal.
     */
    private static function isAnotherLiteral(string $value, string $expected): bool
    {
        $taken = LiteralArm::value($expected);
        $held = LiteralArm::value($value);

        return match (true) {
            $taken === null, str_starts_with($value, '`') => false,
            // `1` and `1.0` spell one number.
            is_int($held), is_float($held) => (float) $held !== (float) $taken,
            default => $held !== $taken,
        };
    }

    /**
     * A type's arms with each parenthesized union opened, `boolean` as its two literals and an enum's alias as the
     * literals it stands for.
     *
     * @param  AliasLiterals  $enums
     * @return list<string>
     */
    private static function arms(string $type, array $enums): array
    {
        $arms = [];

        foreach (TsTypeString::splitTopLevelUnion($type) as $arm) {
            array_push($arms, ...match (true) {
                TsTypeShape::isWrapped($arm, '(', ')') => self::arms(substr($arm, 1, -1), $enums),
                $arm === 'boolean' => ['true', 'false'],
                ($enums[$arm] ?? []) !== [] => array_map(JsEmitter::toJsLiteral(...), $enums[$arm]),
                default => [$arm],
            });
        }

        return $arms;
    }
}
