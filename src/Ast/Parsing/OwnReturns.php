<?php

declare(strict_types=1);

namespace AbeTwoThree\LaravelTsPublish\Ast\Parsing;

use PhpParser\Node\Expr\Array_;
use PhpParser\Node\Expr\Variable;
use PhpParser\Node\FunctionLike;
use PhpParser\Node\Stmt;
use PhpParser\Node\Stmt\Block;
use PhpParser\Node\Stmt\ClassLike;
use PhpParser\Node\Stmt\Declare_;
use PhpParser\Node\Stmt\Return_;
use PhpParser\Node\Stmt\Switch_;
use PhpParser\Node\Stmt\TryCatch;

/**
 * A body's own returns: every `return` it holds in source order, those of a nested function, closure or class aside,
 * each flagged when only `if` and loop blocks enclose it, as a branch sweep reads them.
 *
 * @phpstan-type OwnReturn = array{Return_, bool}
 *
 * @internal
 */
final class OwnReturns
{
    /**
     * Whether a join of $taken returns reads every own return of a body: each swept, and as many as it holds.
     *
     * @param  array<Stmt>  $stmts
     */
    public static function readEvery(array $stmts, int $taken): bool
    {
        $own = self::of($stmts);

        return $taken === count($own) && array_all($own, static fn (array $return): bool => $return[1]);
    }

    /**
     * Each of a body's own returns, flagged true when no `switch`, `try`, bare or `declare` block encloses it.
     *
     * A return is a statement, and only a nested function or class holds one inside an expression, so the statement
     * lists alone hold every own return.
     *
     * @param  array<Stmt>  $stmts
     * @return list<OwnReturn>
     */
    public static function of(array $stmts): array
    {
        return self::collected($stmts, true);
    }

    /**
     * The array literals and variables a body's own returns hold where only `if` and loop blocks enclose them, in
     * source order.
     *
     * @param  array<Stmt>  $stmts
     * @return list<Array_|Variable>
     */
    public static function branches(array $stmts): array
    {
        $branches = [];

        foreach (self::of($stmts) as [$return, $swept]) {
            if ($swept && ($return->expr instanceof Array_ || $return->expr instanceof Variable)) {
                $branches[] = $return->expr;
            }
        }

        return $branches;
    }

    /**
     * The object id of each value a body's own returns hold where only `if` and loop blocks enclose them, so a reader
     * can tell an expression the body returns as it is built.
     *
     * @param  array<Stmt>  $stmts
     * @return array<int, true>
     */
    public static function sweptValueIds(array $stmts): array
    {
        $ids = [];

        foreach (self::of($stmts) as [$return, $swept]) {
            if ($swept && $return->expr !== null) {
                $ids[spl_object_id($return->expr)] = true;
            }
        }

        return $ids;
    }

    /**
     * The own returns of statements, each flagged with $swept unless a block the sweep skips encloses it.
     *
     * @param  array<Stmt>  $stmts
     * @return list<OwnReturn>
     */
    private static function collected(array $stmts, bool $swept): array
    {
        $returns = [];

        foreach ($stmts as $stmt) {
            if ($stmt instanceof Return_) {
                $returns[] = [$stmt, $swept];

                continue;
            }

            if ($stmt instanceof FunctionLike || $stmt instanceof ClassLike) {
                continue;
            }

            $inner = $swept && ! ($stmt instanceof Switch_ || $stmt instanceof TryCatch || $stmt instanceof Block
                || $stmt instanceof Declare_);

            foreach ($stmt instanceof Declare_ ? [$stmt->stmts ?? []] : StatementBlocks::inner($stmt) as $block) {
                array_push($returns, ...self::collected($block, $inner));
            }
        }

        return $returns;
    }
}
