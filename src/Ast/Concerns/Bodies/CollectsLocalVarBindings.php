<?php

declare(strict_types=1);

namespace AbeTwoThree\LaravelTsPublish\Ast\Concerns\Bodies;

use AbeTwoThree\LaravelTsPublish\Ast\Analysis\AnalysisScope;
use AbeTwoThree\LaravelTsPublish\Ast\Analysis\HeldCallables;
use AbeTwoThree\LaravelTsPublish\Ast\Analysis\ModelFills;
use AbeTwoThree\LaravelTsPublish\Ast\Analysis\VariableWrite;
use AbeTwoThree\LaravelTsPublish\Ast\Analysis\VariableWrites;
use AbeTwoThree\LaravelTsPublish\Ast\Calls\ByReferenceEffect;
use AbeTwoThree\LaravelTsPublish\Ast\Concerns\Narrowing\CollectsInstanceofGuards;
use AbeTwoThree\LaravelTsPublish\Ast\Docblocks\PropertyDocblockTypeReader;
use AbeTwoThree\LaravelTsPublish\Ast\Parsing\StatementBlocks;
use AbeTwoThree\LaravelTsPublish\Ast\Receivers\CollectionSteps;
use AbeTwoThree\LaravelTsPublish\Ast\Receivers\ReceiverClassResolver;
use AbeTwoThree\LaravelTsPublish\Ast\Values\ValueResolver;
use AbeTwoThree\LaravelTsPublish\Facades\TsTypeString;
use AbeTwoThree\LaravelTsPublish\ModelAttributeResolver;
use Closure;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Enumerable;
use PhpParser\Node;
use PhpParser\Node\ArrayItem;
use PhpParser\Node\ClosureUse;
use PhpParser\Node\Expr;
use PhpParser\Node\Expr\Array_;
use PhpParser\Node\Expr\ArrayDimFetch;
use PhpParser\Node\Expr\ArrowFunction;
use PhpParser\Node\Expr\Assign;
use PhpParser\Node\Expr\AssignOp;
use PhpParser\Node\Expr\AssignOp\Coalesce as CoalesceAssign;
use PhpParser\Node\Expr\BinaryOp;
use PhpParser\Node\Expr\Cast;
use PhpParser\Node\Expr\Closure as ClosureExpr;
use PhpParser\Node\Expr\ConstFetch;
use PhpParser\Node\Expr\List_;
use PhpParser\Node\Expr\NullsafePropertyFetch;
use PhpParser\Node\Expr\PropertyFetch;
use PhpParser\Node\Expr\Variable;
use PhpParser\Node\Identifier;
use PhpParser\Node\Param;
use PhpParser\Node\Scalar\InterpolatedString;
use PhpParser\Node\Stmt\Block;
use PhpParser\Node\Stmt\Case_;
use PhpParser\Node\Stmt\Catch_;
use PhpParser\Node\Stmt\ClassLike;
use PhpParser\Node\Stmt\Else_;
use PhpParser\Node\Stmt\ElseIf_;
use PhpParser\Node\Stmt\Expression as ExpressionStmt;
use PhpParser\Node\Stmt\Function_;
use PhpParser\Node\Stmt\If_;
use PhpParser\Node\Stmt\TryCatch;
use PhpParser\NodeFinder;

/**
 * The one sequence that seeds a method's or a closure's body, seedBody(), from one VariableWrites scan its passes
 * share. Every reader of a body seeds it here, so each reads the body's variables the same way.
 *
 * @phpstan-type KeptWrites = list<array{string, ByReferenceForm}>
 * @phpstan-type PartitionedWrites = array{NamedWrites, KeptWrites}
 * @phpstan-type JoinedState = array{list<Expr>|null, bool, bool, list<Expr>|null}
 * @phpstan-type ExitingBlockLookup = Closure(Node): (non-empty-list<Node\Stmt>|null)
 *
 * @phpstan-import-type ByReferenceForm from AnalysisScope
 * @phpstan-import-type BindingGap from AnalysisScope
 * @phpstan-import-type NamedWrite from VariableWrites
 * @phpstan-import-type NamedWrites from VariableWrites
 *
 * @internal
 */
trait CollectsLocalVarBindings
{
    use CollectsInstanceofGuards;

    /**
     * Seed a body once its parameters are bound: its own locals, top-level and block-scoped, the end of each binding it
     * came in with at the write that replaces it, then its guards, all from one scan of its writes.
     *
     * A local shadows an outer binding of its name however often the body writes it; a method body starts with none.
     * A by-reference call that keeps a value in some form writes none: its form is recorded for the read to check.
     *
     * @param  array<Node\Stmt>  $stmts
     * @param  ClosureExpr|null  $closure  the closure whose body the statements are, whose writes end what it captured
     */
    protected function seedBody(array $stmts, AnalysisScope $scope, ?ClosureExpr $closure = null): void
    {
        $scope->enterBody($stmts);
        $writes = VariableWrites::of($stmts, $scope);
        $exitingBlock = $this->exitingBlocks($stmts);
        [$replacing, $kept] = $this->partitionWrites($writes, $stmts, $scope, $exitingBlock);
        $binding = $this->bindingWrites($replacing, $scope);

        foreach ($binding as [$name]) {
            unset(
                $scope->localVarBindings[$name],
                $scope->varDocBindings[$name],
                $scope->byReferenceForms[$name],
                $scope->keyBuiltLocals[$name],
                $scope->walkFirstSpans[$name],
            );

            // An outer block local's span may cover this body, as a closure in that block. A bound name's gap holds the
            // value its block wrote, which a closure capturing it still reads before its own write.
            if (! $scope->bindsName($name)) {
                unset($scope->bindingGaps[$name]);
            }
        }

        if ($closure !== null) {
            $this->endCapturedBindings($closure, $stmts, $scope, $binding);
        }

        // A value read of a parameter the body writes cannot vouch for the keys its argument held (boundValue()).
        foreach (array_keys($scope->sealTemplates) as $name) {
            if (VariableWrites::mayWrite($stmts, $name, $writes, $scope)) {
                $scope->writtenTemplates[$name] = true;
            }
        }

        // A name no write but preg_match() reaches holds the matches past a call that surely replaced what it held.
        $written = array_column([...$binding, ...array_filter(
            $kept,
            fn (array $write): bool => $write[1]['effect'] !== ByReferenceEffect::WritesMatches,
        )], 0);

        foreach ($kept as [$name, $form]) {
            if ($form['effect'] !== ByReferenceEffect::KeepsAny) {
                $scope->byReferenceForms[$name][] = [...$form, 'sole' => ! in_array($name, $written, true)];
            }
        }

        $parked = null;
        $this->collectLocalVarBindings($stmts, $scope, $binding, $parked);
        $this->bindBlockLocals($stmts, $scope, $binding, $parked);
        // After the locals: keepsBinding() reads the `@var` spans they record.
        $ended = $this->endBindingsAtWrites($stmts, $scope, $writes, $exitingBlock);
        $parameters = $closure === null ? [] : $this->parameterNames($closure);
        // Before the join, which has a key-built local's reads past its write in a block that always exits walk first;
        // elsewhere a read the join binds takes that value, and only the reads it leaves unbound walk the key writes.
        $this->collectKeyBuiltLocals($stmts, $scope, $binding, $exitingBlock);
        $this->bindJoinedLocals($stmts, $scope, $binding, $ended, $parameters, $exitingBlock);
        // A call that keeps a value leaves it an array or a number, so it ends no guard's class or non-null proof; a
        // member write may null a member a guard proves.
        $this->collectInstanceofGuards($stmts, $scope, $replacing);
    }

