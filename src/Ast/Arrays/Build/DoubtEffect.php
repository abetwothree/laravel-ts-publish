<?php

declare(strict_types=1);

namespace AbeTwoThree\LaravelTsPublish\Ast\Arrays\Build;

/**
 * What an unread write may do to the keys it touches.
 *
 * @internal
 */
enum DoubtEffect
{
    /** It may add a key no name the walk reads names. */
    case Adds;

    /** It may only take keys away. */
    case Removes;

    /** It may give a held key another value. */
    case Retypes;

    /** It may do any of the three. */
    case Whole;
}
