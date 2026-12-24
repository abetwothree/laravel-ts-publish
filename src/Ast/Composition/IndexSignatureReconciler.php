<?php

declare(strict_types=1);

namespace AbeTwoThree\LaravelTsPublish\Ast\Composition;

use AbeTwoThree\LaravelTsPublish\Ast\Analysis\MethodAnalysis;
use AbeTwoThree\LaravelTsPublish\Ast\Arrays\Print\ShapeLowering;
use AbeTwoThree\LaravelTsPublish\Ast\Arrays\Print\SignatureCover;
use AbeTwoThree\LaravelTsPublish\Ast\Arrays\Shape\KeyValue;
use AbeTwoThree\LaravelTsPublish\Facades\JsEmitter;
use AbeTwoThree\LaravelTsPublish\Facades\TsTypeString;
use AbeTwoThree\LaravelTsPublish\Support\AnalysisWarnings;
use AbeTwoThree\LaravelTsPublish\Support\TypeStrings\IndexSignatureKey;
use Closure;

/**
 * Settles each index signature against the keys and signatures published beside it.
 *
 * TypeScript checks a signature against every key and signature it covers (TS2411, TS2413), so its value takes theirs
 * in. A value the body did not give it, a docblock fill or a union, is kept only where no such check can fail.
 *
 * @phpstan-import-type AnalyzedProperty from MethodAnalysis
 *
 * @internal
 */
final class IndexSignatureReconciler
{
    /** What a composed value spells that no import brings: TypeScript's utility types, and its intersection sign. */
    private const array AMBIENT_TOKENS = ['&', 'Omit', 'Partial', 'Pick'];

    /**
     * Union each signature with what it covers, or put back its body's value where that cannot join or stay sound.
     *
     * Each union starts from the own value the row carries (KeyValue::uncovered()), as one analysis is reconciled again
     * wherever it is merged, joined or published.
     *
     * @param  array<array-key, string>  $castKeys  keys a publisher lays over the analysis, by type: each is read in
     *                                              place of the analysis's own type, and its channels are not checked
     * @param  bool  $inheritsUnseenKeys  the published type also extends an interface whose keys no analysis sees
     * @param  string  $subject  the class or action a warning names, given only where this reconcile is the last one;
     *                           a covered key that keeps a signature from its union then warns
     */
    public function reconcile(
        MethodAnalysis $analysis,
        array $castKeys = [],
        bool $inheritsUnseenKeys = false,
        string $subject = '',
    ): void {
        $signatures = [];
        $named = [];

        foreach ($analysis->properties as $index => $property) {
            if (JsEmitter::isIndexSignatureKey($property['name'])) {
                $signatures[$property['name']][] = $index;
            } else {
                // A later write to a named key replaces the earlier one, so only the last entry is ever published.
                $named[$property['name']] = $property;
            }
        }

        $names = array_keys($signatures);
        $isString = static fn (string $name): bool => str_ends_with($name, ': string]');
        $dropped = [];

        // A string signature covers the others, so it reads the values they settle on.
        foreach ([...array_filter($names, fn (string $name): bool => ! $isString($name)), ...array_filter($names, $isString)] as $name) {
            $indexes = $signatures[$name];
            $entries = array_map(
                static fn (int $index): KeyValue => KeyValue::of($analysis, $analysis->properties[$index])->uncovered(),
                $indexes,
            );

            if ($inheritsUnseenKeys || $this->overlapsAnother($name, $names)) {
                $dropped += $this->restoreBodyTypes($analysis, $name, $indexes, $entries);

                continue;
            }

            $members = $this->admitsEveryValue($entries)
                ? []
                : $this->members($analysis, $name, $named, array_diff_key($signatures, [$name => true]), $castKeys);

            if ($members === [] && count($entries) === 1) {
                $this->lay($analysis, $name, $indexes[0], $entries[0]);

                continue;
            }

            $own = $this->joined($name, $entries);
            $unjoinable = $own === null ? [] : $this->unjoinable($members, isset($castKeys[$name]));
            $covering = $own === null || $unjoinable !== [] ? null : $this->union($name, $own, $members);

            if ($own !== null && $covering !== null) {
                $dropped += $this->cover($analysis, $name, $indexes, $entries, $own, $covering);

                continue;
            }

            if ($subject !== '') {
                $this->warnUnjoinableKeys($name, $unjoinable, $subject);
            }

            $dropped += $this->restoreBodyTypes($analysis, $name, $indexes, $entries);
        }

        if ($dropped !== []) {
            $analysis->properties = array_values(array_diff_key($analysis->properties, $dropped));
        }
    }

