<?php

declare(strict_types=1);

namespace AbeTwoThree\LaravelTsPublish\Ast\Parsing;

use PhpParser\Node\Expr;

/**
 * One Inertia render call, normalized: the component-name argument and the props argument,
 * whichever of the facade, helper, or helper-chain call forms produced them, beside the call itself.
 *
 * @internal
 */
final class RenderCall
{
    public function __construct(
        public readonly ?Expr $nameArg = null,
        public readonly ?Expr $propsArg = null,
        public readonly ?Expr $node = null,
    ) {}
}
