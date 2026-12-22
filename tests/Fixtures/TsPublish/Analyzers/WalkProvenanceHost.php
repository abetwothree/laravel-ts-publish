<?php

declare(strict_types=1);

namespace AbeTwoThree\LaravelTsPublish\Tests\Fixtures\TsPublish\Analyzers;

use AbeTwoThree\LaravelTsPublish\Analyzers\ResourceAstAnalyzer;
use AbeTwoThree\LaravelTsPublish\Ast\Arrays\Build\ArrayWalk;
use AbeTwoThree\LaravelTsPublish\Ast\Arrays\Build\WalkProvenance;
use PhpParser\Node;
use PhpParser\Node\Expr\AssignOp\Coalesce;
use PhpParser\Node\Expr\Variable;
use PhpParser\PrettyPrinter\Standard;

/**
 * An analyzer that keeps what the walk of `$m` records: before each top-level statement and once the walk is over.
 */
final class WalkProvenanceHost extends ResourceAstAnalyzer
{
    /** @var list<WalkProvenance> */
    public array $records = [];

    /** Whether each `$m['…'] ??= …` the walk passes at the top level mints a seal, as a fill on a lacking key does. */
    public bool $mints = false;

    /** @var list<string> each call read as a value, printed, in the order read */
    public array $calls = [];

    /** The outermost walk of `$m`, which ends last. */
    private ?ArrayWalk $walk = null;

    /**
     * Walk `$m` over a body, or over some of its statements, keeping what it records.
     *
     * @param  array<Node\Stmt>  $body
     * @param  array<Node\Stmt>|null  $walked
     */
    public function walk(array $body, ?array $walked = null): void
    {
        $this->seedVarBindings(null, $body);
        $this->resolveVariableReturnAnalysis($walked ?? $body, 'm');
        $this->records[] = $this->walk->provenance();
    }

    /**
     * Walk to one read of `$m` inside a block of a body, keeping what it records.
     *
     * @param  array<Node\Stmt>  $body
     */
    public function readIn(Variable $read, array $body): void
    {
        $this->seedVarBindings(null, $body);
        $this->walkedLocal($read, $body);
        $this->records[] = $this->walk->provenance();
    }

    /**
     * Mark `$m` a by-reference parameter of the body to walk.
     */
    public function takeByReference(): void
    {
        $this->analysisScope()->referenceParameters['m'] = true;
    }

    /**
     * Read a value as the resource does, keeping each call read.
     */
    protected function analyzeValueExpression(Node\Expr $expr): array
    {
        if ($expr instanceof Node\Expr\CallLike) {
            $this->calls[] = new Standard()->prettyPrintExpr($expr);
        }

        return parent::analyzeValueExpression($expr);
    }

    /**
     * Keep the record before each top-level statement, minting a seal past each fill where asked.
     */
    protected function collectVariableArrayAssignments(
        array $stmts,
        string $varName,
        bool $isConditional,
        ArrayWalk $walk,
        bool $topLevel = true,
        bool $nested = false,
    ): void {
        if ($nested || $varName !== 'm') {
            parent::collectVariableArrayAssignments($stmts, $varName, $isConditional, $walk, $topLevel, $nested);

            return;
        }

        foreach ($stmts as $stmt) {
            $this->records[] = $walk->provenance();
            parent::collectVariableArrayAssignments([$stmt], $varName, $isConditional, $walk, $topLevel, $nested);

            if ($this->mints && $stmt instanceof Node\Stmt\Expression && $stmt->expr instanceof Coalesce) {
                $key = $stmt->expr->var->dim->value;
                $mint = function () use ($key): void {
                    $this->provenance = $this->provenance->sealed(count($this->provenance->minted) + 1, $key, false);
                };
                $mint->call($walk);
            }
        }

        $this->walk = $walk;
    }
}
