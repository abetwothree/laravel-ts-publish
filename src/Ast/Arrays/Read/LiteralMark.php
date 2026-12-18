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
 * keys before it and wins over the keys after it, as its filter() unions them. That filter() lifts a merge() item a
 * spread holds too, though the spread's read shows its keys as the spread's own.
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

    /** Whether a merge before may hold any value under a key no name spells, so may win over a later merge's keys. */
    private bool $mergeBeats = false;

    /** @var list<string> what the merges before may hold under a key no name spells, only typed stores opening them */
    private array $mergeOpenTo = [];

    /** @var SealIds the seals of each item under a spelled key */
    private array $keyed = [];

    /** @var SealIds the seals of each spread or merge since the last item that may write a key no name spells */
    private array $spread = [];

    /** @var SealIds the merges' share of the spread seals, which a later merge sending only typed values keeps */
    private array $mergeSeals = [];

    /** @var SealIds every seal an item laid under a key the literal or a spread in it spells, never a merge() item */
    private array $plain = [];

    /** @var array<string, true> the keys the items so far spell */
    private array $names = [];

    /** Whether an item so far may write a key no name spells. */
    private bool $unnamed = false;

    /**
     * Start a literal's mark, where $liftsMerges says a resource's filter() lifts the merge() items its array holds.
     */
    public function __construct(private readonly bool $liftsMerges) {}

    /**
     * Whether a merge came before that may hold any value under a key no name spells, so no claim a later merge makes
     * may stand; one open only to typed stores or int keys leaves it standing, widened by mergedOpenTo().
     */
    public function followsUnreadMerge(): bool
    {
        return $this->mergeBeats;
    }

    /**
     * The types the merges before may send under any key a later merge names, typed stores their only openness.
     *
     * @return list<string>
     */
    public function mergedOpenTo(): array
    {
        return $this->mergeOpenTo;
    }

    /**
     * Whether a merge not read whole, open only to $openTo, keeps the claims of the merges before it: one sending only
     * typed values under a key it does not name can fill only a key they leave out, which the analyzer widens by those.
     *
     * @param  ValueExpressionResult|MethodAnalysis|null  $read
     * @param  list<string>|null  $openTo  as merged() takes it
     */
    public function keepsMergeClaimsPast(array|MethodAnalysis|null $read, ?array $openTo): bool
    {
        return $this->mergeSeals !== [] && $read !== null && $openTo !== null && ! KeyMarks::complete($read);
    }

    /**
     * An item under a key: one the literal spells carries its value's seals; any other may write any key before it.
     *
     * @param  ?string  $name  the key, or null where the literal does not spell it
     * @param  ValueExpressionResult|MethodAnalysis  $value
     */
    public function keyed(?string $name, array|MethodAnalysis $value): void
    {
        if ($name === null) {
            $this->writesAnyKey();

            return;
        }

        $this->names[$name] = true;
        $this->complete = $this->complete && KeyMarks::complete($value);

        if (! $this->mergedUnread) {
            array_push($this->keyed, ...KeyMarks::seals($value));
            array_push($this->plain, ...KeyMarks::seals($value));
        }
    }

    /**
     * A spread: its seals stand while every later item is keyed or complete; one not complete may write any key before
     * it. Where merges are lifted, a merge() item it holds loses to the keys before it and wins over those after it, so
     * only its plain seals stand past a key its read shows, and no later item's do. Null for one no read reached.
     *
     * @param  ValueExpressionResult|MethodAnalysis|null  $read
     */
    public function spread(array|MethodAnalysis|null $read): void
    {
        $this->unpacked($read, $this->liftsMerges);
    }

    /**
     * A spread of a model's attributes, which holds no merge() item. Null for one no read reached.
     *
     * @param  ValueExpressionResult|MethodAnalysis|null  $read
     */
    public function attributesSpread(array|MethodAnalysis|null $read): void
    {
        $this->unpacked($read, false);
    }

    /**
     * A merge() laid where it stands: one not complete blocks the spreads before it, as the T3 ruling counts it a
     * spread, and may win over any key after it; one open only to typed stores or int keys keeps the merges' seals
     * before it (keepsMergeClaimsPast()). As a spread's, its own seals stand unless a merge before it may hold any
     * value under a key it names. Null for one no read reached.
     *
     * @param  ValueExpressionResult|MethodAnalysis|null  $read
     * @param  list<string>|null  $openTo  the types it may hold under a key it does not name, [] for only int keys;
     *                                     null where it may hold any value
     */
    public function merged(array|MethodAnalysis|null $read, ?array $openTo = null): void
    {
        $complete = $read !== null && KeyMarks::complete($read);

        if ($read !== null && $openTo !== null && ! $complete) {
            $this->complete = false;
            $this->spread = $this->mergeSeals;
        } elseif (! $complete) {
            $this->dropsSpreads();
        }

        if ($read !== null && ! $this->mergeBeats) {
            $seals = KeyMarks::seals($read);
            array_push($this->spread, ...$seals);
            array_push($this->mergeSeals, ...$seals);
        }

        if ($complete) {
            return;
        }

        $this->mergedUnread = true;
        $this->mergeBeats = $this->mergeBeats || $openTo === null;
        $this->mergeOpenTo = array_values(array_unique([...$this->mergeOpenTo, ...($openTo ?? [])]));
    }

    /**
     * An item with no key: it appends past every key, so it writes over none, but no spread before it carries (§5.4).
     * Where merges are lifted it may itself be a merge() item, which may win over any key after it.
     */
    public function unread(): void
    {
        $this->dropsSpreads();
        $this->mergedUnread = $this->mergedUnread || $this->liftsMerges;
        $this->mergeBeats = $this->mergeBeats || $this->liftsMerges;
    }

    /**
     * An item that may write any key: a computed, constant or signature key, or a spread not read whole.
     */
    public function writesAnyKey(): void
    {
        $this->dropsSpreads();
        $this->keyed = [];
        $this->unnamed = true;
    }

    /**
     * Stamp the literal's analysis, once its rows are final.
     */
    public function stamp(MethodAnalysis $analysis): void
    {
        KeyMarks::onAnalysis($analysis, $this->complete, [...$this->keyed, ...$this->spread], plain: $this->plain);
    }

    /**
     * A spread, which may hold merge() items where $mayMerge says so.
     *
     * @param  ValueExpressionResult|MethodAnalysis|null  $read
     */
    private function unpacked(array|MethodAnalysis|null $read, bool $mayMerge): void
    {
        // A value's read names no keys here, so any key before it may be one a merge() it holds loses to.
        $shown = $read instanceof MethodAnalysis ? array_column($read->properties, 'name') : null;
        $named = $shown === null ? $this->names !== [] : array_intersect_key(array_flip($shown), $this->names) !== [];
        $beaten = $mayMerge && ($this->unnamed || $named);

        if ($read === null || ! KeyMarks::complete($read)) {
            $this->writesAnyKey();
        } elseif ($shown === null) {
            $this->unnamed = true;
        } else {
            $this->names += array_fill_keys($shown, true);
        }

        if ($read !== null && ! $this->mergedUnread) {
            $seals = KeyMarks::seals($read);
            $plain = $mayMerge ? KeyMarks::plainSeals($read) : $seals;
            array_push($this->spread, ...($beaten ? $plain : $seals));
            array_push($this->plain, ...$plain);
        }

        $this->mergedUnread = $this->mergedUnread || $mayMerge;
        $this->mergeBeats = $this->mergeBeats || $mayMerge;
    }

    /**
     * Forget whether every key was read and the spreads' seals.
     */
    private function dropsSpreads(): void
    {
        $this->complete = false;
        $this->spread = [];
        $this->mergeSeals = [];
    }
}
