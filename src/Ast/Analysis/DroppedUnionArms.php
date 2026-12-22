<?php

declare(strict_types=1);

namespace AbeTwoThree\LaravelTsPublish\Ast\Analysis;

use AbeTwoThree\LaravelTsPublish\Ast\Contracts\ExpressionHandler;
use AbeTwoThree\LaravelTsPublish\Ast\Parsing\AstParser;
use AbeTwoThree\LaravelTsPublish\Ast\Receivers\ReceiverType;
use AbeTwoThree\LaravelTsPublish\Facades\TsTypeString;
use AbeTwoThree\LaravelTsPublish\Support\AnalysisWarnings;
use AbeTwoThree\LaravelTsPublish\Support\PhpArrayKey;
use AbeTwoThree\LaravelTsPublish\Support\TypeStrings\ShadowedArms;
use AbeTwoThree\LaravelTsPublish\Support\TypeStrings\VisibleGaps;
use Closure;
use PhpParser\Node;
use PhpParser\Node\ArrayItem;
use PhpParser\Node\Expr;
use PhpParser\Node\Expr\Array_;
use PhpParser\Node\Expr\ConstFetch;
use PhpParser\Node\Expr\Variable;
use PhpParser\Node\Scalar;
use PhpParser\Node\Scalar\Int_;
use PhpParser\Node\Scalar\String_;
use PhpParser\NodeTraverser;
use PhpParser\NodeVisitor\CloningVisitor;
use PhpParser\NodeVisitorAbstract;
use PhpParser\PrettyPrinter\Standard;
use Throwable;
use WeakMap;

/**
 * Audit trail for union arms the engine could not type and left out: recorded once a test calls start(), always
 * counted, and warned where the drop leaves only `null` or `never[]` or a typed arm beside it. Each gap a drop leaves
 * holds its warnings until a strip or a consuming read raises them, or its extent ends with no merge filling it.
 *
 * @phpstan-import-type ValueExpressionResult from ExpressionHandler
 * @phpstan-import-type LeftOutWrite from ReceiverType
 * @phpstan-import-type TypePath from ShadowedArms
 *
 * @phpstan-type DroppedUnionArm array{subject: string, line: int, expression: string, site: string}
 * @phpstan-type LeftOutArm array{Expr, string}
 * @phpstan-type LeftOutPart array{Expr, string, TypePath}
 * @phpstan-type KeyLeftOut array{ValueExpressionResult, list<LeftOutPart>}
 * @phpstan-type HeldWarning array{
 *     subject: string,
 *     message: string,
 *     arm?: Expr,
 *     gap?: int,
 *     onceKey?: string,
 *     log?: int,
 * }
 * @phpstan-type EmittedWarning array{
 *     subject: string,
 *     message: string,
 *     arm: Expr|null,
 *     onceKey: string|null,
 *     gap: int|null,
 * }
 * @phpstan-type GapWarning array{subject: string, message: string, arm: Expr|null, holds: int, onceKey: string|null}
 * @phpstan-type DropWarning array{0: string, 1: Expr|null, 2?: string}
 * @phpstan-type Drop array{0: Node, 1: string, 2: list<DropWarning>, 3?: string}
 * @phpstan-type JoinedDrops array{atJoins: int, covered: int}
 *
 * @internal
 */
final class DroppedUnionArms
{
    /** What each placeholder a drop can leave publishes, as the warning words it. */
    private const array PLACEHOLDERS = [
        'null' => '`null`, as if it were always null',
        'never[]' => '`never[]`, an array that is always empty',
        'null|never[]' => '`null | never[]`, as if it were always null or an empty array',
    ];

    /** @var list<DroppedUnionArm>|null null while not recording */
    private static ?array $arms = null;

    private static int $dropped = 0;

    /** How many of those left no typed arm beside them: every drop but one a typed union stands beside and warns of. */
    private static int $droppedAlone = 0;

    /** How many of those a join of returns or renders left out beside a typed value, warning of each. */
    private static int $droppedAtJoins = 0;

    /** How many of those a typed arm covers (ShadowedArms), so only an `unknown` leaf of theirs went unpublished. */
    private static int $droppedCovered = 0;

    /** @var array<int, EmittedWarning|null> each warning a drop raised or held this run, null once withdrawn */
    private static array $emitted = [];

    /** @var list<list<HeldWarning>> the warnings each replaceable() read under way holds, innermost last */
    private static array $held = [];

    /** @var array<int, true> each held frame a seal unit opened (unitRead()), which holds only a gap's warnings */
    private static array $unitFrames = [];

    /** @var array<string, int> each gap id, by the subject, site, gap-free union and place of the arm that left it */
    private static array $gapIds = [];

    /** @var WeakMap<Node, int>|null a number for each node with no place in a file, as one built by hand has none */
    private static ?WeakMap $unplaced = null;

    /** The last number unplaced nodes were given. */
    private static int $lastUnplaced = 0;

    /** The last gap id this run gave out. */
    private static int $lastGapId = 0;

    /**
     * @var list<int> each gap id made, replayed or spelled by a read's result this run, in order, and each id a merge
     *                filled, negated, which gapMark() marks a place in
     */
    private static array $gapLog = [];

    /** @var array<int, array<string, GapWarning>> the warnings each gap id holds, by subject and message */
    private static array $gapWarnings = [];

    /** @var array<int, true> the gap ids a merge filled */
    private static array $filled = [];

    /** @var array<int, true> each gap a drop beside a typed union it warns of left, which a variant arm reads past */
    private static array $besideTyped = [];

    /** How many extent() reads are under way. */
    private static int $extents = 0;

    /** Start collecting dropped arms for an audit. */
    public static function start(): void
    {
        self::$arms = [];
    }

    /**
     * Stop collecting and return every distinct dropped arm.
     *
     * @return list<DroppedUnionArm>
     */
    public static function stop(): array
    {
        $arms = self::$arms ?? [];
        self::$arms = null;

        return array_values(array_unique($arms, SORT_REGULAR));
    }

