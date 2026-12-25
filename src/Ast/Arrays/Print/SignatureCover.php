<?php

declare(strict_types=1);

namespace AbeTwoThree\LaravelTsPublish\Ast\Arrays\Print;

use AbeTwoThree\LaravelTsPublish\Ast\Arrays\Shape\KeyValue;
use AbeTwoThree\LaravelTsPublish\Facades\TsTypeString;
use AbeTwoThree\LaravelTsPublish\Support\TypeStrings\IndexSignatureKey;
use AbeTwoThree\LaravelTsPublish\Support\VariantRows;

/**
 * What TypeScript checks against an index signature, and the value that passes: `[key: string]` takes every named key
 * and every other signature (TS2411, TS2413), `[key: number]` each name JavaScript prints a number as, and a template
 * signature each key its pattern matches and each template all of whose keys it does.
 *
 * @internal
 */
final class SignatureCover
{
    /**
     * Whether TypeScript checks a named key against a signature.
     */
    public static function covers(string $signature, string $key): bool
    {
        return str_ends_with($signature, ': number]')
            ? IndexSignatureKey::is($signature) && self::isNumericLiteralName($key)
            : IndexSignatureKey::covers($signature, $key);
    }

    /**
     * Whether TypeScript checks another signature's value against a signature's: a string one's takes every other, and a
     * template one's each template whose every key it matches.
     */
    public static function coversSignature(string $outer, string $inner): bool
    {
        if ($outer === $inner || ! IndexSignatureKey::is($outer) || ! IndexSignatureKey::is($inner)) {
            return false;
        }

        $outerText = IndexSignatureKey::literalSegments($outer);
        $innerText = IndexSignatureKey::literalSegments($inner);

        // A NUL stands for the text a placeholder takes, which no literal text holds.
        return $outerText === null
            ? str_ends_with($outer, ': string]')
            : $innerText !== null && preg_match(IndexSignatureKey::keyPattern($outerText), implode("\0", $innerText)) === 1;
    }

    /**
     * The members TypeScript checks against a signature, by name. A variant row is none, as it prints as an arm of an
     * intersection.
     *
     * @template TMember
     *
     * @param  array<array-key, TMember>  $members
     * @return array<array-key, TMember>
     */
    public static function coveredBy(string $signature, array $members): array
    {
        return array_filter(
            $members,
            static fn (int|string $key): bool => match (true) {
                VariantRows::isKey((string) $key) => false,
                IndexSignatureKey::is((string) $key) => self::coversSignature($signature, (string) $key),
                default => self::covers($signature, (string) $key),
            },
            ARRAY_FILTER_USE_KEY,
        );
    }

    /**
     * The value an index takes to admit each member it covers, every class each brings kept; null where one of them
     * holds `unknown`, which no other value admits. It admits `undefined` only where a member may be absent or hold it.
     *
     * @param  array<array-key, KeyValue>  $members  the members the index covers, keyed by stored key
     */
    public static function covering(KeyValue $index, array $members): ?KeyValue
    {
        $values = [];
        $admitsUndefined = false;

        foreach ([$index, ...array_values($members)] as $value) {
            $arms = TsTypeString::splitTopLevelUnion($value->type());

            if (in_array('unknown', $arms, true)) {
                return null;
            }

            $held = array_diff($arms, ['undefined']);
            $admitsUndefined = $admitsUndefined || $value->presence()->optional || $held !== $arms;

            if ($held !== []) {
                $channels = $value->channels;

                // The key's queues hold each declared class too, and only they can join with another member's.
                if (! in_array(null, $channels['declaredTokenFqcns'] ?? [], true)) {
                    unset($channels['declaredTokenFqcns']);
                }

                // Only the type stays on the row, so two members of one type and one queue bring that queue once.
                $values[] = new KeyValue(
                    ['type' => implode(' | ', $held), 'optional' => false, 'description' => ''], $channels, $value->embedded,
                );
            }
        }

        if ($values === []) {
            return $index;
        }

        $joined = KeyValue::joined($values);

        return match (true) {
            $joined->type() === 'unknown' => null,
            $admitsUndefined => $joined->retyped(TsTypeString::orUndefined($joined->type())),
            default => $joined,
        };
    }

    /**
     * Whether a key is a number's name to TypeScript: the text JavaScript prints for the number it spells.
     */
    public static function isNumericLiteralName(string $key): bool
    {
        return in_array($key, ['NaN', 'Infinity', '-Infinity'], true)
            || (is_numeric($key) && is_finite((float) $key) && self::printed((float) $key) === $key);
    }

    /**
     * A number as JavaScript prints it: its shortest digits, with an exponent from 1e21 up and below 1e-6.
     */
    private static function printed(float $number): string
    {
        $precision = 0;

        while ((float) sprintf("%.{$precision}e", $number) !== $number) {
            $precision++;
        }

        [$mantissa, $exponent] = explode('e', sprintf("%.{$precision}e", abs($number)));
        $sign = $number < 0 ? '-' : '';
        $power = (int) $exponent;
        $digits = str_replace('.', '', $mantissa);

        return $sign.match (true) {
            $power >= 21 || $power < -6 => $mantissa.'e'.$exponent,
            $power < 0 => '0.'.str_repeat('0', -$power - 1).$digits,
            strlen($digits) <= $power + 1 => str_pad($digits, $power + 1, '0'),
            default => substr($digits, 0, $power + 1).'.'.substr($digits, $power + 1),
        };
    }
}
