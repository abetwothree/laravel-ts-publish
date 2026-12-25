<?php

declare(strict_types=1);

namespace AbeTwoThree\LaravelTsPublish\Ast\Composition;

use AbeTwoThree\LaravelTsPublish\Ast\Analysis\MethodAnalysis;
use AbeTwoThree\LaravelTsPublish\Ast\Arrays\Print\ShapeLowering;
use AbeTwoThree\LaravelTsPublish\Ast\Arrays\Print\SignatureCover;
use AbeTwoThree\LaravelTsPublish\Ast\Arrays\Shape\KeyPresence;
use AbeTwoThree\LaravelTsPublish\Ast\Arrays\Shape\KeyValue;
use AbeTwoThree\LaravelTsPublish\Ast\Enums\EnumValueTypes;
use AbeTwoThree\LaravelTsPublish\Ast\Values\TokenKind;
use AbeTwoThree\LaravelTsPublish\Facades\TsTypeString;
use AbeTwoThree\LaravelTsPublish\Support\AnalysisWarnings;
use AbeTwoThree\LaravelTsPublish\Support\TsTypeShape;
use AbeTwoThree\LaravelTsPublish\Support\TypeStrings\IndexSignatureKey;
use AbeTwoThree\LaravelTsPublish\Support\TypeStrings\PrintedKey;
use AbeTwoThree\LaravelTsPublish\Support\VariantRows;