    /**
     * Record top-level `$var = expr;` statements, and the type an inline `@var` on one declares. The expression binding
     * skips a variable written more than once: this flat list can't tell which write is live at a given return branch,
     * so binding one risks a wrong-but-plausible type instead of unknown.
     *
     * A by-reference call that keeps the value in some form is no write here; seedBody() records the form it keeps.
     *
     * @param  array<Node\Stmt>  $stmts
     * @param  NamedWrites|null  $writes  the body's writes that replace a variable, when the caller has sorted them
     * @param  list<ArrowFunction|ClosureExpr>|null  $parked  the body's closures that never run, once read
     */
    protected function collectLocalVarBindings(
        array $stmts,
        AnalysisScope $scope,
        ?array $writes = null,
        ?array &$parked = null,
    ): void {
        $writes ??= $this->bindingWrites($this->partitionWrites(
            VariableWrites::of($stmts, $scope),
            $stmts,
            $scope,
        )[0], $scope);
        $writeCounts = array_count_values(array_column($writes, 0));

        foreach ($stmts as $stmt) {
            if (! $stmt instanceof ExpressionStmt
                || ! $stmt->expr instanceof Assign
                || ! $stmt->expr->var instanceof Variable
                || ! is_string($stmt->expr->var->name)
            ) {
                continue;
            }

            $name = $stmt->expr->var->name;
            ModelFills::mark($stmt->expr->expr, $name, $stmts, $writes, $scope, $parked);

            if (($writeCounts[$name] ?? 0) === 1) {
                $scope->localVarBindings[$name] = $stmt->expr->expr;
            }

            $this->bindDeclaredType($stmt, $stmt->expr, $name, $stmts, $writes, $scope);
        }
    }

    /**
     * Bind each `$x = …;` a nested block holds, and the type an inline `@var` on it declares, for the reads past it up
     * to its block's end or the start of that block's statement holding the next write: a block may not run, and a loop
     * runs it again. A name holding a parameter's or a seeded binding keeps the rules endBindingsAtWrites() sets.
     *
     * @param  array<Node\Stmt>  $stmts
     * @param  NamedWrites  $writes  the body's writes that replace a variable
     * @param  list<ArrowFunction|ClosureExpr>|null  $parked  the body's closures that never run, once read
     */
    protected function bindBlockLocals(array $stmts, AnalysisScope $scope, array $writes, ?array &$parked = null): void
    {
        foreach ($stmts as $stmt) {
            foreach (StatementBlocks::inner($stmt) as $block) {
                $this->bindBlock($block, $stmts, $scope, $writes, $parked);
            }
        }
    }

    /**
     * Bind each local the body writes more than once for the reads between its writes: past a top-level `$x = …;` the
     * value it assigns, past a statement whose writes are all nested `$x = …` the values before it and theirs, and past
     * a `try` what its body, a catch and its finally leave. Any other write leaves it unbound until such a write.
     *
     * Past an `if` whose every branch, `else` included, ends assigning the local or leaves the function, a read takes
     * only what those branches assign, a local's one write in such a branch included.
     *
     * A name a reference can write through, made by `=&`, `use (&$x)`, `global`, `static` or `foreach (… as &$x)`, is
     * never joined: another name or a closure may write it at any point, as blockSpanEnd() also declines.
     *
     * A parameter, or a seeded name, starts holding its binding, which nested writes join for a value read only. While
     * it holds, a write of another kind, or its own `$x = …;` where it binds no value, stops the walk, leaving the rest
     * to endBindingsAtWrites(); else that `$x = …;` replaces the value. Past an ending write it walks as a local.
     *
     * Its walk also goes into each block a statement holds, for the reads there, where such an `$x = …;` joins the
     * binding it leaves standing instead.
     *
     * A closure's parameter nothing binds starts holding what its call passed, which no receiver keeps.
     *
     * @param  array<Node\Stmt>  $stmts
     * @param  NamedWrites  $writes  the body's writes that replace a variable
     * @param  array<string, Node>  $ended  the write that ended each binding, from endBindingsAtWrites()
     * @param  list<string>  $parameters  the names of the parameters of the closure whose body the statements are
     * @param  ExitingBlockLookup|null  $exitingBlock  the body's lookup, when the caller has made one
     */
    protected function bindJoinedLocals(
        array $stmts,
        AnalysisScope $scope,
        array $writes,
        array $ended = [],
        array $parameters = [],
        ?Closure $exitingBlock = null,
    ): void {
        $exitingBlock ??= $this->exitingBlocks($stmts);
        $byName = [];

        foreach ($writes as $write) {
            $byName[$write[0]][] = $write;
        }

        foreach ($byName as $name => $own) {
            $name = (string) $name;
            $bound = $scope->bindsName($name);
            // Only a nested write needs the join: a parameter assigned at the top level alone reads as a local.
            $passed = ! $bound && in_array($name, $parameters, true)
                && array_any($own, fn (array $write): bool => ! $this->isStatementOf($stmts, $write[1]));

            if (array_any($own, fn (array $write): bool => $write[3]->makesReference())) {
                continue;
            }

            if ($bound || $passed || count($own) > 1 || $this->writesOnlyInIf($stmts, $own[0][1])) {
                $initial = match (true) {
                    $bound => [[], true, true, []],
                    $passed => [[], true, false, []],
                    default => [null, false, false, null],
                };
                $this->joinStatements($name, $stmts, $exitingBlock, $own, $ended[$name] ?? null, $initial, null, $scope);
            }
        }
    }

    /**
     * Record each local the body assigns whole and builds by key, unset() or `+=`, or assigns literals only, the first
     * at its top level, then writes whole or by reference in a block that always exits, for a read no join binds to
     * walk. A name a binding holds, or a reference can write through, is left out.
     *
     * @param  array<Node\Stmt>  $stmts
     * @param  NamedWrites  $writes  the body's writes that replace a variable
     * @param  ExitingBlockLookup|null  $exitingBlock  the body's lookup, when the caller has made one
     */
    protected function collectKeyBuiltLocals(
        array $stmts,
        AnalysisScope $scope,
        array $writes,
        ?Closure $exitingBlock = null,
    ): void {
        $assigned = [];
        $keyed = [];
        $referenced = [];
        $literal = [];
        $topLevel = [];
        $exiting = [];

        foreach ($writes as [$name, $node, $target, $kind]) {
            if ($kind->makesReference()) {
                $referenced[$name] = true;
            } elseif ($kind === VariableWrite::Replaces) {
                $assigned[$name] = true;
                $literal[$name] = ($literal[$name] ?? true) && $node instanceof Assign && $node->expr instanceof Array_;
            } elseif ($target instanceof ArrayDimFetch || $node instanceof AssignOp\Plus) {
                $keyed[$name] = true;
            }

            $offset = $node->getStartFilePos();

            if ($kind === VariableWrite::Replaces && $this->isStatementOf($stmts, $node)) {
                $topLevel[$name] = min($topLevel[$name] ?? PHP_INT_MAX, $offset);
            } elseif (($kind === VariableWrite::Replaces || $kind === VariableWrite::ByReference)
                && $exitingBlock !== null && $exitingBlock($node) !== null
            ) {
                $exiting[$name] = min($exiting[$name] ?? PHP_INT_MAX, $offset);
            }
        }

        // Before its first top-level write a local may be unset, which the walk would read as `[]`.
        foreach ($exiting as $name => $offset) {
            if (($literal[$name] ?? false) && ($topLevel[$name] ?? PHP_INT_MAX) < $offset) {
                $keyed[$name] = true;
            }
        }

        foreach (array_keys(array_diff_key(array_intersect_key($assigned, $keyed), $referenced)) as $name) {
            $name = (string) $name;

            if (! isset($scope->localVarBindings[$name]) && ! $scope->bindsName($name)) {
                $scope->keyBuiltLocals[$name] = array_values($stmts);
            }
        }
    }

