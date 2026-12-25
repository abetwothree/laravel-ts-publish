<?php

declare(strict_types=1);

namespace AbeTwoThree\LaravelTsPublish\Ast\Analysis;

use Closure;

/**
 * Counts of the spread items an analysis did not read whole, though PHP writes every key they hold, an earlier one's
 * included: at any depth, and at the level being read, where alone one can hide a key. Those marked HELD count apart.
 * A caller compares two readings, so AnalysisMemo replays a reused answer's own counts, whatever the run read first.
 *
 * @phpstan-type UnreadCounts = array{all: int, below: int, held: int}
 *
 * @internal
 */
final class UnreadSpreads
{
    /** The attribute of a spread whose keys the walk that lands its literal holds already, so none goes unread. */
    public const string HELD = 'spreadKeysHeld';

    private static int $count = 0;

    /** How many of them stand below a key of the level being read. */
    private static int $below = 0;

    /** How many spread items marked HELD it has met, none of which counts as unread. */
    private static int $held = 0;

    /** How many unread spread items this process has met at any depth; a caller compares two readings. */
    public static function count(): int
    {
        return self::$count;
    }

    /** How many of them a reader met at its own level, where one may hold any key; a caller compares two readings. */
    public static function atLevel(): int
    {
        return self::$count - self::$below;
    }

    /** How many spreads of a local into itself a walk held the keys of; a caller compares two readings. */
    public static function held(): int
    {
        return self::$held;
    }

    /**
     * Every count, for since() and rollBackTo().
     *
     * @return UnreadCounts
     */
    public static function mark(): array
    {
        return ['all' => self::$count, 'below' => self::$below, 'held' => self::$held];
    }

    /**
     * What each count met since a mark.
     *
     * @param  UnreadCounts  $mark
     * @return UnreadCounts
     */
    public static function since(array $mark): array
    {
        return [
            'all' => self::$count - $mark['all'],
            'below' => self::$below - $mark['below'],
            'held' => self::$held - $mark['held'],
        ];
    }

    /** Count one spread item no arm read whole. */
    public static function record(): void
    {
        self::$count++;
    }

    /** Count one spread item marked HELD. */
    public static function recordHeld(): void
    {
        self::$held++;
    }

    /**
     * Run a read of a key's value, whose unread spreads hide no key beside that key.
     *
     * @template TRead
     *
     * @param  Closure(): TRead  $read
     * @return TRead
     */
    public static function belowKey(Closure $read): mixed
    {
        $above = self::atLevel();

        try {
            return $read();
        } finally {
            self::$below = self::$count - $above;
        }
    }

    /**
     * Run a read of a value, whose type tells no spread below a key of it from one at its own level, as `$a['k']` reads
     * the value of a key: each it leaves unread counts at the level that takes the value.
     *
     * @template TRead
     *
     * @param  Closure(): TRead  $read
     * @return TRead
     */
    public static function inValue(Closure $read): mixed
    {
        $below = self::$below;

        try {
            return $read();
        } finally {
            self::$below = $below;
        }
    }

    /**
     * Count the spread items a reused answer met when it was first computed, as computing it again would.
     *
     * @param  UnreadCounts  $met
     */
    public static function replay(array $met): void
    {
        self::$count += $met['all'];
        self::$below += $met['below'];
        self::$held += $met['held'];
    }

    /**
     * Put each count back to what mark() gave, as whoever takes back the read that met them does.
     *
     * @param  UnreadCounts  $mark
     */
    public static function rollBackTo(array $mark): void
    {
        self::$count = $mark['all'];
        self::$below = $mark['below'];
        self::$held = $mark['held'];
    }
}
