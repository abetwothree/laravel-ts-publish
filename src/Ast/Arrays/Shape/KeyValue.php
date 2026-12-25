<?php

declare(strict_types=1);

namespace AbeTwoThree\LaravelTsPublish\Ast\Arrays\Shape;

use AbeTwoThree\LaravelTsPublish\Ast\Analysis\MethodAnalysis;
use AbeTwoThree\LaravelTsPublish\Ast\Composition\BranchJoin;
use AbeTwoThree\LaravelTsPublish\Ast\Composition\CastChannels;
use AbeTwoThree\LaravelTsPublish\Ast\Composition\TokenSlots;
use AbeTwoThree\LaravelTsPublish\Ast\Contracts\ExpressionHandler;
use AbeTwoThree\LaravelTsPublish\Ast\Values\ClassIdentity;
use AbeTwoThree\LaravelTsPublish\Ast\Values\TokenKind;
use AbeTwoThree\LaravelTsPublish\Ast\Values\ValueResult;
use AbeTwoThree\LaravelTsPublish\Facades\TsTypeString;

/**
 * One key's value: its row less its name, which the entry holding it keeps, and each channel map's entry under that
 * name, as MethodAnalysis::sliceOf() takes them. The row's `optional`, `absent` and `removed` are the presence it was
 * read or joined with; a ShapeKey holding the value states the key's own, which wins where they differ.
 *
 * @phpstan-import-type AnalyzedProperty from MethodAnalysis
 * @phpstan-import-type CastInForce from MethodAnalysis
 * @phpstan-import-type ClassMapType from MethodAnalysis
 * @phpstan-import-type ValueExpressionResult from ExpressionHandler
 * @phpstan-import-type Slots from TokenSlots
 * @phpstan-import-type HeldNulls from ExpressionHandler
 *
 * @phpstan-type KeyRow = array{
 *     type: string,
 *     optional: bool,
 *     description: string,
 *     bodyType?: string,
 *     fillType?: string,
 *     ownChannels?: KeyChannels,
 *     keepsKeys?: bool,
 *     splitOf?: string,
 *     absent?: true,
 *     removed?: true,
 * }
 * @phpstan-type KeyChannels = array{
 *     nestedResources?: class-string,
 *     directEnumFqcns?: class-string,
 *     modelFqcns?: class-string,
 *     inlineEnumFqcns?: list<class-string>,
 *     inlineModelFqcns?: list<class-string>,
 *     inlineResourceFqcns?: list<class-string>,
 *     inlineEnumResourceFqcns?: list<class-string>,
 *     wrappedEnums?: list<class-string>,
 *     casts?: CastInForce,
 *     declaredTokenFqcns?: Slots,
 *     alikeClassFqcns?: list<class-string>,
 *     heldObjectKeys?: HeldNulls,
 *     closedToDottedKeys?: true,
 * }
 * @phpstan-type EmbeddedClasses = array{
 *     nestedResources?: ClassMapType,
 *     directEnumFqcns?: ClassMapType,
 *     modelFqcns?: ClassMapType,
 * }
 *
 * @internal
 */
