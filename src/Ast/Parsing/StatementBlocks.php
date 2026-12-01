<?php

declare(strict_types=1);

namespace AbeTwoThree\LaravelTsPublish\Ast\Parsing;

use Closure;
use PhpParser\Node;
use PhpParser\Node\Expr;
use PhpParser\Node\Expr\Exit_;
use PhpParser\Node\Expr\Throw_;
use PhpParser\Node\Expr\Variable;
use PhpParser\Node\FunctionLike;
use PhpParser\Node\Stmt;
use PhpParser\Node\Stmt\Block;
use PhpParser\Node\Stmt\Break_;
use PhpParser\Node\Stmt\Case_;
use PhpParser\Node\Stmt\Catch_;
use PhpParser\Node\Stmt\ClassLike;
use PhpParser\Node\Stmt\Continue_;
use PhpParser\Node\Stmt\Do_;
use PhpParser\Node\Stmt\Echo_;
use PhpParser\Node\Stmt\Else_;
use PhpParser\Node\Stmt\ElseIf_;
use PhpParser\Node\Stmt\Expression;
use PhpParser\Node\Stmt\Finally_;
use PhpParser\Node\Stmt\For_;
use PhpParser\Node\Stmt\Foreach_;
use PhpParser\Node\Stmt\If_;
use PhpParser\Node\Stmt\Nop;
use PhpParser\Node\Stmt\Return_;
use PhpParser\Node\Stmt\Switch_;
use PhpParser\Node\Stmt\TryCatch;
use PhpParser\Node\Stmt\Unset_;
use PhpParser\Node\Stmt\While_;
use PhpParser\NodeFinder;

/**
 * Where a body's statements sit: the blocks each statement holds, and whether one node lies within another. The
 * seeding pass, the guard pass, the write scan and the fill scan all place nodes this way, and the trust checks read
 * a body that is one `return` by the value it returns.
 *
 * @internal
 */
final class StatementBlocks
{
    /** The statements a read's path may pass into a block: those the walk reads, and those that write nothing. */
    private const array PATH_STATEMENTS = [
        Expression::class, If_::class, ElseIf_::class, Else_::class, Foreach_::class, For_::class, While_::class,
        Do_::class, Switch_::class, Case_::class, TryCatch::class, Catch_::class, Finally_::class, Block::class,
        Unset_::class, Return_::class, Break_::class, Continue_::class, Echo_::class, Nop::class,
    ];

    /**
     * The statement blocks a statement holds: its branches, a loop's or a bare block's body, a `try`'s blocks and a
     * `switch`'s cases.
     *
     * @return array<array<Stmt>>
     */
    public static function inner(Stmt $stmt): array
    {
        return match (true) {
            $stmt instanceof If_ => [
                $stmt->stmts,
                ...array_map(fn (ElseIf_ $elseif): array => $elseif->stmts, $stmt->elseifs),
                ...($stmt->else === null ? [] : [$stmt->else->stmts]),
            ],
            $stmt instanceof Foreach_, $stmt instanceof For_, $stmt instanceof While_, $stmt instanceof Do_,
            $stmt instanceof Block => [$stmt->stmts],
            $stmt instanceof TryCatch => [
                $stmt->stmts,
                ...array_map(fn (Catch_ $catch): array => $catch->stmts, $stmt->catches),
                ...($stmt->finally === null ? [] : [$stmt->finally->stmts]),
            ],
            $stmt instanceof Switch_ => array_map(fn (Case_ $case): array => $case->stmts, $stmt->cases),
            default => [],
        };
    }

    /**
     * Whether a node lies within another by their file offsets.
     */
    public static function encloses(Node $outer, Node $inner): bool
    {
        return $outer->getStartFilePos() <= $inner->getStartFilePos() && $inner->getEndFilePos() <= $outer->getEndFilePos();
    }

    /**
     * Whether a node may run before a read in a body: it sits in a statement before the read's, or both share one
     * whose head may run first, a loop body run again, or blocks other than two branches of one `if`, and no block
     * that always exits holds the node but not the read.
     *
     * @param  array<Stmt>  $stmts  the body holding both
     */
    public static function mayRunBefore(array $stmts, Node $node, Node $read): bool
    {
        return ! self::exitsBefore($stmts, $node, $read) && self::runsBefore($stmts, $node, $read);
    }

