<?php

declare(strict_types=1);

namespace AbeTwoThree\LaravelTsPublish\Ast\Arrays\Shape;

/**
 * The positional elements an array holds past its named keys: their value, and the auto index PHP gives the next one
 * where every path agrees on it.
 *
 * @internal
 */
final readonly class ListPart
{
    /**
     * Hold the elements' value and the next auto index.
     *
     * @param  list<int>|null  $next  the auto indexes the paths leave for the next element, null where they disagree
     */
    public function __construct(
        public KeyValue $element,
        public ?array $next = null,
    ) {}
}