final readonly class KeyValue
{
    /** The class maps a value names its key's class on, the later value's winning. */
    public const array CLASS_MAPS = ['nestedResources', 'directEnumFqcns', 'modelFqcns'];

    /** The queues a value appends its key's classes to; a join keeps one copy where two branches hold it alike. */
    public const array QUEUES = [
        'inlineEnumFqcns', 'inlineModelFqcns', 'inlineResourceFqcns', 'inlineEnumResourceFqcns', 'wrappedEnums',
    ];

    /** Each kind's class map beside its queue, which a join splits a key's classes onto. */
    private const array SPLITS = [
        ['nestedResources', 'inlineResourceFqcns'],
        ['directEnumFqcns', 'inlineEnumFqcns'],
        ['modelFqcns', 'inlineModelFqcns'],
    ];

    /**
     * Hold a key's row, channels and embedded classes.
     *
     * @param  KeyRow  $row  the row's fields but its name, in the order the row holds them
     * @param  KeyChannels  $channels  each channel map's entry under the key's name, where it holds one
     * @param  EmbeddedClasses  $embedded  the classes the key's queues hold that a class map keys by themselves
     */
    public function __construct(
        public array $row,
        public array $channels = [],
        public array $embedded = [],
    ) {}

    /**
     * One row of an analysis as a value, with every channel the analysis keeps under the row's name.
     *
     * @param  AnalyzedProperty  $row
     */
    public static function of(MethodAnalysis $analysis, array $row): self
    {
        $name = $row['name'];
        unset($row['name']);
        $channels = [];
        $embedded = [];

        if (isset($analysis->nestedResources[$name])) {
            $channels['nestedResources'] = $analysis->nestedResources[$name];
        }

        if (isset($analysis->directEnumFqcns[$name])) {
            $channels['directEnumFqcns'] = $analysis->directEnumFqcns[$name];
        }

        if (isset($analysis->modelFqcns[$name])) {
            $channels['modelFqcns'] = $analysis->modelFqcns[$name];
        }

        if (isset($analysis->inlineEnumFqcns[$name])) {
            $channels['inlineEnumFqcns'] = $analysis->inlineEnumFqcns[$name];
            $embedded['directEnumFqcns'] = self::queued($analysis->directEnumFqcns, $channels['inlineEnumFqcns']);
        }

        if (isset($analysis->inlineModelFqcns[$name])) {
            $channels['inlineModelFqcns'] = $analysis->inlineModelFqcns[$name];
            $embedded['modelFqcns'] = self::queued($analysis->modelFqcns, $channels['inlineModelFqcns']);
        }

        if (isset($analysis->inlineResourceFqcns[$name])) {
            $channels['inlineResourceFqcns'] = $analysis->inlineResourceFqcns[$name];
            $embedded['nestedResources'] = self::queued($analysis->nestedResources, $channels['inlineResourceFqcns']);
        }

        if (isset($analysis->inlineEnumResourceFqcns[$name])) {
            $channels['inlineEnumResourceFqcns'] = $analysis->inlineEnumResourceFqcns[$name];
        }

        if (isset($analysis->wrappedEnums[$name])) {
            $channels['wrappedEnums'] = $analysis->wrappedEnums[$name];
        }

        if (isset($analysis->casts[$name])) {
            $channels['casts'] = $analysis->casts[$name];
        }

        if (isset($analysis->declaredTokenFqcns[$name])) {
            $channels['declaredTokenFqcns'] = $analysis->declaredTokenFqcns[$name];
        }

        if (isset($analysis->alikeClassFqcns[$name])) {
            $channels['alikeClassFqcns'] = $analysis->alikeClassFqcns[$name];
        }

        if (isset($analysis->heldObjectKeys[$name])) {
            $channels['heldObjectKeys'] = $analysis->heldObjectKeys[$name];
        }

        if (isset($analysis->closedToDottedKeys[$name])) {
            $channels['closedToDottedKeys'] = true;
        }

        return new self($row, $channels, array_filter($embedded));
    }

    /**
     * A value written to a key, as MethodAnalysis::addProperty() records it.
     *
     * @param  ValueExpressionResult  $result
     */
    public static function ofResult(string $name, array $result): self
    {
        $slice = new MethodAnalysis;
        $slice->addProperty($name, $result);

        return self::of($slice, $slice->properties[0]);
    }

    /**
     * One key's values across exclusive branches joined: their union, or `unknown` where they spell a declared name
     * unalike, each branch's classes queued in order, the cast all agree on, and KeyPresence::join()'s presence as if
     * every branch held the key, which a caller whose branches lack it joins again.
     *
     * @param  non-empty-list<self>  $values  each branch's value, in branch order
     * @param  bool  $dropsUntypedBranches  drop an untyped value beside a typed one, an unalike fill already untyped
     * @param  bool  $keepsLoneNull  keep the `null` left alone once the untyped values are gone, as a merge call does
     * @param  bool  $keepsFirstUntyped  keep `unknown` where the first value is untyped, as a literal's key does
     * @param  list<int>|null  $branches  for a signature's entries, the branch that sends each; null for a named key
     */
    public static function joined(
        array $values,
        bool $dropsUntypedBranches = false,
        bool $keepsLoneNull = false,
        bool $keepsFirstUntyped = false,
        ?array $branches = null,
    ): self {
        $given = $values;
        $values = self::withoutDisplaced($given, $branches);
        $rows = array_column($values, 'row');
        $unalike = $keepsFirstUntyped && $rows[0]['type'] === 'unknown';
        // A dropping join has read an unalike fill as untyped already, so only a strict one meets one here.
        [$declared, $unalikeTexts] = BranchJoin::declaredBranches(array_map(
            static fn (self $value): array => [$value->row['type'], $value->channels['declaredTokenFqcns'] ?? []],
            $values,
        ), $dropsUntypedBranches);
        $bound = $unalikeTexts === [];
        [$type, $slots] = $bound
            ? BranchJoin::slottedBranchUnion(array_column($rows, 'type'), $dropsUntypedBranches, $keepsLoneNull, $declared)
            : ['unknown', []];
        $bodyTypes = array_map(static fn (array $row): string => $row['bodyType'] ?? $row['type'], $rows);
        $bodyType = $bound ? BranchJoin::branchUnion($bodyTypes, $dropsUntypedBranches, $keepsLoneNull, $declared) : $type;
        // A branch with no fill stands in with its own value. A fill equal to the merged type is kept too: that type
        // is a fill, and a reconcile that puts it back must find it again.
        $fillTypes = array_map(static fn (array $row): string => $row['fillType'] ?? $row['bodyType'] ?? $row['type'], $rows);
        $fillType = array_column($rows, 'fillType') === [] || ! $bound
            ? null
            : BranchJoin::branchUnion($fillTypes, $dropsUntypedBranches, $keepsLoneNull, $declared);
        $classed = array_map(static fn (self $value): array => $value->classed(), $values);
        $apart = null;

        // Text alone unions two same-named classes into one token, so the key reads its classes off their union.
        if (self::keepsClassesApart($type, $slots, $rows, $classed)) {
            $apart = ValueResult::unionResults($classed);
            $type = $apart['type'];
            $bodyType = TsTypeString::shapeValueHasUnimportableToken($bodyType) ? $type : $bodyType;
            $fillType = $fillType === null ? null : $type;
        }

        // A covered signature's own value joins by itself, as the text it covers with cannot say which class is whose,
        // and from the values as given, as only those still say which classes a cast displaced.
        $own = array_column($rows, 'ownChannels') === [] ? null : self::joined(
            array_map(static fn (self $value): self => $value->uncovered()->byQueues(), $given),
            $dropsUntypedBranches,
            $keepsLoneNull,
            $keepsFirstUntyped,
            $branches,
        );

        if ($own !== null) {
            $bodyType = $own->row['bodyType'] ?? $own->type();
            $fillType = $own->row['fillType'] ?? null;
        }

        $unalike = $unalike || ! $bound;
        $description = array_find($rows, static fn (array $row): bool => $row['description'] !== '')['description'] ?? '';
        $presence = KeyPresence::join(array_map(static fn (self $value): KeyPresence => $value->presence(), $values), true);
        $row = [
            'type' => $unalike ? 'unknown' : $type,
            'optional' => $presence->optional,
            'description' => $description,
            ...($bodyType === $type || $unalike ? [] : ['bodyType' => $bodyType]),
            ...($fillType === null || $unalike ? [] : ['fillType' => $fillType]),
            ...($own === null || $unalike ? [] : ['ownChannels' => $own->ownChannels()]),
            ...(array_all($rows, static fn (array $row): bool => $row['keepsKeys'] ?? false) ? ['keepsKeys' => true] : []),
            ...$presence->facts(),
        ];
        [$channels, $embedded] = self::joinedChannels($values, $slots, $apart, $unalike);

        return new self($row, $channels, $embedded);
    }

    /**
     * A key's channels without its import channels, cast, slots and alike record, as MethodAnalysis::forgetChannels()
     * leaves them.
     *
     * @param  KeyChannels  $channels
     * @return KeyChannels
     */
    public static function classless(array $channels): array
    {
        return array_intersect_key($channels, array_flip(['heldObjectKeys', 'closedToDottedKeys']));
    }

    /**
     * Whether one name spells two different classes across the values, so their printed text cannot tell them apart.
     *
     * @param  list<self>  $values
     */
    public static function spellAlike(array $values): bool
    {
        $classed = array_map(static fn (self $value): array => $value->classed(), $values);

        return ClassIdentity::spellsTwoClassesAlike($classed);
    }

    /**
     * Whether the entries of one pattern must each hold their own channels: one names a class, or their casts differ,
     * and the one set an analysis keeps for the pattern cannot say which entry either is behind.
     *
     * @param  list<self>  $values
     */
    public static function mustHoldApart(array $values): bool
    {
        $casts = array_map(static fn (self $value): ?array => $value->channels['casts'] ?? null, $values);

        return array_any($values, static fn (self $value): bool => $value->namesClass())
            || array_any($casts, static fn (?array $cast): bool => $cast !== $casts[0]);
    }

    /**
     * The value's printed type.
     */
    public function type(): string
    {
        return $this->row['type'];
    }

    /**
     * The presence the value was read or joined with, as its row holds it.
     */
    public function presence(): KeyPresence
    {
        return KeyPresence::ofRow($this->row);
    }

    /**
     * The value retyped with a text naming no class, `unknown` unless given, with no class behind it.
     */
    public function untyped(string $type = 'unknown'): self
    {
        $row = ['type' => $type] + $this->row;
        unset($row['bodyType'], $row['fillType'], $row['ownChannels']);

        return new self($row, self::classless($this->channels), $this->embedded);
    }

    /**
     * A signature's own value, without what the keys it covers joined to it (IndexSignatureReconciler): its docblock
     * fill, else its body's value, with the channels it had before the union.
     */
    public function uncovered(): self
    {
        $row = $this->row;
        $body = $row['bodyType'] ?? $row['type'];
        $row['type'] = $row['fillType'] ?? $body;
        unset($row['bodyType'], $row['ownChannels']);

        if ($body !== $row['type']) {
            $row['bodyType'] = $body;
        }

        $channels = $this->row['ownChannels'] ?? $this->channels;
        $embedded = $this->embedded;

        // The pattern's queues may be another entry's by now, so the classes of its own queues are keyed again.
        foreach (isset($this->row['ownChannels']) ? self::SPLITS : [] as [$map, $queue]) {
            foreach ($channels[$queue] ?? [] as $class) {
                $embedded[$map][$class] = $class;
            }
        }

        return new self($row, $channels, $embedded);
    }

    /**
     * A signature's value with its own channels on its row, where another entry of its pattern shares the ones its
     * analysis keeps, which cannot say which entry a class is behind.
     */
    public function heldApart(): self
    {
        return new self($this->row + ['ownChannels' => $this->ownChannels()], $this->channels, $this->embedded);
    }

    /**
     * The value's channels as its row keeps them, in one order, since rows compare whole.
     *
     * @return KeyChannels
     */
    public function ownChannels(): array
    {
        $channels = $this->channels;
        ksort($channels);

        return $channels;
    }

    /**
     * Whether an import channel carries a class for the value.
     */
    public function namesClass(): bool
    {
        return array_intersect_key($this->channels, array_flip([...self::CLASS_MAPS, ...self::QUEUES])) !== [];
    }

    /**
     * The value without its docblock's class slots, where each names a class, as its queues hold those classes too.
     * Only queues join with another value's: beside one, a slot's class would count twice.
     */
    public function byQueues(): self
    {
        $channels = $this->channels;

        if (in_array(null, $channels['declaredTokenFqcns'] ?? [null], true)) {
            return $this;
        }

        unset($channels['declaredTokenFqcns']);

        return new self($this->row, $channels, $this->embedded);
    }

    /**
     * The value without the held object a key write keeps, as a merge of it drops one.
     */
    public function withoutHeldObject(): self
    {
        $channels = $this->channels;
        unset($channels['heldObjectKeys']);

        return new self($this->row, $channels, $this->embedded);
    }

    /**
     * The value with another printed type, its classes kept.
     */
    public function retyped(string $type): self
    {
        return new self([...$this->row, 'type' => $type], $this->channels, $this->embedded);
    }

    /**
     * The value with its row's `?` and presence facts set to a presence, as MethodAnalysis::withPresence() sets them.
     */
    public function withPresence(KeyPresence $presence): self
    {
        $row = $this->row;

        if ($row['optional'] === $presence->optional && ($row['absent'] ?? false) === $presence->absent
            && ($row['removed'] ?? false) === $presence->removed) {
            return $this;
        }

        unset($row['absent'], $row['removed']);

        return new self([...$row, 'optional' => $presence->optional, ...$presence->facts()], $this->channels, $this->embedded);
    }

    /**
     * The classes a class map keys by themselves that a key's queue holds, in queue order, as sliceOf() takes them.
     *
     * @param  array<array-key, class-string>  $classes
     * @param  list<class-string>  $queue
     * @return array<array-key, class-string>
     */
    private static function queued(array $classes, array $queue): array
    {
        $embedded = [];

        foreach ($queue as $class) {
            if (isset($classes[$class])) {
                $embedded[$class] = $classes[$class];
            }
        }

        return $embedded;
    }

    /**
     * Whether a key's branch values, joined into $type, are joined again by class: where two classes of any token kind
     * print one name, and the join kept a type with no declared slots from fills that each repeat their branch's value.
     *
     * @param  Slots  $slots
     * @param  list<KeyRow>  $rows
     * @param  list<ValueExpressionResult>  $classed
     */
    private static function keepsClassesApart(string $type, array $slots, array $rows, array $classed): bool
    {
        // A strict join's `unknown` stands for a branch a union by class would drop, declared slots name each token's
        // class themselves, and a fill another branch's value stands beside would lose its arm, save where a covered
        // signature is among them, as its own values join apart.
        return $type !== 'unknown' && $slots === []
            && (array_column($rows, 'ownChannels') !== []
                || array_all($rows, static fn (array $row): bool => ($row['fillType'] ?? $row['type']) === $row['type']))
            && ClassIdentity::spellsTwoClassesAlike($classed);
    }

    /**
     * A key's channels past a join: each branch's merged, less the queues a branch only repeats of an earlier one
     * holding the key alike, a key's classes split onto its queue where branches type it with different classes, the
     * cast every branch agrees on, the joined slots, and the classes of the union where they are read off it.
     *
     * @param  non-empty-list<self>  $values
     * @param  Slots  $slots
     * @param  ValueExpressionResult|null  $apart
     * @return array{KeyChannels, EmbeddedClasses}
     */
    private static function joinedChannels(array $values, array $slots, ?array $apart, bool $unalike): array
    {
        $channels = [];
        $embedded = [];
        $earlier = [];

        foreach ($values as $value) {
            $own = $value->channels;

            foreach ($earlier as [$row, $queues]) {
                if ($row !== $value->row) {
                    continue;
                }

                foreach (self::QUEUES as $queue) {
                    if (isset($own[$queue]) && $own[$queue] === ($queues[$queue] ?? null)) {
                        unset($own[$queue]);
                    }
                }
            }

            $earlier[] = [$value->row, $own];
            $channels = self::mergedChannels($channels, $own);

            foreach ($value->embedded as $map => $classes) {
                $embedded[$map] = array_replace($embedded[$map] ?? [], $classes);
            }
        }

        unset($channels['casts'], $channels['declaredTokenFqcns'], $channels['closedToDottedKeys'], $channels['heldObjectKeys']);
        $cast = BranchJoin::agreedCast(
            array_map(static fn (self $value): ?array => $value->channels['casts'] ?? null, $values),
        );

        if ($cast !== null) {
            $channels['casts'] = $cast;
        }

        if (array_all($values, static fn (self $value): bool => isset($value->channels['closedToDottedKeys']))) {
            $channels['closedToDottedKeys'] = true;
        }

        if ($slots !== []) {
            $channels['declaredTokenFqcns'] = $slots;
        }

        [$channels, $embedded] = self::splitClasses($channels, $embedded, $values);

        if ($apart !== null) {
            [$channels, $embedded] = self::requeued($channels, $embedded, $apart);
        }

        return [$unalike ? self::classless($channels) : $channels, $embedded];
    }

    /**
     * One branch's channels merged over the joined ones: a class the later sets, a queue appended, its alike record
     * the later's or none.
     *
     * @param  KeyChannels  $channels
     * @param  KeyChannels  $own
     * @return KeyChannels
     */
    private static function mergedChannels(array $channels, array $own): array
    {
        foreach (self::CLASS_MAPS as $map) {
            if (isset($own[$map])) {
                $channels[$map] = $own[$map];
            }
        }

        foreach (self::QUEUES as $queue) {
            if (isset($own[$queue])) {
                $channels[$queue] = [...$channels[$queue] ?? [], ...$own[$queue]];
            }
        }

        unset($channels['alikeClassFqcns']);

        if (isset($own['alikeClassFqcns'])) {
            $channels['alikeClassFqcns'] = $own['alikeClassFqcns'];
        }

        return $channels;
    }

    /**
     * The key's class of each kind moved onto its queue where the branches type it with different classes: every
     * branch's class there in branch order, each kept for its import under its own name, as an embedded class is.
     *
     * @param  KeyChannels  $channels
     * @param  EmbeddedClasses  $embedded
     * @param  non-empty-list<self>  $values
     * @return array{KeyChannels, EmbeddedClasses}
     */
    private static function splitClasses(array $channels, array $embedded, array $values): array
    {
        foreach (self::SPLITS as [$map, $queue]) {
            $classes = [];

            foreach ($values as $value) {
                if (isset($value->channels[$map])) {
                    $classes[$value->channels[$map]] = true;
                }
            }

            if (count($classes) < 2) {
                continue;
            }

            $queued = [];

            foreach ($values as $value) {
                if (isset($value->channels[$map])) {
                    $queued[] = $value->channels[$map];
                }

                array_push($queued, ...$value->channels[$queue] ?? []);
            }

            unset($channels[$map]);

            foreach (array_keys($classes) as $class) {
                $embedded[$map][$class] = $class;
            }

            $channels[$queue] = $queued;
        }

        return [$channels, $embedded];
    }

    /**
     * The key's import channels replaced with the ones its union carries, as MethodAnalysis::requeueChannels() lays
     * them, its cast, slots and dotted-key close kept.
     *
     * @param  KeyChannels  $channels
     * @param  EmbeddedClasses  $embedded
     * @param  ValueExpressionResult  $union
     * @return array{KeyChannels, EmbeddedClasses}
     */
    private static function requeued(array $channels, array $embedded, array $union): array
    {
        $channels = array_intersect_key($channels, array_flip(['casts', 'declaredTokenFqcns', 'closedToDottedKeys', 'heldObjectKeys']));
        $single = [
            'directEnumFqcns' => $union['directEnumFqcn'] ?? null,
            'nestedResources' => $union['resourceFqcn'] ?? null,
            'modelFqcns' => $union['modelFqcn'] ?? null,
        ];

        foreach ($single as $map => $class) {
            if ($class !== null) {
                $channels[$map] = $class;
            }
        }

        $queues = [
            'wrappedEnums' => $union['wrappedEnumFqcns'] ?? [],
            'alikeClassFqcns' => $union['alikeClassFqcns'] ?? [],
            'inlineEnumFqcns' => $union['embeddedEnumFqcns'] ?? [],
            'inlineModelFqcns' => $union['embeddedModelFqcns'] ?? [],
            'inlineResourceFqcns' => $union['embeddedResourceFqcns'] ?? [],
            'inlineEnumResourceFqcns' => $union['embeddedEnumResourceFqcns'] ?? [],
        ];

        foreach ($queues as $queue => $classes) {
            if ($classes !== []) {
                $channels[$queue] = $classes;
            }
        }

        foreach (['directEnumFqcns' => 'inlineEnumFqcns', 'modelFqcns' => 'inlineModelFqcns', 'nestedResources' => 'inlineResourceFqcns'] as $map => $queue) {
            foreach ($queues[$queue] as $class) {
                $embedded[$map][$class] = $class;
            }
        }

        return [$channels, $embedded];
    }

    /**
     * The values as they join once no cast stands for them all: a cast one with the classes its text spells, and none
     * with a class under a name a cast imports. Values of exclusive branches keep those where one no cast types holds
     * such a class: for a signature's entries, one no cast displaced, in a branch that sends no cast entry.
     *
     * @param  non-empty-list<self>  $values
     * @param  list<int>|null  $branches
     * @return non-empty-list<self>
     */
    private static function withoutDisplaced(array $values, ?array $branches): array
    {
        $casts = array_map(static fn (self $value): ?array => $value->channels['casts'] ?? null, $values);
        $laid = array_filter($casts);

        if ($laid === [] || BranchJoin::agreedCast($casts) !== null) {
            return $values;
        }

        // A cast's text prints on without its cast, so a class it does not spell would take a sibling key's token.
        $spelled = array_map(static fn (self $value): self => isset($value->channels['casts']) ? $value->spelled() : $value, $values);
        $brought = array_merge(...array_map(CastChannels::brings(...), array_values($laid)));

        if ($brought === []) {
            return $spelled;
        }

        $displaced = [];
        $own = [];
        $casting = $branches === null ? [] : array_intersect_key($branches, $laid);

        foreach ($values as $index => $value) {
            $named = array_filter($value->classes(), static fn (string $class): bool => self::isBrought($class, $brought));

            if ($casts[$index] !== null) {
                array_push($displaced, ...$named);
            } elseif ($branches === null || ! in_array($branches[$index], $casting, true)) {
                array_push($own, ...$named);
            }
        }

        return array_diff($own, $branches === null ? [] : $displaced) !== []
            ? $spelled
            : array_map(static fn (self $value): self => $value->without($brought), $spelled);
    }

    /**
     * Whether a class publishes under one of the names a cast's import binds.
     *
     * @param  list<string>  $brought
     */
    private static function isBrought(string $class, array $brought): bool
    {
        return in_array(TokenKind::ofClass($class)?->nameOf($class), $brought, true);
    }

    /**
     * The class behind each token of the value that a class map or its queue holds.
     *
     * @return list<class-string>
     */
    private function classes(): array
    {
        $classes = [];

        foreach (self::SPLITS as [$map, $queue]) {
            array_push($classes, ...(isset($this->channels[$map]) ? [$this->channels[$map]] : []), ...$this->channels[$queue] ?? []);
        }

        return $classes;
    }

    /**
     * The value with the classes its type spells alone, one per token of each kind.
     */
    private function spelled(): self
    {
        $channels = $this->channels;
        $nameOf = static fn (string $class): string => TokenKind::ofClass($class)?->nameOf($class) ?? '';

        foreach (self::SPLITS as [$map, $queue]) {
            $classes = [...(isset($channels[$map]) ? [$channels[$map]] : []), ...$channels[$queue] ?? []];
            $kept = CastChannels::spells($classes, $this->row['type'], [], $nameOf);

            if ($kept !== $classes) {
                unset($channels[$map], $channels[$queue]);
                $channels += $kept === [] ? [] : [$queue => $kept];
            }
        }

        return new self($this->row, $channels, $this->embedded);
    }

    /**
     * The value without each class that publishes under one of these names, which a cast's import binds.
     *
     * @param  list<string>  $brought
     */
    private function without(array $brought): self
    {
        $kept = static fn (string $class): bool => ! self::isBrought($class, $brought);
        $channels = $this->channels;

        foreach (self::SPLITS as [$map, $queue]) {
            if (isset($channels[$map]) && ! $kept($channels[$map])) {
                unset($channels[$map]);
            }

            if (isset($channels[$queue])) {
                $channels[$queue] = array_values(array_filter($channels[$queue], $kept));
            }
        }

        $embedded = array_map(static fn (array $classes): array => array_filter($classes, $kept), $this->embedded);

        return new self($this->row, array_filter($channels), array_filter($embedded));
    }

    /**
     * The value with the model and resource classes behind its tokens, as a ternary's arm has them.
     *
     * @return ValueExpressionResult
     */
    private function classed(): array
    {
        $channels = $this->channels;

        return [
            'type' => $this->row['type'],
            'optional' => false,
            ...(isset($channels['modelFqcns']) ? ['modelFqcn' => $channels['modelFqcns']] : []),
            ...(isset($channels['nestedResources']) ? ['resourceFqcn' => $channels['nestedResources']] : []),
            ...(($channels['inlineModelFqcns'] ?? []) !== [] ? ['embeddedModelFqcns' => $channels['inlineModelFqcns']] : []),
            ...(($channels['inlineResourceFqcns'] ?? []) !== [] ? ['embeddedResourceFqcns' => $channels['inlineResourceFqcns']] : []),
            ...(($channels['alikeClassFqcns'] ?? []) !== [] ? ['alikeClassFqcns' => $channels['alikeClassFqcns']] : []),
            ...(isset($channels['directEnumFqcns']) ? ['directEnumFqcn' => $channels['directEnumFqcns']] : []),
            ...(($channels['inlineEnumFqcns'] ?? []) !== [] ? ['embeddedEnumFqcns' => $channels['inlineEnumFqcns']] : []),
            ...(($channels['inlineEnumResourceFqcns'] ?? []) !== [] ? ['embeddedEnumResourceFqcns' => $channels['inlineEnumResourceFqcns']] : []),
            ...(($channels['wrappedEnums'] ?? []) !== [] ? ['wrappedEnumFqcns' => $channels['wrappedEnums']] : []),
        ];
    }
}