    /** Forget every gap this run numbered, the warnings each holds, the fills and the extents, as a run starts. */
    public static function reset(): void
    {
        self::$gapIds = [];
        self::$unplaced = null;
        self::$lastUnplaced = 0;
        self::$lastGapId = 0;
        self::$gapLog = [];
        self::$gapWarnings = [];
        self::$filled = [];
        self::$extents = 0;
        self::$emitted = [];
        self::$besideTyped = [];
        self::$unitFrames = [];
    }

    /**
     * Whether a type is a placeholder a drop can leave, `null`, `never[]` or an object or list of nothing else, which
     * says nothing of the value it stands for.
     */
    public static function isPlaceholder(string $type): bool
    {
        return ShadowedArms::isPlaceholder(VisibleGaps::aside($type)[0]);
    }

    /** How many arms this process has dropped, recording or not; a caller compares two readings. */
    public static function dropped(): int
    {
        return self::$dropped;
    }

    /**
     * How many arms this process has dropped with no typed arm left beside them, a placeholder or `unknown` in their
     * place or no union to stand in, recording or not; a caller that must not pair a value with such a drop compares
     * two readings.
     */
    public static function droppedAlone(): int
    {
        return self::$droppedAlone;
    }

    /**
     * How many arms this process has dropped that no typed arm covers, recording or not: a covered arm's drop leaves
     * only an `unknown` leaf of an object or list unpublished, never the value whole, so it cannot be its `null`.
     */
    public static function droppedUncovered(): int
    {
        return self::$dropped - self::$droppedCovered;
    }

    /**
     * How many arms this process has dropped other than those a method's, a helper's, a closure's or a page's join
     * left out beside a typed value, recording or not: each of those warns, and the join once published it `unknown`.
     */
    public static function droppedOutsideJoins(): int
    {
        return self::$dropped - self::$droppedAtJoins;
    }

    /**
     * A type with each gap a drop beside a typed union left removed, as the read spells it out of the gap mode; null
     * where it spells another gap, a mark or the open marker, which only a merge can settle.
     */
    public static function besideTypedGapsStripped(string $type): ?string
    {
        if (! VisibleGaps::holds($type)) {
            return $type;
        }

        $ids = VisibleGaps::ids($type);
        $bare = VisibleGaps::withoutGaps($type);
        $beside = $ids !== [] && array_all($ids, static fn (int $id): bool => isset(self::$besideTyped[$id]));

        return ! $beside || VisibleGaps::holds($bare) || str_contains($type, VisibleGaps::MARKER_KEY) ? null : $bare;
    }

    /**
     * The gap ids besideTypedGapsStripped() reads as gone in a type, none where it strips nothing.
     *
     * @return list<int>
     */
    public static function besideTypedGaps(string $type): array
    {
        return VisibleGaps::holds($type) && self::besideTypedGapsStripped($type) !== null ? VisibleGaps::ids($type) : [];
    }

    /**
     * Whether a merge filled any of the gaps, as a declaration does that types the value a drop left out.
     *
     * @param  list<int>  $ids
     */
    public static function filledAny(array $ids): bool
    {
        return array_any($ids, static fn (int $id): bool => isset(self::$filled[$id]));
    }

    /**
     * Where the audit stands, so auditSince() reads only the entries added after it; 0 while not recording.
     */
    public static function auditMark(): int
    {
        return self::$arms === null ? 0 : count(self::$arms);
    }

    /**
     * Each audit entry added since auditMark() gave $mark that no read thrown away took back, for an answer reused in
     * its place to add again.
     *
     * @return list<DroppedUnionArm>
     */
    public static function auditSince(int $mark): array
    {
        return self::$arms === null ? [] : array_slice(self::$arms, $mark);
    }

    /**
     * Where the log of warnings drops raised or held stands, so warningsSince() reads only what was logged after it.
     */
    public static function warningMark(): int
    {
        return count(self::$emitted);
    }

    /**
     * Each warning a drop raised or held since warningMark() gave $mark that no read under way withdrew, in order, for
     * an answer reused in its place to raise again.
     *
     * @return list<EmittedWarning>
     */
    public static function warningsSince(int $mark): array
    {
        return array_values(array_filter(array_slice(self::$emitted, $mark)));
    }

    /**
     * Whether a type is the `null` an arm dropped since the count read $dropped left behind, not a literal one; a gap
     * beside that `null` is the arm it left.
     */
    public static function leftNullSince(string $type, int $dropped): bool
    {
        return VisibleGaps::aside($type)[0] === 'null' && self::$dropped !== $dropped;
    }

    /**
     * The arms whose drop left a placeholder that the innermost replaceable() read under way holds a warning for.
     *
     * @return list<Expr>
     */
    public static function heldPlaceholderArms(): array
    {
        $innermost = array_key_last(self::$held);

        return $innermost === null ? [] : array_column(self::$held[$innermost], 'arm');
    }

    /**
     * Replays what a reused analysis recorded when first computed: its drops, gaps, fills, warnings and audit entries.
     *
     * @param  list<int>  $gaps
     * @param  list<int>  $fills
     * @param  list<EmittedWarning>  $warnings
     * @param  JoinedDrops  $joined  how many of the drops a join left out, and how many a typed arm covered
     * @param  list<DroppedUnionArm>  $audit
     */
    public static function replay(
        int $dropped,
        array $gaps = [],
        array $fills = [],
        array $warnings = [],
        int $droppedAlone = 0,
        array $joined = ['atJoins' => 0, 'covered' => 0],
        array $audit = [],
    ): void {
        self::$dropped += $dropped;
        self::$droppedAlone += $droppedAlone;
        self::$droppedAtJoins += $joined['atJoins'];
        self::$droppedCovered += $joined['covered'];
        array_push(self::$gapLog, ...$gaps);
        self::filled($fills);

        if (self::$arms !== null) {
            array_push(self::$arms, ...$audit);
        }

        foreach ($warnings as $warning) {
            ['subject' => $subject, 'message' => $message, 'arm' => $arm, 'onceKey' => $onceKey, 'gap' => $gap] = $warning;
            $log = self::logged($subject, $message, $arm, $onceKey, $gap);

            if ($gap === null) {
                self::warn($subject, $message, $arm, $onceKey, $log);
            } else {
                self::hold($gap, $message, $arm, $subject, $onceKey, $log);
            }
        }
    }