    /**
     * End each binding a name came into the body with, a parameter's or a seeded one, at the body's first write that
     * replaces the variable with a value naming a class the binding does not hold, or a value binding's own top-level
     * `$x = …;`; a later read takes what the body wrote. Else a value naming no class leaves it, as all that is known.
     *
     * A top-level `$x = …;` ends it past its own statement, so the reads its value makes keep the old binding; a write
     * nested in a statement ends it where that statement starts, since a loop can run the write before a read. A write
     * in an `if` or `switch` block that always leaves the function (exitingBlocks()) ends it inside that block alone.
     *
     * @param  array<Node\Stmt>  $stmts
     * @param  NamedWrites|null  $writes  the body's writes, when the caller has scanned them
     * @param  ExitingBlockLookup|null  $exitingBlock  the body's lookup, when the caller has made one
     * @return array<string, Node> the write that ended each binding a write ended
     */
    protected function endBindingsAtWrites(
        array $stmts,
        AnalysisScope $scope,
        ?array $writes = null,
        ?Closure $exitingBlock = null,
    ): array {
        if (! $scope->bindsAnyName()) {
            return [];
        }

        $ended = [];
        $writes ??= VariableWrites::of($stmts, $scope);
        $exitingBlock ??= $this->exitingBlocks($stmts);

        foreach ($writes as [$name, $node, $target, $kind]) {
            // A write past an end already recorded cannot move it earlier.
            if (! $scope->bindsName($name)
                || (isset($scope->bindingEnds[$name]) && $node->getStartFilePos() > $scope->bindingEnds[$name])
                || ! $this->replacesVariable($target, $name)
            ) {
                continue;
            }

            $form = VariableWrites::byReferenceForm($node, $target, $writes, $stmts, $scope);

            if ($this->keepsBinding($name, $node, $kind, $form, $scope, $this->isStatementOf($stmts, $node))) {
                continue;
            }

            $block = $exitingBlock($node);
            $end = $this->endWithin($block ?? $stmts, $node);

            if ($end === null) {
                continue;
            }

            if ($block === null) {
                if ($end < ($scope->bindingEnds[$name] ?? PHP_INT_MAX)) {
                    $ended[$name] = $node;
                }

                $scope->bindingEnds[$name] = min($scope->bindingEnds[$name] ?? $end, $end);

                continue;
            }

            // A write nested in a block that falls through, or a `??=`, may leave the old binding standing past it.
            $nested = ! $this->isStatementOf($block, $node);
            $assigned = ($kind === VariableWrite::Replaces || $kind === VariableWrite::Coalesces)
                && ($node instanceof Assign || $node instanceof CoalesceAssign);
            $this->addGap($scope, $name, [
                $end,
                $block[array_key_last($block)]->getEndFilePos(),
                $assigned ? [$node->expr] : null,
                $nested || $kind === VariableWrite::Coalesces,
                false,
            ]);
        }

        return $ended;
    }

    /**
     * Bind a variable to the type an inline `@var` on its assignment declares, for the reads after that statement and
     * before the top-level statement holding its next write. A top-level statement runs once, so an earlier one never
     * sees a later write; a loop holding both is one statement, so the span ends where it starts, not at the write.
     *
     * @param  array<Node\Stmt>  $stmts
     * @param  NamedWrites  $writes
     */
    private function bindDeclaredType(
        ExpressionStmt $assignment,
        Assign $assign,
        string $name,
        array $stmts,
        array $writes,
        AnalysisScope $scope,
    ): void {
        if ($assignment->getDocComment() === null) {
            return;
        }

        $before = null;

        foreach (VariableWrites::from($name, $assignment->getStartFilePos(), $writes) as [, $write]) {
            if ($write === $assign) {
                continue;
            }

            foreach ($stmts as $stmt) {
                if ($stmt->getStartFilePos() <= $write->getStartFilePos() && $write->getEndFilePos() <= $stmt->getEndFilePos()) {
                    $before = min($before ?? $stmt->getStartFilePos(), $stmt->getStartFilePos());

                    break;
                }
            }
        }

        // A second write in the assigning statement itself may be the one its reads see.
        if ($before !== null && $before <= $assignment->getStartFilePos()) {
            return;
        }

        $this->bindDeclaredSpan($assignment, $assign, $name, $assignment->getEndFilePos(), $before, $scope);
    }

    /**
     * Bind a variable to the type an inline `@var` on its assignment declares, for the reads past $after and, when it
     * is set, before $before.
     *
     * @param  bool  $boundLast  the write of a parameter's or a seeded name that ends its block
     */
    private function bindDeclaredSpan(
        ExpressionStmt $assignment,
        Assign $assign,
        string $name,
        int $after,
        ?int $before,
        AnalysisScope $scope,
        bool $boundLast = false,
    ): void {
        $tag = $this->varTag($assignment, $name, $scope);

        if ($tag === null) {
            return;
        }

        $binding = [
            'type' => $tag[0],
            'context' => $scope->declaringFileClass,
            'after' => $after,
            'before' => $before,
            'expr' => $assign->expr,
        ];
        $binding = $tag[1] ? [...$binding, 'relative' => true] : $binding;
        $scope->varDocBindings[$name][] = $boundLast ? [...$binding, 'boundLast' => true] : $binding;
    }

    /**
     * The type an inline `@var` on an assignment declares for a name, and whether it spells `self`, `static` or
     * `parent`; null where it has none for that name.
     *
     * @return array{string, bool}|null
     */
    private function varTag(ExpressionStmt $assignment, string $name, AnalysisScope $scope): ?array
    {
        $doc = $assignment->getDocComment();
        $tag = $doc === null ? null : resolve(PropertyDocblockTypeReader::class)->extractVarTag(
            $doc->getText(),
            $scope->declaringFileClass,
            $scope->relativeClassNames(),
        );

        return $tag === null || ($tag[1] !== null && $tag[1] !== $name) ? null : [$tag[0], $tag[2]];
    }

