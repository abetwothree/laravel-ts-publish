<?php

declare(strict_types=1);

namespace AbeTwoThree\LaravelTsPublish\Ast\Concerns\Bodies;

use AbeTwoThree\LaravelTsPublish\Ast\Analysis\AnalysisScope;
use AbeTwoThree\LaravelTsPublish\Ast\Analysis\DroppedUnionArms;
use AbeTwoThree\LaravelTsPublish\Ast\Analysis\MethodAnalysis;
use AbeTwoThree\LaravelTsPublish\Ast\Analysis\VariableWrites;
use AbeTwoThree\LaravelTsPublish\Ast\Arrays\Ops\ArrayUnion;
use AbeTwoThree\LaravelTsPublish\Ast\Arrays\Ops\JoinOptions;
use AbeTwoThree\LaravelTsPublish\Ast\Arrays\Read\BaseForm;
use AbeTwoThree\LaravelTsPublish\Ast\Arrays\Read\BaseForms;
use AbeTwoThree\LaravelTsPublish\Ast\Concerns\InspectsAstNodes;
use AbeTwoThree\LaravelTsPublish\Ast\Parsing\StatementBlocks;
use Closure;
use PhpParser\Node;
use PhpParser\Node\ArrayItem;
use PhpParser\Node\Expr;
use PhpParser\Node\Expr\Array_;
use PhpParser\Node\Expr\BinaryOp\Plus;
use PhpParser\Node\Expr\FuncCall;
use PhpParser\Node\Expr\Variable;

/**
 * Reads a whole array a method returns or builds a variable from, and gates that read by syntax alone: a literal, a
 * local whose read sees one write of a base, a `+` of bases, or a base only the host reads (a `parent::` call, an
 * `array_merge()`, a model filter, a `$this->` helper), for the returned-variable walk, a method's return and a merge.
 *
 * @template TAnalysis of MethodAnalysis
 *
 * @phpstan-import-type PlusLeftOut from ArrayUnion
 *
 * @phpstan-type WrittenLocal array{string, Expr}
 *
 * @internal
 */
trait ReadsArrayBases
{
    use InspectsAstNodes;

    /**
     * The scope the base is read in.
     */
    abstract protected function analysisScope(): AnalysisScope;

    /**
     * The analysis of one array literal read as a whole base.
     *
     * @return TAnalysis
     */
    abstract protected function arrayLiteralAnalysis(Array_ $array, bool $topLevel): MethodAnalysis;

    /**
     * The analysis of a base only the host reads, or null for an expression it does not read.
     *
     * @return TAnalysis|null
     */
    abstract protected function hostArrayBase(Expr $expr, bool $topLevel): ?MethodAnalysis;

    /**
     * Whether hostArrayBase() reads an expression, decided without analyzing it.
     */
    abstract protected function hostReadsArrayBase(Expr $expr): bool;

    /**
     * The keys a local holds where it is read, walked as a returned variable's are; null where the walk declines.
     *
     * @param  array<Node\Stmt>  $stmts  the body holding the read
     * @return TAnalysis|null
     */
    abstract protected function walkedAnalysis(
        Variable $read,
        array $stmts,
        ?Closure $keepsUntypedKeys = null,
    ): ?MethodAnalysis;

    /**
     * The body of the walk under way to one read inside a block, a road develop never read, where it holds a node.
     *
     * @return array<Node\Stmt>|null
     */
    abstract protected function blockReadBody(Node $node): ?array;

    /**
     * The analysis of a whole array a method returns or builds a variable from: a literal, a local whose read sees one
     * write of a base, a `+` of bases, or a base the host reads; null for any other expression.
     *
     * @return TAnalysis|null
     */
    protected function analyzeArrayExpression(Expr $expr, bool $topLevel = true): ?MethodAnalysis
    {
        $walks = $this->walksBase($expr);
        $walked = $walks ? $this->walkedBase($expr) : null;
        $body = $this->blockReadBody($expr);

        // The write a base's read spells can miss a write before it, so a block read, which develop never typed, takes
        // such a base, or a literal holding one whole, only as the walk reads it.
        if ($body !== null && ($walks || $this->missesWrite($expr, $body) || $this->holdsUnreadBase($expr, $body))) {
            return $walked;
        }

        return $walked ?? match ($this->baseForm($expr, $local)) {
            BaseForm::Literal => $expr instanceof Array_ ? $this->arrayLiteralAnalysis($expr, $topLevel) : null,
            BaseForm::Local => $local === null ? null : $this->analysisScope()->readingLocal(
                $local[0],
                fn (): ?MethodAnalysis => $this->analyzeArrayExpression($local[1], $topLevel),
            ),
            BaseForm::Plus => $expr instanceof Plus ? $this->plusBase($expr, $topLevel) : null,
            BaseForm::Merge, BaseForm::Host => $this->hostArrayBase($expr, $topLevel),
            null => null,
        };
    }

    /**
     * Whether analyzeArrayExpression() reads an expression, decided without analyzing it: a gate that analyzed a write
     * the walk then analyzes again would count its dropped union arms twice.
     */
    protected function readsAsArray(Expr $expr): bool
    {
        return match ($this->baseForm($expr, $local)) {
            BaseForm::Plus => $expr instanceof Plus && $this->readsAsArray($expr->left) && $this->readsAsArray($expr->right),
            BaseForm::Local => $local !== null
                && $this->analysisScope()->readingLocal($local[0], fn (): bool => $this->readsAsArray($local[1])),
            BaseForm::Literal, BaseForm::Merge, BaseForm::Host => true,
            null => false,
        };
    }

