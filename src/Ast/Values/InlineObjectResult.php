<?php

declare(strict_types=1);

namespace AbeTwoThree\LaravelTsPublish\Ast\Values;

use AbeTwoThree\LaravelTsPublish\Ast\Analysis\AnalysisMemo;
use AbeTwoThree\LaravelTsPublish\Ast\Analysis\MethodAnalysis;
use AbeTwoThree\LaravelTsPublish\Ast\Arrays\Print\ShapePrinter;
use AbeTwoThree\LaravelTsPublish\Ast\Arrays\Read\ArrayShapes;
use AbeTwoThree\LaravelTsPublish\Ast\Arrays\Shape\ArrayShape;
use AbeTwoThree\LaravelTsPublish\Ast\Arrays\Shape\ShapeArm;
use AbeTwoThree\LaravelTsPublish\Ast\Composition\CastChannels;
use AbeTwoThree\LaravelTsPublish\Ast\Composition\IndexSignatureReconciler;
use AbeTwoThree\LaravelTsPublish\Ast\Composition\TokenSlots;
use AbeTwoThree\LaravelTsPublish\Ast\Contracts\ExpressionHandler;

/**
 * An analysis as the inline object type it publishes, intersected with the arms its spreads add, carrying the import
 * channels of every class it names. An inline array, a returned variable's walk and a JSON:API resource object's
 * attributes all publish their object through it: it lifts the analysis and each variant into shapes, and
 * ShapePrinter prints them.
 *
 * @phpstan-import-type ValueExpressionResult from ExpressionHandler
 *
 * @phpstan-type InlineSpreadArm = array{fqcn: class-string, isModel: bool, isCollection: bool}
 * @phpstan-type ObjectSpreadArm = array{type: string, result: ValueExpressionResult}
 *
 * @internal
 */
final class InlineObjectResult
{
    /**
     * Read class-less each member a declared fill typed, as before slots rode a type: the value an object folds into
     * carries no slots, and its per-name queues would hand an override's or a literal's token, at any depth, a class.
     */
    public static function readFillsClassLess(MethodAnalysis $analysis): void
    {
        if ($analysis->declaredTokenFqcns === []) {
            return;
        }

        $types = array_column($analysis->properties, 'type', 'name');

        foreach ($analysis->declaredTokenFqcns as $name => $slots) {
            if (isset($types[$name])) {
                $analysis->retypeClassLess((string) $name, TokenSlots::classLess($types[$name], $slots));
            }
        }
    }

    /**
     * An analysis as the inline object type it publishes, carrying the import channels of every class it names: one
     * object per variant where the literal's rows still hold its groups (LiteralVariants), else one object.
     *
     * A JSON:API resource object publishes its `attributes` analysis through this, whatever source built it.
     *
     * @param  list<InlineSpreadArm|ObjectSpreadArm>  $spreadArms  the arms the object type intersects with
     * @return ValueExpressionResult
     */
    public function of(MethodAnalysis $analysis, array $spreadArms = []): array
    {
        $variants = $analysis->variants;
        $objects = $variants !== null && $variants->holdsFor($analysis) ? $variants->objects() : [];
        // Each print takes its own copy, as one object would otherwise carry a spread arm's imports once per print.
        $shapes = array_map(fn (MethodAnalysis $object): ArrayShape => $this->printed(clone $object, $spreadArms), $objects);

        return ShapePrinter::inline(
            $this->printed($analysis, $spreadArms),
            resolve(AnalysisMemo::class)->showsGaps(),
            $shapes,
        );
    }

    /**
     * An analysis as the shape its print reads: its declared fills read class-less, its own casts fitted, as no outer
     * cast can retype a member, and the arms' custom imports and carried classes carried, then lifted.
     *
     * @param  list<InlineSpreadArm|ObjectSpreadArm>  $spreadArms
     */
    private function printed(MethodAnalysis $analysis, array $spreadArms): ArrayShape
    {
        if ($analysis->declaredTokenFqcns !== []) {
            resolve(IndexSignatureReconciler::class)
                ->overOwnValues($analysis, static fn () => self::readFillsClassLess($analysis));
        }

        resolve(CastChannels::class)->fit($analysis, $analysis->casts);

        foreach ($spreadArms as $arm) {
            if (isset($arm['result'])) {
                $analysis->carry($arm['result']['carriedFqcns'] ?? []);

                foreach ($arm['result']['customImports'] ?? [] as $path => $types) {
                    $analysis->customImports[$path] = [...($analysis->customImports[$path] ?? []), ...$types];
                }
            }
        }

        return ArrayShapes::ofAnalysis($analysis)->withArms(array_map(
            static fn (array $arm): ShapeArm => new ShapeArm($arm),
            $spreadArms,
        ));
    }
}