    /**
     * Bind the assignments of one nested block, then those of the blocks its statements hold.
     *
     * @param  array<Node\Stmt>  $block
     * @param  array<Node\Stmt>  $body  the whole body, for the writes that fill a `new` model a local holds
     * @param  NamedWrites  $writes
     * @param  list<ArrowFunction|ClosureExpr>|null  $parked  the body's closures that never run, once read
     */
    private function bindBlock(array $block, array $body, AnalysisScope $scope, array $writes, ?array &$parked): void
    {
        foreach ($block as $stmt) {
            if ($stmt instanceof ExpressionStmt
                && $stmt->expr instanceof Assign
                && $stmt->expr->var instanceof Variable
                && is_string($stmt->expr->var->name)
            ) {
                ModelFills::mark($stmt->expr->expr, $stmt->expr->var->name, $body, $writes, $scope, $parked);
                $this->bindBlockAssignment($stmt, $stmt->expr, $stmt->expr->var->name, $block, $scope, $writes);
            }

            foreach (StatementBlocks::inner($stmt) as $inner) {
                $this->bindBlock($inner, $body, $scope, $writes, $parked);
            }
        }
    }

    /**
     * Bind one nested `$x = …;` for the reads past its statement, up to the end of its block or the start of the
     * block's statement holding the name's next write.
     *
     * @param  non-empty-array<Node\Stmt>  $block
     * @param  NamedWrites  $writes
     */
    private function bindBlockAssignment(
        ExpressionStmt $statement,
        Assign $assign,
        string $name,
        array $block,
        AnalysisScope $scope,
        array $writes,
    ): void {
        $after = $statement->getEndFilePos();
        $end = $this->blockSpanEnd($name, $after, $block, $writes);

        // With nothing of its block past it, the `@var` still types the value a join carries past the block.
        if ($end === null) {
            return;
        }

        $this->bindDeclaredSpan($statement, $assign, $name, $after, $end + 1, $scope, $end <= $after && $scope->bindsName($name));

        if ($end > $after && ! $scope->bindsName($name)) {
            $scope->bindingGaps[$name][] = [$after, $end, [$assign->expr], false, false];
        }
    }

    /**
     * Where the span of a block's write past $after ends: before the block's statement holding the name's next write,
     * else at the block's end. Null where another name or a closure can write the variable through a reference.
     *
     * @param  non-empty-array<Node\Stmt>  $block
     * @param  NamedWrites  $writes
     */
    private function blockSpanEnd(string $name, int $after, array $block, array $writes): ?int
    {
        $end = $block[array_key_last($block)]->getEndFilePos();

        foreach ($writes as [$written, $node, , $kind]) {
            if ($written !== $name) {
                continue;
            }

            if ($kind->makesReference()) {
                return null;
            }

            $holder = $node->getStartFilePos() > $after
                ? array_find($block, fn (Node\Stmt $later): bool => StatementBlocks::encloses($later, $node))
                : null;
            $end = $holder === null ? $end : min($end, $holder->getStartFilePos() - 1);
        }

        return $end;
    }

    /**
     * End each outer binding of a name a closure's body assigns, past that body's first `$x = …` of it, unless the
     * closure declares the name or imports it by reference: from there the name is the closure's own variable.
     *
     * @param  array<Node\Stmt>  $stmts
     * @param  NamedWrites  $writes  the body's writes that replace a variable
     */
    private function endCapturedBindings(ClosureExpr $closure, array $stmts, AnalysisScope $scope, array $writes): void
    {
        $own = [
            ...array_map(
                fn (Param $param): mixed => $param->var instanceof Variable ? $param->var->name : null,
                $closure->params,
            ),
            ...array_map(fn (ClosureUse $use): mixed => $use->byRef ? $use->var->name : null, $closure->uses),
        ];

        foreach ($writes as [$name, $node, , $kind]) {
            $end = $this->endWithin($stmts, $node);

            if ($kind !== VariableWrite::Replaces || $end === null || in_array($name, $own, true)
                || ! $scope->bindsName($name) || ($scope->bindingEnds[$name] ?? PHP_INT_MAX) <= $end
            ) {
                continue;
            }

            $scope->bindingEnds[$name] = $end;
            $this->clipSpans($scope, $name, $end);
        }
    }

    /**
     * The names a closure's parameters declare.
     *
     * @return list<string>
     */
    private function parameterNames(ClosureExpr $closure): array
    {
        $names = [];

        foreach ($closure->params as $param) {
            if ($param->var instanceof Variable && is_string($param->var->name)) {
                $names[] = $param->var->name;
            }
        }

        return $names;
    }

    /**
     * Cut a name's binding gaps and guards off at an offset, dropping each left holding no read.
     */
    private function clipSpans(AnalysisScope $scope, string $name, int $end): void
    {
        $gaps = [];
        $guards = [];

        foreach ($scope->bindingGaps[$name] ?? [] as $gap) {
            $gap[1] = min($gap[1], $end);
            $gaps = $gap[0] < $gap[1] ? [...$gaps, $gap] : $gaps;
        }

        // A clipped proof is bounded, so it is no longer one an arm makes.
        foreach ($scope->varGuardBindings[$name] ?? [] as $guard) {
            $guard['before'] = min($guard['before'] ?? $end, $end);
            unset($guard['arm']);
            $guards = $guard['after'] < $guard['before'] ? [...$guards, $guard] : $guards;
        }

        unset($scope->bindingGaps[$name], $scope->varGuardBindings[$name]);

        if ($gaps !== []) {
            $scope->bindingGaps[$name] = $gaps;
        }

        if ($guards !== []) {
            $scope->varGuardBindings[$name] = $guards;
        }
    }

    /**
     * Whether a write leaves a binding standing. `.=` or `++` keeps the kind of value held; an assignment or `??=`
     * keeps it unless its value names a class the binding does not hold, other or fewer classes than a declared one,
     * or values other than a collection binding's models. An inline `@var` answers where its value names none.
     *
     * @param  ByReferenceForm|null  $form  what a by-reference call or `foreach` leaves, when one makes the write
     * @param  bool  $topLevel  the write is a statement of the body itself, not of a block
     */
    private function keepsBinding(
        string $name,
        Node $node,
        VariableWrite $kind,
        ?array $form,
        AnalysisScope $scope,
        bool $topLevel,
    ): bool {
        if ($kind === VariableWrite::Compounds) {
            return true;
        }

        $element = $scope->varCollectionBindings[$name]['modelFqcn'] ?? null;
        $classes = match (true) {
            isset($scope->varModelBindings[$name]) => [$scope->varModelBindings[$name]],
            isset($scope->varClassBindings[$name]) => $scope->varClassBindings[$name],
            isset($scope->requestVarNames[$name]) => [$scope->requestVarNames[$name]],
            default => null,
        };
        $declared = $scope->varDeclaredBindings[$name] ?? null;

        // preg_match() may not run unless it is a statement of the body, and a skipped call leaves the binding.
        if ($form !== null && $form['effect'] === ByReferenceEffect::WritesMatches) {
            return ! $topLevel;
        }

        // A by-reference call keeps only an array or a number, never the object a class binding holds.
        if ($form !== null) {
            return $form['effect'] === ByReferenceEffect::KeepsAny
                || ($form['effect'] !== ByReferenceEffect::Replaces && $classes === null && $declared === null && $element === null);
        }

        // A `foreach` target, `catch`, `unset()` or destructuring write holds a value this does not read.
        if (($kind !== VariableWrite::Replaces && $kind !== VariableWrite::Coalesces)
            || (! $node instanceof Assign && ! $node instanceof CoalesceAssign)
        ) {
            return false;
        }

        // A value binding holds no class a receiver keeps, so its own `$x = …;` replaces it past that statement.
        if ($topLevel && $kind === VariableWrite::Replaces && $this->bindsValueOnly($name, $scope)) {
            return false;
        }

        $resolver = resolve(ReceiverClassResolver::class);
        $span = $node instanceof Assign
            ? array_find($scope->varDocBindings[$name] ?? [], fn (array $binding): bool => $binding['expr'] === $node->expr)
            : null;
        $held = $span === null ? $resolver->resolve($node->expr, $scope) : $resolver->resolveDeclared($name, $span, $scope);

        return match (true) {
            // A step such as pluck() or groupBy() replaces a collection's models, though the resolver may name nothing.
            $element !== null && CollectionSteps::replacesItems($node->expr) => false,
            $held === null => true,
            $classes !== null => $held->within($classes),
            // A write holding fewer of a declared union's classes ends it, so a later read takes the narrower value.
            $declared !== null => $held->within($declared) && array_all(
                $declared,
                fn (string $class): bool => array_any($held->classes, fn (string $heldClass): bool => is_a($class, $heldClass, true)),
            ),
            // A collection naming no element, as `collect()` or `merge()` hands back, still holds the models.
            $element !== null => $held->within([Enumerable::class])
                && ($held->elementModel === null || is_a($held->elementModel, $element, true)),
            default => false,
        };
    }

