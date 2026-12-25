<?php

declare(strict_types=1);

namespace AbeTwoThree\LaravelTsPublish\Ast\Analysis\Fold;

use AbeTwoThree\LaravelTsPublish\Ast\Arrays\Shape\ShapeArm;
use AbeTwoThree\LaravelTsPublish\Ast\Arrays\Shape\SpreadClaims;
use AbeTwoThree\LaravelTsPublish\Ast\Contracts\ExpressionHandler;
use AbeTwoThree\LaravelTsPublish\Ast\Values\InlineObjectResult;
use PhpParser\Node\Expr\ArrayItem;

/**
 * Which spreads of one nested literal its print keeps as arms (InlineArrayHandler::planArms()), and the value each
 * classifying read resolved, so the item loop carries the claims that read made too.
 *
 * @phpstan-import-type ValueExpressionResult from ExpressionHandler
 * @phpstan-import-type InlineSpreadArm from InlineObjectResult
 * @phpstan-import-type ObjectSpreadArm from InlineObjectResult
 * @phpstan-import-type PrintedArm from ShapeArm
 *
 * @internal
 */
final readonly class LiteralArms
{
    /** The attribute of a spread on a `+`'s right, in the literal the `+` equals: the left's items. */
    private const string LAID_BEFORE = 'laidBefore';

    /**
     * Hold one literal's plan.
     *
     * @param  list<ArrayItem>  $items  the literal's items, each spread of a literal no later arm follows inlined
     * @param  list<bool>  $follows  per item, whether a later one stays an arm
     * @param  array<int, InlineSpreadArm|ObjectSpreadArm|null>  $arms  per spread a print may keep, the arm it is
     * @param  array<int, PrintedArm>  $printed  per spread the print keeps, its arm and, for a map's, its MapArm
     * @param  array<int, ValueExpressionResult|null>  $values  per spread classified, the value its read resolved,
     *                                                          whose claims the item loop takes where it writes it in
     *                                                          place
     * @param  array<int, SpreadClaims>  $claims  by object id, what the plan lets each item claim, as the item loop
     *                                            cannot tell each spread that stands past a merge() that may be empty
     */
    public function __construct(
        public array $items,
        public array $follows,
        public array $arms,
        public array $printed,
        public array $values = [],
        private array $claims = [],
    ) {}

    /**
     * A copy of a spread on a `+`'s right that says which keyless items of the left PHP lays before it.
     *
     * @param  list<ArrayItem>  $before
     */
    public static function lay(ArrayItem $spread, array $before): ArrayItem
    {
        return new ArrayItem($spread->value, unpack: true, attributes: [
            ...$spread->getAttributes(),
            self::LAID_BEFORE => [...self::laidBefore($spread), ...$before],
        ]);
    }

    /**
     * The items PHP lays before a spread though its literal has them after it: a `+`'s left, for one on its right.
     *
     * @return list<ArrayItem>
     */
    public static function laidBefore(ArrayItem $item): array
    {
        /** @var list<ArrayItem> */
        return $item->getAttribute(self::LAID_BEFORE, []);
    }

    /**
     * What the plan lets an item claim: all, but for a spread it knows stands past a merge() that may be empty.
     */
    public function claims(ArrayItem $item): SpreadClaims
    {
        return $this->claims[spl_object_id($item)] ?? SpreadClaims::All;
    }

    /**
     * Whether the plan classified the item at $index, whose arm $arms then holds.
     */
    public function classified(int $index): bool
    {
        return array_key_exists($index, $this->arms);
    }
}
