<?php

declare(strict_types=1);

namespace AbeTwoThree\LaravelTsPublish\Ast\Arrays\Read;

use AbeTwoThree\LaravelTsPublish\Ast\Analysis\MethodAnalysis;
use AbeTwoThree\LaravelTsPublish\Ast\Analysis\SealLedger;
use AbeTwoThree\LaravelTsPublish\Ast\Arrays\Shape\KeyMark;
use AbeTwoThree\LaravelTsPublish\Ast\Contracts\ExpressionHandler;
use AbeTwoThree\LaravelTsPublish\Support\TsTypeShape;
use AbeTwoThree\LaravelTsPublish\Support\TypeStrings\VisibleGaps;
use WeakMap;

/**
 * Stamps, reads, interns and joins the marks that say whether every key a value or an analysis may hold was read. A
 * mark is bound to its text: a value's to its type, an analysis's to a hash of its rows, so any change voids it.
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
     */
    public static function mark(
        string $of,
        bool $complete,
        array $seals = [],
        array $openTo = [],
        array $plain = [],
    ): KeyMark {
        $seals = array_values(array_unique($seals));
        $openTo = array_values(array_unique($openTo));
        $plain = array_values(array_intersect($seals, $plain));
        sort($seals);
        sort($openTo);
        sort($plain);
        $key = $of."\0".($complete ? '1' : '0')."\0".implode(',', $seals)."\0".implode("\0", $openTo);
        $key .= "\1".implode(',', $plain);

        return self::$interned[$key] ??= new KeyMark($of, $complete, $seals, $openTo, $plain);
    }

    /**
     * A value's mark while its type is still the text it was stamped for; null otherwise.
     *
     * @param  ValueExpressionResult  $value
     */
    public static function ofValue(array $value): ?KeyMark
    {
        $mark = $value['keyMark'] ?? null;

        return $mark !== null && $mark->of === $value['type'] ? $mark : null;
    }

    /**
     * The value stamped with a mark bound to its type.
     *
     * @param  ValueExpressionResult  $value
     * @param  SealIds  $seals
     * @param  list<string>  $openTo
     * @param  SealIds  $plain
     * @return ValueExpressionResult
     */
    public static function onValue(
        array $value,
        bool $complete,
        array $seals,
        array $openTo = [],
        array $plain = [],
    ): array {
        return [...$value, 'keyMark' => self::mark($value['type'], $complete, $seals, $openTo, $plain)];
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

        return $mark->of === self::textOf($analysis) ? $mark : null;
    }

    /**
     * Stamp an analysis with a mark bound to its rows and flags as they stand.
     *
     * @param  SealIds  $seals
     * @param  list<string>  $openTo
     * @param  SealIds  $plain
     */
    public static function onAnalysis(
        MethodAnalysis $analysis,
        bool $complete,
        array $seals,
        array $openTo = [],
        array $plain = [],
    ): void {
        self::$analyses ??= new WeakMap;
        self::$analyses[$analysis] = self::mark(self::textOf($analysis), $complete, $seals, $openTo, $plain);
    }

    /**
     * Give a copy of an analysis the mark its original holds, which stays valid while the copy's rows are the same.
     */
    public static function copied(MethodAnalysis $from, MethodAnalysis $to): void
    {
        if (self::$analyses !== null && isset(self::$analyses[$from])) {
            self::$analyses[$to] = self::$analyses[$from];
        }
    }

    /**
     * The value with a template's mark, its seals re-minted as one fresh id registered in the innermost open unit, as
     * each read of a templated or captured claim is a carrier of its own whatever sealing() says (C7b, NH2).
     *
     * @param  ValueExpressionResult  $value
     * @return ValueExpressionResult the value with the template's mark where it holds no seal; without a mark where no
     *                               unit is open to register the fresh id in
     */
    public static function reminted(array $value, KeyMark $template): array
    {
        if ($template->seals === []) {
            return [...$value, 'keyMark' => $template];
        }

        $seal = SealLedger::remint();

        return $seal === null
            ? self::withoutMark($value)
            : [...$value, 'keyMark' => self::mark($template->of, $template->complete, [$seal], $template->openTo)];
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
     * The seals a read's valid mark holds.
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
     * Whether a value's valid mark says anything: that it is complete, holds a seal, or names an unnamed key's value.
     *
     * @param  ValueExpressionResult  $value
     */
    public static function claims(array $value): bool
    {
        $mark = self::ofValue($value);

        return $mark !== null && ($mark->complete || $mark->seals !== [] || $mark->openTo !== []);
    }

    /**
     * Every seal a memo answer's valid marks hold: an analysis's, a value's, or each one's inside an array of them.
     *
     * @return SealIds
     */
    public static function sealsIn(mixed $answer): array
    {
        if ($answer instanceof MethodAnalysis) {
            return self::seals($answer);
        }

        if (! is_array($answer)) {
            return [];
        }

        $mark = $answer['keyMark'] ?? null;

        if ($mark instanceof KeyMark) {
            return $mark->of === ($answer['type'] ?? null) ? $mark->seals : [];
        }

        $seals = [];

        foreach ($answer as $item) {
            if (is_array($item) || $item instanceof MethodAnalysis) {
                array_push($seals, ...self::sealsIn($item));
            }
        }

        return $seals;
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
     * What a value's mark adds to its text for a memo key: whether it is complete where its text alone is not,
     * whether it holds a seal, and what an unnamed key may hold; never the seal ids. Empty where it adds nothing.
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

        return ($complete ? 'c' : '').($mark->seals === [] ? '' : 's')
            .($mark->openTo === [] ? '' : '>'.implode('|', $mark->openTo));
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
     * Stamp a join of branches complete, with the seals each branch holds, only where every own return was read and
     * every branch is complete; clear its mark otherwise, a single branch the join is itself included.
     *
     * @param  list<MethodAnalysis>  $branches
     */
    public static function joined(array $branches, MethodAnalysis $join, bool $readsEveryReturn): void
    {
        $complete = $readsEveryReturn && $branches !== []
            && array_all($branches, static fn (MethodAnalysis $branch): bool => self::complete($branch));

        if (! $complete) {
            self::cleared($join);

            return;
        }

        self::onAnalysis(
            $join,
            true,
            array_merge(...array_map(self::seals(...), $branches)),
            plain: array_merge(...array_map(self::plainSeals(...), $branches)),
        );
    }

    /**
     * Keep a lone branch's mark on the join it is, where every own return was read; clear it otherwise. One branch has
     * no sibling whose keys a claim could miss, so it need not be complete (§5.3, one branch).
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
     * A union of values marked as joined() marks a join: complete, with each arm's seals, only where every own return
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
            && array_all($arms, static fn (array $arm): bool => self::complete($arm));

        if (! $complete) {
            return self::withoutMark($union);
        }

        return self::onValue(
            $union,
            true,
            array_merge(...array_map(self::seals(...), $arms)),
            plain: array_merge(...array_map(self::plainSeals(...), $arms)),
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
     * The text an analysis's mark is bound to: a hash of each row's name, type and optional flag, and of the flags
     * that say whether its keys were read.
     */
    private static function textOf(MethodAnalysis $analysis): string
    {
        $text = ($analysis->readsCompletely ? '1' : '0').($analysis->holdsUnreadKeys ? '1' : '0')
            .($analysis->holdsUnnamedKeys ? '1' : '0');

        foreach ($analysis->properties as $property) {
            $text .= "\0".$property['name']."\1".$property['type']."\1".($property['optional'] ? '1' : '0');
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