    /**
     * Whether a node is the expression of one of the statements, `$x = …;` itself rather than a write nested in one.
     *
     * @param  array<Node\Stmt>  $stmts
     */
    private function isStatementOf(array $stmts, Node $node): bool
    {
        return array_any($stmts, fn (Node\Stmt $stmt): bool => $stmt instanceof ExpressionStmt && $stmt->expr === $node);
    }

    /**
     * Split a body's writes into those that replace a variable's value and the by-reference ones that keep it in some
     * form, each with the form it keeps.
     *
     * @param  NamedWrites  $writes
     * @param  array<Node>  $stmts  the body the writes were scanned from
     * @param  ExitingBlockLookup|null  $exitingBlock  the body's lookup, when the caller has made one
     * @return PartitionedWrites
     */
    private function partitionWrites(array $writes, array $stmts, AnalysisScope $scope, ?Closure $exitingBlock = null): array
    {
        $exitingBlock ??= $this->exitingBlocks($stmts);
        [$replacing, $formed] = VariableWrites::partition($writes, $stmts, $scope);
        $kept = [];

        foreach ($formed as [$write, $form]) {
            // A read before the call, such as a copy's, sees the value it held; a call in a block that returns
            // leaves the reads past that block alone, as a binding end or gap does.
            $block = $exitingBlock($write[1]);
            $form['after'] = $this->endWithin($block ?? $stmts, $write[1]) ?? PHP_INT_MIN;
            $form['before'] = $block === null ? null : $block[array_key_last($block)]->getEndFilePos();
            $kept[] = [$write[0], $form];
        }

        return [$replacing, $kept];
    }

    /**
     * The writes that replace what a variable holds, but each through a member or an offset of a variable holding only
     * models: Laravel stores the write as an attribute of the same model, so the binding stands.
     *
     * @param  NamedWrites  $writes  the body's writes that replace a variable
     * @return NamedWrites
     */
    private function bindingWrites(array $writes, AnalysisScope $scope): array
    {
        $holdsModels = [];

        foreach ($writes as [$name, , , $kind]) {
            if ($kind === VariableWrite::MemberOrOffset && $name !== 'this') {
                $holdsModels[$name] ??= $this->holdsOnlyModels($name, $writes, $scope);
            }
        }

        return array_values(array_filter(
            $writes,
            fn (array $write): bool => $write[3] !== VariableWrite::MemberOrOffset
                || ! ($holdsModels[$write[0]] ?? false),
        ));
    }

    /**
     * Whether every value a name holds in the body is a model, which each write through it leaves holding it: the
     * binding it came in with, if any, and each value the body assigns it, where no write of another kind gives it a
     * value the scan cannot read, and each member or key write stores a value its column holds.
     *
     * @param  NamedWrites  $writes  the body's writes that replace a variable
     */
    private function holdsOnlyModels(string $name, array $writes, AnalysisScope $scope): bool
    {
        $declared = $scope->varClassBindings[$name] ?? $scope->varDeclaredBindings[$name] ?? null;
        $bound = $scope->closureParamExprBindings[$name] ?? $scope->localVarBindings[$name] ?? null;
        $classes = match (true) {
            isset($scope->varModelBindings[$name]) => [$scope->varModelBindings[$name]],
            $declared !== null => $declared,
            $bound === null && $scope->bindsName($name) => null,
            default => [],
        };
        $values = $classes === [] && $bound !== null ? [$bound] : [];
        $through = [];

        foreach ($writes as [$written, $node, , $kind]) {
            if ($written === $name && $kind === VariableWrite::MemberOrOffset) {
                $through[] = $node;
            } elseif ($written === $name && ($kind === VariableWrite::Replaces || $kind === VariableWrite::Coalesces)
                && ($node instanceof Assign || $node instanceof CoalesceAssign)
            ) {
                $values[] = $node->expr;
            } elseif ($written === $name) {
                return false;
            }
        }

        $nullable = TsTypeString::hasNullArm($scope->varValueBindings[$name]['type'] ?? '');

        foreach ($values as $value) {
            $held = $classes === null ? null : resolve(ReceiverClassResolver::class)->resolve($value, $scope);
            $classes = $held === null ? null : [...$classes, ...$held->classes];
            $nullable = $nullable || $held?->shortCircuits || new NodeFinder()->findFirst(
                $value,
                fn (Node $node): bool => $node instanceof ConstFetch && $node->name->toLowerString() === 'null',
            ) !== null;
        }

        $models = array_values(array_unique($classes ?? []));

        // A key write on null makes the variable an array.
        return $models !== [] && array_all($models, fn (string $class): bool => is_a($class, Model::class, true))
            && array_all($through, fn (Node $node): bool => ! ($nullable && (ModelFills::writtenMember($node)[2] ?? false))
                && ModelFills::keepsModelThrough($node, $name, $models, $scope));
    }

    /**
     * A lookup of the statements of the innermost `if`, `elseif`, `else` or `case` block of a body holding a node that
     * always leaves the function, or null when none does, which reads the body once, at its first call.
     *
     * @param  array<Node>  $stmts
     * @return ExitingBlockLookup
     */
    private function exitingBlocks(array $stmts): Closure
    {
        /** @var list<non-empty-list<Node\Stmt>>|null $blocks */
        $blocks = null;

        return function (Node $node) use ($stmts, &$blocks): ?array {
            $blocks ??= $this->blocksThatExit($stmts);
            $innermost = null;

            foreach ($blocks as $block) {
                if (array_any($block, fn (Node\Stmt $stmt): bool => StatementBlocks::encloses($stmt, $node))
                    && ($innermost === null || $block[0]->getStartFilePos() > $innermost[0]->getStartFilePos())
                ) {
                    $innermost = $block;
                }
            }

            return $innermost;
        };
    }

