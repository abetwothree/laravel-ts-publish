<?php

declare(strict_types=1);

namespace AbeTwoThree\LaravelTsPublish\Ast\Analysis;

use AbeTwoThree\LaravelTsPublish\Ast\Parsing\StatementBlocks;
use Closure;
use PhpParser\Node;
use PhpParser\Node\Expr;
use PhpParser\Node\Expr\ArrayDimFetch;
use PhpParser\Node\Expr\Assign;
use PhpParser\Node\Expr\FuncCall;
use PhpParser\Node\Expr\MethodCall;
use PhpParser\Node\Expr\NullsafeMethodCall;
use PhpParser\Node\Expr\NullsafePropertyFetch;
use PhpParser\Node\Expr\PropertyFetch;
use PhpParser\Node\Expr\Variable;
use PhpParser\Node\Name;
use PhpParser\Node\Stmt\Do_;
use PhpParser\Node\Stmt\For_;
use PhpParser\Node\Stmt\Foreach_;
use PhpParser\Node\Stmt\While_;
use PhpParser\NodeFinder;

/**
 * The locals of a body that may carry on what a variable held: each written from it, or from another that carries it,
 * and each written where nothing says from what. A value that reads one reads the variable as it was then.
 *
 * @phpstan-type NameSet = array<string, true>
 * @phpstan-type SourcedWrite = array{string, Node, NameSet|null}
 *
 * @internal
 */
final readonly class CarriedReads
{
    /** The calls that read every local of the body that makes them. */
    private const array READS_EVERY_LOCAL = ['compact', 'get_defined_vars'];

    /**
     * Hold each write of another local with the names it reads, null where nothing says them, and the variable's reads.
     *
     * @param  list<SourcedWrite>  $writes
     * @param  list<Node>  $reads
     * @param  list<Node>  $loops  each loop of the body, an outer one before those it holds
     */
    private function __construct(
        private string $var,
        private array $writes,
        private array $reads,
        private array $loops,
    ) {}

    /**
     * The locals that may carry a variable through a body.
     *
     * @param  array<Node\Stmt>  $body
     */
    public static function of(string $var, array $body, AnalysisScope $scope): self
    {
        $writes = [];
        $written = [];

        foreach (VariableWrites::of($body, $scope) as [$name, $node, $target, $kind]) {
            if ($name === $var) {
                // Any other write, such as an operator's or a by-reference call's, may hand on what it writes over.
                if ($node instanceof Assign || ($node instanceof Foreach_ && $kind !== VariableWrite::ByReference)) {
                    $written[spl_object_id(self::root($target))] = true;
                }
            } else {
                $followed = ! $kind->makesReference() && $kind !== VariableWrite::Catches;
                $writes[] = [$name, $node, $followed ? self::names($node instanceof Foreach_ ? $node->expr : $node, $var) : null];
            }
        }

        $reads = [];

        foreach (new NodeFinder()->find($body, static fn (Node $node): bool => $node instanceof Variable
            || $node instanceof FuncCall || $node instanceof MethodCall || $node instanceof NullsafeMethodCall) as $node) {
            if ($node instanceof MethodCall || $node instanceof NullsafeMethodCall) {
                $holder = self::root($node->var);

                // An object keeps what a call hands it.
                if ($holder instanceof Variable && is_string($holder->name) && $holder->name !== $var) {
                    $writes[] = [$holder->name, $node, self::names($node->args, $var)];
                }
            } elseif (! isset($written[spl_object_id($node)]) && isset(self::ownNames($node, $var)[$var])) {
                $reads[] = $node;
            }
        }

        $loops = new NodeFinder()->find($body, static fn (Node $node): bool => $node instanceof Foreach_
            || $node instanceof For_ || $node instanceof While_ || $node instanceof Do_);

        return new self($var, $writes, $reads, array_values($loops));
    }

    /**
     * The variables an expression reads, by name, with the variable given where it may read every local.
     *
     * @param  array<Node>|Node  $nodes
     * @return NameSet
     */
    public static function names(array|Node $nodes, string $var): array
    {
        $names = [];

        foreach (new NodeFinder()->find($nodes, static fn (Node $node): bool => $node instanceof Variable || $node instanceof FuncCall) as $node) {
            $names += self::ownNames($node, $var);
        }

        return $names;
    }

    /**
     * Whether the variable is read before a value, by a read $counts counts.
     *
     * @param  Closure(Node): bool  $counts
     */
    public function readBefore(Expr $value, Closure $counts): bool
    {
        $end = $this->endOfBefore($value);

        return array_any(
            $this->reads,
            fn (Node $read): bool => $counts($read) && $read->getStartFilePos() < $end,
        );
    }

    /**
     * Whether one of the locals a value reads may carry the variable there.
     *
     * @param  NameSet  $locals
     */
    public function reaches(array $locals, Expr $value): bool
    {
        $end = $this->endOfBefore($value);
        $before = array_filter($this->writes, static fn (array $write): bool => $write[1]->getStartFilePos() < $end);

        return $this->readBefore($value, static fn (): bool => true)
            && array_intersect_key($locals, $this->carriers($before)) !== [];
    }

    /**
     * The names one variable or call reads; none for `$this`, whose members are typed by their declarations, whatever
     * the body stores in one.
     *
     * @return NameSet
     */
    private static function ownNames(Node $node, string $var): array
    {
        if ($node instanceof Variable) {
            return $node->name === 'this' ? [] : [is_string($node->name) ? $node->name : $var => true];
        }

        return $node instanceof FuncCall && $node->name instanceof Name
            && in_array($node->name->toLowerString(), self::READS_EVERY_LOCAL, true) ? [$var => true] : [];
    }

    /**
     * The expression a target or a receiver is a key or a member of.
     */
    private static function root(Expr $expr): Expr
    {
        while ($expr instanceof ArrayDimFetch || $expr instanceof PropertyFetch || $expr instanceof NullsafePropertyFetch
            || $expr instanceof MethodCall || $expr instanceof NullsafeMethodCall) {
            $expr = $expr->var;
        }

        return $expr;
    }

    /**
     * Where what may run before a value ends: at the value, or, as a later pass runs it again, at the end of the
     * outermost loop around it.
     */
    private function endOfBefore(Expr $value): int
    {
        $loop = array_find($this->loops, static fn (Node $loop): bool => StatementBlocks::encloses($loop, $value));

        return $loop === null ? $value->getStartFilePos() : $loop->getEndFilePos();
    }

    /**
     * The variable, and each local writes make from it or from another such local.
     *
     * @param  array<SourcedWrite>  $writes
     * @return NameSet
     */
    private function carriers(array $writes): array
    {
        $carriers = [$this->var => true];

        do {
            $known = count($carriers);

            foreach ($writes as [$name, , $sources]) {
                if ($sources === null || array_intersect_key($sources, $carriers) !== []) {
                    $carriers[$name] = true;
                }
            }
        } while (count($carriers) > $known);

        return $carriers;
    }
}
