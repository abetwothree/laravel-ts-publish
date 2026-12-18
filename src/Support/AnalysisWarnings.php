<?php

declare(strict_types=1);

namespace AbeTwoThree\LaravelTsPublish\Support;

use Closure;

/**
 * Per-run analysis warnings, printed by ts:publish after the summary. Static like DependencyRecorder.
 *
 * A read unit that reads again as develop does rolls back what its attempt raised (rollBackTo()), but keeps what a
 * cache outside the memo raised (durable()), as that cache raises nothing on the hit the re-read makes.
 *
 * @phpstan-type AnalysisWarning = array{subject: string, message: string}
 */
final class AnalysisWarnings
{
    /** @var list<AnalysisWarning> */
    protected static array $warnings = [];

    /** @var array<string, int> each once-key a warning was added under this run, to that warning's place */
    private static array $onceKeys = [];

    /** @var array<int, true> the place of each warning a rollback keeps */
    private static array $durable = [];

    /** How many durable() reads are under way. */
    private static int $durables = 0;

    /**
     * Record a warning for one subject (e.g. a `Controller@method` action).
     */
    public static function add(string $subject, string $message): void
    {
        self::$warnings[] = ['subject' => $subject, 'message' => $message];

        if (self::$durables > 0) {
            self::$durable[count(self::$warnings) - 1] = true;
        }
    }

    /**
     * Record a warning unless this run already holds the same one, for a check that can run more than once per run:
     * with a once-key, unless a warning was added under that key, else unless one with the same text was.
     */
    public static function addOnce(string $subject, string $message, ?string $onceKey = null): void
    {
        $at = $onceKey !== null
            ? self::$onceKeys[$onceKey] ?? false
            : array_search(['subject' => $subject, 'message' => $message], self::$warnings, true);

        if ($at === false) {
            self::add($subject, $message);

            if ($onceKey !== null) {
                self::$onceKeys[$onceKey] = count(self::$warnings) - 1;
            }

            return;
        }

        // A cache raises it only once, so it must stand where the read that raised it first is rolled back.
        if (self::$durables > 0) {
            self::$durable[$at] = true;
        }
    }

    /**
     * Where the warnings stand, for rollBackTo() to return to.
     */
    public static function mark(): int
    {
        return count(self::$warnings);
    }

    /**
     * Drop each warning added since mark() gave $mark, freeing its once-key, except those durable() raised.
     */
    public static function rollBackTo(int $mark): void
    {
        if ($mark >= count(self::$warnings)) {
            return;
        }

        $warnings = array_slice(self::$warnings, 0, $mark);
        $durable = array_filter(self::$durable, static fn (int $at): bool => $at < $mark, ARRAY_FILTER_USE_KEY);
        $moved = [];

        foreach (array_slice(self::$warnings, $mark, null, true) as $at => $warning) {
            if (isset(self::$durable[$at])) {
                $moved[$at] = count($warnings);
                $durable[count($warnings)] = true;
                $warnings[] = $warning;
            }
        }

        foreach (self::$onceKeys as $onceKey => $at) {
            if ($at >= $mark && isset($moved[$at])) {
                self::$onceKeys[$onceKey] = $moved[$at];
            } elseif ($at >= $mark) {
                unset(self::$onceKeys[$onceKey]);
            }
        }

        self::$warnings = $warnings;
        self::$durable = $durable;
    }

    /**
     * The warning each durable one added since mark() gave $mark follows, null for one no other precedes, so
     * reorder() can put it back in place once the read that raised it is read again.
     *
     * @return list<AnalysisWarning|null>
     */
    public static function durableAnchors(int $mark): array
    {
        $anchors = [];
        $last = null;

        foreach (array_slice(self::$warnings, $mark, null, true) as $at => $warning) {
            if (isset(self::$durable[$at])) {
                $anchors[] = $last;

                continue;
            }

            $last = $warning;
        }

        return $anchors;
    }

    /**
     * Move each durable warning rollBackTo($mark) kept, which stand first after $mark, to follow its anchor where the
     * re-read raised that again, so a unit's fallback prints them in develop's order (M-A); others stay first.
     *
     * @param  list<AnalysisWarning|null>  $anchors  durableAnchors() before the rollback
     */
    public static function reorder(int $mark, array $anchors): void
    {
        $kept = count($anchors);
        $end = count(self::$warnings);

        if ($kept === 0 || $mark + $kept >= $end) {
            return;
        }

        $placed = [];
        $order = [];

        for ($at = $mark + $kept; $at < $end; $at++) {
            $order[] = $at;

            foreach ($anchors as $index => $anchor) {
                if (! isset($placed[$index]) && $anchor === self::$warnings[$at]) {
                    $placed[$index] = true;
                    $order[] = $mark + $index;
                }
            }
        }

        $first = array_map(static fn (int $index): int => $mark + $index, array_keys(array_diff_key($anchors, $placed)));
        $moved = array_flip([...$first, ...$order]);
        $warnings = array_slice(self::$warnings, 0, $mark);
        $durable = array_filter(self::$durable, static fn (int $at): bool => $at < $mark, ARRAY_FILTER_USE_KEY);

        foreach ([...$first, ...$order] as $at) {
            if (isset(self::$durable[$at])) {
                $durable[count($warnings)] = true;
            }

            $warnings[] = self::$warnings[$at];
        }

        foreach (self::$onceKeys as $onceKey => $at) {
            if ($at >= $mark) {
                self::$onceKeys[$onceKey] = $mark + $moved[$at];
            }
        }

        self::$warnings = $warnings;
        self::$durable = $durable;
    }

    /**
     * Run a read that raises warnings behind a cache other than AnalysisMemo, which a hit never raises again, so
     * rollBackTo() keeps each warning it raises or raises again (G2).
     *
     * @template T
     *
     * @param  Closure(): T  $raise
     * @return T
     */
    public static function durable(Closure $raise): mixed
    {
        self::$durables++;

        try {
            return $raise();
        } finally {
            self::$durables--;
        }
    }

    /**
     * All warnings recorded so far this run.
     *
     * @return list<AnalysisWarning>
     */
    public static function all(): array
    {
        return self::$warnings;
    }

    /**
     * Clear every recorded warning and the once-keys they were added under.
     */
    public static function reset(): void
    {
        self::$warnings = [];
        self::$onceKeys = [];
        self::$durable = [];
        self::$durables = 0;
    }
}
