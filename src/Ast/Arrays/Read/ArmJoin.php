<?php

declare(strict_types=1);

namespace AbeTwoThree\LaravelTsPublish\Ast\Arrays\Read;

use AbeTwoThree\LaravelTsPublish\Ast\Analysis\AnalysisScope;
use AbeTwoThree\LaravelTsPublish\Ast\Analysis\DroppedUnionArms;
use AbeTwoThree\LaravelTsPublish\Ast\Analysis\Fold\LiteralWrites;
use AbeTwoThree\LaravelTsPublish\Ast\Analysis\MethodAnalysis;
use AbeTwoThree\LaravelTsPublish\Ast\Analysis\SealLedger;
use AbeTwoThree\LaravelTsPublish\Ast\Composition\BranchJoin;
use AbeTwoThree\LaravelTsPublish\Ast\Parsing\BranchArms;
use AbeTwoThree\LaravelTsPublish\Support\AnalysisWarnings;
use AbeTwoThree\LaravelTsPublish\Support\TypeStrings\IndexSignatureKey;
use AbeTwoThree\LaravelTsPublish\Support\TypeStrings\TypeScanner;
use AbeTwoThree\LaravelTsPublish\Support\TypeStrings\VisibleGaps;
use Closure;
use PhpParser\Node\ArrayItem;
use PhpParser\Node\Expr;
use PhpParser\Node\Expr\Array_;
use PhpParser\Node\Expr\ClassConstFetch;
use PhpParser\Node\Expr\FuncCall;
use PhpParser\Node\Expr\Match_;
use PhpParser\Node\Expr\MethodCall;
use PhpParser\Node\Expr\StaticCall;
use PhpParser\Node\Expr\Ternary;
use PhpParser\Node\Expr\Variable;
use PhpParser\Node\Name;
use PhpParser\Node\Scalar\String_;
use PhpParser\NodeFinder;

/**
 * Reads a branched base (a ternary, `?:` or `match`) or a local through the writes its read sees as the exclusive join
 * of its arms, and a closed `array_merge()` as the fold of its arguments in order, only while SealLedger::joining() and
 * only from arms an allowlist admits.
 *
 * The gate admits a form by its arms' syntax (A1) where no arm reads a variable under way (A5). The read then reads
 * every arm and refuses the join (SealLedger::refuse()) where one is not read whole, typed and keyed by names that lift
 * no merge, or drops or warns (A2 to A4), so its unit reads again with joins refused. A join mints a seal and an owe.
 *
 * @internal
 */
final class ArmJoin
{
    /** The receivers whose helper calls the host may read as a base. */
    private const array OWN_CLASSES = ['self' => true, 'static' => true, 'parent' => true];

    /**
     * The forms whose join holds one arm's keys at a time, so it is paid where every arm is never empty; any other form
     * pays nothing by its arms.
     */
    private const array EXCLUSIVE = [BaseForm::Branches, BaseForm::JoinedLocal];

    /**
     * The form a branched or closed-merge base reads as while a join may be read, where every arm passes A1 and none
     * reads a variable under way; outside one, null and a note that the read would have sealed. Null for any other
     * expression, and for one an arm of which reads a variable under way, with no note.
     *
     * @param  Closure(Expr): bool  $readsBase  whether the host reads a local or an own helper call as a base
     */
    public static function form(Expr $expr, AnalysisScope $scope, Closure $readsBase): ?BaseForm
    {
        $form = match (true) {
            $expr instanceof Ternary, $expr instanceof Match_ => BaseForm::Branches,
            self::mergedArgs($expr) !== null => BaseForm::ClosedMerge,
            default => null,
        };

        if ($form === null) {
            return null;
        }

        // A5 at the gate: an arm reading a variable under way would read itself, so the form is no join to refuse.
        $admits = static fn (): bool => ! self::readsUnderWay($expr, $scope) && self::admits($expr, $scope, $readsBase);

        if (! self::admitted('form', [$expr], $scope, $admits)) {
            return null;
        }

        if (! SealLedger::joining()) {
            SealLedger::noteSealable();

            return null;
        }

        return $form;
    }