    /**
     * The value a body returns where its only statement is a `return` of one; null for any other body.
     *
     * @param  array<Stmt>  $stmts
     */
    public static function soleReturn(array $stmts): ?Expr
    {
        // A comment no statement follows parses as a statement of its own.
        $statements = array_values(array_filter($stmts, static fn (Stmt $stmt): bool => ! $stmt instanceof Nop));

        return count($statements) === 1 && $statements[0] instanceof Return_ ? $statements[0]->expr : null;
    }

    /**
     * The statements that run before a read on its path through a body: those before the statement holding it, then,
     * where that statement writes the local, those its block holding the read runs first, found the same way. Null
     * where the path enters a block pathInto() declines, or passes a statement the walk may not read.
     *
     * @param  array<Stmt>  $stmts  the body holding the read
     * @param  Closure(array<Node>): bool  $writes  whether nodes write the local, as the host's write scan counts one
     * @param  Closure(Stmt): bool  $replaces  whether a statement writes the local whole wherever it runs
     * @return list<Stmt>|null
     */
    public static function pathTo(Variable $read, string $varName, array $stmts, Closure $writes, Closure $replaces): ?array
    {
        $stmts = array_values($stmts);
        $offset = $read->getStartFilePos();
        $before = array_values(array_filter($stmts, static fn (Stmt $stmt): bool => $stmt->getEndFilePos() < $offset));
        $holding = $stmts[count($before)] ?? null;

        if (! self::passes($before)) {
            return null;
        }

        if ($holding === null || ! $writes([$holding])) {
            return $before;
        }

        $inner = self::encloses($holding, $read) ? self::pathInto($holding, $read, $varName, $writes, $replaces) : null;

        return $inner === null ? null : [...$before, ...$inner];
    }

    /**
     * The statements a block statement runs before a read in one of its blocks, as pathTo() reads them.
     *
     * It enters an `if`, `elseif` or `else` body, a `try` body, a loop body or a `switch` case, and no other block. It
     * declines where an expression it evaluates first may write the local (a condition up to the branch, a loop head
     * or target, the `switch` subject or a case), and where none of a loop body's or case's own statements on the path
     * replaces the local whole by a value that does not read it, as an earlier pass or a falling-through case may hold.
     *
     * @param  Closure(array<Node>): bool  $writes
     * @param  Closure(Stmt): bool  $replaces
     * @return list<Stmt>|null
     */
    private static function pathInto(Stmt $holding, Variable $read, string $varName, Closure $writes, Closure $replaces): ?array
    {
        $evaluates = static fn (?Node $expr): bool => $expr !== null && $writes([$expr]);

        if ($holding instanceof If_) {
            $branches = [[$holding->cond, $holding->stmts]];

            foreach ($holding->elseifs as $elseif) {
                $branches[] = [$elseif->cond, $elseif->stmts];
            }

            $branches[] = [null, $holding->else->stmts ?? []];

            foreach ($branches as [$cond, $body]) {
                if ($evaluates($cond)) {
                    return null;
                }

                if (self::holds($body, $read)) {
                    return self::pathTo($read, $varName, $body, $writes, $replaces);
                }
            }

            return null;
        }

        if ($holding instanceof TryCatch) {
            return self::holds($holding->stmts, $read) ? self::pathTo($read, $varName, $holding->stmts, $writes, $replaces) : null;
        }

        [$head, $body] = match (true) {
            $holding instanceof Foreach_ => [self::foreachKeepsLocal($holding, $varName) ? [$holding->expr] : null, $holding->stmts],
            $holding instanceof For_ => [[...$holding->init, ...$holding->cond, ...$holding->loop], $holding->stmts],
            $holding instanceof While_, $holding instanceof Do_ => [[$holding->cond], $holding->stmts],
            $holding instanceof Switch_ => [
                [$holding->cond, ...array_map(static fn (Case_ $case): ?Expr => $case->cond, $holding->cases)],
                array_find($holding->cases, static fn (Case_ $case): bool => self::holds($case->stmts, $read))?->stmts,
            ],
            default => [null, null],
        };

        if ($head === null || $body === null || ! self::holds($body, $read) || array_any($head, $evaluates)) {
            return null;
        }

        $path = self::pathTo($read, $varName, $body, $writes, $replaces);
        $own = array_filter($path ?? [], static fn (Stmt $stmt): bool => in_array($stmt, $body, true));

        return $path !== null && array_any($own, $replaces) ? $path : null;
    }

