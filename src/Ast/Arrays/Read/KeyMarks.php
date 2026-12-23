<?php

declare(strict_types=1);

namespace AbeTwoThree\LaravelTsPublish\Ast\Arrays\Read;

use AbeTwoThree\LaravelTsPublish\Ast\Analysis\MethodAnalysis;
use AbeTwoThree\LaravelTsPublish\Ast\Analysis\SealLedger;
use AbeTwoThree\LaravelTsPublish\Ast\Arrays\Shape\KeyMark;
use AbeTwoThree\LaravelTsPublish\Ast\Arrays\Shape\KeyPresence;
use AbeTwoThree\LaravelTsPublish\Ast\Arrays\Shape\MergeHold;
use AbeTwoThree\LaravelTsPublish\Ast\Contracts\ExpressionHandler;
use AbeTwoThree\LaravelTsPublish\Support\TsTypeShape;
use AbeTwoThree\LaravelTsPublish\Support\TypeStrings\IndexSignatureKey;
use AbeTwoThree\LaravelTsPublish\Support\TypeStrings\PrintedKey;
use AbeTwoThree\LaravelTsPublish\Support\TypeStrings\VisibleGaps;
use WeakMap;

/**
 * Stamps and reads the marks that say whether every key a read may hold was read, each bound to its text, so any change
 * voids it. An owe says a read may be empty: only a paid one is delivered, and a mark made without its source's owes
 * drops them, so their unit falls back. See docs/components/ast-engine.md § Key marks.
 *
 * @phpstan-import-type ValueExpressionResult from ExpressionHandler
 *
 * @phpstan-type SealIds = list<int>
 *
 * @internal
 */
final class KeyMarks
{
    /** A class or enum token as the engine prints one, which names a type whose keys its own definition reads. */
    private const string TOKEN = '/^[A-Z][A-Za-z0-9_]*(\.[A-Z][A-Za-z0-9_]*)*$/D';

    /** @var array<string, KeyMark> each mark made, by what it says */
    private static array $interned = [];

    /** @var array<string, bool> closedByText() of each text asked */
    private static array $closed = [];

    /** @var WeakMap<MethodAnalysis, KeyMark>|null each stamped analysis's mark */
    private static ?WeakMap $analyses = null;

    /**
     * The one mark that says this.
     *
     * @param  SealIds  $seals
     * @param  list<string>  $openTo
     * @param  SealIds  $plain  the seals under a key the value spells itself; any not among $seals are dropped
     * @param  SealIds  $owes
     * @param  bool  $paid  whether the read is never empty; false where it holds no owe
     * @param  MergeHold  $merges  what the read may hold of merge() items a resource's filter() lifts
     * @param  bool  $unsure  whether a key its rows call sure may still be missing, as where the read may be `null`
     * @param  bool  $rests  whether it is complete only as a `return [];` guard or a join in it reads as whole
     */
    public static function mark(
        string $of,
        bool $complete,
        array $seals = [],
        array $openTo = [],
        array $plain = [],
        array $owes = [],
        bool $paid = false,
        MergeHold $merges = MergeHold::Any,
        bool $unsure = true,
        bool $rests = false,
    ): KeyMark {
        $seals = array_values(array_unique($seals));
        $openTo = array_values(array_unique($openTo));
        $plain = array_values(array_intersect($seals, $plain));
        sort($seals);
        sort($openTo);
        sort($plain);
        $key = $of."\0".($complete ? '1' : '0')."\0".implode(',', $seals)."\0".implode("\0", $openTo);
        $key .= "\1".implode(',', $plain);

        if ($owes === []) {
            $paid = false;
        } else {
            $owes = array_values(array_unique($owes));
            sort($owes);
            $key .= "\2".implode(',', $owes).($paid ? "\2" : '');
        }

        $key .= ["\3", "\5", ''][$merges->value].($unsure ? '' : "\4").($rests ? "\6" : '');

        if ($rests) {
            SealLedger::rested($seals);
        }

        return self::$interned[$key] ??= new KeyMark(
            $of,
            $complete,
            $seals,
            $openTo,
            $plain,
            $owes,
            $paid,
            $merges,
            $unsure,
            $rests,
        );
    }

