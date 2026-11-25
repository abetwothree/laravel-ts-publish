<?php

declare(strict_types=1);

namespace AbeTwoThree\LaravelTsPublish\Ast\Analysis\Fold;

use AbeTwoThree\LaravelTsPublish\Ast\Analysis\AnalysisMemo;
use AbeTwoThree\LaravelTsPublish\Ast\Analysis\AnalysisScope;
use AbeTwoThree\LaravelTsPublish\Ast\Analysis\DroppedUnionArms;
use AbeTwoThree\LaravelTsPublish\Ast\Analysis\MethodAnalysis;
use AbeTwoThree\LaravelTsPublish\Ast\Arrays\Ops\JoinOptions;
use AbeTwoThree\LaravelTsPublish\Ast\Arrays\Ops\ShapeJoin;
use AbeTwoThree\LaravelTsPublish\Ast\Arrays\Print\ShapeLowering;
use AbeTwoThree\LaravelTsPublish\Ast\Arrays\Shape\ArrayShape;
use AbeTwoThree\LaravelTsPublish\Ast\Arrays\Shape\KeyPresence;
use AbeTwoThree\LaravelTsPublish\Ast\Arrays\Shape\KeyValue;
use AbeTwoThree\LaravelTsPublish\Ast\Arrays\Shape\OpaqueKind;
use AbeTwoThree\LaravelTsPublish\Ast\Arrays\Shape\OpaquePart;
use AbeTwoThree\LaravelTsPublish\Ast\Arrays\Shape\ShapeArm;
use AbeTwoThree\LaravelTsPublish\Ast\Arrays\Shape\ShapeKey;
use AbeTwoThree\LaravelTsPublish\Ast\Arrays\Shape\ShapeObserver;
use AbeTwoThree\LaravelTsPublish\Ast\Arrays\Shape\ShapeSignature;
use AbeTwoThree\LaravelTsPublish\Ast\Arrays\Shape\ShapeWide;
use AbeTwoThree\LaravelTsPublish\Ast\Contracts\ExpressionHandler;
use AbeTwoThree\LaravelTsPublish\Ast\Values\InlineObjectResult;
use AbeTwoThree\LaravelTsPublish\Ast\Values\ObjectMembers;
use AbeTwoThree\LaravelTsPublish\Ast\Values\ValueResult;
use AbeTwoThree\LaravelTsPublish\Facades\JsEmitter;
use AbeTwoThree\LaravelTsPublish\Facades\TsTypeString;
use AbeTwoThree\LaravelTsPublish\Support\TsTypeShape;
use AbeTwoThree\LaravelTsPublish\Support\TypeStrings\VisibleGaps;
use LogicException;
use PhpParser\Node;

/**
 * The key writes of one array literal, held apart from the analysis they become: the item loop records each item's
 * keys here in item order, and build() folds them (LiteralFold) into a shape holding each key once, with the classes
 * and casts of every value it can send, beside the spreads a nested literal's print keeps as arms and the site of each
 * item that brings keys no name names. applyTo() lowers that shape into an analysis.
 *
 * A source is what one write's value comes from: a keyed item's value, a spread member's, or the analysis a helper,
 * a parent, a filter, an arm or a merge call reads as. A signature entry is one more runtime key, never folded, and
 * keeps its place among the keys.
 *
 * @phpstan-import-type ValueExpressionResult from ExpressionHandler
 * @phpstan-import-type KeyedValues from ObjectMembers
 * @phpstan-import-type PrintedArm from LiteralArms
 * @phpstan-import-type MapArm from ShapeArm
 * @phpstan-import-type InlineSpreadArm from InlineObjectResult
 * @phpstan-import-type ObjectSpreadArm from InlineObjectResult
 *
 * @phpstan-type Source = array{analysis: MethodAnalysis}|array{value: ValueExpressionResult}
 * @phpstan-type OrderEntry = array{key: string}|array{signature: int, name: string}
 * @phpstan-type PrintedMapArm = array{arm: InlineSpreadArm|ObjectSpreadArm, map: MapArm}
 * @phpstan-type ReplayedValues = array<array-key, ValueExpressionResult|null>
 *
 * @internal
 */