/**
 * Warns about each key that TypeScript will, or may, reject beside an index signature it matches (TS2411, TS2413), at
 * any depth of what one class publishes. It reads the settled types, so a key a signature took in never warns.
 *
 * @phpstan-import-type CastInForce from MethodAnalysis
 * @phpstan-import-type CastMap from MethodAnalysis
 * @phpstan-import-type SpelledNames from CertainMisfit
 *
 * @phpstan-type Conflict = array{string, string, bool}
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
     * @param  array<array-key, mixed>  $casts  the members a publisher's own cast types, by name
     */
    public static function mayHold(MethodAnalysis $analysis, array $casts): bool
    {
        return array_any(array_keys($casts), static fn (int|string $key): bool => IndexSignatureKey::is((string) $key))
            || array_any($analysis->properties, static fn (array $property): bool => IndexSignatureKey::is($property['name'])
                || str_contains($property['type'], self::OPENING));
    }

    /**
     * Warn about each key and signature of one published shape that a signature beside it cannot hold.
     *
     * @param  array<array-key, KeyValue>  $members  each key and signature by name, as it publishes
     * @param  CastMap  $casts  the members a publisher's own cast types, with that cast
     * @param  array<string, true>  $declined  the signatures a member they cover kept from their union
     * @param  list<string>  $unsent  each key the publisher prints in another form
     */
    public static function warn(array $members, array $casts, array $declined, string $subject, array $unsent = []): void
    {
        foreach (self::between(array_diff_key($members, array_flip($unsent)), $declined, $casts) as [$key, $signature, $isUntyped]) {
            self::warnOf($key, $signature, isset($casts[$signature]), $isUntyped, $subject);
        }

        foreach ($members as $name => $member) {
            // A cast's text is the author's own, so its members are theirs to settle.
            if (isset($casts[$name]) || isset($member->channels['casts'])) {
                continue;
            }

            // A variant row's name is no key, so a path into one of its arms starts at the arm's key.
            $isVariant = VariantRows::isKey((string) $name);

            foreach (self::nested($member, $isVariant ? '' : (string) $name) as [$path, $signature, $isUntyped]) {
                self::warnOf($isVariant ? substr($path, 1) : $path, $signature, false, $isUntyped, $subject);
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
        $slice = self::slice($value);

        return [
            ...self::AMBIENT_TOKENS,
            ...$slice->channelNames('value'),
            ...($slice->wrapConstFqcns('value') === [] ? [] : ['AsEnum']),
        ];
    }

    /**
     * Each key of one shape beside a signature it conflicts with, and whether it kept the signature from its union as
     * nothing types it: the ones that kept a union out, else the ones whose type is sure not to fit.
     *
     * @param  array<array-key, KeyValue>  $members
     * @param  array<string, true>|null  $declined  null where the shape is text alone, which does not say
     * @param  CastMap  $casts  the members a publisher's own cast types, with that cast
     * @return list<Conflict>
     */
    private static function between(array $members, ?array $declined = null, array $casts = []): array
    {
        $found = [];

        foreach ($members as $name => $signature) {
            if (! IndexSignatureKey::is((string) $name)) {
                continue;
            }

            $covered = SignatureCover::coveredBy((string) $name, $members);
            // A signature naming a type no class stands for joins nothing, so no key kept a union out.
            $triedUnion = $declined === null
                ? ! TsTypeString::shapeValueHasUnimportableToken($signature->type(), self::importableNames($signature))
                : isset($declined[$name]);
            $blocking = $triedUnion ? array_filter(
                $covered,
                static fn (KeyValue $value, int|string $key): bool => self::blocks($signature, $value, $casts[$key] ?? $value->channels['casts'] ?? null),
                ARRAY_FILTER_USE_BOTH,
            ) : [];
            $conflicting = $blocking !== [] ? $blocking : array_filter(
                $covered, static fn (KeyValue $value): bool => self::misfits($signature, $value),
            );

            foreach ($conflicting as $key => $value) {
                $found[] = [(string) $key, (string) $name, $blocking !== [] && self::isUntyped($value)];
            }
        }

        return $found;
    }

    /**
     * Whether nothing types some arm of a value.
     */
    private static function isUntyped(KeyValue $value): bool
    {
        return in_array('unknown', TsTypeString::splitTopLevelUnion($value->type()), true);
    }

    /**
     * Whether a value keeps a signature from its union: an arm the signature's type lacks is `unknown`, which no other
     * type admits, or a name with no class behind it. An arm spelled alike is another where the value's cast imports a
     * name the signature has a class for.
     *
     * @param  CastInForce|null  $cast
     */
    private static function blocks(KeyValue $signature, KeyValue $value, ?array $cast): bool
    {
        $brought = $cast === null ? [] : CastChannels::brings($cast);
        $arms = TsTypeString::splitTopLevelUnion($signature->type());
        $unnamed = static fn (string $arm, KeyValue $of): bool => TsTypeString::shapeValueHasUnimportableToken($arm, self::importableNames($of));
        $left = array_filter(
            TsTypeString::splitTopLevelUnion($value->type()),
            static fn (string $arm): bool => ! in_array($arm, $arms, true)
                || (array_intersect(TsTypeString::extractImportableTypes($arm), $brought) !== [] && ! $unnamed($arm, $signature)),
        );

        return $left !== [] && array_intersect(['any', 'unknown'], $arms) === [] && (in_array('unknown', $left, true)
            || $unnamed(implode(' | ', $left), $value));
    }

    /**
     * Whether a value is sure not to fit a signature's type; an absent key reads as `undefined`.
     */
    private static function misfits(KeyValue $signature, KeyValue $value): bool
    {
        $type = $value->presence()->optional ? TsTypeString::orUndefined($value->type()) : $value->type();

        return CertainMisfit::between($type, self::names($value), $signature->type(), self::names($signature));
    }

    /**
     * What the names in a value's type stand for, by its classes; a name a model and a resource share says neither.
     *
     * @return SpelledNames
     */
    private static function names(KeyValue $value): array
    {
        $slice = self::slice($value);
        $models = [];
        $resources = [];

        foreach ($slice->classFqcns('value') as $class) {
            if (TokenKind::ofClass($class) === TokenKind::Model) {
                $models[TokenKind::Model->nameOf($class)][] = $class;
            } else {
                $resources[TokenKind::Resource->nameOf($class)] = true;
            }
        }

        return [
            'models' => array_diff_key($models, $resources),
            'resources' => array_keys(array_diff_key($resources, $models)),
            'enums' => EnumValueTypes::aliasLiterals($slice->readEnumFqcns('value'), array_keys($models + $resources)),
        ];
    }

    /**
     * An analysis holding a value's channels alone, under the name `value`.
     */
    private static function slice(KeyValue $value): MethodAnalysis
    {
        $slice = new MethodAnalysis;
        ShapeLowering::layChannels($slice, 'value', $value);

        return $slice;
    }

    /**
     * Each key an object literal inside a value leaves beside a signature it conflicts with, named by its path. The
     * value's classes stand for every member's, as its text does not say whose each is.
     *
     * @return list<Conflict>
     */
    private static function nested(KeyValue $value, string $path): array
    {
        if (! str_contains($value->type(), self::OPENING)) {
            return [];
        }

        $found = [];

        foreach (TsTypeShape::splitTopLevel($value->type(), ['|', '&']) as $arm) {
            $grouped = TsTypeShape::isWrapped($arm, '(', ')') ? substr($arm, 1, -1) : null;
            $element = $grouped === null ? TsTypeShape::elementType($arm) ?? TsTypeShape::recordArguments($arm)[1] ?? null : null;
            $inner = $grouped ?? $element;

            if ($inner !== null) {
                array_push($found, ...self::nested($value->retyped($inner), $element === null ? $path : $path.'[]'));

                continue;
            }

            $members = [];

            foreach (TsTypeShape::members($arm) ?? [] as [$printed, $type]) {
                $members[PrintedKey::decode($printed) ?? $printed] = $value->retyped($type)
                    ->withPresence(new KeyPresence(str_ends_with($printed, '?')));
            }

            foreach ($members as $key => $member) {
                array_push($found, ...self::nested($member, $path.'.'.$key));
            }

            foreach (self::between($members) as [$key, $signature, $isUntyped]) {
                $found[] = [$path.'.'.$key, $signature, $isUntyped];
            }
        }

        return $found;
    }

    /**
     * Warn about one key a signature cannot hold; a type helps only the one that kept a union out for want of it.
     */
    private static function warnOf(string $key, string $signature, bool $isCast, bool $isUntyped, string $subject): void
    {
        AnalysisWarnings::addOnce($subject, sprintf(
            match (true) {
                $isCast => 'The key "%s" does not fit the type a #[TsCasts] gives the index signature "%s" it matches; widen '
                    .'that cast to admit the key, or rename the key out of the pattern.',
                $isUntyped => 'The key "%s" publishes `unknown`, which the index signature "%s" it matches does not admit; '
                    .'type the key, or rename it out of the pattern.',
                default => 'The key "%s" may not fit the type of the index signature "%s" it matches, which could not take '
                    .'the key in; give the signature a wider type with #[TsCasts], or rename the key out of the pattern.',
            },
            $key,
            $signature,
        ));
    }
}