    /**
     * The form a local reads as through the writes its read sees, two or more, while a join may be read: JoinedLocal
     * where each passes A1 and none reads a variable under way; outside one, null and a note. Null for fewer writes.
     *
     * @param  list<Expr>|null  $writes  the writes the read sees, where their syntax alone spells its value
     * @param  Closure(Expr): bool  $readsBase  whether the host reads a local or an own helper call as a base
     */
    public static function localForm(?array $writes, AnalysisScope $scope, Closure $readsBase): ?BaseForm
    {
        if ($writes === null || count($writes) < 2) {
            return null;
        }

        $admits = static fn (): bool => ! array_any(
            $writes,
            static fn (Expr $write): bool => self::readsUnderWay($write, $scope),
        ) && array_all($writes, static fn (Expr $write): bool => self::admitsArm($write, $scope, $readsBase));

        if (! self::admitted('local form', $writes, $scope, $admits)) {
            return null;
        }

        if (! SealLedger::joining()) {
            SealLedger::noteSealable();

            return null;
        }

        return BaseForm::JoinedLocal;
    }

    /**
     * The join of a base form() or localForm() admitted, read into $target: every arm read by $readArm in turn, then
     * joined exclusively (Branches, JoinedLocal) or folded in order (ClosedMerge), an unsure arm's keys optional, and
     * sealed. Null, after refusing, where an arm fails A2 to A5 or no arm gives a value.
     *
     * @template TAnalysis of MethodAnalysis
     *
     * @param  Closure(Expr): ?TAnalysis  $readArm
     * @param  TAnalysis  $target  an empty analysis the join fills
     * @param  list<Expr>|null  $writes  a JoinedLocal's writes, its arms
     * @return TAnalysis|null
     */
    public static function read(
        Expr $expr,
        BaseForm $form,
        AnalysisScope $scope,
        Closure $readArm,
        MethodAnalysis $target,
        ?array $writes = null,
    ): ?MethodAnalysis {
        $arms = $writes ?? self::armsOf($expr) ?? [];
        $reads = [];

        // A guard for a direct caller: form() admits no `match` whose every arm throws, which gives no value to join.
        if ($arms === []) {
            SealLedger::refuse();

            return null;
        }

        foreach ($arms as $arm) {
            $read = self::armRead($arm, $scope, $readArm);

            if ($read === null) {
                SealLedger::refuse();

                return null;
            }

            $reads[] = $read;
        }

        $joined = array_map(self::sureOnly(...), $reads);

        if ($form === BaseForm::ClosedMerge) {
            $writes = new LiteralWrites(null, $scope);

            foreach ($joined as $position => $read) {
                $writes->record($read, $position);
            }

            $writes->applyTo($target, false);
        } else {
            BranchJoin::joinInto($target, $joined, true, true);
        }

        // A join retypes no value it was given, but it is checked as any arm is.
        if (! self::typed($target)) {
            SealLedger::refuse();

            return null;
        }

        self::seal($target, $reads, $form);

        return $target;
    }

    /**
     * An arm read whole, typed and keyed by names that lifts no merge, with nothing dropped or warned on its way; null
     * where any of A2 to A4 fails, or where it reads a variable that went under way since the gate (A5).
     *
     * @template TAnalysis of MethodAnalysis
     *
     * @param  Closure(Expr): ?TAnalysis  $readArm
     * @return TAnalysis|null
     */
    private static function armRead(Expr $arm, AnalysisScope $scope, Closure $readArm): ?MethodAnalysis
    {
        if (self::readsUnderWay($arm, $scope)) {
            return null;
        }

        $dropped = DroppedUnionArms::dropped();
        $dropWarnings = DroppedUnionArms::warningMark();
        $warnings = AnalysisWarnings::mark();
        $read = $readArm($arm);

        $unchanged = DroppedUnionArms::dropped() === $dropped && DroppedUnionArms::warningMark() === $dropWarnings
            && AnalysisWarnings::mark() === $warnings;

        return $unchanged && $read !== null && self::readWhole($read) && self::typed($read) && self::keyedByNames($read)
            ? $read : null;
    }

