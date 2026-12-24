<?php

declare(strict_types=1);

namespace AbeTwoThree\LaravelTsPublish\Ast\Composition;

use AbeTwoThree\LaravelTsPublish\Ast\Analysis\MethodAnalysis;
use AbeTwoThree\LaravelTsPublish\Ast\Arrays\Print\ShapeLowering;
use AbeTwoThree\LaravelTsPublish\Ast\Arrays\Print\SignatureCover;
use AbeTwoThree\LaravelTsPublish\Ast\Arrays\Shape\KeyValue;
use AbeTwoThree\LaravelTsPublish\Ast\Enums\EnumValueTypes;
use AbeTwoThree\LaravelTsPublish\Facades\TsTypeString;
use AbeTwoThree\LaravelTsPublish\Support\AnalysisWarnings;
use AbeTwoThree\LaravelTsPublish\Support\TsTypeShape;
use AbeTwoThree\LaravelTsPublish\Support\TypeStrings\IndexSignatureKey;
use AbeTwoThree\LaravelTsPublish\Support\TypeStrings\LiteralArm;
use AbeTwoThree\LaravelTsPublish\Support\TypeStrings\PrintedKey;
use AbeTwoThree\LaravelTsPublish\Support\TypeStrings\ShadowedArms;

/**
 * Warns about each key TypeScript will reject beside an index signature it matches (TS2411, TS2413), at any depth of
 * what one class publishes. It reads the settled types, so a key a signature took in never warns.
 *
 * A signature that kept its own value names only the keys that kept it from its union, as typing those settles the rest.
 *
 * @internal
 */
final class SignatureConflicts
{
    /** What a composed value spells that no import brings: TypeScript's utility types, and its intersection sign. */
    private const array AMBIENT_TOKENS = ['&', 'Omit', 'Partial', 'Pick'];

    /** What every index signature this package prints opens with. */
    private const string OPENING = '[key: ';

    /**
     * Whether what an analysis publishes under these casts prints an index signature at all.
     *
     * @param  array<array-key, mixed>  $castKeys  the members a publisher's own cast types, by name
     */
    public static function mayHold(MethodAnalysis $analysis, array $castKeys): bool
    {
        return array_any(array_keys($castKeys), static fn (int|string $key): bool => IndexSignatureKey::is((string) $key))
            || array_any($analysis->properties, static fn (array $property): bool => IndexSignatureKey::is($property['name'])
                || str_contains($property['type'], self::OPENING));
    }

    /**
     * Warn about each key and signature of one published shape that a signature beside it cannot hold.
     *
     * @param  array<array-key, KeyValue>  $members  each key and signature by name, as it publishes
     * @param  array<array-key, mixed>  $castKeys  the members a publisher's own cast types, by name
     */
    public static function warn(array $members, array $castKeys, string $subject): void
    {
        $known = null;

        foreach ($members as $name => $member) {
            $name = (string) $name;

            if (! IndexSignatureKey::is($name)) {
                continue;
            }

            $isCast = isset($castKeys[$name]);

            foreach (SignatureCover::coveredBy($name, $members) as $key => $covered) {
                $fails = $isCast
                    ? ! self::admits($member->type(), $covered, $known ??= self::namesOfAll($members))
                    : self::blocks($member->type(), $covered->type(), self::importableNames($covered));

                if ($fails) {
                    self::warnOf((string) $key, $name, $isCast, $subject);
                }
            }
        }

        foreach ($members as $name => $member) {
            // A cast's text is the author's own, so its members are theirs to settle.
            if (isset($castKeys[$name]) || isset($member->channels['casts'])) {
                continue;
            }

            foreach (self::nested($member->type(), (string) $name, self::importableNames($member)) as [$path, $signature]) {
                self::warnOf($path, $signature, false, $subject);
            }
        }
    }

    /**
     * The names a value's type may spell: the ones its classes publish under, and the ones that need no import.
     *
     * @return list<string>
     */
    public static function importableNames(KeyValue $value): array
    {
        $slice = new MethodAnalysis;
        ShapeLowering::layChannels($slice, 'value', $value);

        return [
            ...self::AMBIENT_TOKENS,
            ...$slice->channelNames('value'),
            ...($slice->wrapConstFqcns('value') === [] ? [] : ['AsEnum']),
        ];
    }

    /**
     * importableNames() of every member, together.
     *
     * @param  array<array-key, KeyValue>  $members
     * @return list<string>
     */
    private static function namesOfAll(array $members): array
    {
        return array_merge(...array_values(array_map(self::importableNames(...), $members)));
    }

