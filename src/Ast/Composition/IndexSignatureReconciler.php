<?php

declare(strict_types=1);

namespace AbeTwoThree\LaravelTsPublish\Ast\Composition;

use AbeTwoThree\LaravelTsPublish\Ast\Analysis\MethodAnalysis;
use AbeTwoThree\LaravelTsPublish\Ast\Arrays\Print\ShapeLowering;
use AbeTwoThree\LaravelTsPublish\Ast\Arrays\Print\SignatureCover;
use AbeTwoThree\LaravelTsPublish\Ast\Arrays\Shape\KeyPresence;
use AbeTwoThree\LaravelTsPublish\Ast\Arrays\Shape\KeyValue;
use AbeTwoThree\LaravelTsPublish\Facades\JsEmitter;
use AbeTwoThree\LaravelTsPublish\Facades\TsTypeString;
use AbeTwoThree\LaravelTsPublish\Support\TypeStrings\IndexSignatureKey;
use Closure;

/**
 * Settles each index signature against the keys and signatures published beside it.
 *
 * TypeScript checks a signature against every key and signature it covers (TS2411, TS2413), so its value takes theirs
 * in. Where one of them cannot join, the value the body gives it stands, without a docblock's fill.
 *
 * @phpstan-import-type AnalyzedProperty from MethodAnalysis
 * @phpstan-import-type CastInForce from MethodAnalysis
 * @phpstan-import-type CastMap from MethodAnalysis
 *
 * @internal
 */
final class IndexSignatureReconciler
{
    /**
     * Union each signature with what it covers, or put back its body's value where one cannot join.
     *
     * A method's own cast is one more value a row holds; a publisher's is the text it writes, so it joins nothing.
     *
     * @param  CastMap  $casts  each key a publisher lays its own cast over, with that cast
     * @param  bool  $inheritsUnseenKeys  the published type also extends an interface whose keys no analysis sees
     * @param  string  $subject  the class or action a warning names, given only where this reconcile is the last one;
     *                           each key the settled types leave beside a signature it does not or may not fit warns
     * @param  array<array-key, bool>  $optionalCasts  each key a publisher's cast makes optional, or required
     * @param  list<string>  $unsent  each key the publisher prints in another form, which joins nothing
     */
    public function reconcile(
        MethodAnalysis $analysis,
        array $casts = [],
        bool $inheritsUnseenKeys = false,
        string $subject = '',
        array $optionalCasts = [],
        array $unsent = [],
    ): void {
        $signatures = [];

        foreach ($analysis->properties as $index => $property) {
            if (JsEmitter::isIndexSignatureKey($property['name'])) {
                $signatures[$property['name']][] = $index;
            }
        }

        $covers = [];

        foreach (array_keys($signatures) as $name) {
            $covers[$name] = count(SignatureCover::coveredBy($name, $signatures));
        }

        // A signature reads the values the ones it covers settle on, and it covers at least as much as any of them.
        asort($covers);
        $dropped = [];
        $declined = [];

        foreach (array_keys($covers) as $name) {
            $indexes = $signatures[$name];
            $entries = array_map(
                static fn (int $index): KeyValue => KeyValue::of($analysis, $analysis->properties[$index])->uncovered(),
                $indexes,
            );

            if ($inheritsUnseenKeys) {
                // An inherited key may refuse a fill, but no value that only widens the body's.
                $entries = array_map($this->body(...), $entries);
            }

            if (isset($casts[$name])) {
                $dropped += $this->restoreBodyTypes($analysis, $name, $indexes, $entries);
                ShapeLowering::layChannels($analysis, $name, self::together($entries));

                continue;
            }

            $members = $this->admitsEveryValue($entries)
                ? []
                : $this->members($analysis, $casts, $optionalCasts, $name, $dropped, $unsent);

            if ($members === [] && count($entries) === 1) {
                $this->lay($analysis, $name, $indexes[0], $entries[0]);

                continue;
            }

            $fitted = fn (KeyValue $value): KeyValue => $this->fitted($analysis, $value);
            $own = $this->joined($name, array_map($fitted, $entries));
            $members = $own === null ? [] : array_map($fitted, $members);
            $covering = $own === null || ! $this->canJoin($members) ? null : $this->union($name, $own, $members);

            if ($own !== null && $covering === null) {
                $declined[$name] = true;
            }

            $dropped += $own === null || $covering === null
                ? $this->restoreBodyTypes($analysis, $name, $indexes, $entries)
                : $this->cover($analysis, $name, $indexes, $entries, $own, $covering);
        }

        if ($dropped !== []) {
            $analysis->properties = array_values(array_diff_key($analysis->properties, $dropped));
        }

        if ($subject !== '' && SignatureConflicts::mayHold($analysis, $casts)) {
            SignatureConflicts::warn($this->members($analysis, $casts, $optionalCasts), $casts, $declined, $subject, $unsent);
        }
    }