    /**
     * Record one union arm that was left out because it resolved to unknown, naming the site that dropped it; one a
     * typed union stands beside, and warns of, is no drop alone. A part a join of returns or renders left out beside a
     * typed value, whole or where a typed arm covers it, is counted as such.
     *
     * @param  TypePath|null  $part  the path inside the arm a join left it out for, empty for the whole arm
     */
    public static function record(Expr $arm, AnalysisScope $scope, string $site, bool $besideTyped = false, ?array $part = null): void
    {
        self::$dropped++;
        self::$droppedAlone += $besideTyped ? 0 : 1;
        self::$droppedAtJoins += $besideTyped && $part !== null ? 1 : 0;
        self::$droppedCovered += $part !== null && $part !== [] ? 1 : 0;
        self::audit($arm, $scope, $site);
    }

    /**
     * Record each arm a union left out under the site that dropped it, and warn once per arm, naming the path inside
     * it that could not be typed. A union left `unknown` admits every value, so it warns of nothing. Returns the union.
     *
     * @param  ValueExpressionResult  $union
     * @param  list<LeftOutArm|LeftOutPart>  $left  each arm the union left out, beside the site that dropped it
     * @return ValueExpressionResult
     */
    public static function leftOut(array $union, array $left, AnalysisScope $scope): array
    {
        $placeholder = self::placeholder($union['type']);
        $typed = VisibleGaps::aside($union['type'])[0] !== 'unknown';
        $besideTyped = $typed && $placeholder === null;

        return self::emitted($union, array_map(static fn (array $pair): array => [
            $pair[0],
            $pair[1],
            match (true) {
                $placeholder !== null => [[self::placeholderMessage($pair[0], $placeholder, paths: [$pair[2] ?? []]), $pair[0]]],
                $typed => [[self::leftOutMessage($pair[0], [$pair[2] ?? []]), null]],
                default => [],
            },
        ], self::recordedPairs(array_map(
            static fn (array $pair): array => isset($pair[2]) ? self::innermost($pair) : $pair,
            $left,
        ), $scope, $besideTyped, self::parts($left))), $scope, $besideTyped);
    }

    /**
     * Warn, once per site, that a join with no union entry left out the value at $at beside typed ones, or of the
     * placeholder $union is: in the gap mode the warning waits on the gap it leaves, whose id is returned; outside it,
     * it is raised at once. The drop is audited under $site but never counted, as no union arm was dropped.
     */
    public static function leftBeside(AnalysisScope $scope, string $site, Node $at, string $union, ?string $key = null): ?int
    {
        $subject = $scope->subjectReflection->getName();
        $placeholder = self::placeholder($union);
        $message = $placeholder === null
            ? self::leftBesideMessage($at, $key)
            : self::placeholderMessage($at, $placeholder, $key);
        $onceKey = implode("\0", [$subject, $site, self::place($at)]);
        self::audit($at, $scope, $site);

        if (! resolve(AnalysisMemo::class)->showsGaps()) {
            self::warn($subject, $message, null, $onceKey, self::logged($subject, $message, null, $onceKey, null));

            return null;
        }

        // One gap per key, so a fill of one key at this node leaves another key's warning standing.
        $id = self::gap($scope, $key === null ? $site : $site."\0".$key, $at, $union);

        if ($placeholder === null) {
            self::$besideTyped[$id] = true;
        }

        self::hold($id, $message, null, $subject, $onceKey, self::logged($subject, $message, null, $onceKey, $id));

        return $id;
    }

    /**
     * Record each arm a join left out beside typed ones under the site that dropped it, and warn of each, as a value
     * that still reaches the read; the union is returned as it is.
     *
     * @param  ValueExpressionResult  $union
     * @param  list<LeftOutArm>  $left  each arm the join left out, beside the site that dropped it
     * @return ValueExpressionResult
     */
    public static function leftOutOfJoin(array $union, array $left, AnalysisScope $scope): array
    {
        $placeholder = self::placeholder($union['type']);
        $besideTyped = $placeholder === null && VisibleGaps::aside($union['type'])[0] !== 'unknown';

        return self::emitted($union, array_map(static fn (array $pair): array => [
            $pair[0],
            $pair[1],
            [$placeholder === null ? [self::leftOutMessage($pair[0]), null] : [self::placeholderMessage($pair[0], $placeholder), $pair[0]]],
        ], self::recordedPairs($left, $scope, $besideTyped)), $scope, $besideTyped);
    }

    /**
     * Record each value a join left out of a named key beside typed ones under the site that dropped it, as
     * leftOutOfKeys() does for one key.
     *
     * @param  ValueExpressionResult  $union  the key's joined value
     * @param  list<LeftOutPart>  $left  each value the join left out, beside its site and the path inside it
     * @return ValueExpressionResult
     */
    public static function leftOutOfKey(array $union, array $left, AnalysisScope $scope, string $key): array
    {
        return self::leftOutOfKeys([$key => [$union, $left]], $scope)[$key];
    }

    /**
     * Record each value a join left out of named keys beside typed ones under the site that dropped it, and warn once
     * per site and value, naming every path inside it those keys could not type. In the gap mode each key's drop leaves
     * a gap of its own, which a fill may withdraw, so each names its own path.
     *
     * @param  array<string, KeyLeftOut>  $keys  each key's joined value and the values the join left out of it
     * @return array<string, ValueExpressionResult> each key's value, as it is
     */
    public static function leftOutOfKeys(array $keys, AnalysisScope $scope): array
    {
        $subject = $scope->subjectReflection->getName();
        $read = array_map(static fn (array $key): array => array_map(self::innermost(...), $key[1]), $keys);
        $named = [];

        foreach (resolve(AnalysisMemo::class)->showsGaps() ? [] : $read as $parts) {
            foreach ($parts as $part) {
                $named[self::partOnceKey($subject, $part)][] = $part[2];
            }
        }

        $joined = [];

        foreach ($keys as $key => [$union, $left]) {
            $placeholder = self::placeholder($union['type']);
            $besideTyped = $placeholder === null && VisibleGaps::aside($union['type'])[0] !== 'unknown';
            $drops = array_map(
                static fn (array $part): array => self::keyDrop($part, (string) $key, $subject, $named, $placeholder),
                self::recordedPairs($read[$key], $scope, $besideTyped, self::parts($left)),
            );
            $joined[$key] = self::emitted($union, $drops, $scope, $besideTyped);
        }

        return $joined;
    }

