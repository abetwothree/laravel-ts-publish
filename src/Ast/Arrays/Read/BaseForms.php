<?php

declare(strict_types=1);

namespace AbeTwoThree\LaravelTsPublish\Ast\Arrays\Read;

use AbeTwoThree\LaravelTsPublish\Ast\Analysis\AnalysisScope;
use Closure;
use PhpParser\Node\Expr;
use PhpParser\Node\Expr\Array_;
use PhpParser\Node\Expr\BinaryOp\Plus;
use PhpParser\Node\Expr\FuncCall;
use PhpParser\Node\Expr\Match_;
use PhpParser\Node\Expr\Ternary;
use PhpParser\Node\Expr\Variable;

/**
 * Classifies a whole array base without analyzing it, so the gate that admits a base and the reader that reads it read
 * one answer.
 *
 * @internal
 */
final class BaseForms
{
    /**
     * The form of a base: a literal or a `+` by syntax, none for a local whose read is under way, which would read
     * itself without end, a branched base or an `array_merge()` no host reads as ArmJoin::form() admits it, and any
     * other form as the host reads it.
     *
     * @param  Closure(Expr): ?BaseForm  $host  the forms only the host classifies: a local, a merge, a host base
     * @param  (Closure(Expr): bool)|null  $readsBase  whether the host reads a local or own helper arm as a base; null
     *                                                 where no arms join
     */
    public static function classify(Expr $expr, AnalysisScope $scope, Closure $host, ?Closure $readsBase = null): ?BaseForm
    {
        return match (true) {
            $expr instanceof Array_ => BaseForm::Literal,
            $expr instanceof Plus => BaseForm::Plus,
            $expr instanceof Variable && (! is_string($expr->name) || isset($scope->readingLocals[$expr->name])) => null,
            $expr instanceof Ternary, $expr instanceof Match_ => $readsBase === null
                ? null
                : ArmJoin::form($expr, $scope, $readsBase),
            default => $host($expr) ?? ($readsBase === null || ! $expr instanceof FuncCall
                ? null
                : ArmJoin::form($expr, $scope, $readsBase)),
        };
    }
}