    /**
     * Whether a value keeps a signature from its union: an arm the signature's type lacks is `unknown`, which no other
     * type admits, or a name with no class behind it.
     *
     * @param  list<string>  $names  importableNames() of the value
     */
    private static function blocks(string $signature, string $value, array $names): bool
    {
        $arms = TsTypeString::splitTopLevelUnion($signature);
        $left = array_diff(TsTypeString::splitTopLevelUnion($value), $arms);

        return $left !== [] && array_intersect(['any', 'unknown'], $arms) === []
            && (in_array('unknown', $left, true) || TsTypeString::shapeValueHasUnimportableToken(implode(' | ', $left), $names));
    }

    /**
     * Whether the text a cast gives a signature admits a value. A name in it no member's class publishes under may
     * stand for any type, so only `unknown` is sure not to fit such a text.
     *
     * @param  list<string>  $known  importableNames() of every member
     */
    private static function admits(string $signature, KeyValue $value, array $known): bool
    {
        $arms = TsTypeString::splitTopLevelUnion($signature);
        // Both literals together are every boolean.
        $arms = array_diff(['true', 'false'], $arms) === [] ? [...$arms, 'boolean'] : $arms;
        $left = array_diff([
            ...TsTypeString::splitTopLevelUnion($value->type()),
            ...($value->presence()->optional ? ['undefined'] : []),
        ], $arms);

        if ($left === [] || array_intersect(['any', 'unknown'], $arms) !== []) {
            return true;
        }

        if (TsTypeString::shapeValueHasUnimportableToken($signature, $known)) {
            return ! in_array('unknown', $left, true);
        }

        $enums = [
            ...(isset($value->channels['directEnumFqcns']) ? [$value->channels['directEnumFqcns']] : []),
            ...$value->channels['inlineEnumFqcns'] ?? [],
        ];
        $literals = EnumValueTypes::aliasLiterals($enums);

        return array_all($left, static fn (string $arm): bool => isset($literals[$arm]) && $literals[$arm] !== []
            ? array_all($literals[$arm], static fn (int|string $scalar): bool => in_array(is_int($scalar) ? 'number' : 'string', $arms, true))
            : in_array(self::primitiveOf($arm), $arms, true) || ShadowedArms::admits($signature, $arm));
    }

    /**
     * The primitive a literal arm is one value of, or null for any other arm.
     */
    private static function primitiveOf(string $arm): ?string
    {
        $value = LiteralArm::value($arm);

        return match (true) {
            is_bool($value) => 'boolean',
            is_string($value) => 'string',
            $value !== null => 'number',
            default => null,
        };
    }

    /**
     * Each key an object literal inside a type leaves beside a signature it blocks, as its path and that signature.
     *
     * @param  list<string>  $names  importableNames() of the value holding the type
     * @return list<array{string, string}>
     */
    private static function nested(string $type, string $path, array $names): array
    {
        if (! str_contains($type, self::OPENING)) {
            return [];
        }

        $found = [];

        foreach (TsTypeShape::splitTopLevel($type, ['|', '&']) as $arm) {
            $grouped = TsTypeShape::isWrapped($arm, '(', ')') ? substr($arm, 1, -1) : null;
            $element = $grouped === null ? TsTypeShape::elementType($arm) ?? TsTypeShape::recordArguments($arm)[1] ?? null : null;
            $inner = $grouped ?? $element;

            if ($inner !== null) {
                array_push($found, ...self::nested($inner, $element === null ? $path : $path.'[]', $names));

                continue;
            }

            $members = [];

            foreach (TsTypeShape::members($arm) ?? [] as [$printed, $value]) {
                $members[PrintedKey::decode($printed) ?? $printed] = $value;
            }

            foreach ($members as $key => $value) {
                array_push($found, ...self::nested($value, $path.'.'.$key, $names));

                foreach (IndexSignatureKey::is((string) $key) ? SignatureCover::coveredBy((string) $key, $members) : [] as $covered => $held) {
                    if (self::blocks($value, $held, $names)) {
                        $found[] = [$path.'.'.$covered, (string) $key];
                    }
                }
            }
        }

        return $found;
    }

    /**
     * Warn about one key a signature cannot hold.
     */
    private static function warnOf(string $key, string $signature, bool $isCast, string $subject): void
    {
        AnalysisWarnings::addOnce($subject, sprintf(
            $isCast
                ? 'The key "%s" does not fit the type a #[TsCasts] gives the index signature "%s" it matches; widen that '
                    .'cast to admit the key, or rename the key out of the pattern.'
                : 'The key "%s" cannot share the index signature "%s" it matches, so the signature keeps its own '
                    .'value; type the key, or rename it out of the pattern.',
            $key,
            $signature,
        ));
    }
}
