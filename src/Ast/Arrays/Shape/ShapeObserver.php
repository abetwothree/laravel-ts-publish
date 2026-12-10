<?php

declare(strict_types=1);

namespace AbeTwoThree\LaravelTsPublish\Ast\Arrays\Shape;

use AbeTwoThree\LaravelTsPublish\Ast\Analysis\MethodAnalysis;
use AbeTwoThree\LaravelTsPublish\Ast\Contracts\ExpressionHandler;

/**
 * Sees each analysis the walk, the literal's fold and a branch join hand on, and each shape a print carried as a read
 * takes it back. The package binds one that does nothing; the test suite binds one that lifts each analysis into an
 * ArrayShape and lowers it back, failing on any field that differs, and one that compares each carried shape with a
 * fresh read of its value's text.
 *
 * @phpstan-import-type ValueExpressionResult from ExpressionHandler
 *
 * @internal
 */
interface ShapeObserver
{
    /**
     * See one analysis as it is handed on.
     */
    public function observed(MethodAnalysis $analysis): void;

    /**
     * See a carried shape as ArrayShapes::carried() reads it back, with its value's facts laid over it.
     *
     * @param  ValueExpressionResult  $value
     */
    public function channelRead(array $value, ArrayShape $carried): void;

    /**
     * Whether it checks the shapes reads take back, so a read that needs none must still hand each one on.
     */
    public function checksChannel(): bool;
}
