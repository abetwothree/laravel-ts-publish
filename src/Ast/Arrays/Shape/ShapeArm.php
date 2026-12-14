<?php

declare(strict_types=1);

namespace AbeTwoThree\LaravelTsPublish\Ast\Arrays\Shape;

use AbeTwoThree\LaravelTsPublish\Ast\Contracts\ExpressionHandler;
use AbeTwoThree\LaravelTsPublish\Ast\Values\InlineObjectResult;

/**
 * A spread a literal's print keeps as an arm beside its keys: the arm it prints, a map's facts where it is one, and the
 * arm's members where ObjectMembers reads them.
 *
 * A MapArm is a map's: the value it may write under any key, whether each key the fold writes must fit that value, as
 * for a map after another item, and whether the spread may be `[]`, which prints only joined into another map's. A
 * PrintedArm is a spread the fold records for the print to keep as an arm, its MapArm where it is a map's.
 *
 * @phpstan-import-type InlineSpreadArm from InlineObjectResult
 * @phpstan-import-type ObjectSpreadArm from InlineObjectResult
 * @phpstan-import-type ValueExpressionResult from ExpressionHandler
 *
 * @phpstan-type MapArm = array{value: ValueExpressionResult, checksKeys: bool, mayBeEmpty: bool}
 * @phpstan-type PrintedArm = array{arm: InlineSpreadArm|ObjectSpreadArm, map: MapArm|null}
 *
 * @internal
 */
final readonly class ShapeArm
{
    /**
     * Hold the arm a spread prints as, its map facts where it is a map's, and its members where they were read.
     *
     * @param  InlineSpreadArm|ObjectSpreadArm  $arm
     * @param  MapArm|null  $map
     */
    public function __construct(
        public array $arm,
        public ?array $map = null,
        public ?ArrayShape $members = null,
    ) {}
}
