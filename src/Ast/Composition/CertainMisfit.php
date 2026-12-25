<?php

declare(strict_types=1);

namespace AbeTwoThree\LaravelTsPublish\Ast\Composition;

use AbeTwoThree\LaravelTsPublish\Facades\JsEmitter;
use AbeTwoThree\LaravelTsPublish\Facades\TsTypeString;
use AbeTwoThree\LaravelTsPublish\Support\TsTypeShape;
use AbeTwoThree\LaravelTsPublish\Support\TypeStrings\LiteralArm;
use AbeTwoThree\LaravelTsPublish\Support\TypeStrings\PrintedKey;
use AbeTwoThree\LaravelTsPublish\Support\TypeStrings\RedundantArms;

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
 * @phpstan-type Shape = 'string'|'number'|'boolean'|'bigint'|'symbol'|'null'|'undefined'|'Date'|'list'|'model'|'record'
 *     |'literal'|'partial'|'object'|'opaque'
 * @phpstan-type LiteralMember = array{type: string, optional: bool}
 *
 * @internal
 */
final readonly class CertainMisfit
{
    /** The types whose name says it all. */
    private const array NAMED = ['string', 'number', 'boolean', 'bigint', 'symbol', 'null', 'undefined', 'Date'];

    /** An arm that is one generic object, and the name it reads the keys of. */
    private const string GENERIC_OBJECT = '/^(?|Partial<(\w+)>|(?:Pick|Omit)<(\w+),[^&]*>|AsEnum<[^&]*>)$/D';

    /**
     * @param  SpelledNames  $valueNames
     * @param  SpelledNames  $expectedNames
     */
    private function __construct(private array $valueNames, private array $expectedNames) {}

    /**
     * Whether some arm of a value fits no arm of the type expected.
     *
     * @param  SpelledNames  $valueNames  what the value's names stand for
     * @param  SpelledNames  $expectedNames  what the expected type's names stand for
     */
    public static function between(string $value, array $valueNames, string $expected, array $expectedNames): bool
    {
        return new self($valueNames, $expectedNames)->misfits($value, $expected);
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
            in_array($arm, self::NAMED, true) => $arm,
            isset($names['models'][$arm]) => 'model',
            in_array($arm, $names['resources'], true), TsTypeShape::isWrapped($arm, '[', ']') => 'opaque',
            self::entryType($arm) !== null => 'record',
            self::plainMembers($arm) !== null => 'literal',
            TsTypeShape::members($arm) !== null, TsTypeShape::recordArguments($arm) !== null => 'object',
            preg_match(self::GENERIC_OBJECT, $arm, $generic) !== 1,
            isset($generic[1]) && ! isset($names['models'][$generic[1]]) => null,
            default => str_starts_with($arm, 'Partial<') ? 'partial' : 'object',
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
     * Each key of an object literal; null for any other arm, and for a literal with a member that is no plain key.
     *
     * @return array<array-key, LiteralMember>|null
     */
    private static function plainMembers(string $arm): ?array
    {
        $plain = [];

        foreach (TsTypeShape::members($arm) ?? [['', '']] as [$printed, $type]) {
            $key = PrintedKey::decode($printed);

            if ($key === null) {
                return null;
            }

            $plain[$key] = ['type' => $type, 'optional' => str_ends_with($printed, '?')];
        }

        return $plain;
    }

    /**
     * The arms of a literal's member, `undefined` among them where it may be absent.
     *
     * @param  LiteralMember  $member
     * @param  SpelledNames  $names
     * @return list<string>
     */
    private static function memberArms(array $member, array $names): array
    {
        return [...self::arms($member['type'], $names), ...($member['optional'] ? ['undefined'] : [])];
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
     * A type's arms with each parenthesized union opened, `boolean` as its two literals, an enum's alias as the
     * literals it stands for, and an empty object as `{}`, whatever the space in it.
     *
     * @param  SpelledNames  $names
     * @return list<string>
     */
    private static function arms(string $type, array $names): array
    {
        $arms = [];

        foreach (TsTypeString::splitTopLevelUnion($type) as $arm) {
            array_push($arms, ...match (true) {
                TsTypeShape::isWrapped($arm, '(', ')') => self::arms(substr($arm, 1, -1), $names),
                $arm === 'boolean' => ['true', 'false'],
                self::plainMembers($arm) === [] => ['{}'],
                ($names['enums'][$arm] ?? []) !== [] => array_map(JsEmitter::toJsLiteral(...), $names['enums'][$arm]),
                default => [$arm],
            });
        }

        return $arms;
    }

    /**
     * Whether some arm of one type fits no arm of another.
     */
    private function misfits(string $value, string $expected): bool
    {
        return $this->armsMisfit(self::arms($value, $this->valueNames), self::arms($expected, $this->expectedNames));
    }

    /**
     * Whether some arm held fits no arm taken.
     *
     * @param  array<string>  $held
     * @param  array<string>  $taken
     */
    private function armsMisfit(array $held, array $taken): bool
    {
        if (in_array('any', $held, true) || array_intersect(['any', 'unknown'], $taken) !== []) {
            return false;
        }

        if (in_array('unknown', $held, true)) {
            // Together these three are every value, and a name no class stands for may alias `any` or `unknown`.
            return array_diff(['{}', 'null', 'undefined'], $taken) !== []
                && array_all($taken, fn (string $arm): bool => self::shape($arm, $this->expectedNames) !== null);
        }

        // TypeScript splits a literal's own unions over several expected literals, so none of them alone rejects it.
        $splits = count(array_filter($taken, static fn (string $arm): bool => self::plainMembers($arm) !== null)) > 1;

        return array_any($held, fn (string $arm): bool => ! ($splits && self::plainMembers($arm) !== null)
            && array_all($taken, fn (string $other): bool => $this->armMisfits($arm, $other)));
    }

    /**
     * Whether one arm of a value cannot be one arm of the type expected.
     */
    private function armMisfits(string $value, string $expected): bool
    {
        $from = self::shape($value, $this->valueNames);
        $to = self::shape($expected, $this->expectedNames);

        return match (true) {
            // A resource may publish as an alias of a list, and a tuple may be a list.
            $from === null, $to === null, $to === 'opaque' => false,
            $from === 'null', $from === 'undefined' => $from !== $to,
            // Its keys may all be optional, or ones another object or a scalar has.
            $to === 'object', $to === 'partial' => false,
            $to === 'list' => $from === 'list'
                ? $this->misfits((string) TsTypeShape::elementType($value), (string) TsTypeShape::elementType($expected))
                : $from !== 'opaque',
            $to === 'record' => $this->entryMisfits($from, $value, (string) self::entryType($expected)),
            $to === 'literal' => $this->memberMisfits($from, $value, $expected),
            $to === 'model' => $this->columnMisfits($from, $value, $expected),
            default => $from !== $to || self::isAnotherLiteral($value, $expected),
        };
    }

    /**
     * Whether some key of a value cannot be an entry of a record: TypeScript reads the entries of a literal or another
     * record, and gives an interface's keys to no record but one of `any`.
     *
     * @param  Shape  $from
     */
    private function entryMisfits(string $from, string $value, string $entry): bool
    {
        $taken = self::arms($entry, $this->expectedNames);

        return match ($from) {
            'opaque', 'object', 'partial' => false,
            'record' => $this->misfits((string) self::entryType($value), $entry),
            'literal' => array_any(self::plainMembers($value) ?? [], function (array $member) use ($taken): bool {
                $held = self::arms($member['type'], $this->valueNames);
                $defined = $member['optional'] ? array_diff($held, ['undefined']) : $held;

                return $this->armsMisfit($defined === [] ? $held : $defined, $taken);
            }),
            'model' => ! in_array('any', $taken, true) && ! array_any(
                $this->valueNames['models'][$value],
                // An extends clause may bring an index signature.
                resolve(ModelInterfaceKeys::class)->extendsAnother(...),
            ),
            'list', 'Date' => ! in_array('any', $taken, true),
            default => true,
        };
    }

    /**
     * Whether a value lacks a key an object literal requires, or holds one that does not fit there.
     *
     * @param  Shape  $from
     */
    private function memberMisfits(string $from, string $value, string $expected): bool
    {
        $held = $from === 'literal' ? self::plainMembers($value) ?? [] : [];

        return ! in_array($from, ['opaque', 'object', 'model'], true) && array_any(
            self::plainMembers($expected) ?? [],
            // Every value has methods, whose names a key may repeat, and a string and a list have a `length`.
            fn (array $member, int|string $key): bool => isset($held[$key])
                ? $this->armsMisfit(self::memberArms($held[$key], $this->valueNames), self::memberArms($member, $this->expectedNames))
                : ! $member['optional'] && $key !== 'length' && $this->fitsNoMethod($member['type']),
        );
    }

    /**
     * Whether a value lacks a column a model requires.
     *
     * @param  Shape  $from
     */
    private function columnMisfits(string $from, string $value, string $expected): bool
    {
        $keys = resolve(ModelInterfaceKeys::class);

        return array_all($this->expectedNames['models'][$expected], fn (string $model): bool => match ($from) {
            'opaque', 'object', 'literal' => false,
            'model' => array_all(
                $this->valueNames['models'][$value],
                static fn (string $held): bool => $keys->lacksColumnOf($held, $model),
            ),
            default => $keys->required($model) !== [],
        });
    }

    /**
     * Whether an expected type is made only of scalars, lists, models and dates, none of which a method fits.
     */
    private function fitsNoMethod(string $type): bool
    {
        return array_all(
            self::arms($type, $this->expectedNames),
            fn (string $arm): bool => in_array(self::shape($arm, $this->expectedNames), [...self::NAMED, 'list', 'model'], true),
        );
    }
}
