<?php

declare(strict_types=1);

namespace AbeTwoThree\LaravelTsPublish\Ast\Arrays\Ops;

use AbeTwoThree\LaravelTsPublish\Ast\Analysis\Fold\LiteralWrites;
use AbeTwoThree\LaravelTsPublish\Ast\Analysis\UnreadSpreads;
use AbeTwoThree\LaravelTsPublish\Ast\Arrays\Shape\ArrayShape;
use AbeTwoThree\LaravelTsPublish\Ast\Arrays\Shape\OpaqueKind;
use PhpParser\Node;

/**
 * Records a spread's shape into the literal it is spread into, where the spread stands.
 *
 * @internal
 */
final class ShapeSpread
{
    /**
     * Record a spread's keys, or each held key a map's extras may write. A value that holds keys no name names leaves
     * the literal open with an opaque part at $site, and counts as an unread spread where it reads open. With
     * $printedArm, the spread stays an arm its literal prints before every key: a key only it sends is left to that
     * print, which opens nothing.
     */
    public static function onto(
        LiteralWrites $writes,
        ArrayShape $spread,
        int $position,
        Node $site,
        bool $printedArm = false,
    ): void {
        $writes->recordShape($spread, $position, $printedArm);

        if ($printedArm || ! $spread->wide->holdsUnnamedKeys) {
            return;
        }

        $writes->holdUnnamedKeys($site, OpaqueKind::OpenValue);

        // The marker opens the host, but only a value that reads open counts, so either mode counts alike.
        if ($spread->opaque !== []) {
            UnreadSpreads::record();
        }
    }
}