    /**
     * Mark a join with a fresh seal beside its arms' claims, and an owe of its own, paid at its stamp where every arm
     * of an exclusive join is never empty, or a closed merge's fold holds a key it always sends. Each arm's owe passes
     * unpaid.
     *
     * @param  list<MethodAnalysis>  $reads
     */
    private static function seal(MethodAnalysis $join, array $reads, BaseForm $form): void
    {
        $seal = SealLedger::seal();
        SealLedger::register([$seal]);
        // Every join owes, as a later write may empty it, so each stamp past it decides afresh whether it may be `[]`.
        $own = [SealLedger::seal()];
        SealLedger::register($own);
        $owes = [...$own, ...array_merge(...array_map(KeyMarks::owes(...), $reads))];
        $armsPaid = in_array($form, self::EXCLUSIVE, true) && array_all($reads, KeyMarks::neverEmpty(...));

        KeyMarks::onAnalysis(
            $join,
            array_all($reads, KeyMarks::complete(...)),
            [$seal, ...array_merge(...array_map(KeyMarks::seals(...), $reads))],
            plain: array_merge(...array_map(KeyMarks::plainSeals(...), $reads)),
            owes: $owes,
            armsPaid: $armsPaid,
            mayLift: array_any($reads, KeyMarks::mayLift(...)),
            unsure: false,
        );
    }

    /**
     * An arm as the join takes it: one whose sure keys may be missing, as a call that may give `null` instead of its
     * keys, joins with every key optional (KeyMarks::unsure()).
     */
    private static function sureOnly(MethodAnalysis $read): MethodAnalysis
    {
        if (! KeyMarks::unsure($read)) {
            return $read;
        }

        $copy = clone $read;
        $copy->properties = array_map(
            static fn (array $row): array => MethodAnalysis::withPresence($row, true, true, $row['removed'] ?? false),
            $read->properties,
        );

        return $copy;
    }

    /**
     * Whether a gate admits its nodes, as the base read under way remembers it (BaseReadMemo): a chain of locals whose
     * writes read earlier ones would otherwise gate each once for each path through the chain.
     *
     * @param  list<Expr>  $nodes  the nodes the gate reads
     * @param  Closure(): bool  $admits
     */
    private static function admitted(string $key, array $nodes, AnalysisScope $scope, Closure $admits): bool
    {
        return $scope->baseReads()->remembered($key, $nodes, $scope->readingLocals, $admits, declined: false);
    }

    /**
     * Whether every arm of a branched or closed-merge base passes A1, and there is one at least.
     *
     * @param  Closure(Expr): bool  $readsBase
     */
    private static function admits(Expr $expr, AnalysisScope $scope, Closure $readsBase): bool
    {
        $arms = self::armsOf($expr);

        return $arms !== null && $arms !== []
            && array_all($arms, static fn (Expr $arm): bool => self::admitsArm($arm, $scope, $readsBase));
    }

    /**
     * A1: a literal keyed only by names, a nested branched or closed-merge base, or a local or an own helper the host
     * reads as a base.
     *
     * @param  Closure(Expr): bool  $readsBase
     */
    private static function admitsArm(Expr $arm, AnalysisScope $scope, Closure $readsBase): bool
    {
        return match (true) {
            $arm instanceof Array_ => array_all(
                $arm->items,
                static fn (ArrayItem $item): bool => self::keyedByName($item, $scope),
            ),
            $arm instanceof Ternary, $arm instanceof Match_, $arm instanceof FuncCall => self::admits($arm, $scope, $readsBase),
            $arm instanceof Variable => $readsBase($arm),
            default => self::ownCall($arm) && $readsBase($arm),
        };
    }