    /**
     * Run a pass that judges, retypes or forgets keys by their classes over each signature's own value, then join each
     * with what the pass left: a union holds the classes of the keys it covers, which say nothing of its own value.
     *
     * @param  Closure(): void  $pass
     */
    public function overOwnValues(MethodAnalysis $analysis, Closure $pass): void
    {
        $rows = array_count_values(array_column($analysis->properties, 'name'));
        $covers = false;

        foreach ($analysis->properties as $index => $property) {
            if (! isset($property['bodyType']) && ! isset($property['ownChannels'])) {
                continue;
            }

            $own = KeyValue::of($analysis, $property)->uncovered();
            $this->lay($analysis, $property['name'], $index, $rows[$property['name']] > 1 ? $own->heldApart() : $own);
            $covers = true;
        }

        $pass();

        if ($covers) {
            $this->reconcile($analysis);
        }
    }

    /**
     * Whether a signature's own value already takes in anything a key beside it holds, as `any` and `unknown` do.
     *
     * @param  non-empty-list<KeyValue>  $entries
     */
    private function admitsEveryValue(array $entries): bool
    {
        return array_any($entries, static fn (KeyValue $entry): bool => array_intersect(
            ['any', 'unknown'], TsTypeString::splitTopLevelUnion($entry->type()),
        ) !== []);
    }

    /**
     * Every key and signature a signature covers, as it is published: a cast's text where one retypes it.
     *
     * @param  array<array-key, AnalyzedProperty>  $named  each named key's last entry
     * @param  array<string, non-empty-list<int>>  $others  the other signatures' entries, by name
     * @param  array<array-key, string>  $castKeys
     * @return array<array-key, KeyValue>
     */
    private function members(MethodAnalysis $analysis, string $name, array $named, array $others, array $castKeys): array
    {
        $rows = $named;

        foreach ($others as $other => $indexes) {
            $rows[$other] = $analysis->properties[$indexes[count($indexes) - 1]];
        }

        $members = [];

        foreach (array_keys($rows + $castKeys) as $key) {
            if (! SignatureCover::covers($name, (string) $key) && ! SignatureCover::coversSignature($name, (string) $key)) {
                continue;
            }

            $members[$key] = isset($castKeys[$key])
                ? new KeyValue(['type' => $castKeys[$key], 'optional' => $rows[$key]['optional'] ?? false, 'description' => ''])
                : KeyValue::of($analysis, $rows[$key]);
        }

        return $members;
    }

    /**
     * Collapse a signature's entries into the first, typed with every value it covers.
     *
     * Their body values stay as its `bodyType`, joined, or the last entry's where they cannot join, and any fill as its
     * `fillType`, so an outer conflict can still put them back.
     *
     * @param  non-empty-list<int>  $indexes
     * @param  non-empty-list<KeyValue>  $entries  each entry's own value
     * @return array<int, true> the later entries, now folded into the first
     */
    private function cover(
        MethodAnalysis $analysis,
        string $name,
        array $indexes,
        array $entries,
        KeyValue $own,
        KeyValue $covering,
    ): array {
        $bodies = array_map($this->body(...), $entries);
        $bodyType = ($this->joined($name, $bodies) ?? $bodies[count($bodies) - 1])->type();
        $row = $entries[0]->row;
        unset($row['bodyType'], $row['fillType']);

        $this->lay($analysis, $name, $indexes[0], new KeyValue([
            ...$row,
            'type' => $covering->type(),
            ...($bodyType === $covering->type() ? [] : ['bodyType' => $bodyType]),
            ...$this->fill($entries, $own),
            ...($own->ownChannels() === $covering->ownChannels() ? [] : ['ownChannels' => $own->ownChannels()]),
        ], $covering->channels, $covering->embedded));

        return array_fill_keys(array_slice($indexes, 1), true);
    }

    /**
     * Put back the value each entry's body gives it, then fold the entries into the first where those values can join.
     *
     * Each entry keeps its `fillType` for a later reconcile that may find every key joinable. Each is a runtime key the
     * one published signature covers, so a later one must not replace an earlier one.
     *
     * @param  non-empty-list<int>  $indexes
     * @param  non-empty-list<KeyValue>  $entries  each entry's own value
     * @return array<int, true> the later entries, now folded into the first
     */
    private function restoreBodyTypes(MethodAnalysis $analysis, string $name, array $indexes, array $entries): array
    {
        $bodies = array_map($this->body(...), $entries);
        $joined = count($bodies) > 1 ? $this->joined($name, $bodies) : null;

        if ($joined === null) {
            $sharesClasses = count($bodies) > 1 && array_any($bodies, static fn (KeyValue $body): bool => $body->namesClass());

            foreach ($bodies as $position => $body) {
                $this->lay($analysis, $name, $indexes[$position], $sharesClasses ? $body->heldApart() : $body);
            }

            return [];
        }

        $row = $bodies[0]->row;
        unset($row['fillType']);

        $this->lay($analysis, $name, $indexes[0], new KeyValue(
            [...$row, 'type' => $joined->type(), ...$this->fill($entries, $this->joined($name, $entries))],
            $joined->channels,
            $joined->embedded,
        ));

        return array_fill_keys(array_slice($indexes, 1), true);
    }