    /**
     * Record each write a member read left out of a join, and warn of each as declined() words it: `$this` read as a
     * class that does not declare the member or cannot type it, and any other write as left out; the read is returned
     * as it is, a gap arm per write beside it in the gap mode.
     *
     * @param  ValueExpressionResult  $read
     * @param  list<LeftOutWrite>  $writes
     * @return ValueExpressionResult
     */
    public static function declined(array $read, array $writes, AnalysisScope $scope): array
    {
        return self::emitted($read, self::declinedDrops($writes, $scope), $scope);
    }

    /**
     * Warn of what a receiver's join left out of a read: each untyped write, each object whose class could not be
     * named, both recorded by the caller, and each declined write as declined() records and words it. The read is
     * returned as it is, a gap arm per write beside it in the gap mode.
     *
     * @param  ValueExpressionResult  $read
     * @param  list<Expr>  $untyped
     * @param  list<Expr>  $objects
     * @param  list<LeftOutWrite>  $declined
     * @return ValueExpressionResult
     */
    public static function leftOutOfRead(array $read, array $untyped, array $objects, array $declined, AnalysisScope $scope): array
    {
        return self::emitted($read, [
            ...array_map(static fn (Expr $value): array => [$value, 'binding-join', [[self::leftOutMessage($value), null]]], $untyped),
            ...array_map(static fn (Expr $value): array => [$value, 'binding-join', [[self::unnamedObjectMessage($value), null]]], $objects),
            ...self::declinedDrops($declined, $scope),
        ], $scope);
    }

    /**
     * The id of the gap a drop at $site leaves at a node, the same for the run wherever the same subject drops it from
     * the same union, so two readings of one value spell one gap; each call logs it as made.
     */
    public static function gap(AnalysisScope $scope, string $site, Node $at, string $union): int
    {
        $key = implode("\0", [$scope->subjectReflection->getName(), $site, VisibleGaps::stripped($union)[0], self::place($at)]);
        $id = self::$gapIds[$key] ??= ++self::$lastGapId;
        self::$gapLog[] = $id;

        return $id;
    }

    /**
     * Where the gap log stands, so gapsSince() and filledSince() read only what was logged after it: the gaps made or
     * replayed, the ids a read's result spelled, and the fills.
     */
    public static function gapMark(): int
    {
        return count(self::$gapLog);
    }

    /**
     * Each gap made, replayed or spelled by a read's result since gapMark() gave $mark, once, in the order first
     * logged.
     *
     * @return list<int>
     */
    public static function gapsSince(int $mark): array
    {
        if ($mark >= count(self::$gapLog)) {
            return [];
        }

        $made = array_filter(array_slice(self::$gapLog, $mark), static fn (int $id): bool => $id > 0);

        return array_values(array_unique($made));
    }

    /**
     * Each gap a merge filled, or a reused analysis replayed as filled, since gapMark() gave $mark, once, in order.
     *
     * @return list<int>
     */
    public static function filledSince(int $mark): array
    {
        $filled = [];

        foreach (array_slice(self::$gapLog, $mark) as $logged) {
            if ($logged < 0) {
                $filled[-$logged] = -$logged;
            }
        }

        return array_values($filled);
    }

    /**
     * Hold a warning a gap's drop raises, to be raised by a strip or its extent, or settled by a replaceable() read
     * under way, which is asked with the arm whose placeholder it names, if it names one; $log is its place in the log.
     */
    public static function hold(
        int $id,
        string $warning,
        ?Expr $arm,
        string $subject,
        ?string $onceKey = null,
        ?int $log = null,
    ): void {
        $key = $subject."\0".$warning;
        self::$gapWarnings[$id][$key] ??= [
            'subject' => $subject, 'message' => $warning, 'arm' => $arm, 'holds' => 0, 'onceKey' => $onceKey,
        ];
        self::$gapWarnings[$id][$key]['holds']++;
        $held = ['subject' => $subject, 'message' => $warning, 'gap' => $id];
        $held = $arm === null ? $held : [...$held, 'arm' => $arm];
        self::holdInRead($log === null ? $held : [...$held, 'log' => $log]);
    }

    /**
     * Mark gaps a merge filled, whose warnings the end of their extent then leaves unraised, and log each fill in the
     * gap log's order, so a read whose mark came before the fill does not count the gap as consumed.
     *
     * @param  list<int>  $ids
     */
    public static function filled(array $ids): void
    {
        foreach ($ids as $id) {
            self::$filled[$id] = true;
            self::$gapLog[] = -$id;
        }
    }

    /**
     * Raise the warnings each stripped gap holds, once, even where a merge filled the same gap under another key.
     *
     * @param  list<int>  $ids
     */
    public static function stripped(array $ids): void
    {
        foreach ($ids as $id) {
            self::raise($id);
        }
    }

    /**
     * Raise the warnings of each gap that reached a read since gapMark() gave $mark, made, replayed or spelled by an
     * inner read's result, that the read's type no longer spells and no merge inside the read filled: the read consumed
     * it, whatever a merge filled before it. The gaps the type spells are logged for the read around it.
     */
    public static function consumed(int $mark, string $type): void
    {
        $spelled = VisibleGaps::ids($type);

        if ($mark < count(self::$gapLog)) {
            foreach (array_diff(self::gapsSince($mark), $spelled, self::filledSince($mark)) as $id) {
                // The holds stay for a strip or the extent: a read under way may still discard the warning raised here.
                foreach (self::$gapWarnings[$id] ?? [] as $warning) {
                    self::raised($warning);
                }
            }
        }

        array_push(self::$gapLog, ...$spelled);
    }

