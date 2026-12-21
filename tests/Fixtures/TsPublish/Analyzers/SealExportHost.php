<?php

declare(strict_types=1);

namespace AbeTwoThree\LaravelTsPublish\Tests\Fixtures\TsPublish\Analyzers;

use AbeTwoThree\LaravelTsPublish\Analyzers\ResourceAstAnalyzer;
use AbeTwoThree\LaravelTsPublish\Ast\Analysis\MethodAnalysis;
use AbeTwoThree\LaravelTsPublish\Ast\Analysis\SealLedger;
use AbeTwoThree\LaravelTsPublish\Ast\Arrays\Build\ArrayWalk;
use AbeTwoThree\LaravelTsPublish\Ast\Parsing\AstParser;
use PhpParser\Node\Expr\ArrayDimFetch;
use PhpParser\Node\Expr\Assign;
use PhpParser\Node\Scalar\String_;
use PhpParser\Node\Stmt\Expression;

/**
 * An analyzer that mints a seal past each top-level `$<mintsFor>['…'] = …;` while sealing, as a fill on a lacking key
 * would.
 */
final class SealExportHost extends ResourceAstAnalyzer
{
    /** The variable whose key writes mint. */
    public string $mintsFor = 'm';

    /** @var list<int> */
    public array $minted = [];

    /**
     * The analysis the walk of `$m` over a body returns.
     */
    public function walkReturned(string $body): MethodAnalysis
    {
        $stmts = resolve(AstParser::class)->parseSource('<?php '.$body);
        $this->seedVarBindings(null, $stmts);

        return $this->resolveVariableReturnAnalysis($stmts, 'm');
    }

    /**
     * Mint a seal tied to the key each top-level key write of `$m` names, while sealing.
     */
    protected function collectVariableArrayAssignments(
        array $stmts,
        string $varName,
        bool $isConditional,
        ArrayWalk $walk,
        bool $topLevel = true,
        bool $nested = false,
    ): void {
        if ($nested || $varName !== $this->mintsFor) {
            parent::collectVariableArrayAssignments($stmts, $varName, $isConditional, $walk, $topLevel, $nested);

            return;
        }

        foreach ($stmts as $stmt) {
            parent::collectVariableArrayAssignments([$stmt], $varName, $isConditional, $walk, $topLevel, $nested);

            if (! SealLedger::sealing() || ! $stmt instanceof Expression || ! $stmt->expr instanceof Assign
                || ! $stmt->expr->var instanceof ArrayDimFetch || ! $stmt->expr->var->dim instanceof String_) {
                continue;
            }

            $key = $stmt->expr->var->dim->value;
            $seal = SealLedger::seal();
            $this->minted[] = $seal;
            (function () use ($seal, $key): void {
                $this->provenance = $this->provenance->sealed($seal, $key, false);
            })->call($walk);
        }
    }
}