final class LiteralWrites
{
    /** @var list<Source> each recorded source, by the index its KeyWrites carry */
    private array $sources = [];

    /** @var list<KeyWrite> every named key's write, in item order */
    private array $writes = [];

    /** @var array<int, true> the sources a printed arm writes: a key only they send is the arm's to print */
    private array $armSources = [];

    /** @var list<PrintedArm> the spreads the literal's print keeps as arms, in item order */
    private array $arms = [];

    /** @var list<OpaquePart> each item that brings keys no name names, in item order */
    private array $opaque = [];

    /** @var list<OrderEntry> each key's first write and each signature entry, in item order */
    private array $order = [];

    /** @var list<string> each named key written so far, once */
    private array $names = [];

    /** @var array<string, true> */
    private array $named = [];

    /** @var array<string, true> each source index and signature name already ordered, as `index:name` */
    private array $orderedSignatures = [];

    /** @var array<int, true> the sources a keyed item wrote under its own name */
    private array $keyedSources = [];

    /** How many of the first writes an item after them may overwrite with a key no name names. */
    private int $exposedWrites = 0;

    /** Whether a merge call may write a key no name names, which filter() lifts over every key after it. */
    private bool $mergeWritesAnyKey = false;

    /** Every source's analysis-wide data: custom imports, carried classes and the read flags. */
    private MethodAnalysis $wide;

    /**
     * Start with no write, for the literal at $literal read in $scope, where a joined key's dropped value leaves a gap.
     */
    public function __construct(private readonly ?Node $literal = null, private readonly ?AnalysisScope $scope = null)
    {
        $this->wide = new MethodAnalysis;
    }

    /**
     * Record every key one item writes, from the analysis its value reads as: a key's write is absent or removed as
     * that analysis's row says. Its signature entries keep their place unfolded, and its flags, custom imports and
     * carried classes reach the literal as merge() hands them on.
     *
     * The item loop records a helper's, a parent's, a model filter's, an arm's and a merge call's analysis here. One
     * that may hold keys no name names, or a merge no rule reads, records an opaque part at $site, else at the literal.
     */
    public function record(MethodAnalysis $source, int $position, bool $fromMerge = false, ?Node $site = null): void
    {
        $unreadMerge = $fromMerge && ! $source->readsCompletely;

        // A merge of a value no rule reads is read as no key, though filter() lifts whatever keys it sends.
        if ($source->holdsUnnamedKeys || $source->holdsUnreadKeys || $unreadMerge) {
            $this->writeAnyKey($fromMerge);
            $this->holdOpaque($site ?? $this->literal, $unreadMerge ? OpaqueKind::UnreadMerge : OpaqueKind::OpenValue);
        }

        $index = $this->addSource(['analysis' => $source]);
        $this->carryWide($source->customImports, $source->carried);
        $this->wide->readsCompletely = $this->wide->readsCompletely && $source->readsCompletely;
        $this->wide->holdsUnreadKeys = $this->wide->holdsUnreadKeys || $source->holdsUnreadKeys;
        $this->wide->holdsUnnamedKeys = $this->wide->holdsUnnamedKeys || $source->holdsUnnamedKeys;

        foreach ($source->writtenProperties() as $row) {
            if (JsEmitter::isIndexSignatureKey($row['name'])) {
                $this->orderSignature($index, $row['name']);

                continue;
            }

            $presence = KeyPresence::fromRow($row);
            $this->addWrite($row['name'], $position, $fromMerge, $presence->absent, $presence->removed, $index);
        }
    }

