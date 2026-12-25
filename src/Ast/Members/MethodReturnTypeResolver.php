<?php

declare(strict_types=1);

namespace AbeTwoThree\LaravelTsPublish\Ast\Members;

use AbeTwoThree\LaravelTsPublish\Ast\Analysis\AnalysisMemo;
use AbeTwoThree\LaravelTsPublish\Ast\Analysis\DeclaredArms;
use AbeTwoThree\LaravelTsPublish\Ast\Analysis\DroppedUnionArms;
use AbeTwoThree\LaravelTsPublish\Ast\Analysis\Reading;
use AbeTwoThree\LaravelTsPublish\Ast\Analysis\RuntimeClass;
use AbeTwoThree\LaravelTsPublish\Ast\Analysis\SealLedger;
use AbeTwoThree\LaravelTsPublish\Ast\Arrays\Read\KeyMarks;
use AbeTwoThree\LaravelTsPublish\Ast\AstEngine;
use AbeTwoThree\LaravelTsPublish\Ast\Calls\CallSite;
use AbeTwoThree\LaravelTsPublish\Ast\Calls\ParameterBinder;
use AbeTwoThree\LaravelTsPublish\Ast\Composition\IndexSignatureReconciler;
use AbeTwoThree\LaravelTsPublish\Ast\Concerns\InspectsAstNodes;
use AbeTwoThree\LaravelTsPublish\Ast\Contracts\ExpressionHandler;
use AbeTwoThree\LaravelTsPublish\Ast\Effects\SentAsRead;
use AbeTwoThree\LaravelTsPublish\Ast\Parsing\MethodLocator;
use AbeTwoThree\LaravelTsPublish\Ast\Parsing\OwnReturns;
use AbeTwoThree\LaravelTsPublish\Ast\Values\InlineObjectResult;
use AbeTwoThree\LaravelTsPublish\Ast\Values\ObjectMembers;
use AbeTwoThree\LaravelTsPublish\Ast\Values\ReflectedTypeAcceptor;
use AbeTwoThree\LaravelTsPublish\Ast\Values\ValueResult;
use AbeTwoThree\LaravelTsPublish\Facades\LaravelTsPublish;
use AbeTwoThree\LaravelTsPublish\Facades\TsTypeString;
use AbeTwoThree\LaravelTsPublish\Support\ImportMaps;
use AbeTwoThree\LaravelTsPublish\Support\TsTypeShape;
use Illuminate\Database\Eloquent\Model;
use PhpParser\Node;
use PhpParser\Node\Expr;
use PhpParser\Node\Expr\Array_;
use PhpParser\Node\Expr\ConstFetch;
use PhpParser\Node\Scalar\Float_;
use PhpParser\Node\Scalar\Int_;
use PhpParser\Node\Scalar\String_;
use PhpParser\Node\Stmt\Return_;
use PhpParser\NodeFinder;
use ReflectionClass;
use ReflectionMethod;

/**
 * A method's return type: its declaration, else, when that is too vague to publish, the shape its literal body spells
 * for the declaration's array arm beside its other arms, else the value its returns hold. Memoized per `class@method`,
 * runtime class, bindings and Inertia reading; docs/components/receiver-types.md § Following a method's return type.
 *
 * @phpstan-import-type ValueExpressionResult from ExpressionHandler
 * @phpstan-import-type PassedBinding from ParameterBinder
 * @phpstan-import-type OwnReturn from OwnReturns
 *
 * @internal
 */
final class MethodReturnTypeResolver
{
    use InspectsAstNodes;