    /**
     * The statements of each `if`, `elseif`, `else` or `case` block of a body that always leaves the function, in the
     * order the body holds them. A block inside a nested function leaves that function, and one inside a `try` whose
     * `catch` or `finally` can run after it may resume past it, so neither is one.
     *
     * @param  array<Node>  $stmts
     * @return list<non-empty-list<Node\Stmt>>
     */
    private function blocksThatExit(array $stmts): array
    {
        $finder = new NodeFinder;
        $enclosures = $finder->find($stmts, fn (Node $around): bool => $around instanceof ClosureExpr
            || $around instanceof ArrowFunction || $around instanceof Function_ || $around instanceof ClassLike
            || ($around instanceof TryCatch && ($around->catches !== [] || $around->finally !== null)));
        $blocks = [];

        foreach ($finder->find($stmts, fn (Node $owner): bool => $owner instanceof If_ || $owner instanceof ElseIf_
            || $owner instanceof Else_ || $owner instanceof Case_) as $owner) {
            /** @var If_|ElseIf_|Else_|Case_ $owner */
            $block = array_values($owner->stmts);

            if ($block !== []
                && ! array_any($enclosures, fn (Node $around): bool => StatementBlocks::encloses($around, $owner))
                && $this->alwaysExits($block)
            ) {
                $blocks[] = $block;
            }
        }

        return $blocks;
    }

    /**
     * Record a gap for a name, joining the values of another write that opens the same span, since either may land.
     *
     * @param  BindingGap  $gap
     */
    private function addGap(AnalysisScope $scope, string $name, array $gap): void
    {
        foreach ($scope->bindingGaps[$name] ?? [] as $index => $known) {
            if ($known[0] === $gap[0] && $known[1] === $gap[1]) {
                $scope->bindingGaps[$name][$index] = [
                    $gap[0],
                    $gap[1],
                    $known[2] === null || $gap[2] === null ? null : [...$known[2], ...$gap[2]],
                    true,
                    $known[4] && $gap[4],
                ];

                return;
            }
        }

        $scope->bindingGaps[$name][] = $gap;
    }

    /**
     * Walk one list of statements for the values a name may hold, from a state it holds past $from, recording a gap for
     * the reads between the statements that write it, and give the state past the list; null where a parameter's walk
     * stops.
     *
     * @param  array<Node\Stmt>  $stmts  the list walked
     * @param  ExitingBlockLookup  $exitingBlock  the whole body's, whose blocks that always exit a write in them leaves
     * @param  NamedWrites  $writes  the name's own writes
     * @param  Node|null  $ender  the write that ended the name's binding, if one did
     * @param  JoinedState  $state  the values the name may hold, null for none the scan knows, whether the binding it
     *                              came in with may still hold, whether a receiver keeps that binding, and in a
     *                              parameter's walk the values nested writes added, null in a local's
     * @param  bool  $inBlock  the list is a block a parameter's walk descended into, past which the walk goes on
     * @return JoinedState|null
     */
    private function joinStatements(
        string $name,
        array $stmts,
        Closure $exitingBlock,
        array $writes,
        ?Node $ender,
        array $state,
        ?int $from,
        AnalysisScope $scope,
        bool $inBlock = false,
    ): ?array {
        $after = $from;

        foreach ($stmts as $stmt) {
            $held = array_values(array_filter($writes, fn (array $write): bool => StatementBlocks::encloses($stmt, $write[1])));
            $assigned = $held === [] ? null : $this->wholeAssignment($stmt, $held);
            $own = $held;
            $before = $state;

            // A write in a block that always exits reaches no read past it, which only a known value needs checked; a
            // `try` resumes past its blocks.
            if ($assigned === null && $state[0] !== null && ! $stmt instanceof TryCatch) {
                $own = array_values(array_filter($own, fn (array $write): bool => $exitingBlock($write[1]) === null));
            }

            if ($own === []) {
                $this->walkPastExitingWrites($scope, $name, $held, $exitingBlock, $state);
                $this->joinBlocks($name, $stmt, $held, $exitingBlock, $writes, $ender, $state, $state, $scope);

                continue;
            }

            // The value a statement assigns reads what the name held before it, so that span runs through it.
            $this->addJoinedGap($scope, $name, $after, $assigned === null ? $stmt->getStartFilePos() - 1 : $stmt->getEndFilePos(), $state);
            $branches = $stmt instanceof If_ && $state[3] === null ? $this->branchValues($stmt, $held, $scope) : null;
            $state = match (true) {
                $stmt instanceof TryCatch => $this->joinTry($name, $stmt, $exitingBlock, $writes, $ender, $state, $scope),
                $assigned !== null => $this->assignedState($name, $own[0], $assigned, $state, $ender, $inBlock, $scope),
                $branches !== null => [$branches, $state[1], $state[2], null],
                default => $this->joinNested($own, $state),
            };

            if ($state === null) {
                return null;
            }

            // Past a write that ended the binding, its own read of the name finds none, so a receiver stops keeping it.
            $state[2] = $state[2] && ($scope->bindingEnds[$name] ?? PHP_INT_MAX) >= $stmt->getEndFilePos();
            $after = $stmt->getEndFilePos();
            $this->joinBlocks($name, $stmt, $held, $exitingBlock, $writes, $ender, $before, $state, $scope);
        }

        if ($stmts !== []) {
            $this->addJoinedGap($scope, $name, $after, $stmts[array_key_last($stmts)]->getEndFilePos(), $state);
        }

        return $state;
    }

    /**
     * Record where a key-built local's reads walk first past a statement whose writes of it all lie in blocks that
     * always exit: from the first such block's statement holding a write to the end of the last such block, where the
     * joined gap's values miss those writes. A parameter's walk records none.
     *
     * @param  NamedWrites  $held  the statement's writes of the name
     * @param  ExitingBlockLookup  $exitingBlock
     * @param  JoinedState  $state
     */
    private function walkPastExitingWrites(
        AnalysisScope $scope,
        string $name,
        array $held,
        Closure $exitingBlock,
        array $state,
    ): void {
        if ($state[3] !== null || ! isset($scope->keyBuiltLocals[$name])) {
            return;
        }

        $span = null;

        foreach ($held as [, $node]) {
            $block = $exitingBlock($node);
            $holder = $block === null
                ? null
                : array_find($block, fn (Node\Stmt $stmt): bool => StatementBlocks::encloses($stmt, $node));

            if ($block !== null && $holder !== null) {
                $span = [
                    min($span[0] ?? PHP_INT_MAX, $holder->getStartFilePos() - 1),
                    max($span[1] ?? PHP_INT_MIN, $block[array_key_last($block)]->getEndFilePos()),
                ];
            }
        }

        if ($span !== null) {
            $scope->walkFirstSpans[$name][] = $span;
        }
    }