    /**
     * Whether a base is a key-built local read past its write in a block that always exits, which only the walk reads.
     */
    private function walksBase(Expr $expr): bool
    {
        $scope = $this->analysisScope();

        return $expr instanceof Variable && is_string($expr->name) && ! isset($scope->readingLocals[$expr->name])
            && $scope->walksFirst($expr) && isset($scope->keyBuiltLocals[$expr->name]);
    }

    /**
     * Whether a write no scan records, such as a call the engine cannot name passing the local, may run before a read.
     *
     * @param  array<Node\Stmt>  $body  the body holding the read
     */
    private function missesWrite(Expr $expr, array $body): bool
    {
        return $expr instanceof Variable && is_string($expr->name) && array_any(
            VariableWrites::unreadWrites($body, $expr->name, $this->analysisScope())['unseen'],
            static fn (Node $write): bool => StatementBlocks::mayRunBefore($body, $write, $expr),
        );
    }

    /**
     * Whether a literal, or one nested in it, holds whole a local the walk declines where walksBase() admits it, or one
     * missesWrite() finds, as a spread or a key's value.
     *
     * @param  array<Node\Stmt>  $body  the body holding the read
     */
    private function holdsUnreadBase(Expr $expr, array $body): bool
    {
        return $expr instanceof Array_ && array_any(
            $expr->items,
            fn (ArrayItem $item): bool => $this->holdsUnreadBase($item->value, $body)
                || ($this->walksBase($item->value) && $this->walkedBase($item->value) === null)
                || $this->missesWrite($item->value, $body),
        );
    }

    /**
     * The keys a local holds where walksBase() admits its read, as the walk reads them; null where the walk declines.
     *
     * @return TAnalysis|null
     */
    private function walkedBase(Expr $expr): ?MethodAnalysis
    {
        $scope = $this->analysisScope();

        if (! $expr instanceof Variable || ! is_string($expr->name) || ! isset($scope->keyBuiltLocals[$expr->name])) {
            return null;
        }

        $stmts = $scope->keyBuiltLocals[$expr->name];

        return $scope->readingLocal($expr->name, fn (): ?MethodAnalysis => $this->walkedAnalysis($expr, $stmts));
    }

    /**
     * A local variable's name and the value of the one write its read sees; null for any other expression. Only
     * baseForm() asks, after BaseForms::classify() has declined a local whose read is under way.
     *
     * @return WrittenLocal|null
     */
    private function writtenLocal(Expr $expr): ?array
    {
        if (! $expr instanceof Variable || ! is_string($expr->name)) {
            return null;
        }

        $bound = $this->soleSpelledWrite($expr, $this->analysisScope());

        return $bound === null ? null : [$expr->name, $bound];
    }

    /**
     * The keys one merged array literal sets, each required within its own branch.
     *
     * @return TAnalysis
     */
    private function mergedArrayAnalysis(Array_ $array): MethodAnalysis
    {
        return $this->arrayLiteralAnalysis($array, false);
    }

    /**
     * The one classification the gate and the reader read: a literal or a `+` by syntax, a local through its one
     * write, and a merge or a host base as the host's gate admits it.
     *
     * @param  WrittenLocal|null  $local  set to the local a `Local` base names
     */
    private function baseForm(Expr $expr, ?array &$local): ?BaseForm
    {
        $local = null;

        return BaseForms::classify($expr, $this->analysisScope(), function (Expr $base) use (&$local): ?BaseForm {
            $local = $this->writtenLocal($base);

            return match (true) {
                $local !== null => BaseForm::Local,
                ! $this->hostReadsArrayBase($base) => null,
                default => $base instanceof FuncCall ? BaseForm::Merge : BaseForm::Host,
            };
        });
    }

    /**
     * `$a + $b`, which keeps every key $a sets and takes $b's where $a may lack it, joined as `+=` joins it; null
     * unless both sides read.
     *
     * @return TAnalysis|null
     */
    private function plusBase(Plus $expr, bool $topLevel): ?MethodAnalysis
    {
        $left = $this->readsAsArray($expr) ? $this->analyzeArrayExpression($expr->left, $topLevel) : null;
        $right = $left === null ? null : $this->analyzeArrayExpression($expr->right, $topLevel);

        return $left === null || $right === null
            ? null
            : ArrayUnion::plusAnalyses($left, $right, $left, JoinOptions::union(), $this->plusLeftOut($expr->right));
    }

    /**
     * What warns of each untypable value a `+`'s right lays on a key the left may lack, left out beside the left's
     * typed one: it names the item's value where the right is a literal naming the key, else the right and the key.
     *
     * @return PlusLeftOut
     */
    private function plusLeftOut(Expr $right): Closure
    {
        return function (string $key, string $union) use ($right): void {
            $scope = $this->analysisScope();
            $item = $right instanceof Array_ ? array_find(
                array_reverse($right->items),
                fn (ArrayItem $item): bool => ! $item->unpack && $item->key !== null
                    && $this->resolveKeyName($item->key, $scope) === $key,
            ) : null;

            $at = $item->value ?? $right;
            DroppedUnionArms::leftBeside($scope, 'plus-union', $at, $union, $item === null ? $key : null);
        };
    }
}