    /**
     * Write a signature's value into the entry it is published from, with its channels.
     */
    private function lay(MethodAnalysis $analysis, string $name, int $index, KeyValue $value): void
    {
        $analysis->properties[$index] = ['name' => $name, ...$value->row];
        ShapeLowering::layChannels($analysis, $name, $value);
    }

    /**
     * An entry's value as its body alone gives it, its fill kept beside it.
     */
    private function body(KeyValue $entry): KeyValue
    {
        $row = $entry->row;
        $row['type'] = $row['bodyType'] ?? $row['type'];
        unset($row['bodyType']);

        return new KeyValue($row, $entry->channels, $entry->embedded);
    }

    /**
     * The `fillType` the entries folded into one keep: their own values joined, or none where no entry has a fill or
     * the values cannot join, since the one entry left covers every folded entry's keys.
     *
     * @param  non-empty-list<KeyValue>  $entries
     * @return array{fillType?: string}
     */
    private function fill(array $entries, ?KeyValue $own): array
    {
        return $own === null || array_column(array_column($entries, 'row'), 'fillType') === []
            ? []
            : ['fillType' => $own->type()];
    }

    /**
     * One signature's entry values as the single value that covers them all, or null where one of them cannot join.
     *
     * @param  non-empty-list<KeyValue>  $values
     */
    private function joined(string $name, array $values): ?KeyValue
    {
        return match (true) {
            $this->unjoinable($values, false) !== [] => null,
            count($values) === 1 => $values[0],
            default => $this->union($name, $values[0], array_slice($values, 1)),
        };
    }

    /**
     * A signature's value with the members it covers joined to it. A template one always admits `undefined`, as a key
     * its pattern matches may be absent.
     *
     * @param  array<array-key, KeyValue>  $members
     */
    private function union(string $name, KeyValue $own, array $members): ?KeyValue
    {
        $covering = SignatureCover::covering($own, $members);

        return $covering === null || IndexSignatureKey::literalSegments($name) === null
            ? $covering
            : $covering->retyped(TsTypeString::orUndefined($covering->type()));
    }

    /**
     * The keys whose value cannot join a union: a top-level `unknown` arm swallows the rest, and a name no import
     * brings, or any class beside a signature a cast retypes, would publish with no class behind it.
     *
     * @param  array<array-key, KeyValue>  $values
     * @param  bool  $underCast  whether a cast retypes the signature, whose channels are then fit to the cast's text
     * @return list<string>
     */
    private function unjoinable(array $values, bool $underCast): array
    {
        $keys = [];

        foreach ($values as $key => $value) {
            $slice = new MethodAnalysis;
            ShapeLowering::layChannels($slice, 'value', $value);
            $names = [
                ...self::AMBIENT_TOKENS,
                ...$slice->channelNames('value'),
                ...($slice->wrapConstFqcns('value') === [] ? [] : ['AsEnum']),
            ];

            if (in_array('unknown', TsTypeString::splitTopLevelUnion($value->type()), true)
                || ($underCast && $slice->hasFqcnChannel('value'))
                || TsTypeString::shapeValueHasUnimportableToken($value->type(), $names)) {
                $keys[] = (string) $key;
            }
        }

        return $keys;
    }

    /**
     * Warn about each covered key that alone keeps the signature from its union: TypeScript then checks the key against
     * the value the signature keeps (TS2411).
     *
     * @param  list<string>  $keys
     */
    private function warnUnjoinableKeys(string $name, array $keys, string $subject): void
    {
        foreach ($keys as $key) {
            AnalysisWarnings::addOnce($subject, sprintf(
                'The key "%s" cannot share the index signature "%s" it matches, so the signature keeps its own '
                    .'value; type the key, or rename it out of the pattern.',
                $key,
                $name,
            ));
        }
    }

    /**
     * Whether another signature in the shape may cover a key this template one covers. Only two template patterns whose
     * leading or trailing literal text cannot both hold for one key are proven disjoint; a string signature takes this
     * one's value instead.
     *
     * @param  list<string>  $names  every signature name in the shape
     */
    private function overlapsAnother(string $name, array $names): bool
    {
        $own = IndexSignatureKey::literalSegments($name);

        return $own !== null && array_any($names, function (string $other) use ($name, $own): bool {
            $segments = IndexSignatureKey::literalSegments($other);

            return $other !== $name && ! str_ends_with($other, ': string]')
                && ($segments === null || ! $this->disjoint($own, $segments));
        });
    }

    /**
     * Whether no key can match both patterns: every match starts with its first literal segment and ends with its last.
     *
     * @param  non-empty-list<string>  $a
     * @param  non-empty-list<string>  $b
     */
    private function disjoint(array $a, array $b): bool
    {
        [$headA, $tailA, $headB, $tailB] = [$a[0], $a[count($a) - 1], $b[0], $b[count($b) - 1]];

        return ! (str_starts_with($headA, $headB) || str_starts_with($headB, $headA))
            || ! (str_ends_with($tailA, $tailB) || str_ends_with($tailB, $tailA));
    }
}