    /**
     * The state past the name's own `$x = …;`: the value it wrote, a model's where that is a typed value naming no
     * class. Any other class binding is endBindingsAtWrites()'s, which stops a walk at the top level; inside a block it
     * stands beside the value where the write leaves it, as it does past the block.
     *
     * @param  NamedWrite  $write
     * @param  JoinedState  $state
     * @return JoinedState|null
     */
    private function assignedState(
        string $name,
        array $write,
        Expr $assigned,
        array $state,
        ?Node $ender,
        bool $inBlock,
        AnalysisScope $scope,
    ): ?array {
        if ($state[2] && ! $this->bindsValue($name, $scope) && ! $this->replacesModelValue($name, $assigned, $scope)) {
            if (! $inBlock) {
                return null;
            }

            if ($this->keepsBinding($name, $write[1], $write[3], null, $scope, false)) {
                return $this->joinNested([$write], $state);
            }
        }

        return [
            [$assigned],
            false,
            $state[2] && $write[1] !== $ender && $this->keepsReceiverPast($name, $assigned, $scope),
            $this->nothingNested($state),
        ];
    }

    /**
     * Walk each block a statement holds for a parameter's reads in it: an `if` branch or a bare block from what the
     * name held before it; a loop body, a `switch` case or a branch past a condition's write also from every value it
     * writes, since an earlier pass or a case falling through may have run. A local keeps its block gaps.
     *
     * @param  NamedWrites  $held  the statement's writes of the name
     * @param  ExitingBlockLookup  $exitingBlock
     * @param  NamedWrites  $writes  the name's own writes
     * @param  JoinedState  $before  the state before the statement
     * @param  JoinedState  $past  the state past it
     */
    private function joinBlocks(
        string $name,
        Node\Stmt $stmt,
        array $held,
        Closure $exitingBlock,
        array $writes,
        ?Node $ender,
        array $before,
        array $past,
        AnalysisScope $scope,
    ): void {
        $blocks = StatementBlocks::inner($stmt);

        if ($held === [] || $blocks === [] || $before[3] === null || $stmt instanceof TryCatch) {
            return;
        }

        $outside = array_any($held, fn (array $write): bool => ! array_any($blocks, fn (array $block): bool => array_any(
            $block,
            fn (Node\Stmt $inner): bool => StatementBlocks::encloses($inner, $write[1]),
        )));
        $entry = ($stmt instanceof If_ || $stmt instanceof Block) && ! $outside ? $before : $past;

        foreach ($blocks as $block) {
            $this->joinStatements($name, $block, $exitingBlock, $writes, $ender, $entry, $this->blockStart($block), $scope, true);
        }
    }

    /**
     * The value a statement assigns when it is one `$x = …;`, the name's only write in it; else null.
     *
     * @param  non-empty-list<NamedWrite>  $writes  the statement's writes of the name
     */
    private function wholeAssignment(Node\Stmt $stmt, array $writes): ?Expr
    {
        [, $node, , $kind] = $writes[0];

        return count($writes) === 1 && $this->isStatementOf([$stmt], $node) && $node instanceof Assign
            && $kind === VariableWrite::Replaces
                ? $node->expr
                : null;
    }

    /**
     * Whether a local's one write lies in an `if` statement of the body, which may assign it on every path.
     *
     * @param  array<Node\Stmt>  $stmts
     */
    private function writesOnlyInIf(array $stmts, Node $write): bool
    {
        return array_find($stmts, fn (Node\Stmt $stmt): bool => StatementBlocks::encloses($stmt, $write)) instanceof If_;
    }

    /**
     * The values an `if` leaves in a local on every path past it.
     *
     * Each branch's, `else` included, from its last statement writing the local, a `$x = …;` or such an `if`, and none
     * from a branch that always leaves the function; null where a branch may keep what the local held, or a value may
     * be a callable. Each branch replaces what a condition wrote.
     *
     * @param  NamedWrites  $held  the statement's writes of the local
     * @return non-empty-list<Expr>|null
     */
    private function branchValues(If_ $if, array $held, AnalysisScope $scope): ?array
    {
        if ($if->else === null) {
            return null;
        }

        $branches = [$if->stmts, ...array_map(fn (ElseIf_ $elseIf): array => $elseIf->stmts, $if->elseifs), $if->else->stmts];
        $values = [];

        foreach ($branches as $branch) {
            $writes = array_values(array_filter($held, fn (array $write): bool => array_any(
                $branch,
                fn (Node\Stmt $stmt): bool => StatementBlocks::encloses($stmt, $write[1]),
            )));

            if ($this->alwaysExits(array_values($branch))) {
                continue;
            }

            $last = array_find(
                array_reverse($branch),
                fn (Node\Stmt $stmt): bool => array_any($writes, fn (array $write): bool => StatementBlocks::encloses($stmt, $write[1])),
            );
            $lastWrites = $last === null ? [] : array_values(array_filter(
                $writes,
                fn (array $write): bool => StatementBlocks::encloses($last, $write[1]),
            ));
            $assigned = $last === null || $lastWrites === [] ? null : $this->wholeAssignment($last, $lastWrites);
            $left = match (true) {
                $assigned !== null => [$assigned],
                $last instanceof If_ => $this->branchValues($last, $lastWrites, $scope),
                default => null,
            };

            // A returned callable is the Closure object, which a read of the join would type as the call it makes.
            if ($left === null
                || array_any($left, fn (Expr $value): bool => HeldCallables::mayHold($value, $scope, unboundMayHold: true))
            ) {
                return null;
            }

            $values = $this->joinValues($values, $left);
        }

        return $values === [] ? null : $values;
    }

    /**
     * The state past a `try`: what its body, or a catch it resumes in, leaves, then what its finally leaves of that. A
     * catch starts from what the name held before the `try` or any value the body assigned before it threw.
     *
     * @param  ExitingBlockLookup  $exitingBlock
     * @param  NamedWrites  $writes  the name's own writes
     * @param  JoinedState  $state
     * @return JoinedState|null
     */
    private function joinTry(
        string $name,
        TryCatch $try,
        Closure $exitingBlock,
        array $writes,
        ?Node $ender,
        array $state,
        AnalysisScope $scope,
    ): ?array {
        if (array_any($try->catches, fn (Catch_ $catch): bool => $catch->var?->name === $name)) {
            return $state[2] ? null : [null, false, false, $this->nothingNested($state)];
        }

        $thrown = $this->joinNested(array_values(array_filter(
            $writes,
            fn (array $write): bool => array_any($try->stmts, fn (Node\Stmt $stmt): bool => StatementBlocks::encloses($stmt, $write[1])),
        )), $state);
        $left = [$this->joinStatements($name, $try->stmts, $exitingBlock, $writes, $ender, $state, $this->blockStart($try->stmts), $scope)];

        if ($thrown !== null && $try->stmts !== []) {
            $thrown[2] = $thrown[2] && ($scope->bindingEnds[$name] ?? PHP_INT_MAX) >= $try->stmts[array_key_last($try->stmts)]->getEndFilePos();
        }

        foreach ($try->catches as $catch) {
            $left[] = $thrown === null
                ? null
                : $this->joinStatements($name, $catch->stmts, $exitingBlock, $writes, $ender, $thrown, $this->blockStart($catch->stmts), $scope);
        }

        if (in_array(null, $left, true)) {
            return null;
        }

        /** @var non-empty-list<JoinedState> $left */
        $joined = [
            array_any($left, fn (array $state): bool => $state[0] === null)
                ? null
                : $this->joinValues(...array_map(fn (array $state): array => $state[0] ?? [], $left)),
            array_any($left, fn (array $state): bool => $state[1]),
            array_all($left, fn (array $state): bool => $state[2]),
            $state[3] === null ? null : $this->joinValues(...array_map(fn (array $state): array => $state[3] ?? [], $left)),
        ];

        return $try->finally === null
            ? $joined
            : $this->joinStatements($name, $try->finally->stmts, $exitingBlock, $writes, $ender, $joined, $this->blockStart($try->finally->stmts), $scope);
    }