    /**
     * A mark that says what another says but for what is named, so a copy never drops a field by leaving it out.
     *
     * @param  SealIds|null  $seals
     * @param  list<string>|null  $openTo
     * @param  SealIds|null  $plain
     * @param  SealIds|null  $owes
     */
    public static function copy(
        KeyMark $mark,
        ?string $of = null,
        ?bool $complete = null,
        ?array $seals = null,
        ?array $openTo = null,
        ?array $plain = null,
        ?array $owes = null,
        ?bool $paid = null,
        ?MergeHold $merges = null,
        ?bool $unsure = null,
        ?bool $rests = null,
    ): KeyMark {
        return self::mark(
            $of ?? $mark->of,
            $complete ?? $mark->complete,
            $seals ?? $mark->seals,
            $openTo ?? $mark->openTo,
            $plain ?? $mark->plain,
            $owes ?? $mark->owes,
            $paid ?? $mark->paid,
            $merges ?? $mark->merges,
            $unsure ?? $mark->unsure,
            $rests ?? $mark->rests,
        );
    }

    /**
     * A value's mark while its type is still the text it was stamped for; null otherwise.
     *
     * @param  ValueExpressionResult  $value
     */
    public static function ofValue(array $value): ?KeyMark
    {
        $mark = $value['keyMark'] ?? null;

        return $mark !== null && $mark->of === $value['type'] ? self::asRead($mark) : null;
    }

    /**
     * The value stamped with a mark bound to its type, its owes paid where every arm of the type prints a key without
     * its `?`, or where $armsPaid says every arm of the join it is was never empty, and never where it is unsure.
     *
     * @param  ValueExpressionResult  $value
     * @param  SealIds  $seals
     * @param  list<string>  $openTo
     * @param  SealIds  $plain
     * @param  SealIds  $owes
     * @param  bool  $armsPaid  whether every arm of the join the value is was paid or held a key it always sends
     * @return ValueExpressionResult
     */
    public static function onValue(
        array $value,
        bool $complete,
        array $seals,
        array $openTo = [],
        array $plain = [],
        array $owes = [],
        bool $armsPaid = false,
        MergeHold $merges = MergeHold::Any,
        bool $unsure = true,
        bool $rests = false,
    ): array {
        $paid = $owes !== [] && ! $unsure && ($armsPaid || self::holdsRequiredKey($value));
        $mark = self::mark($value['type'], $complete, $seals, $openTo, $plain, $owes, $paid, $merges, $unsure, $rests);

        return [...$value, 'keyMark' => $mark];
    }

    /**
     * The value stamped with every claim of the read it was made from but what an unnamed key may hold, paid as the
     * caller decided from that read's own rows, never from the printed `?`, and never where that read is unsure. With
     * no read to take, an incomplete mark that holds no id.
     *
     * @param  ValueExpressionResult  $value
     * @return ValueExpressionResult
     */
    public static function onValueAs(array $value, ?KeyMark $from, bool $paid): array
    {
        $mark = $from === null
            ? self::mark($value['type'], false)
            : self::copy($from, of: $value['type'], openTo: [], paid: $paid && ! $from->unsure);

        return [...$value, 'keyMark' => $mark];
    }

    /**
     * An analysis's mark while its rows and flags are still those it was stamped for; null otherwise.
     */
    public static function ofAnalysis(MethodAnalysis $analysis): ?KeyMark
    {
        if (self::$analyses === null || ! isset(self::$analyses[$analysis])) {
            return null;
        }

        $mark = self::$analyses[$analysis];

        return $mark->of === self::textOf($analysis) ? self::asRead($mark) : null;
    }

    /**
     * Stamp an analysis with a mark bound to its rows and flags as they stand, its owes paid where a row is a key it
     * always sends, or where $armsPaid says every arm of the join it is was never empty, and never where it is unsure.
     *
     * @param  SealIds  $seals
     * @param  list<string>  $openTo
     * @param  SealIds  $plain
     * @param  SealIds  $owes
     * @param  bool  $armsPaid  whether every arm of the join the analysis is was paid or held a key it always sends
     */
    public static function onAnalysis(
        MethodAnalysis $analysis,
        bool $complete,
        array $seals,
        array $openTo = [],
        array $plain = [],
        array $owes = [],
        bool $armsPaid = false,
        MergeHold $merges = MergeHold::Any,
        bool $unsure = true,
        bool $rests = false,
    ): void {
        $paid = $owes !== [] && ! $unsure && ($armsPaid || self::holdsRequiredKey($analysis));
        self::$analyses ??= new WeakMap;
        self::$analyses[$analysis] = self::mark(
            self::textOf($analysis),
            $complete,
            $seals,
            $openTo,
            $plain,
            $owes,
            $paid,
            $merges,
            $unsure,
            $rests,
        );
    }

