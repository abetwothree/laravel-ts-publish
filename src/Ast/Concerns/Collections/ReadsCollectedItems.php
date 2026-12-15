<?php

declare(strict_types=1);

namespace AbeTwoThree\LaravelTsPublish\Ast\Concerns\Collections;

use AbeTwoThree\LaravelTsPublish\Ast\Analysis\AnalysisScope;
use AbeTwoThree\LaravelTsPublish\Ast\Contracts\ExpressionEngine;
use AbeTwoThree\LaravelTsPublish\Ast\Contracts\ExpressionHandler;
use AbeTwoThree\LaravelTsPublish\Ast\Effects\SentAsRead;
use AbeTwoThree\LaravelTsPublish\Ast\Values\ValueResolver;
use AbeTwoThree\LaravelTsPublish\Ast\Values\ValueResult;
use AbeTwoThree\LaravelTsPublish\Facades\TsTypeString;
use AbeTwoThree\LaravelTsPublish\Support\TsTypeShape;
use AbeTwoThree\LaravelTsPublish\Support\TypeStrings\ArrayArms;
use PhpParser\ConstExprEvaluationException;
use PhpParser\Node\Expr;
use PhpParser\Node\Expr\Array_;

/**
 * The one read of the items `collect($items)` holds and of the keys it lists, shared by KnownFunctionCallHandler's
 * `collect()` and `array_keys()` and CollectionPipelineHandler's root.
 *
 * @phpstan-import-type ValueExpressionResult from ExpressionHandler
 *
 * @internal
 */
trait ReadsCollectedItems
{
    /**
     * The array `collect($items)` holds: null as no items, a constant array typed as a parameter default is, an
     * expression typed as one list, tuple, Record or object shape, or a union of objects, as itself, the empty tuple as
     * the empty list, and a `null` or `never[]` arm or a `when*()` value as no items; `unknown` as itself. Null for any
     * other value, and for a `never[]` arm beside items a Collection may send otherwise than their read types them.
     *
     * @return ValueExpressionResult|null
     */
    protected function collectedItems(Expr $items, AnalysisScope $scope, ExpressionEngine $engine): ?array
    {
        $resolver = new ValueResolver;

        try {
            $value = $resolver->evaluateConstantExpression($items, $scope);

            // Arr::wrap() turns null into no items, and a scalar into one, which no caller writes.
            return match (true) {
                $value === null => ['type' => 'never[]', 'optional' => false],
                is_array($value) => $resolver->resolveConstantValue($value, $scope->casesAsLiterals),
                default => null,
            };
        } catch (ConstExprEvaluationException) {
        }

        $read = ValueResult::unsplit($engine->resolve($items));

        // A gap is an arm no rule typed: the items are read as without it, and it stays beside them.
        return ValueResult::gapTransparent($read, static function (array $result) use ($items, $scope, $engine): ?array {
            $type = $result['type'];

            if ($type === 'unknown') {
                return [...$result, 'optional' => false];
            }

            $arms = TsTypeString::splitTopLevelUnion($type);
            $kept = array_values(array_diff($arms, ['null', 'never[]']));
            $allObjects = array_all($kept, static fn (string $arm): bool => TsTypeShape::isWrapped($arm, '{', '}'));
            $type = match (true) {
                // The empty tuple, such as a `list{}` return, holds no element: the empty list a literal `[]` prints.
                $kept === [] || $kept === ['[]'] => 'never[]',
                count($kept) === 1 => $kept[0],
                // A literal printed one object per variant keeps no one-object copy beside a null or another literal.
                $allObjects => implode(' | ', $kept),
                default => null,
            };

            if ($type === null) {
                return null;
            }

            $listed = str_ends_with($type, '[]');

            if (! $listed && ! str_starts_with($type, '{') && TsTypeShape::recordArguments($type) === null) {
                return null;
            }

            // Laravel's filter never enters a Collection, so beside a `[]` arm only items it leaves alone are read; a
            // null arm's read stands, as docs/known-gaps.md records.
            if ($kept !== [] && in_array('never[]', $arms, true)
                && (($result['unnamedKeys'] ?? false) || ! SentAsRead::items($items, $scope, $engine->reading()))
            ) {
                return null;
            }

            // collect(null), collect([]), and collect() of the MissingValue a when*() call leaves, hold no items,
            // which json_encode() writes as `[]`: a list admits that, a Record or a shape does not.
            $empties = array_intersect($arms, ['null', 'never[]']) !== [] || $result['optional'];

            return [...$result, 'type' => $listed || ! $empties ? $type : $type.' | never[]', 'optional' => false];
        });
    }

    /**
     * The list `array_keys($items)` or `collect($items)->keys()` makes: the keys a constant array or a literal holds
     * where it names each one, else the keys $result's type names as ArrayArms::keysList() reads them, a list's only
     * where it is marked keyed by ints, and none for a literal holding a key its type leaves out; null where none can.
     *
     * @param  ValueExpressionResult  $result
     * @return ValueExpressionResult|null
     */
    protected function collectedKeys(?Expr $items, array $result, AnalysisScope $scope): ?array
    {
        $keys = $items === null ? null : $this->heldKeys($items, $scope);
        $list = match (true) {
            $keys !== null => ArrayArms::keysListOf($keys),
            $result['unnamedKeys'] ?? false => null,
            default => ArrayArms::keysList($result['type'], $result['listKeys'] ?? false),
        };

        return $list === null ? null : ['type' => $list, 'optional' => false, 'listKeys' => true];
    }

    /**
     * The keys an array expression holds, read without its type: a constant array's, or a literal's as
     * ValueResolver::literalKeys() reads them; null for any other expression.
     *
     * @return list<int|string>|null
     */
    private function heldKeys(Expr $items, AnalysisScope $scope): ?array
    {
        $resolver = new ValueResolver;

        try {
            $value = $resolver->evaluateConstantExpression($items, $scope);

            return is_array($value) ? array_keys($value) : null;
        } catch (ConstExprEvaluationException) {
        }

        return $items instanceof Array_ ? $resolver->literalKeys($items, $scope) : null;
    }
}
