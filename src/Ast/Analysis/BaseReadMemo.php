<?php

declare(strict_types=1);

namespace AbeTwoThree\LaravelTsPublish\Ast\Analysis;

use AbeTwoThree\LaravelTsPublish\Ast\Arrays\Read\KeyMarks;
use AbeTwoThree\LaravelTsPublish\Cache\DependencyRecorder;
use AbeTwoThree\LaravelTsPublish\Cache\PublishedModelRegistry;
use AbeTwoThree\LaravelTsPublish\Cache\PublishedResourceRegistry;
use AbeTwoThree\LaravelTsPublish\Collectors\PublishedEnums;
use AbeTwoThree\LaravelTsPublish\Support\AnalysisWarnings;
use Closure;
use PhpParser\Node;

/**
 * Remembers what one base read under way read of each branched base and each local's writes, so a chain of locals
 * whose writes read earlier ones reads each once, not once for each path through the chain.
 *
 * A session lasts one outermost remembered read; a call out of the base-read recursion into the host's readers is a
 * barrier, and a remembered read inside one opens a session of its own, as only between barriers do the scope's tables,
 * the guards, the open unit and the read modes stand still. An answer is reused while each local whose read it asked
 * about is under way as it was then, and only where its read left nothing behind but dependencies and the ids it
 * registered, which a reuse records again, the ids as fresh ones.
 *
 * A helper's body is read behind a barrier, afresh at each call, so a chain of helpers that each read the one before
 * twice still doubles: an outermost session computes at most BUDGET reads where a join may be read, past which each
 * refuses its join, and its unit reads again with joins refused, as develop reads it.
 *
 * @phpstan-import-type SealIds from SealLedger
 * @phpstan-import-type SealStats from SealLedger
 *
 * @phpstan-type Asked array<string, bool>
 * @phpstan-type Asking array{asked: Asked, mixed: bool}
 * @phpstan-type Versions array{int, int, int}
 * @phpstan-type Effects array{int, int, int, int, int, int, int, int, int, int, SealStats}
 * @phpstan-type Entry array{
 *     nodes: list<Node>,
 *     asked: Asked,
 *     value: MethodAnalysis|bool|null,
 *     ids: SealIds,
 *     sealable: bool,
 *     paths: list<string>,
 *     recording: bool,
 *     versions: Versions,
 * }
 *
 * @internal
 */
final class BaseReadMemo
{
    /**
     * The reads an outermost session may compute where a join may be read: over twice what a 30-link chain of locals
     * takes (421 at most), and few enough that helpers whose reads double with each call stop within about 0.3 s.
     */
    public const int BUDGET = 1024;

    /** @var list<bool> each level, innermost last: true for a session, false for a barrier */
    private array $levels = [];

    /** @var array<int, array<string, list<Entry>>> each session's answers by key, by its level */
    private array $entries = [];

    /** @var array<int, list<Asking>> what each answer being computed in a session asked, innermost last, by its level */
    private array $asking = [];

    /** How many reads the outermost session under way computed, those of the sessions behind its barriers included. */
    private int $computes = 0;

    /**
     * Run a call out of the base-read recursion apart from the session under way.
     *
     * @template T
     *
     * @param  Closure(): T  $read
     * @return T
     */
    public function barrier(Closure $read): mixed
    {
        if ($this->levels === [] || ! $this->levels[array_key_last($this->levels)]) {
            return $read();
        }

        $this->levels[] = false;

        try {
            return $read();
        } finally {
            array_pop($this->levels);
        }
    }

    /**
     * Note that a read asked whether a local is under way, so each answer it is part of is reused only while it is.
     */
    public function asked(string $name, bool $underWay): void
    {
        $this->askedAll([$name => $underWay]);
    }

    /**
     * A remembered answer of a read in the session under way, else a fresh one, stored where its read left nothing
     * behind a reuse would not record again; a reused analysis is a copy carrying fresh ids. Where no session is under
     * way, or a barrier is innermost, a fresh one read in a session of its own. Past the budget, where a join may be
     * read, $declined after refusing the join.
     *
     * @template T of MethodAnalysis|bool|null
     *
     * @param  string  $key  what is read of the nodes, which whether a join may be read completes
     * @param  list<Node>  $nodes  the nodes the answer reads, held so that no other node takes their ids
     * @param  array<string, true>  $readingLocals  the locals whose read is under way
     * @param  Closure(): T  $compute
     * @param  T  $declined  the answer of a read that refuses its join
     * @return T
     */
    public function remembered(string $key, array $nodes, array $readingLocals, Closure $compute, mixed $declined): mixed
    {
        $level = array_key_last($this->levels);

        if ($level !== null && $this->levels[$level]) {
            $key .= match (true) {
                SealLedger::joining() => '+',
                SealLedger::mergesJoinless() => '*',
                default => '-',
            };

            foreach ($this->entries[$level][$key] ?? [] as $entry) {
                $reused = $entry['nodes'] === $nodes && self::holds($entry, $readingLocals) ? self::reused($entry) : null;

                if ($reused !== null) {
                    $this->askedAll($entry['asked']);

                    /** @var T */
                    return $reused[0];
                }
            }
        }

        if ($level === null) {
            $this->computes = 0;
        }

        if (++$this->computes > self::BUDGET && SealLedger::joining()) {
            SealLedger::refuse();

            return $declined;
        }

        if ($level === null || ! $this->levels[$level]) {
            $this->levels[] = true;

            try {
                return $compute();
            } finally {
                array_pop($this->levels);
                unset($this->entries[count($this->levels)], $this->asking[count($this->levels)]);
            }
        }

        return $this->computed($level, $key, $nodes, $compute);
    }

