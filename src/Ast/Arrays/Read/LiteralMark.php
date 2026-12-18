<?php

declare(strict_types=1);

namespace AbeTwoThree\LaravelTsPublish\Ast\Arrays\Read;

use AbeTwoThree\LaravelTsPublish\Ast\Analysis\MethodAnalysis;
use AbeTwoThree\LaravelTsPublish\Ast\Contracts\ExpressionHandler;

/**
 * The mark an array literal's items give it, item by item in order (C10, C11): complete where every key is spelled and
 * every item complete, and carrying each item's seals where no other item may write over the keys it claims.
 *
 * PHP lets a later item write over an earlier one's key; a resource's merge() is laid where it stands but keeps the
 * keys before it and wins over the keys after it, as its filter() unions them.
 *
 * @phpstan-import-type ValueExpressionResult from ExpressionHandler
 * @phpstan-import-type SealIds from KeyMarks
 *
 * @internal
 */
final class LiteralMark
{
    /** Whether every key so far is spelled and every item complete. */
    private bool $complete = true;

    /** Whether a merge whose keys were not all read came before, which may win over any key after it. */
    private bool $mergedUnread = false;

    /** @var SealIds the seals of each item under a spelled key */
    private array $keyed = [];

    /** @var SealIds the seals of each spread or merge since the last item that may write a key no name spells */
    private array $spread = [];

    /**
     * An item under a key: one the literal spells carries its value's seals; any other may write any key before it.
     *
     * @param  ValueExpressionResult|MethodAnalysis  $value
     */
    public function keyed(bool $spelled, array|MethodAnalysis $value): void
    {
        if (! $spelled) {
            $this->writesAnyKey();

            return;
        }

        $this->complete = $this->complete && KeyMarks::complete($value);

        if (! $this->mergedUnread) {
            array_push($this->keyed, ...KeyMarks::seals($value));
        }
    }

    /**
     * A spread: its seals stand while every later item is keyed or complete; one not complete may write any key before
     * it. Null for one no read reached.
     *
     * @param  ValueExpressionResult|MethodAnalysis|null  $read
     */
    public function spread(array|MethodAnalysis|null $read): void
    {
        if ($read === null || ! KeyMarks::complete($read)) {
            $this->writesAnyKey();
        }

        if ($read !== null && ! $this->mergedUnread) {
            array_push($this->spread, ...KeyMarks::seals($read));
        }
    }

    /**
     * A merge() laid where it stands: one not complete blocks the spreads before it, as the T3 ruling counts it a
     * spread, and may win over any key after it. Null for one no read reached.
     *
     * @param  ValueExpressionResult|MethodAnalysis|null  $read
     */
    public function merged(array|MethodAnalysis|null $read): void
    {
        if ($read === null || ! KeyMarks::complete($read)) {
            $this->unread();
            $this->mergedUnread = true;
        }

        if ($read !== null && ! $this->mergedUnread) {
            array_push($this->spread, ...KeyMarks::seals($read));
        }
    }

    /**
     * An item with no key: it appends past every key, so it writes over none, but no spread before it carries (§5.4).
     */
    public function unread(): void
    {
        $this->complete = false;
        $this->spread = [];
    }

    /**
     * An item that may write any key: a computed, constant or signature key, or a spread not read whole.
     */
    public function writesAnyKey(): void
    {
        $this->unread();
        $this->keyed = [];
    }

    /**
     * Stamp the literal's analysis, once its rows are final.
     */
    public function stamp(MethodAnalysis $analysis): void
    {
        KeyMarks::onAnalysis($analysis, $this->complete, [...$this->keyed, ...$this->spread]);
    }
}
