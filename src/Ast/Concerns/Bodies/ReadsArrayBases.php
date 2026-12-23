<?php

declare(strict_types=1);

namespace AbeTwoThree\LaravelTsPublish\Ast\Concerns\Bodies;

use AbeTwoThree\LaravelTsPublish\Ast\Analysis\AnalysisScope;
use AbeTwoThree\LaravelTsPublish\Ast\Analysis\DroppedUnionArms;
use AbeTwoThree\LaravelTsPublish\Ast\Analysis\MethodAnalysis;
use AbeTwoThree\LaravelTsPublish\Ast\Analysis\SealLedger;
use AbeTwoThree\LaravelTsPublish\Ast\Analysis\VariableWrites;
use AbeTwoThree\LaravelTsPublish\Ast\Arrays\Ops\ArrayUnion;
use AbeTwoThree\LaravelTsPublish\Ast\Arrays\Ops\JoinOptions;
use AbeTwoThree\LaravelTsPublish\Ast\Arrays\Read\ArmJoin;
use AbeTwoThree\LaravelTsPublish\Ast\Arrays\Read\BaseForm;
use AbeTwoThree\LaravelTsPublish\Ast\Arrays\Read\BaseForms;
use AbeTwoThree\LaravelTsPublish\Ast\Arrays\Read\KeyMarks;
use AbeTwoThree\LaravelTsPublish\Ast\Concerns\InspectsAstNodes;
use Closure;
use PhpParser\Node;
use PhpParser\Node\ArrayItem;
use PhpParser\Node\ClosureUse;
use PhpParser\Node\Expr;
use PhpParser\Node\Expr\Array_;
use PhpParser\Node\Expr\ArrowFunction;
use PhpParser\Node\Expr\BinaryOp\Plus;
use PhpParser\Node\Expr\Closure as ClosureExpr;
use PhpParser\Node\Expr\FuncCall;
use PhpParser\Node\Expr\Match_;
use PhpParser\Node\Expr\Ternary;
use PhpParser\Node\Expr\Variable;
use PhpParser\Node\Stmt\ClassLike;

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
     * A new, empty analysis of the host's own type, for a join of arms to fill.
     *
     * @return TAnalysis
     */
    abstract protected function newVariableAnalysis(): MethodAnalysis;

    /**
     * The body of the walk under way to one read inside a block, which only the walk may type, where it holds a node.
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

        // The write a base's read spells can miss a write before it, so a block read, which only the walk may type,
        // takes such a base, or one carrying it, only as the walk reads it.
        if ($body !== null && ($walks || $this->carriesUnreadBase($expr, $body))) {
            return $walked;
        }

        $form = $walked === null ? $this->baseForm($expr, $local, $writes) : null;

        return $walked ?? match ($form) {
            BaseForm::Literal => $expr instanceof Array_
                ? $this->apart(fn (): MethodAnalysis => $this->arrayLiteralAnalysis($expr, $topLevel))
                : null,
            BaseForm::Local => $local === null ? null : $this->localBase($expr, $local, $topLevel),
            BaseForm::JoinedLocal => $writes === null ? null : $this->joinedLocal($expr, $writes, $topLevel),
            BaseForm::Plus => $expr instanceof Plus ? $this->plusBase($expr, $topLevel) : null,
            BaseForm::Merge, BaseForm::Host => $this->apart(
                fn (): ?MethodAnalysis => $this->hostArrayBase($expr, $topLevel),
            ),
            BaseForm::Branches, BaseForm::ClosedMerge => $this->joinedArms($expr, $form, $topLevel),
            null => null,
        };
    }

    /**
     * Whether analyzeArrayExpression() reads an expression as the join of its arms: a branched base or an
     * `array_merge()` no host reads, while a join may be read.
     */
    protected function joinsArms(Expr $expr): bool
    {
        return ($expr instanceof Ternary || $expr instanceof Match_ || $expr instanceof FuncCall)
            && in_array($this->baseForm($expr, $local, $writes), [BaseForm::Branches, BaseForm::ClosedMerge], true);
    }

    /**
     * Whether analyzeArrayExpression() reads an expression, decided without analyzing it: a gate that analyzed a write
     * the walk then analyzes again would count its dropped union arms twice.
     */
    protected function readsAsArray(Expr $expr): bool
    {
        return match ($this->baseForm($expr, $local, $writes)) {
            // plusBase() reads the right with no join.
            BaseForm::Plus => $expr instanceof Plus && $this->readsAsArray($expr->left)
                && SealLedger::suspended(fn (): bool => $this->readsAsArray($expr->right)),
            BaseForm::Local => $local !== null
                && $this->analysisScope()->readingLocal($local[0], fn (): bool => $this->readsAsArray($local[1])),
            BaseForm::Literal, BaseForm::Merge, BaseForm::Host, BaseForm::Branches, BaseForm::ClosedMerge,
            BaseForm::JoinedLocal => true,
            null => false,
        };
    }

    /**
     * Whether a value mentions a local whose read the walk declines where walksBase() admits it, or one an unread
     * write may change first (VariableWrites::unreadWriteRunsBefore()), or whose value walk is under way, but that
     * walk's own direct read: itself, or through a local an earlier write spells from such a read.
     *
     * @param  array<Node\Stmt>  $body  the body holding the read
     * @param  string|null  $own  the local whose walk reads the value, which reads its own reads against that walk
     */
    protected function carriesUnreadBase(Expr $expr, array $body, ?string $own = null): bool
    {
        $seen = [];

        return $this->mentionsUnreadBase($expr, $body, $own, $seen, false);
    }

    /**
     * Each variable a node reads from the body around it: a closure reads only the names it imports, an arrow function
     * each name but its parameters, and a class declared inside reads none.
     *
     * @param  list<string>  $bound  the names an arrow function around the node binds as its parameters
     * @return list<Variable>
     */
    private static function outerVariables(Node $node, array $bound = []): array
    {
        if ($node instanceof Variable) {
            return in_array($node->name, $bound, true) ? [] : [$node];
        }

        if ($node instanceof ClosureExpr) {
            return array_values(array_filter(
                array_map(static fn (ClosureUse $use): Variable => $use->var, $node->uses),
                static fn (Variable $var): bool => ! in_array($var->name, $bound, true),
            ));
        }

        if ($node instanceof ArrowFunction) {
            foreach ($node->params as $param) {
                $bound[] = $param->var instanceof Variable && is_string($param->var->name) ? $param->var->name : '';
            }

            return self::outerVariables($node->expr, $bound);
        }

        if ($node instanceof ClassLike) {
            return [];
        }

        $read = [];

        foreach ($node->getSubNodeNames() as $name) {
            $subs = $node->{$name};

            foreach (is_array($subs) ? $subs : [$subs] as $sub) {
                if ($sub instanceof Node) {
                    array_push($read, ...self::outerVariables($sub, $bound));
                }
            }
        }

        return $read;
    }

    /**
     * Whether a base is a key-built local read past its write in a block that always exits, which only the walk reads.
     */
    private function walksBase(Expr $expr): bool
    {
        $scope = $this->analysisScope();

        return $expr instanceof Variable && is_string($expr->name) && ! $scope->readsLocal($expr->name)
            && $scope->walksFirst($expr) && isset($scope->keyBuiltLocals[$expr->name]);
    }

    /**
     * Reads carriesUnreadBase(): any form around a variable may carry its type, so every variable the value reads from
     * the body counts (outerVariables()), an alias is followed through the writes each read of it spells, and a read of
     * a local whose value walk is under way cannot walk again, but the walk's own direct read, readAgainstWalk()'s.
     *
     * @param  array<Node\Stmt>  $body  the body holding the read
     * @param  array<int, true>  $seen  the reads already followed, by node id
     * @param  bool  $followed  whether the value is a write an alias's read spells
     */
    private function mentionsUnreadBase(Expr $expr, array $body, ?string $own, array &$seen, bool $followed): bool
    {
        $reads = self::outerVariables($expr);

        return array_any($reads, function (Variable $node) use ($body, $own, &$seen, $followed): bool {
            if (! is_string($node->name) || isset($seen[spl_object_id($node)])) {
                return false;
            }

            $seen[spl_object_id($node)] = true;

            $scope = $this->analysisScope();

            // A read of a local whose value walk is under way, but that walk's own direct read, which readAgainstWalk()
            // renames, cannot walk again, so it takes the value from before the block's writes.
            if (($followed || $node->name !== $own) && isset($scope->resolvingLocalVars[$node->name])
                && $scope->walksFirst($node)) {
                return true;
            }

            if ($node->name === $own || $node->name === 'this') {
                return false;
            }

            if (($this->walksBase($node) && $this->walkedBase($node) === null)
                || VariableWrites::unreadWriteRunsBefore($body, $node, $node->name, $scope)
            ) {
                return true;
            }

            foreach ($this->spelledWrites($node, $scope) ?? [] as $write) {
                if ($this->mentionsUnreadBase($write, $body, $own, $seen, true)) {
                    return true;
                }
            }

            return false;
        });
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

        return $scope->readingLocal(
            $expr->name,
            fn (): ?MethodAnalysis => $this->apart(fn (): ?MethodAnalysis => $this->walkedAnalysis($expr, $stmts)),
        );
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
     * A local read through the one write its read sees, with no claim where a write no scan records may run before the
     * read (clearedPastUnreadWrite()).
     *
     * @param  WrittenLocal  $local
     * @return TAnalysis|null
     */
    private function localBase(Expr $read, array $local, bool $topLevel): ?MethodAnalysis
    {
        $base = $this->analysisScope()->readingLocal(
            $local[0],
            fn (): ?MethodAnalysis => $this->analyzeArrayExpression($local[1], $topLevel),
        );

        return $this->clearedPastUnreadWrite($base, $read, $local[0]);
    }

    /**
     * A branched base read as the exclusive join of its arms, or a closed merge as the fold of its arguments.
     *
     * @return TAnalysis|null
     */
    private function joinedArms(Expr $expr, BaseForm $form, bool $topLevel): ?MethodAnalysis
    {
        return $this->remembered('arms'.(int) $topLevel, [$expr], fn () => ArmJoin::read(
            $expr,
            $form,
            $this->analysisScope(),
            fn (Expr $arm): ?MethodAnalysis => $this->analyzeArrayExpression($arm, $topLevel),
            $this->newVariableAnalysis(),
        ));
    }

    /**
     * A local read as the exclusive join of the writes its read sees, with no claim where a write no scan records may
     * run before the read (clearedPastUnreadWrite()).
     *
     * @param  list<Expr>  $writes
     * @return TAnalysis|null
     */
    private function joinedLocal(Expr $read, array $writes, bool $topLevel): ?MethodAnalysis
    {
        if (! $read instanceof Variable || ! is_string($read->name)) {
            return null;
        }

        $scope = $this->analysisScope();
        $base = $scope->readingLocal($read->name, fn (): ?MethodAnalysis => $this->remembered(
            'writes'.(int) $topLevel,
            $writes,
            fn () => ArmJoin::read(
                $read,
                BaseForm::JoinedLocal,
                $scope,
                fn (Expr $write): ?MethodAnalysis => $this->analyzeArrayExpression($write, $topLevel),
                $this->newVariableAnalysis(),
                $writes,
            ),
        ));

        return $this->clearedPastUnreadWrite($base, $read, $read->name);
    }

    /**
     * A local's base with no claim where a write no scan records may run before the read, which localBase() and
     * joinedLocal() share: the writes they read are what was assigned, not what the read sees.
     *
     * @param  TAnalysis|null  $base
     * @return TAnalysis|null
     */
    private function clearedPastUnreadWrite(?MethodAnalysis $base, Expr $read, string $name): ?MethodAnalysis
    {
        if ($base !== null && $read instanceof Variable && KeyMarks::ofAnalysis($base) !== null
            && VariableWrites::unreadWriteReaches($read, $name, $this->analysisScope())) {
            KeyMarks::cleared($base);
        }

        return $base;
    }

    /**
     * The keys one merged array literal sets, each required within its own branch.
     *
     * @return TAnalysis
     */
    private function mergedArrayAnalysis(Array_ $array): MethodAnalysis
    {
        return $this->arrayLiteralAnalysis($array, topLevel: true);
    }

    /**
     * The one classification the gate and the reader read: a literal or a `+` by syntax, a local through its one
     * write or the writes its read sees, and a merge or a host base as the host's gate admits it.
     *
     * @param  WrittenLocal|null  $local  set to the local a `Local` base names
     * @param  list<Expr>|null  $writes  set to the writes a `JoinedLocal` base joins
     */
    private function baseForm(Expr $expr, ?array &$local, ?array &$writes): ?BaseForm
    {
        $local = null;
        $writes = null;

        return BaseForms::classify(
            $expr,
            $this->analysisScope(),
            function (Expr $base) use (&$local): ?BaseForm {
                $local = $this->writtenLocal($base);

                return match (true) {
                    $local !== null => BaseForm::Local,
                    ! $this->hostReadsArrayBase($base) => null,
                    default => $base instanceof FuncCall ? BaseForm::Merge : BaseForm::Host,
                };
            },
            fn (Expr $arm): bool => $arm instanceof Variable ? $this->readsAsArray($arm) : $this->hostReadsArrayBase($arm),
            function (Variable $read) use (&$writes): ?array {
                $writes = $this->spelledWrites($read, $this->analysisScope());

                return $writes;
            },
        );
    }

    /**
     * A join's read the base read under way remembers (BaseReadMemo), so a chain of locals each of whose writes reads
     * the one before reads each join once.
     *
     * @param  list<Expr>  $nodes  the nodes the join reads
     * @param  Closure(): (TAnalysis|null)  $read
     * @return TAnalysis|null
     */
    private function remembered(string $key, array $nodes, Closure $read): ?MethodAnalysis
    {
        $scope = $this->analysisScope();

        return $scope->baseReads()->remembered($key, $nodes, $scope->readingLocals, $read, declined: null);
    }

    /**
     * A call out of the base read under way into the host's readers, whose answers the read does not remember.
     *
     * @template T
     *
     * @param  Closure(): T  $read
     * @return T
     */
    private function apart(Closure $read): mixed
    {
        return $this->analysisScope()->baseReads()->barrier($read);
    }

    /**
     * `$a + $b`, which keeps every key $a sets and takes $b's where $a may lack it, joined as `+=` joins it; null
     * unless both sides read, after refusing the join on the left the gate counted on.
     *
     * @return TAnalysis|null
     */
    private function plusBase(Plus $expr, bool $topLevel): ?MethodAnalysis
    {
        $read = function () use ($expr, $topLevel): ?MethodAnalysis {
            $left = $this->readsAsArray($expr) ? $this->analyzeArrayExpression($expr->left, $topLevel) : null;
            $right = $left === null ? null : SealLedger::unclaimed(
                fn (): ?MethodAnalysis => $this->analyzeArrayExpression($expr->right, $topLevel),
            );

            return $left === null || $right === null
                ? null
                : ArrayUnion::plusAnalyses($left, $right, $left, JoinOptions::union(), $this->plusLeftOut($expr->right));
        };

        // The left's mark ends once the right adds a key, so the sum carries none of the right's claims, and the left's
        // only where it adds none: where one is lost, this base alone reads again. Within a floor the loss costs the
        // body it is in, as it does on develop.
        $sum = SealLedger::withinFloor() ? $read() : SealLedger::unit('plus', $read, KeyMarks::passedIn(...), $read);

        // readsAsArray() told the caller's gate a join on the left reads, so where that failed, the caller's unit fails.
        if ($sum === null && SealLedger::joining() && $this->readsAsArray($expr)) {
            SealLedger::refuse();
        }

        return $sum;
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