    /**
     * Record a keyed item: the value written under its name, which sets the key on every path unless the value itself
     * may be removed.
     *
     * @param  ValueExpressionResult  $result
     */
    public function recordKey(string $name, array $result, int $position): void
    {
        $this->carryWide($result['customImports'] ?? [], $result['carriedFqcns'] ?? []);
        $presence = KeyPresence::fromValue($result);
        $source = $this->addSource(['value' => $result]);
        $this->keyedSources[$source] = true;
        $this->addWrite($name, $position, false, $presence->absent, $presence->removed, $source);
    }

    /**
     * Record a keyed item whose name is an index signature: one more runtime key, kept where it stands.
     *
     * @param  ValueExpressionResult  $result
     */
    public function recordSignature(string $name, array $result): void
    {
        $this->orderSignature($this->addSource(['value' => $result]), $name);
    }

    /**
     * Record the keys a spread of a value writes where it stands, each absent or removed as its value says, carrying
     * the value's custom imports and carried classes once. With $printedArm, the spread stays an arm its literal
     * prints before every key: a key only it sends is left to that print.
     *
     * @param  KeyedValues  $keys  each key and its value, no custom import on it
     * @param  ValueExpressionResult  $value  the spread's value
     */
    public function recordKeys(array $keys, array $value, int $position, bool $printedArm = false): void
    {
        $this->carryWide($value['customImports'] ?? [], $value['carriedFqcns'] ?? []);

        foreach ($keys as [$name, $result]) {
            $index = $this->addSource(['value' => $result]);
            $presence = KeyPresence::fromValue($result);
            $this->addWrite($name, $position, false, $presence->absent, $presence->removed, $index);

            if ($printedArm) {
                $this->armSources[$index] = true;
            }
        }
    }

    /**
     * Record a spread of a map, which may write any key: each key written before it may hold the map's value instead.
     *
     * @param  ValueExpressionResult  $mapValue  the value the map holds under any key, no custom import on it
     * @param  ValueExpressionResult  $value  the spread's value, whose custom imports and carried classes it spells
     */
    public function recordMapSpread(array $mapValue, array $value, int $position): void
    {
        if ($this->names === []) {
            return;
        }

        $this->carryWide($value['customImports'] ?? [], $value['carriedFqcns'] ?? []);

        foreach ($this->names as $name) {
            $this->addWrite($name, $position, false, true, false, $this->addSource(['value' => [
                ...$mapValue, 'optional' => true, 'absent' => true,
            ]]));
        }
    }

    /**
     * Record a spread the literal's print keeps as an arm, in item order: a map's after another item only where each
     * key the fold writes fits its value, and every map's joined into the last map's.
     *
     * @param  PrintedArm  $arm
     */
    public function recordArm(array $arm): void
    {
        $this->writeAnyKey();
        $this->arms[] = $arm;
    }

    /**
     * Mark that the literal holds a key no name names, as an unread spread, an open value or an unnamed key leaves it,
     * and record the item's opaque part at $site, else at the literal.
     */
    public function holdUnnamedKeys(?Node $site = null, OpaqueKind $kind = OpaqueKind::UnreadSpread): void
    {
        $this->writeAnyKey();
        $this->holdOpaque($site ?? $this->literal, $kind);
        $this->wide->holdsUnnamedKeys = true;
    }

    /**
     * The item index of the one keyed item that writes a key under its own name; null where another item, a merge, a
     * spread or a printed arm may write it too.
     */
    public function soleWriter(string $name): ?int
    {
        $at = $this->soleWrite($name);

        return $at === null ? null : $this->writes[$at]->position;
    }

    /**
     * The value the one keyed item soleWriter() names writes; null where it names none.
     *
     * @return ValueExpressionResult|null
     */
    public function soleValue(string $name): ?array
    {
        $at = $this->soleWrite($name);

        return $at === null ? null : $this->sources[$this->writes[$at]->source]['value'] ?? null;
    }