    /**
     * Stamp an analysis with the claims of the read it was made from, its owes paid afresh by the analysis's own rows.
     */
    public static function onAnalysisAs(MethodAnalysis $analysis, KeyMark $from): void
    {
        $paid = $from->owes !== [] && ! $from->unsure && self::holdsRequiredKey($analysis);
        self::$analyses ??= new WeakMap;
        self::$analyses[$analysis] = self::copy($from, of: self::textOf($analysis), paid: $paid);
    }

    /**
     * Give a copy of an analysis the mark its original holds, which stays valid while the copy's rows are the same: its
     * owes and their paid bit with its seals, and its merges, as the copy carries them in place of the original.
     */
    public static function copied(MethodAnalysis $from, MethodAnalysis $to): void
    {
        if (self::$analyses !== null && isset(self::$analyses[$from])) {
            self::$analyses[$to] = self::$analyses[$from];
        }
    }

    /**
     * Give a copy of an analysis its original's mark: the ids its read registered become one fresh id for each group
     * that travels together, registered in the innermost unit; the ids it carries from before, and every flag, stay.
     * False, and no mark, where an id is due and no unit is open.
     *
     * @param  SealIds  $registered  the ids the original's read registered
     */
    public static function rereadInto(MethodAnalysis $from, MethodAnalysis $to, array $registered): bool
    {
        $mark = self::ofAnalysis($from);
        $seals = $mark->seals ?? [];
        $plain = $mark->plain ?? [];
        $owes = $mark->owes ?? [];
        $plainIds = SealLedger::remintAs(array_intersect($plain, $registered));
        $sealIds = SealLedger::remintAs(array_intersect(array_diff($seals, $plain), $registered));
        $oweIds = SealLedger::remintAs(array_intersect($owes, $registered));
        $uncarried = SealLedger::remintAs(array_diff($registered, $seals, $owes));

        if ($plainIds === null || $sealIds === null || $oweIds === null || $uncarried === null) {
            return false;
        }

        if ($mark !== null) {
            self::$analyses ??= new WeakMap;
            self::$analyses[$to] = self::copy(
                $mark,
                seals: [...array_values(array_diff($seals, $registered)), ...$plainIds, ...$sealIds],
                plain: [...array_values(array_diff($plain, $registered)), ...$plainIds],
                owes: [...array_values(array_diff($owes, $registered)), ...$oweIds],
            );
        }

        return true;
    }

    /**
     * The value with a template's mark, its seals re-minted as one fresh id and each owe as a fresh unpaid one, all
     * registered in the innermost open unit, as each read of a templated or captured claim is a carrier of its own
     * whatever sealing() says. What else the template says stays.
     *
     * @param  ValueExpressionResult  $value
     * @return ValueExpressionResult the value with the template's mark where it holds no seal and no owe; without a
     *                               mark where no unit is open to register the fresh ids in
     */
    public static function reminted(array $value, KeyMark $template): array
    {
        if ($template->seals === [] && $template->owes === []) {
            return [...$value, 'keyMark' => $template];
        }

        $seals = SealLedger::remintAs($template->seals);
        $owes = $seals === null ? null : SealLedger::remintMany(count($template->owes));

        return $seals === null || $owes === null
            ? self::withoutMark($value)
            : [...$value, 'keyMark' => self::copy($template, seals: $seals, plain: [], owes: $owes, paid: false)];
    }

    /**
     * Whether every key a read may hold was read: a valid complete mark says so, or, for a value, a text that names
     * every key it may hold.
     *
     * @param  ValueExpressionResult|MethodAnalysis  $read
     */
    public static function complete(array|MethodAnalysis $read): bool
    {
        if ($read instanceof MethodAnalysis) {
            return self::ofAnalysis($read)->complete ?? false;
        }

        return (self::ofValue($read)->complete ?? false) || self::closedByText($read['type']);
    }

