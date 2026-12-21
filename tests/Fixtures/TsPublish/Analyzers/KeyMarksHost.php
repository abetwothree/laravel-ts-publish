<?php

declare(strict_types=1);

namespace AbeTwoThree\LaravelTsPublish\Tests\Fixtures\TsPublish\Analyzers;

use AbeTwoThree\LaravelTsPublish\Analyzers\ResourceAstAnalyzer;
use AbeTwoThree\LaravelTsPublish\Ast\Analysis\AnalysisScope;
use AbeTwoThree\LaravelTsPublish\Ast\Analysis\MethodAnalysis;
use AbeTwoThree\LaravelTsPublish\Ast\Parsing\AstParser;
use PhpParser\Node\Expr\Variable;
use PhpParser\Node\Stmt\Return_;

/**
 * An analyzer that walks `$m` over a body given as source, as a returned variable's walk, or to one read of it.
 */
final class KeyMarksHost extends ResourceAstAnalyzer
{
    /**
     * The analysis the walk of `$m` over a body lowers, once the caller's fold of what it reads completely is in.
     */
    public function lowered(string $body): MethodAnalysis
    {
        $stmts = resolve(AstParser::class)->parseSource('<?php '.$body);
        $this->seedVarBindings(null, $stmts);

        return $this->resolveVariableReturnAnalysis($stmts, 'm');
    }

    /**
     * The value a `return $m;` past a body reads.
     *
     * @return array<string, mixed>|null
     */
    public function read(string $body): ?array
    {
        $stmts = resolve(AstParser::class)->parseSource('<?php '.$body.' return $m;');
        $return = $stmts[array_key_last($stmts)];
        assert($return instanceof Return_ && $return->expr instanceof Variable);
        $this->seedVarBindings(null, $stmts);

        return $this->walkedLocal($return->expr, $stmts);
    }

    /**
     * The scope the walks read in.
     */
    public function scope(): AnalysisScope
    {
        return $this->analysisScope();
    }
}
