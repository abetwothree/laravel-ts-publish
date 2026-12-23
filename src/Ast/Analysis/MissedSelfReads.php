<?php

declare(strict_types=1);

namespace AbeTwoThree\LaravelTsPublish\Ast\Analysis;

/**
 * Each value written to a variable that reads the variable where the walk could not spell its keys, which a page
 * declines. A journal, so a read taken back leaves none behind, and one by reader, as an analyzer a walk opens for
 * another body misses reads of its own.
 *
 * @internal
 */
final class MissedSelfReads
{
    /** @var list<int> the object id of the analyzer that missed each read, in order */
    private static array $readers = [];

    /** Where the journal stands, for since() and rollBackTo(). */
    public static function mark(): int
    {
        return count(self::$readers);
    }

    /** Note one read this analyzer missed. */
    public static function record(object $reader): void
    {
        self::$readers[] = spl_object_id($reader);
    }

    /** Whether this analyzer missed a read since mark() gave $mark. */
    public static function since(int $mark, object $reader): bool
    {
        return in_array(spl_object_id($reader), array_slice(self::$readers, $mark), true);
    }

    /** Forget each read missed since mark() gave $mark, as whoever takes back the read that missed them does. */
    public static function rollBackTo(int $mark): void
    {
        array_splice(self::$readers, $mark);
    }
}