    /**
     * The seals a read's valid mark holds, never its owes.
     *
     * @param  ValueExpressionResult|MethodAnalysis  $read
     * @return SealIds
     */
    public static function seals(array|MethodAnalysis $read): array
    {
        $mark = $read instanceof MethodAnalysis ? self::ofAnalysis($read) : self::ofValue($read);

        return $mark->seals ?? [];
    }

    /**
     * The seals a read's valid mark holds under a key the read spells itself, never under a merge() item it holds.
     *
     * @param  ValueExpressionResult|MethodAnalysis  $read
     * @return SealIds
     */
    public static function plainSeals(array|MethodAnalysis $read): array
    {
        $mark = $read instanceof MethodAnalysis ? self::ofAnalysis($read) : self::ofValue($read);

        return $mark->plain ?? [];
    }

    /**
     * The owes a read's valid mark holds, each an id that says the read may be empty.
     *
     * @param  ValueExpressionResult|MethodAnalysis  $read
     * @return SealIds
     */
    public static function owes(array|MethodAnalysis $read): array
    {
        $mark = $read instanceof MethodAnalysis ? self::ofAnalysis($read) : self::ofValue($read);

        return $mark->owes ?? [];
    }

    /**
     * Whether a read may hold a merge() item a resource's filter() lifts out of it: true where no read was reached or
     * it has no valid mark, as only a stamp that saw every item can say it holds none.
     *
     * @param  ValueExpressionResult|MethodAnalysis|null  $read
     */
    public static function mayLift(array|MethodAnalysis|null $read): bool
    {
        return self::merges($read) !== MergeHold::None;
    }

    /**
     * What a read may hold of merge() items at an int key: Any where no read was reached or it has no valid mark.
     *
     * @param  ValueExpressionResult|MethodAnalysis|null  $read
     */
    public static function merges(array|MethodAnalysis|null $read): MergeHold
    {
        if ($read === null) {
            return MergeHold::Any;
        }

        $mark = $read instanceof MethodAnalysis ? self::ofAnalysis($read) : self::ofValue($read);

        return $mark->merges ?? MergeHold::Any;
    }

    /**
     * What a merge() is by the arrays each argument of it may merge: Named where every one always holds a key under a
     * name, by a mark that is complete and sure and holds no merge() itself. An argument with none merges no name.
     *
     * @param  list<MethodAnalysis>  ...$sides
     */
    public static function mergeOf(array ...$sides): MergeHold
    {
        $named = array_all($sides, static fn (array $merged): bool => $merged !== [] && array_all(
            $merged,
            self::holdsSureName(...),
        ));

        return $named ? MergeHold::Named : MergeHold::Any;
    }

    /**
     * Whether a read is complete only as a `return [];` guard or a join in it reads as whole, never where its text
     * alone names every key.
     *
     * @param  ValueExpressionResult|MethodAnalysis  $read
     */
    public static function rests(array|MethodAnalysis $read): bool
    {
        $mark = $read instanceof MethodAnalysis ? self::ofAnalysis($read) : self::ofValue($read);

        return $mark !== null && $mark->rests && ! (is_array($read) && self::closedByText($read['type']));
    }

    /**
     * Whether a fill a merge() may void (SealLedger::unproven()) meets a read that rests on a guard or a join, beside
     * which it may not stand.
     *
     * @param  array<array-key, ValueExpressionResult|MethodAnalysis>  $reads
     */
    public static function voids(array $reads): bool
    {
        return array_any($reads, static fn (array|MethodAnalysis $read): bool => SealLedger::holdsUnproven(self::seals($read)))
            && array_any($reads, static fn (array|MethodAnalysis $read): bool => self::rests($read));
    }

    /**
     * Whether a key a read's rows call sure may still be missing: true where it has no valid mark, as only a stamp
     * that knows the read is an array sending each such key can say otherwise.
     *
     * @param  ValueExpressionResult|MethodAnalysis  $read
     */
    public static function unsure(array|MethodAnalysis $read): bool
    {
        $mark = $read instanceof MethodAnalysis ? self::ofAnalysis($read) : self::ofValue($read);

        return $mark->unsure ?? true;
    }

    /**
     * Mark unsure, its owes unpaid, the read of a method that can end without a value: where that read is taken
     * whole, it may be `null` in place of its keys. Its rows stay as they are.
     */
    public static function unsured(MethodAnalysis $analysis): void
    {
        $mark = self::ofAnalysis($analysis);

        if ($mark !== null && ! $mark->unsure) {
            self::$analyses ??= new WeakMap;
            self::$analyses[$analysis] = self::copy($mark, paid: false, unsure: true);
        }
    }

