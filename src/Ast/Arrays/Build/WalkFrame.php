<?php

declare(strict_types=1);

namespace AbeTwoThree\LaravelTsPublish\Ast\Arrays\Build;

use AbeTwoThree\LaravelTsPublish\Ast\Analysis\CarriedReads;
use AbeTwoThree\LaravelTsPublish\Ast\Analysis\MethodAnalysis;
use AbeTwoThree\LaravelTsPublish\Ast\Parsing\StatementBlocks;
use Closure;
use PhpParser\Node;

/**
 * What the statement walker knows of one walk under way: the statements it reads, where it stands in them, and what it
 * works out of their writes once.
 *
 * @phpstan-type RereadListener = Closure(Node\Stmt, ArrayWalk<covariant MethodAnalysis>,
 *     ArrayWalk<covariant MethodAnalysis>): void
 *
 * @internal
 */
final class WalkFrame
{
    /** Where the first `return` of the variable ends; null until asked. */
    public ?int $flatFrom = null;

    /** Where the first own `return` whose value reads the variable ends; null until asked. */
    public ?int $sealsFrom = null;

    /** @var array<int, list<Node>>|null the plain writes no arm may read, by the statement of each; null until asked */
    public ?array $unreadSites = null;

    /** What may carry the variable to a value through a local; null until asked. */
    public ?CarriedReads $carried = null;

    /** Whether the walk stands where a `catch` or a `finally` runs wherever it stops, and so sees what it wrote. */
    public bool $inTry = false;

    /** Whether a doubt stood before a statement past the walk's first, so a local made then may hold what it left. */
    public bool $doubted = false;

    /**
     * What hears of each statement of a loop's body as it is read again, beside the walk before it and past it; null
     * on a first reading.
     *
     * @var RereadListener|null
     */
    public ?Closure $again = null;

    /**
     * Hold the body, the variable and the statements of the body the walk reads.
     *
     * @param  array<Node\Stmt>  $stmts
     * @param  array<Node\Stmt>  $live  from the last one that replaces the variable
     * @param  bool  $returns  whether the walk gives one reading for every `return`, not one for a read past them all
     */
    public function __construct(
        public readonly array $stmts,
        public readonly string $var,
        public readonly array $live,
        public readonly bool $returns,
    ) {}

    /**
     * Whether a node stands in a statement the walk reads.
     */
    public function reads(Node $node): bool
    {
        return array_any($this->live, static fn (Node\Stmt $stmt): bool => StatementBlocks::encloses($stmt, $node));
    }
}