    /**
     * Reflect a method's return type, else analyze its body once per set of bindings its calls' arguments make;
     * declines one naming a model with no published file.
     *
     * @param  class-string  $class
     * @param  CallSite|null  $site  the call, read where it is written, whose caller's reading the body takes; null
     *                               reads the body with its declarations only, as a value Inertia never sends
     * @param  class-string<Model>|null  $backing  the model a caller's `instanceof` proof holds `$this->resource` to
     * @param  RuntimeClass|null  $runtime  the caller's runtime class, known or only assumed, as a receiver's is: what
     *                                      `static` names in the body and whose model `$this` reads, as PHP forwards it
     *                                      through `self::` and a private `$this->` call; null for the class, known
     * @return ValueExpressionResult|null
     */
    public function resolve(
        string $class,
        string $methodName,
        ?CallSite $site = null,
        ?string $backing = null,
        ?RuntimeClass $runtime = null,
    ): ?array {
        if (! method_exists($class, $methodName)) {
            return null;
        }

        // The call's arguments and the body read are one unit, which owns the body's analyzeMethod() read.
        $read = function () use ($class, $methodName, $site, $backing, $runtime): ?array {
            // Read before the memo opens the callee's frame, so what the arguments record belongs to the caller's.
            $passed = $site === null ? [] : $this->passedToBody($class, $methodName, $site);
            $reading = ($site?->reading() ?? Reading::Encoded)->over($class);
            $memo = resolve(AnalysisMemo::class);
            $literals = ! $memo->readsCasesAsEnums();
            $computed = false;

            $value = $memo->remember(
                'method-return:'.$class.'@'.$methodName.CallSite::signature($passed).($backing === null ? '' : '@backing:'.$backing)
                    .($runtime?->memoKey($class) ?? '').$reading->memoKey(),
                function () use (&$computed, $class, $methodName, $passed, $backing, $runtime, $reading, $literals): ?array {
                    $computed = true;
                    $result = $this->reflectOrReadBody($class, $methodName, $passed, $backing, $runtime, $reading, $literals);

                    return $result !== null && ValueResult::namesOnlyPublishedModels($result) ? $result : null;
                },
            );

            // A reused answer binds no argument, so the arguments' ids go as bindPassed() would retire them.
            if (! $computed) {
                CallSite::retirePassed($passed);
            }

            return $value;
        };

        return SealLedger::unit('method-value', $read, KeyMarks::deliveredIn(...), $read);
    }

    /**
     * A method's declared return type, native or by `@return`, where it is precise enough to publish; null for a vague
     * or absent one, which only the body could refine.
     *
     * @param  class-string  $class
     * @return ValueExpressionResult|null
     */
    public function declaredType(string $class, string $methodName): ?array
    {
        $reflected = $this->reflected($class, $methodName);

        return $reflected !== null && ! TsTypeString::isVagueTsType($reflected['type']) ? $reflected : null;
    }

    /**
     * What a call passes a method whose body would be read, or judges for a parameter the body collects; nothing where
     * the declaration answers without the body.
     *
     * @param  class-string  $class
     * @return array<string, PassedBinding>
     */
    private function passedToBody(string $class, string $methodName, CallSite $site): array
    {
        if (! $site->passesArguments()) {
            return [];
        }

        $method = new ReflectionMethod($class, $methodName);

        if (! resolve(ParameterBinder::class)->takesPassedValues($method) && SentAsRead::collectedParameters($method) === []) {
            return [];
        }

        return $this->declaredType($class, $methodName) !== null ? [] : $site->passedTo($method, valueRead: true);
    }

    /**
     * The precise reflected return type, else the body's shape beside the declaration's other arms, else its value,
     * unless the declaration spells as a string-keyed `Record` the vague list that value reads as.
     *
     * @param  class-string  $class
     * @param  array<string, PassedBinding>  $passed
     * @param  class-string<Model>|null  $backing
     * @param  bool  $literals  false while a read needs each case the body returns as its enum
     * @return ValueExpressionResult|null
     */
    private function reflectOrReadBody(
        string $class,
        string $methodName,
        array $passed,
        ?string $backing,
        ?RuntimeClass $runtime,
        Reading $reading,
        bool $literals,
    ): ?array {
        $reflected = $this->reflected($class, $methodName);

        if ($reflected !== null && ! TsTypeString::isVagueTsType($reflected['type'])) {
            return [...$reflected, 'type' => DeclaredArms::markedNull($reflected['type'])];
        }

        $typed = $this->bodyType($class, $methodName, $reflected, $passed, $backing, $runtime, $reading, $literals);

        if ($typed !== null) {
            return $typed;
        }

        $sealMark = SealLedger::mark();
        $value = $this->bodyValue($class, $methodName, $passed, $backing, $runtime, $reading, $literals);

        // Where the declaration replaces the body's value whole, no claim of that value stands.
        if ($value === null || $this->spellsVagueListAsRecord($value, $reflected)) {
            SealLedger::retireSince($sealMark);

            return $reflected;
        }

        return $value;
    }

    /**
     * A method's reflected return type, native or by `@return`, vague or not; null where it declares none it accepts.
     *
     * @param  class-string  $class
     * @return ValueExpressionResult|null
     */
    private function reflected(string $class, string $methodName): ?array
    {
        $reflected = resolve(ReflectedTypeAcceptor::class)
            ->accept(LaravelTsPublish::methodOrDocblockReturnTypes(new ReflectionClass($class), $methodName));

        // A shape's `?` declares a key that may be missing, never a MissingValue the filter removes.
        return $reflected === null ? null : ObjectMembers::withOptionalKeysAbsent($reflected);
    }