    /**
     * The ids a read's valid mark delivers where it stands: its seals, and its owes while it is paid.
     *
     * @param  ValueExpressionResult|MethodAnalysis  $read
     * @return SealIds
     */
    public static function delivered(array|MethodAnalysis $read): array
    {
        return self::idsOf($read instanceof MethodAnalysis ? self::ofAnalysis($read) : self::ofValue($read), false);
    }

    /**
     * Whether a value's valid mark says anything: that it is complete, holds a seal or an owe, or names an unnamed
     * key's value.
     *
     * @param  ValueExpressionResult  $value
     */
    public static function claims(array $value): bool
    {
        $mark = self::ofValue($value);

        return $mark !== null && ($mark->complete || $mark->seals !== [] || $mark->owes !== [] || $mark->openTo !== []);
    }

    /**
     * Every seal and every owe, paid or not, a memo answer's valid marks hold: an analysis's, a value's, or each one's
     * inside an array of them. The memo records them, so a replay registers each where it is read again.
     *
     * @return SealIds
     */
    public static function sealsIn(mixed $answer): array
    {
        return self::idsIn($answer, true);
    }

    /**
     * The ids a unit's result delivers, read as sealsIn() reads them: every seal, and each owe only while its mark is
     * paid, so a result that may be empty fails a unit that owes for it.
     *
     * @return SealIds
     */
    public static function deliveredIn(mixed $answer): array
    {
        return self::idsIn($answer, false);
    }

    /**
     * The ids a spread's or a merge's unit passes on to the literal around it: every seal and every owe, paid or not,
     * as that literal's own stamp decides whether an owe is paid.
     *
     * @return SealIds
     */
    public static function passedIn(mixed $answer): array
    {
        return self::sealsIn($answer);
    }

    /**
     * The ids passedIn() reads, but none where a read in the answer rests on a guard or a join, so its unit reads again
     * without them.
     *
     * @return SealIds
     */
    public static function passedUnrested(mixed $answer): array
    {
        return self::restsIn($answer) ? [] : self::passedIn($answer);
    }

    /**
     * Whether a type's text alone names every key it may hold: each top-level arm a scalar or literal, `null`, a class
     * or enum token, or a list of such. An object, a Record, `unknown` and a gap leave keys no text names.
     */
    public static function closedByText(string $type): bool
    {
        return self::$closed[$type] ??= self::closes($type);
    }

    /**
     * What a value's mark adds to its text for a memo key, a letter to each: complete where its text alone is not, a
     * seal, an owe paid or not, no merge() or only named ones, sure, resting on a guard or a join, and the types an
     * unnamed key may hold; never the ids. Empty where it adds nothing.
     *
     * @param  ValueExpressionResult  $value
     */
    public static function fingerprint(array $value): string
    {
        $mark = self::ofValue($value);

        if ($mark === null) {
            return '';
        }

        $complete = $mark->complete && ! self::closedByText($value['type']);
        $owes = $mark->owes === [] ? '' : ($mark->paid ? 'p' : 'o');

        return ($complete ? 'c' : '').($mark->seals === [] ? '' : 's').$owes.['n', 'm', ''][$mark->merges->value]
            .($mark->unsure ? '' : 'r').($mark->rests ? 'g' : '').($mark->openTo === [] ? '' : '>'.implode('|', $mark->openTo));
    }

    /**
     * The value without its mark.
     *
     * @param  ValueExpressionResult  $value
     * @return ValueExpressionResult
     */
    public static function withoutMark(array $value): array
    {
        unset($value['keyMark']);

        return $value;
    }

    /**
     * Stamp a join of branches complete, with every branch's claims, only where every own return was read and every
     * branch is complete; clear its mark otherwise, as a lone branch may be the join itself. Its owes are paid by the
     * branches, since a key each of them sends may be optional in the join's own rows.
     *
     * @param  list<MethodAnalysis>  $branches
     */
    public static function joined(array $branches, MethodAnalysis $join, bool $readsEveryReturn): void
    {
        $complete = $readsEveryReturn && $branches !== []
            && array_all($branches, static fn (MethodAnalysis $branch): bool => self::complete($branch)) && ! self::voids($branches);

        if (! $complete) {
            self::cleared($join);

            return;
        }

        $owes = array_merge(...array_map(self::owes(...), $branches));

        self::onAnalysis(
            $join,
            true,
            array_merge(...array_map(self::seals(...), $branches)),
            plain: array_merge(...array_map(self::plainSeals(...), $branches)),
            owes: $owes,
            armsPaid: $owes !== [] && array_all($branches, self::neverEmpty(...)),
            merges: MergeHold::most(...array_map(self::merges(...), $branches)),
            unsure: array_any($branches, self::unsure(...)),
            rests: array_any($branches, self::rests(...)),
        );
    }