    /**
     * Run a stripping frame's read or a documented helper's argument read, and on every way out of the outermost one
     * under way raise the warnings of each gap made, replayed or spelled by a read's result in it that no merge filled
     * and no strip raised.
     *
     * @template TRead
     *
     * @param  Closure(): TRead  $read
     * @return TRead
     */
    public static function extent(Closure $read): mixed
    {
        // A nested extent's gaps can still reach a merge of the one around it, so only the outermost raises.
        $outermost = self::$extents === 0;
        $mark = self::gapMark();
        self::$extents++;

        try {
            return $read();
        } finally {
            self::$extents = max(0, self::$extents - 1);
            $unfilled = $outermost ? array_diff(self::gapsSince($mark), array_keys(self::$filled)) : [];

            foreach ($unfilled as $id) {
                self::raise($id);
            }
        }
    }

    /**
     * Run a read whose placeholders its caller may replace, as a local's inline `@var` or a model's declared accessor
     * type does, and let each warning raised or gap warning held in it stand only where $kept says so, asked with the
     * arm whose placeholder it names, if any. A gap's warning that stands stays held; a read that throws keeps none.
     *
     * @template TRead
     *
     * @param  Closure(): TRead  $read
     * @param  Closure(TRead, Expr|null): bool  $kept
     * @return TRead
     */
    public static function replaceable(Closure $read, Closure $kept): mixed
    {
        self::$held[] = [];

        try {
            $value = $read();
        } catch (Throwable $thrown) {
            self::settle(array_pop(self::$held));

            throw $thrown;
        }

        $held = array_pop(self::$held) ?? [];

        foreach ($held as $warning) {
            if (! $kept($value, $warning['arm'] ?? null)) {
                self::settle([$warning]);
            } elseif (isset($warning['gap'])) {
                self::holdInRead($warning);
            } else {
                ['subject' => $subject, 'message' => $message] = $warning;
                self::warn($subject, $message, $warning['arm'] ?? null, $warning['onceKey'] ?? null, $warning['log'] ?? null);
            }
        }

        return $value;
    }

    /**
     * Run a read whose drops and seals stand only once its caller publishes the value, as a merge may still decline a
     * read it made: nothing the read records outlives it, and the closure returned records it all again.
     *
     * @template TRead
     *
     * @param  Closure(): TRead  $read
     * @return array{TRead, Closure(): void, bool} the value, its replay, and whether the read left a value out
     */
    public static function deferred(Closure $read): array
    {
        $counts = [self::$dropped, self::$droppedAlone, self::$droppedAtJoins, self::$droppedCovered];
        $marks = [self::warningMark(), self::auditMark(), self::gapMark(), SealLedger::mark()];
        $recorded = [0, 0, ['atJoins' => 0, 'covered' => 0], [], [], [], [], []];

        // The warnings are logged before provisional() withdraws them, so the log since the mark still holds them.
        $value = self::provisional(static function () use ($read, $counts, $marks, &$recorded): mixed {
            $value = $read();
            $recorded = [
                self::$dropped - $counts[0],
                self::$droppedAlone - $counts[1],
                ['atJoins' => self::$droppedAtJoins - $counts[2], 'covered' => self::$droppedCovered - $counts[3]],
                self::warningsSince($marks[0]),
                self::auditSince($marks[1]),
                self::gapsSince($marks[2]),
                self::filledSince($marks[2]),
                SealLedger::since($marks[3]),
            ];

            return $value;
        }, static fn (): bool => false);

        [$dropped, $alone, $joined, $warnings, $audit, $gaps, $fills, $seals] = $recorded;
        $replay = static function () use ($dropped, $alone, $joined, $warnings, $audit, $gaps, $fills, $seals): void {
            self::replay($dropped, $gaps, $fills, $warnings, $alone, $joined, $audit);
            SealLedger::register($seals);
        };

        return [$value, $replay, $dropped > 0];
    }

    /**
     * Run a read its caller may throw away, as a fixpoint check is: where $kept says the value does not stand, neither
     * its warnings, the gap warnings it held, its count, its audit entries nor the seals it registered outlive it.
     *
     * @template TRead
     *
     * @param  Closure(): TRead  $read
     * @param  Closure(TRead): bool  $kept  asked more than once, so it must only inspect the value
     * @return TRead
     */
    public static function provisional(Closure $read, Closure $kept): mixed
    {
        $counts = [self::$dropped, self::$droppedAlone, self::$droppedAtJoins, self::$droppedCovered];
        $recorded = self::$arms === null ? null : count(self::$arms);
        $sealMark = SealLedger::mark();
        $value = self::replaceable($read, $kept);

        if (! $kept($value)) {
            [self::$dropped, self::$droppedAlone, self::$droppedAtJoins, self::$droppedCovered] = $counts;
            SealLedger::retireSince($sealMark);

            if ($recorded !== null && self::$arms !== null) {
                self::$arms = array_slice(self::$arms, 0, $recorded);
            }
        }

        return $value;
    }

    /**
     * Run a seal unit's read as provisional() runs one, but with each warning that is not a gap's raised where the
     * unsealed read raises it, so a unit that stands keeps that order; where $kept says the read does not stand, each
     * such warning goes with it, held below the unit or logged (AnalysisWarnings::rollBackTo() drops what it printed).
     *
     * @template TRead
     *
     * @param  Closure(): TRead  $read
     * @param  Closure(TRead): bool  $kept  asked more than once, so it must only inspect the value
     * @return TRead
     */
    public static function unitRead(Closure $read, Closure $kept): mixed
    {
        $log = count(self::$emitted);
        $below = self::holder(gap: false);
        $belowHeld = $below === null ? 0 : count(self::$held[$below]);
        $frame = count(self::$held);
        self::$unitFrames[$frame] = true;

        try {
            $value = self::provisional($read, $kept);
        } finally {
            unset(self::$unitFrames[$frame]);
        }

        if (! $kept($value)) {
            if ($below !== null) {
                self::settle(array_splice(self::$held[$below], $belowHeld));
            }

            for ($at = $log; $at < count(self::$emitted); $at++) {
                self::$emitted[$at] = null;
            }
        }

        return $value;
    }