    /**
     * Run a pass that judges, retypes or forgets keys by their classes over each signature's own value, then join each
     * with what the pass left: a union holds the classes of the keys it covers, which say nothing of its own value.
     *
     * @param  Closure(): void  $pass
     * @param  CastMap  $casts  each key a publisher has already laid its own cast over, with that cast
     */
    public function overOwnValues(MethodAnalysis $analysis, Closure $pass, array $casts = []): void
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

        if ($covers || $casts !== []) {
            $this->reconcile($analysis, $casts);
        }
    }

    /**
     * Give a signature a cast is about to retype every class its entries hold by themselves, as the cast's text may
     * spell any of them, and none a key it covers brought.
     */
    public function gatherOwnClasses(MethodAnalysis $analysis, string $name): void
    {
        $entries = [];

        foreach ($analysis->properties as $property) {
            if ($property['name'] === $name) {
                $entries[] = KeyValue::of($analysis, $property)->uncovered();
            }
        }

        if ($entries !== []) {
            ShapeLowering::layChannels($analysis, $name, self::together($entries));
        }
    }

    /**
     * One signature's entries as the value holding every class any of them does.
     *
     * @param  non-empty-list<KeyValue>  $entries
     */
    private static function together(array $entries): KeyValue
    {
        return count($entries) === 1 ? $entries[0] : KeyValue::joined($entries, branches: array_fill(0, count($entries), 0));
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
     * Every key and then every signature as it is published, by name, or each one the given signature covers: its last
     * entry, as a later write replaces the earlier one, with the text and the `?` a publisher's cast gives it. Two
     * spellings of one pattern cover each other, so the first to settle takes every entry of the other.
     *
     * @param  CastMap  $casts
     * @param  array<array-key, bool>  $optionalCasts
     * @param  array<int, true>  $dropped  the entries already folded into the first of their name
     * @param  list<string>  $unsent  the keys that join nothing
     * @return array<array-key, KeyValue>
     */
    private function members(
        MethodAnalysis $analysis,
        array $casts,
        array $optionalCasts,
        ?string $signature = null,
        array $dropped = [],
        array $unsent = [],
    ): array {
        $kept = array_diff_key($analysis->properties, $dropped);
        $rows = array_column($kept, null, 'name');
        $isSignature = static fn (int|string $key): bool => JsEmitter::isIndexSignatureKey((string) $key);
        $signatures = array_filter($rows, $isSignature, ARRAY_FILTER_USE_KEY);
        $held = array_diff_key(array_diff_key($rows, $signatures) + $signatures + $casts, array_flip($unsent));
        $members = [];

        foreach (array_keys($signature === null ? $held : SignatureCover::coveredBy($signature, $held)) as $key) {
            $optional = $optionalCasts[$key] ?? $rows[$key]['optional'] ?? false;
            // A docblock names the classes of a key it adds, which has no value of its own.
            $own = isset($rows[$key])
                ? KeyValue::of($analysis, $rows[$key])
                : new KeyValue(['type' => 'unknown', 'optional' => false, 'description' => '']);

            if ($signature !== null && $isSignature($key)) {
                $entries = array_values(array_filter($kept, static fn (array $row): bool => $row['name'] === $key));
                $own = count($entries) < 2 ? $own : $this->joined((string) $key, array_map(
                    static fn (array $entry): KeyValue => KeyValue::of($analysis, $entry)->uncovered(), $entries,
                )) ?? $own;
            }

            $member = isset($casts[$key]) ? $this->castValue($casts[$key], $own) : $own;

            // A signature takes no `?`, so an optional one publishes `undefined` in its value.
            $members[$key] = $optional && $isSignature($key)
                ? $member->retyped(TsTypeString::orUndefined($member->type()))->withPresence(new KeyPresence)
                : $member->withPresence(new KeyPresence($optional));
        }

        return $members;
    }

    /**
     * A value a method casts, with the classes its cast's text spells and none the cast displaced, so a union queues a
     * class only for a token it prints; any other value as it is.
     */
    private function fitted(MethodAnalysis $analysis, KeyValue $value): KeyValue
    {
        if (! isset($value->channels['casts'])) {
            return $value;
        }

        $slice = $this->fittedSlice($value->channels['casts'], $value);
        $analysis->carry($slice->carried);

        return KeyValue::of($slice, $slice->properties[0]);
    }

    /**
     * A key or signature as the cast a publisher lays over it publishes it: that text, with the classes of its own
     * value the text spells and no import of the cast's brings.
     *
     * @param  CastInForce  $cast
     */
    private function castValue(array $cast, KeyValue $own): KeyValue
    {
        $slice = $this->fittedSlice($cast, $own);
        unset($slice->casts['value']);

        return KeyValue::of($slice, ['name' => 'value', 'type' => $cast['type'], 'optional' => false, 'description' => '']);
    }

    /**
     * A value alone in an analysis, under the name `value`, its channels fitted to a cast's text.
     *
     * @param  CastInForce  $cast
     */
    private function fittedSlice(array $cast, KeyValue $value): MethodAnalysis
    {
        $slice = new MethodAnalysis(properties: [['name' => 'value', ...$value->row]]);
        ShapeLowering::layChannels($slice, 'value', $value);
        resolve(CastChannels::class)->fit($slice, ['value' => $cast]);

        return $slice;
    }

    /**
     * Collapse a signature's entries into the first, typed with every value it covers.
     *
     * Their body values stay as its `bodyType`, joined, or the last entry's where they cannot join, and any fill as its
     * `fillType`, so an outer conflict can still put them back.
     *
     * @param  non-empty-list<int>  $indexes
     * @param  non-empty-list<KeyValue>  $entries  each entry's own value, as its body holds it
     * @param  KeyValue  $own  the entries joined, their casts fitted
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
        // One entry keeps its cast and the classes that displaced, as a later cast over it may spell one.
        $ownChannels = (count($entries) === 1 ? $entries[0] : $own)->ownChannels();

        $this->lay($analysis, $name, $indexes[0], new KeyValue([
            ...$row,
            'type' => $covering->type(),
            ...($bodyType === $covering->type() ? [] : ['bodyType' => $bodyType]),
            ...$this->fill($entries, $own),
            ...($ownChannels === $covering->ownChannels() && ! $own->namesClass() ? [] : ['ownChannels' => $ownChannels]),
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
        $joined = count($bodies) > 1 ? $this->joined($name, array_map(
            fn (KeyValue $body): KeyValue => $this->fitted($analysis, $body), $bodies,
        )) : null;

        if ($joined === null) {
            $apart = count($bodies) > 1 && KeyValue::mustHoldApart($bodies);

            foreach ($bodies as $position => $body) {
                $this->lay($analysis, $name, $indexes[$position], $apart ? $body->heldApart() : $body);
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
        $body = new KeyValue($row, $entry->channels, $entry->embedded);

        // A body that spells no class holds none of its docblock's, which its row keeps for a later reconcile's fill.
        return isset($entry->row['bodyType']) && $body->namesClass() && ! TsTypeString::shapeValueHasUnimportableToken($body->type())
            ? new KeyValue($body->heldApart()->row, KeyValue::classless($entry->channels), $entry->embedded)
            : $body;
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
            ! $this->canJoin($values) => null,
            count($values) === 1 => $values[0],
            default => $this->union($name, $values[0], array_slice($values, 1)),
        };
    }

    /**
     * A signature's value with the members it covers joined to it. A template one admits `undefined`, as a key its
     * pattern matches may be absent, unless one cast types every value: its text stands.
     *
     * @param  array<array-key, KeyValue>  $members
     */
    private function union(string $name, KeyValue $own, array $members): ?KeyValue
    {
        $covering = SignatureCover::covering($own, $members);

        return $covering === null || isset($covering->channels['casts']) || IndexSignatureKey::literalSegments($name) === null
            ? $covering
            : $covering->retyped(TsTypeString::orUndefined($covering->type()));
    }

    /**
     * Whether every value can join a union: none holds a top-level `unknown` arm, which swallows the rest, or a name no
     * import brings, which would publish with no class behind it.
     *
     * @param  array<array-key, KeyValue>  $values
     */
    private function canJoin(array $values): bool
    {
        return array_all(
            $values,
            static fn (KeyValue $value): bool => ! in_array('unknown', TsTypeString::splitTopLevelUnion($value->type()), true)
                && ! TsTypeString::shapeValueHasUnimportableToken($value->type(), SignatureConflicts::importableNames($value)),
        );
    }
}