    /**
     * Keep a lone branch's mark on the join it is, where every own return was read; clear it otherwise. One branch has
     * no sibling whose keys a claim could miss, so it need not be complete.
     */
    public static function keptAlone(MethodAnalysis $join, bool $readsEveryReturn): void
    {
        if (! $readsEveryReturn) {
            self::cleared($join);
        }
    }

    /**
     * Forget an analysis's mark.
     */
    public static function cleared(MethodAnalysis $analysis): void
    {
        if (self::$analyses !== null) {
            unset(self::$analyses[$analysis]);
        }
    }

    /**
     * A union of values marked as joined() marks a join: complete, with each arm's claims, only where every own return
     * was read and every arm is complete; unmarked otherwise. A lone return keeps its mark where every one was read.
     *
     * @param  list<ValueExpressionResult>  $arms
     * @param  ValueExpressionResult  $union
     * @return ValueExpressionResult
     */
    public static function joinedValues(array $arms, array $union, bool $readsEveryReturn): array
    {
        // A lone return keeps its own mark, as keptAlone() keeps a lone branch's.
        if (count($arms) === 1) {
            return $readsEveryReturn ? $union : self::withoutMark($union);
        }

        $complete = $readsEveryReturn && $arms !== []
            && array_all($arms, static fn (array $arm): bool => self::complete($arm)) && ! self::voids($arms);

        if (! $complete) {
            return self::withoutMark($union);
        }

        $owes = array_merge(...array_map(self::owes(...), $arms));

        return self::onValue(
            $union,
            true,
            array_merge(...array_map(self::seals(...), $arms)),
            plain: array_merge(...array_map(self::plainSeals(...), $arms)),
            owes: $owes,
            armsPaid: $owes !== [] && array_all($arms, self::neverEmpty(...)),
            merges: MergeHold::most(...array_map(self::merges(...), $arms)),
            unsure: array_any($arms, self::unsure(...)),
            rests: array_any($arms, self::rests(...)),
        );
    }

    /**
     * Forget every mark, as a run starts.
     */
    public static function reset(): void
    {
        self::$interned = [];
        self::$closed = [];
        self::$analyses = null;
    }

    /**
     * Whether a read is never empty, as a join's arm or a literal's spread: its valid mark is sure, and paid or holding
     * a key it always sends.
     *
     * @param  ValueExpressionResult|MethodAnalysis  $arm
     */
    public static function neverEmpty(array|MethodAnalysis $arm): bool
    {
        $mark = $arm instanceof MethodAnalysis ? self::ofAnalysis($arm) : self::ofValue($arm);

        return $mark !== null && ! $mark->unsure && ($mark->paid || self::holdsRequiredKey($arm));
    }

    /**
     * A mark as the unit under way takes it: at its floor, one that rests on a guard says its keys were not all read.
     */
    private static function asRead(KeyMark $mark): KeyMark
    {
        return $mark->rests && SealLedger::atFloor() ? self::copy($mark, complete: false, rests: false) : $mark;
    }

    /**
     * Every seal a memo answer's valid marks hold, beside every owe where $everyOwe says so, else each paid one.
     *
     * @return SealIds
     */
    private static function idsIn(mixed $answer, bool $everyOwe): array
    {
        if ($answer instanceof MethodAnalysis) {
            return self::idsOf(self::ofAnalysis($answer), $everyOwe);
        }

        if (! is_array($answer)) {
            return [];
        }

        $mark = $answer['keyMark'] ?? null;

        if ($mark instanceof KeyMark) {
            return self::idsOf($mark->of === ($answer['type'] ?? null) ? $mark : null, $everyOwe);
        }

        $ids = [];

        foreach ($answer as $item) {
            if (is_array($item) || $item instanceof MethodAnalysis) {
                array_push($ids, ...self::idsIn($item, $everyOwe));
            }
        }

        return $ids;
    }