    /**
     * The item of an array literal a drop names for a key: the last item writing it, read through a spread of a
     * literal, or the one spread after it where that item is a value no rule leaves untyped; null where none is, or
     * where several spreads after such an item may write the key.
     *
     * @param  Closure(Expr): ?string  $namedKey  the key a literal's item names
     */
    public static function writingItem(Array_ $array, string $key, Closure $namedKey): ?ArrayItem
    {
        [$item, $after] = self::lastWrite($array, $key, $namedKey);

        return match (true) {
            $item === null, $after === [], ! self::typesAlways($item->value) => $item,
            default => count($after) === 1 ? $after[0] : null,
        };
    }

    /**
     * An arm left out for a path inside it, read down that path through an array literal's items written under a
     * literal key, or a list literal's one item, to the innermost value standing for the path, beside the rest of it.
     *
     * @param  LeftOutPart  $left
     * @return LeftOutPart
     */
    private static function innermost(array $left): array
    {
        [$value, $site, $path] = $left;

        $literalKey = static fn (Expr $key): ?string => $key instanceof String_ || $key instanceof Int_
            ? (string) $key->value
            : null;

        while ($path !== [] && $value instanceof Array_) {
            $item = $path[0] === null ? self::listItem($value) : self::writingItem($value, $path[0], $literalKey);

            if ($item === null) {
                break;
            }

            // A spread holds the key inside its value, so the path still names it there.
            [$value, $path] = [$item->value, $item->unpack ? $path : array_slice($path, 1)];
        }

        return [$value, $site, $path];
    }

    /**
     * A list literal's one keyless item, which stands for its element; null where it has another.
     */
    private static function listItem(Array_ $array): ?ArrayItem
    {
        $item = count($array->items) === 1 ? $array->items[0] : null;

        return $item !== null && $item->key === null && ! $item->unpack ? $item : null;
    }

    /**
     * The last item writing a key in an array literal, read through a spread of a literal by its string keys, beside
     * each spread after it that may write the key too.
     *
     * @param  Closure(Expr): ?string  $namedKey
     * @return array{ArrayItem|null, list<ArrayItem>}
     */
    private static function lastWrite(Array_ $array, string $key, Closure $namedKey): array
    {
        [$item, $after] = [null, []];

        foreach ($array->items as $at) {
            if ($at->unpack && $at->value instanceof Array_) {
                // A spread appends each item PHP stores under an int key, so only its string keys write over an item.
                $spreadKey = static function (Expr $expr) use ($namedKey): ?string {
                    $name = $namedKey($expr);

                    return $name === null || PhpArrayKey::storedInt($name) !== null ? null : $name;
                };
                [$inner, $innerAfter] = self::lastWrite($at->value, $key, $spreadKey);
                [$item, $after] = $inner === null ? [$item, [...$after, ...$innerAfter]] : [$inner, $innerAfter];
            } elseif ($at->unpack) {
                $after[] = $at;
            } elseif ($at->key !== null && $namedKey($at->key) === $key) {
                [$item, $after] = [$at, []];
            }
        }

        return [$item, $after];
    }

    /**
     * Whether no rule can leave a value untyped: a scalar, `true`, `false` or `null`, or an array literal of them.
     */
    private static function typesAlways(Expr $value): bool
    {
        return match (true) {
            $value instanceof Scalar => true,
            $value instanceof ConstFetch => in_array($value->name->toLowerString(), ['true', 'false', 'null'], true),
            $value instanceof Array_ => array_all($value->items, static fn (ArrayItem $item): bool => ! $item->unpack
                && ($item->key === null || self::typesAlways($item->key)) && self::typesAlways($item->value)),
            default => false,
        };
    }

    /** How the warning words what a type made only of `null` and/or `never[]` publishes; null for any other type. */
    private static function placeholder(string $type): ?string
    {
        $arms = array_unique(TsTypeString::splitTopLevelUnion(VisibleGaps::aside($type)[0]));

        return array_diff($arms, ['null', 'never[]']) === []
            ? self::PLACEHOLDERS[implode('|', array_intersect(['null', 'never[]'], $arms))] ?? null
            : null;
    }

    /**
     * Record each arm left out under the site that dropped it, with the path $parts gives a part a join left out.
     *
     * @template TLeft of LeftOutArm|LeftOutPart
     *
     * @param  list<TLeft>  $left
     * @param  list<TypePath|null>  $parts
     * @return list<TLeft> the pairs
     */
    private static function recordedPairs(array $left, AnalysisScope $scope, bool $besideTyped = false, array $parts = []): array
    {
        foreach ($left as $index => [$arm, $site]) {
            self::record($arm, $scope, $site, $besideTyped, $parts[$index] ?? null);
        }

        return $left;
    }

    /**
     * The path each part a join left out holds, before innermost() reads it down; null for a whole arm a union left
     * out.
     *
     * @param  list<LeftOutArm|LeftOutPart>  $left
     * @return list<TypePath|null>
     */
    private static function parts(array $left): array
    {
        return array_map(static fn (array $pair): ?array => $pair[2] ?? null, $left);
    }

    /**
     * Add a drop at a node to the audit under the site that dropped it, while recording.
     */
    private static function audit(Node $at, AnalysisScope $scope, string $site): void
    {
        if (self::$arms === null) {
            return;
        }

        self::$arms[] = [
            'subject' => $scope->subjectReflection->getName(),
            'line' => $at->getStartLine(),
            'expression' => self::printed($at),
            'site' => $site,
        ];
    }

    /**
     * A node as the audit records it: an expression as PHP prints it, any other node by its kind.
     */
    private static function printed(Node $at): string
    {
        return $at instanceof Expr ? new Standard()->prettyPrintExpr($at) : $at->getType();
    }

    /**
     * A node as a warning names it: as printed(), each walk alias read as the variable it stands for, so the walk's own
     * read of a value and the source's read of it warn alike.
     */
    private static function spelled(Node $at): string
    {
        $printed = self::printed($at);

        // Only an alias, or a string holding `$@`, prints `$@`, so the copy is made only then.
        return $at instanceof Expr && str_contains($printed, '$@') ? self::printed(self::unaliased($at)) : $printed;
    }

