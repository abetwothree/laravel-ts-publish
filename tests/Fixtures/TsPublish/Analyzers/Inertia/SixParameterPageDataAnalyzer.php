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
use Override;

/**
 * An app's page analyzer that overrides buildPageData() with the six parameters it was released with, through the
 * parent or not. Where asked, each props analysis carries a seal registered in the page unit, as a walk's claim would.
 *
 * @phpstan-import-type InertiaPageData from InertiaPageAnalyzer
 */
class SixParameterPageDataAnalyzer extends InertiaPageAnalyzer
{
    /** Whether the override builds the page itself instead of through the parent. */
    public bool $skipsParent = false;

    /** Whether each props analysis carries a seal registered in the unit under way, while sealing. */
    public bool $sealsProps = false;

    /** @var list<string> the subject each page build was given, in order */
    public array $built = [];

    /**
     * Build the page data, recording the action it is for.
     *
     * @param  array<string, list<ResourceAnalysis>>  $branches
     * @param  array<array-key, string>  $overrides
     * @param  array<string, string>  $importPaths
     * @param  array<array-key, bool>  $optionalOverrides
     * @return InertiaPageData
     */
    #[Override]
    protected function buildPageData(
        array $branches,
        ResourceAstAnalyzer $analyzer,
        array $overrides,
        array $importPaths,
        array $optionalOverrides = [],
        string $subject = '',
    ): array {
        $this->built[] = $subject;

        if ($this->skipsParent) {
            return ['component' => array_keys($branches), 'pageType' => null, 'classFqcns' => []];
        }

        return parent::buildPageData($branches, $analyzer, $overrides, $importPaths, $optionalOverrides, $subject);
    }

    /**
     * The action's props analyses, each stamped complete with one registered seal where asked.
     *
     * @return array<string, list<ResourceAnalysis>>
     */
    #[Override]
    protected function collectComponentBranches(
        MethodContext $context,
        ResourceAstAnalyzer $analyzer,
        AnalysisScope $scope,
    ): array {
        $branches = parent::collectComponentBranches($context, $analyzer, $scope);

        if (! $this->sealsProps || ! SealLedger::sealing()) {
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