    /**
     * A copy whose one keyed item soleWriter() names for each key writes the given value instead; a null one removes
     * the key. LiteralVariants folds it once per variant, each grouped key sending its arm.
     *
     * @param  ReplayedValues  $values  each key (an int where numeric) => the value it sends, null where it is removed
     */
    public function replayed(array $values): self
    {
        $copy = clone $this;
        $replayed = [];

        foreach ($values as $name => $value) {
            $at = $this->soleWrite((string) $name) ?? throw new LogicException("No keyed item alone writes `{$name}`.");
            $value ??= ValueResult::removed();
            $presence = KeyPresence::fromValue($value);
            $write = $this->writes[$at];
            $copy->sources[$write->source] = ['value' => $value];
            $replayed[$at] = new KeyWrite(
                $write->name, $write->position, $write->fromMerge, $presence->absent, $presence->removed, $write->source,
            );
        }

        $copy->writes = array_map(
            fn (int $at): KeyWrite => $replayed[$at] ?? $this->writes[$at],
            array_keys($this->writes),
        );

        return $copy;
    }

    /**
     * The names the literal has written so far, each once: the keys a later arm or map spread finds held.
     *
     * @return list<string>
     */
    public function names(): array
    {
        return $this->names;
    }

    /**
     * Lower the literal's shape (build()) into an empty analysis, the arms its print keeps beside its keys
     * (MethodAnalysis::spreadArms()).
     */
    public function applyTo(MethodAnalysis $target, bool $liftsMerges): void
    {
        if ($target->properties !== []) {
            throw new LogicException('applyTo() writes each key once, into an analysis that holds none.');
        }

        ShapeLowering::into($target, $this->build($liftsMerges));
        resolve(ShapeObserver::class)->observed($target);
    }