    /**
     * The state past a statement whose writes of the name lie nested in it: the values before it and those its
     * assignments add, or none the scan knows where one is a write of another kind, which stops a parameter's walk.
     *
     * @param  NamedWrites  $writes  the statement's writes of the name
     * @param  JoinedState  $state
     * @return JoinedState|null
     */
    private function joinNested(array $writes, array $state): ?array
    {
        $values = [];

        foreach ($writes as [, $node, , $kind]) {
            if ($kind !== VariableWrite::Replaces || ! $node instanceof Assign) {
                return $state[2] ? null : [null, false, false, $this->nothingNested($state)];
            }

            $values[] = $node->expr;
        }

        return [
            $state[0] === null ? null : $this->joinValues($state[0], $values),
            $state[1],
            $state[2],
            $state[3] === null ? null : $this->joinValues($state[3], $values),
        ];
    }

    /**
     * The values of several lists, each expression once.
     *
     * @param  list<Expr>  ...$lists
     * @return list<Expr>
     */
    private function joinValues(array ...$lists): array
    {
        $joined = [];

        foreach ($lists as $list) {
            foreach ($list as $value) {
                if (! in_array($value, $joined, true)) {
                    $joined[] = $value;
                }
            }
        }

        return $joined;
    }

    /**
     * The nested values a state tracks past a write replacing the name: none in a parameter's walk, null in a local's.
     *
     * @param  JoinedState  $state
     * @return list<Expr>|null
     */
    private function nothingNested(array $state): ?array
    {
        return $state[3] === null ? null : [];
    }

    /**
     * Record a gap for the reads between two offsets that a name's joined values hold for, unless they hold nothing but
     * the binding it came in with and no end of that binding comes before $end.
     *
     * @param  JoinedState  $state
     */
    private function addJoinedGap(AnalysisScope $scope, string $name, ?int $after, int $end, array $state): void
    {
        if ($after === null || $end <= $after || $state[0] === null
            || ($state[0] === [] && (! $state[1] || ($scope->bindingEnds[$name] ?? PHP_INT_MAX) >= $end))
        ) {
            return;
        }

        $gap = [$after, $end, $state[0], $state[1], $state[2]];
        $scope->bindingGaps[$name][] = $state[3] === null || $state[3] === [] ? $gap : [...$gap, $state[3]];
    }

    /**
     * The offset just before a block's first statement, past which what the block's reads see holds; null for none.
     *
     * @param  array<Node\Stmt>  $block
     */
    private function blockStart(array $block): ?int
    {
        return $block === [] ? null : $block[0]->getStartFilePos() - 1;
    }

    /**
     * Where a write ends a binding among a block's statements: past its own statement when that statement is the
     * assignment itself, else where the statement holding it starts. Null when no statement holds it.
     *
     * @param  array<Node>  $block
     */
    private function endWithin(array $block, Node $node): ?int
    {
        foreach ($block as $stmt) {
            if (StatementBlocks::encloses($stmt, $node)) {
                return $stmt instanceof ExpressionStmt && $stmt->expr === $node && ($node instanceof Assign || $node instanceof AssignOp)
                    ? $stmt->getEndFilePos()
                    : $stmt->getStartFilePos() - 1;
            }
        }

        return null;
    }

    /**
     * Whether a write target replaces the variable's whole value: the variable itself, or an item of a destructuring
     * list. A write through `$x->prop` or `$x['key']` leaves `$x` holding the same value.
     */
    private function replacesVariable(Expr $target, string $name): bool
    {
        if ($target instanceof List_ || $target instanceof Array_) {
            return array_any(
                $target->items,
                fn (?ArrayItem $item): bool => $item !== null && $this->replacesVariable($item->value, $name),
            );
        }

        return $target instanceof Variable && $target->name === $name;
    }

    /**
     * Whether a write replaces a model binding's value: a typed value naming no class, which a read past it takes. An
     * untyped one, such as a helper's that may hand the model back, keeps the binding (O11's class half).
     */
    private function replacesModelValue(string $name, Expr $written, AnalysisScope $scope): bool
    {
        return isset($scope->varModelBindings[$name])
            && resolve(ReceiverClassResolver::class)->resolve($written, $scope) === null
            && $this->typedAtSeed($written, $scope);
    }

    /**
     * Whether a receiver keeps a name's binding past its own `$x = …;`: beside a value binding, or past a model's
     * write of a value the scan cannot type.
     */
    private function keepsReceiverPast(string $name, Expr $written, AnalysisScope $scope): bool
    {
        return $this->bindsValue($name, $scope) || ! $this->typedAtSeed($written, $scope);
    }

    /**
     * Whether the scan types a value without the engine, so a model's receiver need not outlast a write of it: a
     * constant, a scalar cast, a string built by `.` or interpolation, or a column a model holds.
     */
    private function typedAtSeed(Expr $value, AnalysisScope $scope): bool
    {
        $member = ($value instanceof PropertyFetch || $value instanceof NullsafePropertyFetch)
            && $value->name instanceof Identifier ? $value->name->toString() : null;
        $held = $member === null ? null : resolve(ReceiverClassResolver::class)->resolve($value->var, $scope);
        $models = $held?->models() ?? [];

        return resolve(ValueResolver::class)->constantType($value, $scope) !== null
            || ($value instanceof Cast && ! $value instanceof Cast\Object_ && ! $value instanceof Cast\Unset_)
            || $value instanceof BinaryOp\Concat || $value instanceof InterpolatedString
            || ($models !== [] && array_all($models, fn (string $model): bool => resolve(ModelAttributeResolver::class)
                ->resolveAttribute($model, (string) $member)['type'] !== 'unknown'));
    }

    /**
     * Whether a name binds a value, alone or beside the class a receiver reads, which a value read takes.
     */
    private function bindsValue(string $name, AnalysisScope $scope): bool
    {
        return isset($scope->varValueBindings[$name]) || isset($scope->closureParamExprBindings[$name]);
    }

    /**
     * Whether a name's binding is a value alone: no class, declared class or collection element, and no expression the
     * receiver resolver names a class for, such as a relation read or a model no row backs yet.
     */
    private function bindsValueOnly(string $name, AnalysisScope $scope): bool
    {
        $bound = $scope->closureParamExprBindings[$name] ?? null;

        return ! isset($scope->varModelBindings[$name])
            && ! isset($scope->varClassBindings[$name])
            && ! isset($scope->requestVarNames[$name])
            && ! isset($scope->varDeclaredBindings[$name])
            && ! isset($scope->varCollectionBindings[$name])
            && ($bound === null || $scope->resolvingBinding(
                $name,
                $bound,
                fn (): bool => resolve(ReceiverClassResolver::class)->resolve($bound, $scope) === null,
            ) === true);
    }
}