    /**
     * Whether one of a block's statements holds a node.
     *
     * @param  array<Stmt>  $block
     */
    private static function holds(array $block, Node $node): bool
    {
        return array_any($block, static fn (Stmt $stmt): bool => self::encloses($stmt, $node));
    }

    /**
     * Whether a `foreach` leaves the local alone: it iterates by value into plain variables of other names.
     */
    private static function foreachKeepsLocal(Foreach_ $loop, string $varName): bool
    {
        $other = static fn (?Expr $target): bool => $target instanceof Variable && $target->name !== $varName;

        return ! $loop->byRef && $other($loop->valueVar) && ($loop->keyVar === null || $other($loop->keyVar));
    }

    /**
     * Whether every statement among statements, and every one nested in them, is of a kind a read's path may pass.
     *
     * @param  list<Stmt>  $stmts
     */
    private static function passes(array $stmts): bool
    {
        return new NodeFinder()->findFirst($stmts, static fn (Node $node): bool => $node instanceof Stmt
            && ! in_array($node::class, self::PATH_STATEMENTS, true)) === null;
    }

    /**
     * Whether a node may run before a read by where the two sit, as mayRunBefore() reads it without exits.
     *
     * @param  array<Stmt>  $stmts  the body holding both
     */
    private static function runsBefore(array $stmts, Node $node, Node $read): bool
    {
        $holder = array_find($stmts, static fn (Stmt $stmt): bool => self::encloses($stmt, $node));
        $reading = array_find($stmts, static fn (Stmt $stmt): bool => self::encloses($stmt, $read));

        if ($holder === null || $reading === null || $holder !== $reading) {
            return $holder !== null && $reading !== null && $holder->getStartFilePos() < $reading->getStartFilePos();
        }

        $blocks = self::inner($holder);
        $blockOf = static fn (Node $inner): int|string|null => array_find_key(
            $blocks,
            static fn (array $block): bool => array_any(
                $block,
                static fn (Stmt $stmt): bool => self::encloses($stmt, $inner),
            ),
        );
        $inNode = $blockOf($node);
        $inRead = $blockOf($read);

        return match (true) {
            $inNode === null || $inRead === null => true,
            $inNode !== $inRead => ! $holder instanceof If_,
            default => $holder instanceof Foreach_ || $holder instanceof For_ || $holder instanceof While_
                || $holder instanceof Do_ || self::runsBefore($blocks[$inNode], $node, $read),
        };
    }

    /**
     * Whether an `if`, `elseif`, `else` or `case` block that always exits holds the node and not the read: it ends in
     * a `return`, `throw` or `exit`, holds no `break` or `continue` at any depth, stricter than the guard pass so a
     * block it doubts may run first, and sits in no nested function and no `try` with a `catch` or `finally`.
     *
     * @param  array<Stmt>  $stmts  the body holding both
     */
    private static function exitsBefore(array $stmts, Node $node, Node $read): bool
    {
        $finder = new NodeFinder;
        $around = $finder->find($stmts, static fn (Node $outer): bool => $outer instanceof FunctionLike
            || $outer instanceof ClassLike
            || ($outer instanceof TryCatch && ($outer->catches !== [] || $outer->finally !== null)));
        $owners = $finder->find($stmts, static fn (Node $owner): bool => $owner instanceof If_
            || $owner instanceof ElseIf_ || $owner instanceof Else_ || $owner instanceof Case_);

        return array_any($owners, static function (Node $owner) use ($finder, $around, $node, $read): bool {
            /** @var If_|ElseIf_|Else_|Case_ $owner */
            $block = array_values($owner->stmts);

            return self::endsInExit($block) && self::holds($block, $node) && ! self::holds($block, $read)
                && ! array_any($around, static fn (Node $outer): bool => self::encloses($outer, $owner))
                && $finder->findFirst($block, static fn (Node $inner): bool => $inner instanceof Break_
                    || $inner instanceof Continue_) === null;
        });
    }

    /**
     * Whether a block's last statement is a `return`, a `throw` or an `exit`.
     *
     * @param  list<Stmt>  $block
     */
    private static function endsInExit(array $block): bool
    {
        $last = $block === [] ? null : $block[array_key_last($block)];

        return $last instanceof Return_
            || ($last instanceof Expression && ($last->expr instanceof Throw_ || $last->expr instanceof Exit_));
    }
}