    /**
     * The literal's shape: each key written once, in the order the keys were first written, its value joined from
     * every source the fold says it can send and its presence the fold's; each signature entry where it stood; the
     * arms its print keeps, a map's only where every key it writes fits the map's value; and each item's opaque part.
     *
     * $liftsMerges is Reading::filtersBodyOf() for the body the literal is in, read at the call site.
     */
    public function build(bool $liftsMerges): ArrayShape
    {
        $folded = LiteralFold::fold($this->writes, $liftsMerges);
        [$signatures, $laid] = $this->signatures();
        $rows = $signatures->properties;
        $entries = [];

        foreach ($this->order as $at => $entry) {
            if (isset($entry['signature'])) {
                foreach (array_splice($rows, 0, $laid[$at]) as $row) {
                    $entries[] = new ShapeSignature($row['name'], KeyValue::of($signatures, $row));
                }

                continue;
            }

            $key = $folded[$entry['key']] ?? null;

            if ($key !== null && $key->sources !== []
                && ! array_all($key->sources, fn (int $source): bool => isset($this->armSources[$source]))) {
                $presence = new KeyPresence($key->optional, $key->absent, $key->removed);
                $value = $this->keyValue($entry['key'], $key)->withPresence($presence);
                $entries[] = new ShapeKey($entry['key'], $value, $presence);
            }
        }

        $types = [];

        foreach ($entries as $entry) {
            $types[$entry instanceof ShapeKey ? $entry->name : $entry->pattern] = $entry->value->type();
        }

        $wide = $this->wide;

        // The keys before a map's spread joined the map's value, which the arm's signature would narrow back.
        return new ArrayShape($entries, opaque: $this->opaque, wide: new ShapeWide(
            customImports: $wide->customImports,
            carried: $wide->carried,
            readsCompletely: $wide->readsCompletely,
            holdsUnreadKeys: $wide->holdsUnreadKeys,
            holdsUnnamedKeys: $wide->holdsUnnamedKeys,
        ), arms: array_values(array_map(
            static fn (array $arm): ShapeArm => new ShapeArm($arm['arm'], $arm['map']),
            array_filter(
                $this->joinedArms(),
                static fn (array $arm): bool => $arm['map'] === null || ! $arm['map']['checksKeys']
                    || self::keysFitMapValue($types, $arm['map']['value']['type']),
            ),
        )));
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
     * Whether every named key the literal publishes fits a map's value, a literal fitting its primitive: no `Omit<>`
     * can drop a key from the map's signature, so a key it does not fit would read as the map's value.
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

    /**
     * A written value without the custom imports and carried classes the literal carries once for every source.
     *
     * @param  ValueExpressionResult  $result
     * @return ValueExpressionResult
     */
    private static function withoutWide(array $result): array
    {
        unset($result['customImports'], $result['carriedFqcns']);

        return $result;
    }

    /**
     * The recorded arms with every map's taken into the last map's, in its place: `keyof` a map is every key, so the
     * print would keep the last map alone, though a key an earlier map wrote holds either map's value.
     *
     * A map that may be `[]` prints only joined into a map that is not: printed alone, its signature would also cover
     * the keys of a resource's arm beside it.
     *
     * @return array<int, PrintedArm>
     */
    private function joinedArms(): array
    {
        $maps = [];

        foreach ($this->arms as $index => $arm) {
            if ($arm['map'] !== null) {
                $maps[$index] = $arm;
            }
        }

        if (array_all($maps, static fn (array $map): bool => $map['map']['mayBeEmpty'])) {
            return array_diff_key($this->arms, $maps);
        }

        if (count($maps) < 2) {
            return $this->arms;
        }

        $arms = array_diff_key($this->arms, $maps);
        $arms[(int) array_key_last($maps)] = self::joinedMaps(array_values($maps));
        ksort($arms);

        return $arms;
    }

    /**
     * Add a source and say its index.
     *
     * @param  Source  $source
     */
    private function addSource(array $source): int
    {
        $this->sources[] = $source;

        return count($this->sources) - 1;
    }

    /**
     * Carry a source's custom imports and carried classes onto the literal, once.
     *
     * @param  array<string, list<string>>  $customImports
     * @param  array<string, list<class-string>>  $carried
     */
    private function carryWide(array $customImports, array $carried): void
    {
        if ($customImports === [] && $carried === []) {
            return;
        }

        $carrier = new MethodAnalysis(customImports: $customImports);
        $carrier->carry($carried);
        $this->wide->merge($carrier);
    }

    /**
     * Mark that the item being recorded may write any key: over every key written before it, or with a merge call's
     * lift, over every key.
     */
    private function writeAnyKey(bool $fromMerge = false): void
    {
        $this->exposedWrites = count($this->writes);
        $this->mergeWritesAnyKey = $this->mergeWritesAnyKey || $fromMerge;
    }

    /**
     * Record the opaque part an item brings at its site; a fold built by hand, with no literal or site, records none.
     */
    private function holdOpaque(?Node $site, OpaqueKind $kind): void
    {
        if ($site !== null) {
            $this->opaque[] = new OpaquePart($site, $kind);
        }
    }

    /**
     * The index of a key's one write, where a keyed item writes it under its own name and nothing else may write it.
     */
    private function soleWrite(string $name): ?int
    {
        $writes = array_filter($this->writes, static fn (KeyWrite $write): bool => $write->name === $name);
        $at = array_key_first($writes);

        if ($at === null || count($writes) > 1 || $at < $this->exposedWrites || $this->mergeWritesAnyKey) {
            return null;
        }

        return isset($this->keyedSources[$writes[$at]->source]) ? $at : null;
    }

    /**
     * Add one named key's write, ordering the key at its first.
     */
    private function addWrite(string $name, int $position, bool $fromMerge, bool $absent, bool $removed, int $source): void
    {
        if (! isset($this->named[$name])) {
            $this->named[$name] = true;
            $this->names[] = $name;
            $this->order[] = ['key' => $name];
        }

        $this->writes[] = new KeyWrite($name, $position, $fromMerge, $absent, $removed, $source);
    }

    /**
     * Order a source's entries under one signature name, once.
     */
    private function orderSignature(int $source, string $name): void
    {
        if (! isset($this->orderedSignatures[$source.':'.$name])) {
            $this->orderedSignatures[$source.':'.$name] = true;
            $this->order[] = ['signature' => $source, 'name' => $name];
        }
    }

    /**
     * One folded key's value: its one source's value or row, or every source's joined.
     */
    private function keyValue(string $name, FoldedKey $key): KeyValue
    {
        if (count($key->sources) > 1) {
            return $this->joinedValue($name, $key->sources);
        }

        $source = $this->sources[$key->sources[0]];

        if (isset($source['value'])) {
            return KeyValue::ofResult($name, self::withoutWide($source['value']));
        }

        $slice = $source['analysis']->sliceOf($name);

        return KeyValue::of($slice, $slice->properties[0])->withoutHeldObject();
    }

    /**
     * Every signature entry in item order, laid into one analysis as addSignatureEntry() and merge() lay them, so each
     * entry of a pattern reads the channels the whole pattern shares; beside it, how many entries each item lays.
     *
     * @return array{MethodAnalysis, array<int, int>}
     */
    private function signatures(): array
    {
        $signatures = new MethodAnalysis;
        $laid = [];

        foreach ($this->order as $at => $entry) {
            if (! isset($entry['signature'])) {
                continue;
            }

            $held = count($signatures->properties);
            $source = $this->sources[$entry['signature']];

            if (isset($source['value'])) {
                $signatures->addSignatureEntry($entry['name'], self::withoutWide($source['value']));
            } else {
                $signatures->appendSlice($source['analysis']->sliceOf($entry['name']), keepsHeldObjects: false);
            }

            $laid[$at] = count($signatures->properties) - $held;
        }

        return [$signatures, $laid];
    }

    /**
     * One key's value joined from each source's value as a branch join joins them (ShapeJoin::value()): the first
     * source's untyped value kept, as PHP may still send it, and every class kept apart and imported. The caller sets
     * the fold's presence.
     *
     * @param  list<int>  $sources
     */
    private function joinedValue(string $name, array $sources): KeyValue
    {
        $values = [];

        foreach ($sources as $index) {
            $source = $this->sources[$index];

            if (isset($source['value'])) {
                $values[] = KeyValue::ofResult($name, self::withoutWide($source['value']));
            } else {
                $slice = $source['analysis']->sliceOf($name);
                $values[] = KeyValue::of($slice, $slice->properties[0]);
            }
        }

        if ($values === []) {
            throw new LogicException('A joined key has a source.');
        }

        $joined = ShapeJoin::value($values, new JoinOptions(dropsUntypedBranches: true, keepsFirstUntyped: true));
        $slice = new MethodAnalysis;
        $slice->properties = [['name' => $name, ...$joined->row]];
        ShapeLowering::layChannels($slice, $name, $joined);
        resolve(ShapeObserver::class)->observed($slice);

        return $this->withDroppedGap($joined, $values);
    }

    /**
     * In the gap mode, a joined key the join typed without a later source's untyped value, which may not be written,
     * with a gap arm in that value's place; out of it, the key as it is.
     *
     * @param  list<KeyValue>  $values
     */
    private function withDroppedGap(KeyValue $joined, array $values): KeyValue
    {
        $type = $joined->type();

        if ($this->literal === null || $this->scope === null || $type === 'unknown'
            || ! resolve(AnalysisMemo::class)->showsGaps()) {
            return $joined;
        }

        $dropped = array_any(array_slice($values, 1), static fn (KeyValue $value): bool => $value->type() === 'unknown');

        if (! $dropped) {
            return $joined;
        }

        $id = DroppedUnionArms::gap($this->scope, 'fold-join', $this->literal, $type);

        return $joined->retyped(VisibleGaps::withArm($type, $id));
    }
}