    /**
     * Whether an entry may be reused: each local its read asked about is under way as it was, nothing published since
     * could change what it read, and it recorded its dependencies where they are recorded now.
     *
     * @param  Entry  $entry
     * @param  array<string, true>  $readingLocals
     */
    private static function holds(array $entry, array $readingLocals): bool
    {
        // An answer read while dependencies went unrecorded has none to record again in a recording run.
        if ($entry['versions'] !== self::versions() || (! $entry['recording'] && DependencyRecorder::isRecording())) {
            return false;
        }

        foreach ($entry['asked'] as $name => $underWay) {
            if (isset($readingLocals[$name]) !== $underWay) {
                return false;
            }
        }

        return true;
    }

    /**
     * An entry's value as a reuse gives it, with its dependencies and sealable note recorded again and the ids its read
     * registered carried afresh (KeyMarks::rereadInto()); null where an id is due and no unit is open.
     *
     * @param  Entry  $entry
     * @return array{MethodAnalysis|bool|null}|null
     */
    private static function reused(array $entry): ?array
    {
        $value = $entry['value'];

        if ($value instanceof MethodAnalysis) {
            $copy = clone $value;

            if (! KeyMarks::rereadInto($value, $copy, $entry['ids'])) {
                return null;
            }

            $value = $copy;
        }

        foreach ($entry['paths'] as $path) {
            DependencyRecorder::record($path);
        }

        if ($entry['sealable']) {
            SealLedger::noteSealable();
        }

        return [$value];
    }

    /**
     * What a read can leave behind that a reuse would not record again: drops, warnings, gaps, unread spreads,
     * refusals, and every count a unit keeps but those of its ids and of the work it did.
     *
     * @return Effects
     */
    private static function effects(): array
    {
        $stats = SealLedger::stats();
        $stats['minted'] = 0;
        $stats['registered'] = 0;
        // Nothing reads these back, and a link that opens a unit adds to them at each read, so none would be stored.
        $stats['passes'] = [];
        $stats['recomputed'] = [];

        return [
            DroppedUnionArms::dropped(),
            DroppedUnionArms::droppedAlone(),
            DroppedUnionArms::droppedOutsideJoins(),
            DroppedUnionArms::droppedUncovered(),
            DroppedUnionArms::warningMark(),
            DroppedUnionArms::auditMark(),
            DroppedUnionArms::gapMark(),
            AnalysisWarnings::mark(),
            UnreadSpreads::count(),
            SealLedger::refusals(),
            $stats,
        ];
    }

    /**
     * The versions of what a read may find published, which an answer is reused only while they stand.
     *
     * @return Versions
     */
    private static function versions(): array
    {
        return [PublishedResourceRegistry::version(), PublishedModelRegistry::version(), PublishedEnums::version()];
    }

    /**
     * Compute an answer in a frame that collects what its read asks, and store it where that read left nothing behind
     * a reuse would not record again and asked after no local twice with two answers.
     *
     * @template T of MethodAnalysis|bool|null
     *
     * @param  list<Node>  $nodes
     * @param  Closure(): T  $compute
     * @return T
     */
    private function computed(int $level, string $key, array $nodes, Closure $compute): mixed
    {
        $effects = self::effects();
        $sealMark = SealLedger::mark();
        $sealables = SealLedger::sealables();
        $pathMark = DependencyRecorder::mark();
        $recording = DependencyRecorder::isRecording();
        $this->asking[$level][] = ['asked' => [], 'mixed' => false];

        try {
            $value = $compute();
        } finally {
            $asking = $this->asking[$level] ?? [];
            $frame = array_pop($asking) ?? ['asked' => [], 'mixed' => false];
            $this->asking[$level] = $asking;
            $this->askedAll($frame['asked'], $frame['mixed']);
        }

        $ids = SealLedger::since($sealMark);

        if ($frame['mixed'] || self::effects() !== $effects || (! $value instanceof MethodAnalysis && $ids !== [])) {
            return $value;
        }

        $stored = $value;

        // The caller may write to what it is given, so the entry keeps a copy of its own.
        if ($value instanceof MethodAnalysis) {
            $stored = clone $value;
            KeyMarks::copied($value, $stored);
        }

        $this->entries[$level][$key][] = [
            'nodes' => $nodes,
            'asked' => $frame['asked'],
            'value' => $stored,
            'ids' => $ids,
            'sealable' => SealLedger::sealables() !== $sealables,
            'paths' => $recording ? array_values(array_unique(DependencyRecorder::since($pathMark))) : [],
            'recording' => $recording,
            'versions' => self::versions(),
        ];

        return $value;
    }

    /**
     * Hand what a read asked to the answer being computed around it in every session, as one inside a barrier asks
     * for the answer whose read crossed it too; an answer that asked after one local twice with two answers, which one
     * entry cannot hold, is never stored.
     *
     * @param  Asked  $asked
     * @param  bool  $mixed  whether the read asked after one local twice with two answers
     */
    private function askedAll(array $asked, bool $mixed = false): void
    {
        if ($asked === [] && ! $mixed) {
            return;
        }

        foreach ($this->asking as $at => $frames) {
            $innermost = array_key_last($frames);

            if ($innermost === null) {
                continue;
            }

            $frame = $frames[$innermost];
            $frame['mixed'] = $frame['mixed'] || $mixed || array_any(
                array_keys(array_intersect_key($asked, $frame['asked'])),
                static fn (string $name): bool => $asked[$name] !== $frame['asked'][$name],
            );
            $frame['asked'] += $asked;
            $frames[$innermost] = $frame;
            $this->asking[$at] = $frames;
        }
    }
}