    /**
     * A copy of an expression with each walk alias it reads renamed to the variable it stands for.
     */
    private static function unaliased(Expr $at): Expr
    {
        [$copy] = new NodeTraverser(new CloningVisitor, new class extends NodeVisitorAbstract
        {
            /**
             * Rename a walk alias the copy holds to its variable.
             */
            public function enterNode(Node $node): null
            {
                if ($node instanceof Variable && is_string($node->name) && AnalysisScope::isWalkAlias($node)) {
                    $node->name = AnalysisScope::walkedName($node->name);
                }

                return null;
            }
        })->traverse([$at]);

        return $copy instanceof Expr ? $copy : $at;
    }

    /**
     * Record each declined write, and the drop each is, worded as declined() words it.
     *
     * @param  list<LeftOutWrite>  $writes
     * @return list<Drop>
     */
    private static function declinedDrops(array $writes, AnalysisScope $scope): array
    {
        $drops = [];

        foreach ($writes as $write) {
            self::record($write['value'], $scope, 'binding-join');
            $message = isset($write['readAs'])
                ? self::readAsMessage($write['value'], ...$write['readAs'])
                : self::leftOutMessage($write['value']);
            $drops[] = [$write['value'], 'binding-join', [[$message, null]]];
        }

        return $drops;
    }

    /**
     * Raise each drop's warnings and hand the union back as it is; in the gap mode, a union that is no `unknown` takes
     * a gap arm per drop instead, and each warning is held by that gap's id, to rise where the gap is stripped. A gap
     * a typed union stands beside is noted as one.
     *
     * @param  ValueExpressionResult  $union
     * @param  list<Drop>  $drops
     * @return ValueExpressionResult
     */
    private static function emitted(array $union, array $drops, AnalysisScope $scope, bool $besideTyped = false): array
    {
        $subject = $scope->subjectReflection->getName();

        if ($drops === [] || $union['type'] === 'unknown' || ! resolve(AnalysisMemo::class)->showsGaps()) {
            foreach ($drops as [, , $warnings]) {
                foreach ($warnings as $warning) {
                    [$message, $arm] = $warning;
                    $onceKey = $warning[2] ?? null;
                    self::warn($subject, $message, $arm, $onceKey, self::logged($subject, $message, $arm, $onceKey, null));
                }
            }

            return $union;
        }

        $type = $union['type'];

        foreach ($drops as $drop) {
            $id = self::gap($scope, $drop[3] ?? $drop[1], $drop[0], $union['type']);
            $type = VisibleGaps::withArm($type, $id);

            if ($besideTyped) {
                self::$besideTyped[$id] = true;
            }

            foreach ($drop[2] as $warning) {
                [$message, $arm] = $warning;
                $onceKey = $warning[2] ?? null;
                self::hold($id, $message, $arm, $subject, $onceKey, self::logged($subject, $message, $arm, $onceKey, $id));
            }
        }

        return [...$union, 'type' => $type];
    }

    /**
     * The warning that a dropped arm left a value only a placeholder, which claims it is always null or always empty;
     * with a key, the arm is what the value at the node holds under it, and an arm left out for paths inside it names
     * them.
     *
     * @param  list<TypePath>  $paths
     */
    private static function placeholderMessage(Node $arm, string $placeholder, ?string $key = null, array $paths = []): string
    {
        $dropped = $key === null
            ? sprintf('The value on line %d publishes %s, because `%s`', $arm->getStartLine(), $placeholder, self::spelled($arm))
            : sprintf(
                'Key `%s` publishes %s, because what `%s` on line %d holds there',
                $key, $placeholder, self::spelled($arm), $arm->getStartLine(),
            );
        $named = self::named($paths);
        $untyped = $named === null
            ? ' could not be typed and was left out of its union'
            : sprintf(', whose %s could not be typed, was left out of its union', $named);

        return $dropped.$untyped.'. Give what it reads a return type or a `@return` docblock.';
    }

    /**
     * The warning that a join left out an arm beside typed ones, so the published type may not admit every value; an
     * arm left out for paths inside it names them.
     *
     * @param  list<TypePath>  $paths
     */
    private static function leftOutMessage(Expr $arm, array $paths = []): string
    {
        $named = self::named($paths);

        return sprintf(
            'The value on line %d leaves out `%s`, %s, so its published type may not admit every value it sends. Give '
            .'what it reads a return type or a `@return` docblock.',
            $arm->getStartLine(),
            self::spelled($arm),
            $named === null ? 'which could not be typed' : 'whose '.$named.' could not be typed',
        );
    }

    /**
     * The drop a part a join left out of a key is: a gap of its own per key, and one warning naming the paths $named
     * holds for its value, else its own path, as a placeholder where the key's value is one.
     *
     * @param  LeftOutPart  $part
     * @param  array<string, list<TypePath>>  $named  the paths each value's warning names, by its once-key
     * @return Drop
     */
    private static function keyDrop(array $part, string $key, string $subject, array $named, ?string $placeholder): array
    {
        $onceKey = self::partOnceKey($subject, $part);
        $paths = $named[$onceKey] ?? [$part[2]];
        $message = $placeholder === null
            ? self::leftOutMessage($part[0], $paths)
            : self::placeholderMessage($part[0], $placeholder, paths: $paths);

        return [$part[0], $part[1], [[$message, $placeholder === null ? null : $part[0], $onceKey]], $part[1]."\0".$key];
    }

    /**
     * The key a part a join left out warns once under: its subject, its site and the place of its value.
     *
     * @param  LeftOutPart  $part
     */
    private static function partOnceKey(string $subject, array $part): string
    {
        return implode("\0", [$subject, $part[1], self::place($part[0])]);
    }

    /**
     * The paths inside a value a warning names, each once and in order, as "`a`, `b` and `c`"; null where none is
     * named, or one is the whole value.
     *
     * @param  list<TypePath>  $paths
     */
    private static function named(array $paths): ?string
    {
        if ($paths === [] || in_array([], $paths, true)) {
            return null;
        }

        $printed = array_values(array_unique(array_map(
            static fn (array $path): string => '`'.ShadowedArms::printed($path).'`',
            $paths,
        )));
        $last = array_pop($printed);

        return $printed === [] ? $last : implode(', ', $printed).' and '.$last;
    }