    /**
     * Whether an analysis, a value, or one inside an array of them, rests on a guard or a join.
     */
    private static function restsIn(mixed $answer): bool
    {
        if (! is_array($answer)) {
            return $answer instanceof MethodAnalysis && self::rests($answer);
        }

        if (($answer['keyMark'] ?? null) instanceof KeyMark) {
            /** @var ValueExpressionResult $answer */
            return self::rests($answer);
        }

        return array_any($answer, self::restsIn(...));
    }

    /**
     * A mark's seals, beside its owes where it is paid or $everyOwe says to take them all.
     *
     * @return SealIds
     */
    private static function idsOf(?KeyMark $mark, bool $everyOwe): array
    {
        if ($mark === null) {
            return [];
        }

        return $mark->owes === [] || ! ($everyOwe || $mark->paid) ? $mark->seals : [...$mark->seals, ...$mark->owes];
    }

    /**
     * Whether a read always sends some key: a named row no path leaves unset or removes, or a key every arm of a
     * value's type prints without its `?`, which keyPresence never records facts for.
     *
     * @param  ValueExpressionResult|MethodAnalysis  $read
     */
    private static function holdsRequiredKey(array|MethodAnalysis $read): bool
    {
        if ($read instanceof MethodAnalysis) {
            return array_any(
                $read->properties,
                static fn (array $row): bool => KeyPresence::ofRow($row)->isSure()
                    && ! IndexSignatureKey::is($row['name']),
            );
        }

        $arms = TsTypeShape::splitTopLevel($read['type'], ['|']);

        return $arms !== [] && array_all($arms, static fn (string $arm): bool => array_any(
            TsTypeShape::members($arm) ?? [],
            static fn (array $member): bool => ! str_ends_with($member[0], '?')
                && PrintedKey::decode($member[0]) !== null,
        ));
    }

    /**
     * Whether a merged array's mark proves it always holds a key under a name, and no merge() of its own.
     */
    private static function holdsSureName(MethodAnalysis $merged): bool
    {
        $mark = self::ofAnalysis($merged);

        return $mark !== null && $mark->complete && ! $mark->unsure && $mark->merges === MergeHold::None && array_any(
            $merged->properties,
            static fn (array $row): bool => ! KeyPresence::ofRow($row)->mayBeUnset() && MergeHold::isName($row['name']),
        );
    }

    /**
     * The text an analysis's mark is bound to: a hash of each row's name, type and presence, and of the flags that say
     * whether its keys were read. A row's presence decides whether an owe is paid, so a change to it alone voids it.
     */
    private static function textOf(MethodAnalysis $analysis): string
    {
        $text = ($analysis->readsCompletely ? '1' : '0').($analysis->holdsUnreadKeys ? '1' : '0')
            .($analysis->holdsUnnamedKeys ? '1' : '0');

        foreach ($analysis->properties as $property) {
            $text .= "\0".$property['name']."\1".$property['type']."\1".($property['optional'] ? '1' : '0')
                .(($property['absent'] ?? false) ? 'a' : '').(($property['removed'] ?? false) ? 'r' : '');
        }

        return hash('xxh128', $text);
    }

    /**
     * Whether each top-level arm of a type is closed by its text, as closedByText() reads one.
     */
    private static function closes(string $type): bool
    {
        if (VisibleGaps::holdsUntyped($type)) {
            return false;
        }

        $arms = TsTypeShape::splitTopLevel($type, ['|']);

        return $arms !== [] && array_all($arms, self::closedArm(...));
    }

    /**
     * Whether one union arm is closed by its text: a scalar or literal, `null`, a token, or a list of closed elements.
     */
    private static function closedArm(string $arm): bool
    {
        if (TsTypeShape::isWrapped($arm, '(', ')')) {
            return self::closes(trim(substr($arm, 1, -1)));
        }

        if ($arm !== '[]' && str_ends_with($arm, '[]')) {
            $element = TsTypeShape::elementType($arm);

            return $element !== null && self::closes($element);
        }

        return TsTypeShape::isScalar($arm) || preg_match(self::TOKEN, $arm) === 1
            || in_array($arm, ['null', 'never', 'undefined', VisibleGaps::DECLARED_NULL], true);
    }
}
