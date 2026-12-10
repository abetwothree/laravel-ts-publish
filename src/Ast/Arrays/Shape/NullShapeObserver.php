<?php

declare(strict_types=1);

namespace AbeTwoThree\LaravelTsPublish\Ast\Arrays\Shape;

use AbeTwoThree\LaravelTsPublish\Ast\Analysis\MethodAnalysis;
use AbeTwoThree\LaravelTsPublish\Ast\Contracts\ExpressionHandler;

/**
 * The observer a publish runs with: it sees nothing, so no check slows the read.
 *
 * @phpstan-import-type ValueExpressionResult from ExpressionHandler
 *
 * @internal
 */
final class NullShapeObserver implements ShapeObserver
{
    /**
     * Do nothing.
     */
    public function observed(MethodAnalysis $analysis): void {}

    /**
     * Do nothing.
     *
     * @param  ValueExpressionResult  $value
     */
    public function channelRead(array $value, ArrayShape $carried): void {}

    /**
     * It checks nothing.
     */
    public function checksChannel(): bool
    {
        return false;
    }
}