    /**
     * Whether the declaration spells a body value's vague list as a `Record`, so it publishes in the value's place, as
     * LaravelTsPublish::methodOrDocblockReturnTypes() prefers it: a string-keyed array encodes as an object.
     *
     * @param  ValueExpressionResult  $value
     * @param  ValueExpressionResult|null  $reflected
     */
    private function spellsVagueListAsRecord(array $value, ?array $reflected): bool
    {
        return $reflected !== null && TsTypeString::spellsListAsRecord($value['type'], $reflected['type']);
    }

    /**
     * The inline object a method's literal return body spells, with its members' import channels as an inline literal
     * carries them, beside every non-array arm its declaration names, open where it holds keys the analysis never read;
     * null when a return the shape does not describe is left over.
     *
     * The cycle guard stays per method, whatever the call passes, so a recursion passing a new value each time still
     * stops at its first repeat.
     *
     * @param  class-string  $class
     * @param  ValueExpressionResult|null  $reflected
     * @param  array<string, PassedBinding>  $passed
     * @param  class-string<Model>|null  $backing
     * @param  bool  $literals  whether a plain enum case types as the literal it sends, as the body fallback reads it
     * @return ValueExpressionResult|null
     */
    private function bodyType(
        string $class,
        string $methodName,
        ?array $reflected,
        array $passed,
        ?string $backing,
        ?RuntimeClass $runtime,
        Reading $reading,
        bool $literals,
    ): ?array {
        $key = 'method-body:'.$class.'@'.$methodName;
        $otherArms = $this->nonArrayArms($reflected);
        $context = resolve(MethodLocator::class)->locate($class, $methodName);
        $body = $context?->method->stmts;
        $memo = resolve(AnalysisMemo::class);

        // Defence in depth: analyzeMethod() cuts the same cycle, and this stops one before it reaches the engine. It
        // comes last, so a body declined for its own shape never counts as a cycle cut.
        if ($otherArms === null
            || $body === null
            || ! $this->shapeReadsEveryReturn($body, $otherArms)
            || ! $memo->enter($key)
        ) {
            return null;
        }

        $runs = $runtime?->class->getName() ?? $class;
        $sealMark = SealLedger::mark();

        try {
            $analysis = resolve(AstEngine::class)->analyzeMethod(
                $class,
                $methodName,
                $backing ?? (is_a($runs, Model::class, true) ? $runs : null),
                casesAsLiterals: $literals,
                passed: $passed,
                readsCall: true,
                runtime: $runtime,
                reading: $reading,
            );
        } finally {
            $memo->leave($key);
        }

        // A body with no key is read again for its value, so no claim this read made stands.
        if ($analysis->properties === []) {
            SealLedger::retireSince($sealMark);

            return null;
        }

        resolve(IndexSignatureReconciler::class)->overOwnValues($analysis, static function () use ($analysis): void {
            // First, or a fill whose override and model share a name would be forgotten whole below.
            InlineObjectResult::readFillsClassLess($analysis);
            $analysis->forgetUnpublishableMembers();

            // Keys the walk never read reach the return, as a caller's do in a parameter it starts with no seed.
            if (! $analysis->holdsUnreadKeys) {
                return;
            }

            if (in_array('[key: string]', array_column($analysis->properties, 'name'), true)) {
                $analysis->retypeClassLess('[key: string]', 'unknown');
            } else {
                $analysis->properties[] = ['name' => '[key: string]', 'type' => 'unknown', 'optional' => false, 'description' => ''];
            }
        });

        // Read once the rows are final; the declaration's other arms are each closed by their text.
        $mark = KeyMarks::ofAnalysis($analysis);
        $object = new InlineObjectResult()->of($analysis);
        $object['type'] = TsTypeString::hoistNull([$object['type'], ...$otherArms]);

        // A member left `unknown` brings no import.
        $object['customImports'] = ImportMaps::spelledIn($object['customImports'] ?? [], $object['type']);

        if ($object['customImports'] === []) {
            unset($object['customImports']);
        }

        $complete = $mark !== null && $mark->complete && array_all($otherArms, KeyMarks::closedByText(...));
        // A body that can end without a value sends `null` in place of its keys, so none of them is sure.
        $unsure = ($mark->unsure ?? true) || $this->canEndWithoutValue($context->method);

        // A mark neither complete nor sealed reads as none, so only one that says something is kept, without its owes.
        return $mark === null || (! $complete && $mark->seals === [])
            ? $object
            : KeyMarks::onValueAs(
                $object,
                KeyMarks::copy($mark, complete: $complete, owes: [], unsure: $unsure),
                paid: false,
            );
    }