    /**
     * The warning that a join left out the value at a node beside typed ones, under the key it names, if any.
     */
    private static function leftBesideMessage(Node $at, ?string $key): string
    {
        $left = $key === null
            ? sprintf('The value on line %d leaves out `%s`', $at->getStartLine(), self::spelled($at))
            : sprintf('Key `%s` leaves out what `%s` on line %d holds there', $key, self::spelled($at), $at->getStartLine());

        return $left.', which could not be typed beside the typed values it joins, so its published type may not admit '
            .'every value it sends. Give what it reads a return type or a `@return` docblock.';
    }

    /**
     * The warning that a receiver's join left out an object whose class could not be named.
     */
    private static function unnamedObjectMessage(Expr $arm): string
    {
        return sprintf(
            'The value on line %d leaves out `%s`, an object whose class could not be named, so its published type '
            .'may not admit every value it sends. Give what it reads a return type or a `@return` docblock naming a class.',
            $arm->getStartLine(),
            self::spelled($arm),
        );
    }

    /**
     * The warning that a member read left out a write `$this` reads as a class that does not declare the member, or
     * cannot type it.
     */
    private static function readAsMessage(Expr $value, string $class, string $member, bool $declared): string
    {
        return sprintf(
            'The value on line %d leaves out `%s`, read as `%s`, %s, so its published type may not admit every '
            .'value it sends. %s',
            $value->getStartLine(),
            self::spelled($value),
            $class,
            $declared ? "whose `{$member}` could not be typed" : "which does not declare `{$member}`",
            $declared
                ? 'Type it, or give the local a `@var` naming a class that types it.'
                : 'Give the local a `@var` naming a class that declares it.',
        );
    }

    /**
     * Where a node stands, its file and span, which a file parsed again keeps; a node built by hand has none, so it
     * stands for itself.
     */
    private static function place(Node $at): string
    {
        if ($at->getStartFilePos() >= 0) {
            $file = $at->getAttribute(AstParser::SOURCE_FILE);

            return (is_string($file) ? $file : '')."\0".$at->getStartFilePos()."\0".$at->getEndFilePos();
        }

        self::$unplaced ??= new WeakMap;

        return '#'.(self::$unplaced[$at] ??= ++self::$lastUnplaced);
    }

    /**
     * Raise the warnings a gap holds, once, as warn() raises one.
     */
    private static function raise(int $id): void
    {
        $warnings = self::$gapWarnings[$id] ?? [];
        unset(self::$gapWarnings[$id]);

        foreach ($warnings as $warning) {
            self::raised($warning);
        }
    }

    /**
     * Raise a warning a gap held, logged as raised, so an answer reused in place of the read that raised it raises it
     * again even where a merge filled the gap after.
     *
     * @param  GapWarning  $warning
     */
    private static function raised(array $warning): void
    {
        ['subject' => $subject, 'message' => $message, 'arm' => $arm, 'onceKey' => $onceKey] = $warning;
        self::warn($subject, $message, $arm, $onceKey, self::logged($subject, $message, $arm, $onceKey, null));
    }

    /**
     * Let go of warnings a read held that no longer stand: each withdrawn from the log, and a gap's held once fewer.
     *
     * @param  list<HeldWarning>  $held
     */
    private static function settle(array $held): void
    {
        foreach ($held as $warning) {
            if (isset($warning['log'])) {
                self::$emitted[$warning['log']] = null;
            }

            $id = $warning['gap'] ?? null;
            $key = $warning['subject']."\0".$warning['message'];

            if ($id === null || ! isset(self::$gapWarnings[$id][$key])) {
                continue;
            }

            // The same gap held by a read that stands still raises it.
            if (--self::$gapWarnings[$id][$key]['holds'] === 0) {
                unset(self::$gapWarnings[$id][$key]);
            }
        }
    }

    /**
     * Hold a warning for the innermost replaceable() read under way that holds its kind (holder()); false where none
     * is.
     *
     * @param  HeldWarning  $warning
     */
    private static function holdInRead(array $warning): bool
    {
        $holder = self::holder(isset($warning['gap']));

        if ($holder === null) {
            return false;
        }

        self::$held[$holder][] = $warning;

        return true;
    }

    /**
     * The frame of $held a warning waits in: the innermost, past each a seal unit opened unless the warning is a gap's,
     * as a unit raises the rest where the unsealed read does; null where none is under way.
     */
    private static function holder(bool $gap): ?int
    {
        $at = array_key_last(self::$held);

        while ($at !== null && ! $gap && isset(self::$unitFrames[$at])) {
            $at = $at === 0 ? null : $at - 1;
        }

        return $at;
    }

    /**
     * Hold a warning for the innermost replaceable() read under way, with the arm whose placeholder it names and its
     * place in the log, or add it to the run's warnings, once per once-key where it has one: a read that does not stand
     * spends no key.
     */
    private static function warn(
        string $subject,
        string $message,
        ?Expr $placeholderArm = null,
        ?string $onceKey = null,
        ?int $log = null,
    ): void {
        $warning = ['subject' => $subject, 'message' => $message];
        $warning = $onceKey === null ? $warning : [...$warning, 'onceKey' => $onceKey];
        $warning = $placeholderArm === null ? $warning : [...$warning, 'arm' => $placeholderArm];

        if (! self::holdInRead($log === null ? $warning : [...$warning, 'log' => $log])) {
            AnalysisWarnings::addOnce($subject, $message, $onceKey);
        }
    }

    /**
     * Log a warning a drop raises or holds, the gap that holds it if any, giving the place a read that withdraws it
     * clears.
     */
    private static function logged(string $subject, string $message, ?Expr $arm, ?string $onceKey, ?int $gap): int
    {
        $log = count(self::$emitted);
        self::$emitted[$log] = ['subject' => $subject, 'message' => $message, 'arm' => $arm, 'onceKey' => $onceKey, 'gap' => $gap];

        return $log;
    }
}