    /**
     * The arms a branched base picks from, or the arguments a closed `array_merge()` folds; null for any other form.
     *
     * @return list<Expr>|null
     */
    private static function armsOf(Expr $expr): ?array
    {
        return BranchArms::of($expr) ?? self::mergedArgs($expr);
    }

    /**
     * The arguments of an `array_merge()` call, in order: at least one, none unpacked, named or by reference.
     *
     * @return list<Expr>|null
     */
    private static function mergedArgs(Expr $expr): ?array
    {
        if (! $expr instanceof FuncCall || ! $expr->name instanceof Name || $expr->isFirstClassCallable()
            || $expr->name->toLowerString() !== 'array_merge') {
            return null;
        }

        $args = [];

        foreach ($expr->getArgs() as $arg) {
            if ($arg->unpack || $arg->byRef || $arg->name !== null) {
                return null;
            }

            $args[] = $arg->value;
        }

        return $args === [] ? null : $args;
    }

    /**
     * An item under a name no int key stands for, spelled or held by a class constant: `array_merge()` renumbers an int
     * key, and an int-keyed array may be a list. A name spelled as an index signature publishes as one, so it is none.
     */
    private static function keyedByName(ArrayItem $item, AnalysisScope $scope): bool
    {
        $name = match (true) {
            $item->key instanceof String_ => $item->key->value,
            $item->key instanceof ClassConstFetch => $scope->constantKeyValue($item->key),
            default => null,
        };

        return is_string($name) && ! is_numeric($name) && ! IndexSignatureKey::is($name)
            && ! $item->unpack && ! $item->byRef;
    }

    /**
     * Whether an arm is a `$this->`, `self::`, `static::` or `parent::` call.
     */
    private static function ownCall(Expr $arm): bool
    {
        return ($arm instanceof MethodCall && $arm->var instanceof Variable && $arm->var->name === 'this')
            || ($arm instanceof StaticCall && $arm->class instanceof Name
                && isset(self::OWN_CLASSES[$arm->class->toLowerString()]));
    }

    /**
     * Whether a variable is one a walk or a local read has under way, or the name a walk gives one.
     */
    private static function underWay(Variable $variable, AnalysisScope $scope): bool
    {
        return AnalysisScope::isWalkAlias($variable) || (is_string($variable->name)
            && ($scope->readsLocal($variable->name) || isset($scope->resolvingLocalVars[$variable->name])));
    }

    /**
     * A5: whether an arm reads a variable under way anywhere in it.
     */
    private static function readsUnderWay(Expr $arm, AnalysisScope $scope): bool
    {
        return new NodeFinder()->findFirst(
            $arm,
            static fn ($node): bool => $node instanceof Variable && $node->name !== 'this' && self::underWay($node, $scope),
        ) !== null;
    }

    /**
     * A2: whether an arm was read whole, every key it may hold named.
     */
    private static function readWhole(MethodAnalysis $read): bool
    {
        return $read->readsCompletely && ! $read->holdsUnreadKeys && ! $read->holdsUnnamedKeys
            && $read->flatTypeAlias === null && $read->spreadArms() === []
            && array_all($read->properties, static fn (array $row): bool => ! IndexSignatureKey::is($row['name']));
    }

    /**
     * What A1 asks of a literal arm, asked of any arm's read: no key an int stands for, and no `merge()` Laravel's
     * `filter()` lifts, as neither the fold nor a later write of a key reads a renumbered key or a lift.
     */
    private static function keyedByNames(MethodAnalysis $read): bool
    {
        return ! KeyMarks::mayLift($read)
            && array_all($read->properties, static fn (array $row): bool => ! is_numeric((string) $row['name']));
    }

    /**
     * A3: whether no key's type holds `unknown` or a gap at any depth.
     */
    private static function typed(MethodAnalysis $read): bool
    {
        return array_all(
            $read->properties,
            static fn (array $row): bool => ! VisibleGaps::holdsUntyped($row['type'])
                && preg_match('/\bunknown\b/', TypeScanner::maskLiterals($row['type'])) !== 1,
        );
    }
}
