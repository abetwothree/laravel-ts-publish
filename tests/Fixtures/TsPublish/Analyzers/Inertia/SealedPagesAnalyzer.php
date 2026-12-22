<?php

declare(strict_types=1);

namespace AbeTwoThree\LaravelTsPublish\Tests\Fixtures\TsPublish\Analyzers\Inertia;

use AbeTwoThree\LaravelTsPublish\Analyzers\Inertia\InertiaPageAnalyzer;
use AbeTwoThree\LaravelTsPublish\Analyzers\ResourceAnalysis;
use AbeTwoThree\LaravelTsPublish\Analyzers\ResourceAstAnalyzer;
use AbeTwoThree\LaravelTsPublish\Ast\Analysis\AnalysisScope;
use AbeTwoThree\LaravelTsPublish\Ast\Analysis\SealLedger;
use AbeTwoThree\LaravelTsPublish\Ast\Arrays\Read\KeyMarks;
use AbeTwoThree\LaravelTsPublish\Ast\Parsing\MethodContext;

/**
 * A page analyzer whose props analyses each carry a test seal while sealing, as a walk's sealed props would.
 *
 * @phpstan-import-type InertiaPageData from InertiaPageAnalyzer
 */
final class SealedPagesAnalyzer extends InertiaPageAnalyzer
{
    /**
     * The page data one action publishes.
     *
     * @param  class-string  $controller
     * @return InertiaPageData|null
     */
    public function action(string $controller, string $method): ?array
    {
        return $this->analyzeAction($controller, $method);
    }

    /**
     * The action's props analyses, each stamped complete with one seal registered in the unit under way.
     *
     * @return array<string, list<ResourceAnalysis>>
     */
    protected function collectComponentBranches(MethodContext $context, ResourceAstAnalyzer $analyzer, AnalysisScope $scope): array
    {
        $branches = parent::collectComponentBranches($context, $analyzer, $scope);

        if (! SealLedger::sealing()) {
            return $branches;
        }

        $seal = SealLedger::seal();
        SealLedger::register([$seal]);

        foreach ($branches as $analyses) {
            foreach ($analyses as $analysis) {
                KeyMarks::onAnalysis($analysis, true, [$seal]);
            }
        }

        return $branches;
    }
}