    /**
     * The value an application method's own returns hold; null for a dependency's method or one already under read.
     *
     * @param  class-string  $class
     * @param  array<string, PassedBinding>  $passed
     * @param  class-string<Model>|null  $backing
     * @param  bool  $literals  whether a plain enum case types as the literal it sends, as the body fallback reads it
     * @return ValueExpressionResult|null
     */
    private function bodyValue(
        string $class,
        string $methodName,
        array $passed,
        ?string $backing,
        ?RuntimeClass $runtime,
        Reading $reading,
        bool $literals,
    ): ?array {
        $file = new ReflectionMethod($class, $methodName)->getFileName();
        $key = 'method-body:'.$class.'@'.$methodName;
        $memo = resolve(AnalysisMemo::class);

        // bodyType()'s guard, so a recursion through either reader stops at its first repeat.
        if (DependencyFiles::ofApplication()->contains($file) || ! $memo->enter($key)) {
            return null;
        }

        $dropped = DroppedUnionArms::dropped();

        try {
            // A body left only the null a dropped arm leaves is one it cannot type, so that null is never published.
            return DroppedUnionArms::replaceable(
                function () use ($class, $methodName, $passed, $backing, $runtime, $reading, $literals, $dropped): ?array {
                    $value = resolve(AstEngine::class)
                        ->analyzeMethodValue($class, $methodName, $passed, $backing, $runtime, $reading, $literals);

                    return $value !== null && DroppedUnionArms::leftNullSince($value['type'], $dropped) ? null : $value;
                },
                static fn (?array $value): bool => $value !== null,
            );
        } finally {
            $memo->leave($key);
        }
    }

    /**
     * The arms of a vague declared return other than its array ones, which the body's shape stands in for; null when
     * one admits any value or names a type the shape could not carry the import of.
     *
     * @param  ValueExpressionResult|null  $reflected
     * @return list<string>|null
     */
    private function nonArrayArms(?array $reflected): ?array
    {
        $arms = [];

        foreach ($reflected === null ? [] : TsTypeString::splitTopLevelUnion($reflected['type']) as $arm) {
            if (TsTypeShape::elementType($arm) !== null || str_starts_with($arm, 'Record<')) {
                continue;
            }

            if ($arm === 'unknown' || TsTypeString::shapeValueHasUnimportableToken($arm)) {
                return null;
            }

            $arms[] = $arm;
        }

        return $arms;
    }

    /**
     * Whether the analysis of this body reads every value it returns, or a declared non-array arm covers what it skips.
     *
     * The analysis reads each literal, and each variable it reads completely, that only `if` and loop blocks enclose
     * when one has a key; with none, each variable leniently if every return is such a literal or variable, else the
     * first return. This counts a variable only as a first return beside no non-empty literal: a sound subset.
     *
     * @param  array<Node\Stmt>  $stmts
     * @param  list<string>  $otherArms
     */
    private function shapeReadsEveryReturn(array $stmts, array $otherArms): bool
    {
        $returns = $this->ownReturns($stmts);

        if ($returns === null) {
            return false;
        }

        $sweeps = array_any(
            $returns,
            fn (array $own): bool => $own[1] && $own[0]->expr instanceof Array_ && $own[0]->expr->items !== [],
        );
        $first = new NodeFinder()->findFirstInstanceOf($stmts, Return_::class);
        $readsAny = false;

        foreach ($returns as [$return, $direct]) {
            $read = $sweeps ? $direct && $return->expr instanceof Array_ : $return === $first;
            $readsAny = $readsAny || $read;

            if ($return->expr === null || (! $read && ! $this->armCovers($return->expr, $otherArms))) {
                return false;
            }
        }

        return $readsAny;
    }

    /**
     * Each of a body's own returns, flagged when only `if` and loop blocks enclose it; null when the body yields.
     *
     * @param  array<Node\Stmt>  $stmts
     * @return list<OwnReturn>|null
     */
    private function ownReturns(array $stmts): ?array
    {
        return $this->yields($stmts) ? null : OwnReturns::of($stmts);
    }

    /**
     * Whether a declared non-array arm holds the value a returned `null`, boolean, string or number literal is.
     *
     * @param  list<string>  $otherArms
     */
    private function armCovers(Expr $returned, array $otherArms): bool
    {
        $constant = $returned instanceof ConstFetch ? $returned->name->toLowerString() : null;

        $literal = match (true) {
            in_array($constant, ['null', 'true', 'false'], true) => $constant,
            $returned instanceof String_ => 'string',
            $returned instanceof Int_, $returned instanceof Float_ => 'number',
            default => null,
        };

        return match ($literal) {
            'null', 'string', 'number' => in_array($literal, $otherArms, true),
            'true', 'false' => in_array($literal, $otherArms, true) || in_array('boolean', $otherArms, true),
            default => false,
        };
    }
}
