<?php

declare(strict_types=1);

namespace AbeTwoThree\LaravelTsPublish\Ast\Arrays\Build;

use AbeTwoThree\LaravelTsPublish\Ast\Analysis\MethodAnalysis;
use AbeTwoThree\LaravelTsPublish\Ast\Analysis\SealLedger;
use AbeTwoThree\LaravelTsPublish\Ast\Analysis\UnreadSpreads;
use AbeTwoThree\LaravelTsPublish\Ast\Arrays\Ops\ArrayUnion;
use AbeTwoThree\LaravelTsPublish\Ast\Arrays\Ops\JoinOptions;
use AbeTwoThree\LaravelTsPublish\Ast\Arrays\Ops\ShapeJoin;
use AbeTwoThree\LaravelTsPublish\Ast\Arrays\Ops\ShapeWrites;
use AbeTwoThree\LaravelTsPublish\Ast\Arrays\Print\ShapeLowering;
use AbeTwoThree\LaravelTsPublish\Ast\Arrays\Read\ArrayShapes;
use AbeTwoThree\LaravelTsPublish\Ast\Arrays\Read\KeyMarks;
use AbeTwoThree\LaravelTsPublish\Ast\Arrays\Shape\ArrayShape;
use AbeTwoThree\LaravelTsPublish\Ast\Arrays\Shape\KeyMark;
use AbeTwoThree\LaravelTsPublish\Ast\Arrays\Shape\KeyPresence;
use AbeTwoThree\LaravelTsPublish\Ast\Arrays\Shape\MergeHold;
use AbeTwoThree\LaravelTsPublish\Ast\Arrays\Shape\OpaqueKind;
use AbeTwoThree\LaravelTsPublish\Ast\Arrays\Shape\OpaquePart;
use AbeTwoThree\LaravelTsPublish\Ast\Arrays\Shape\ShapeKey;
use AbeTwoThree\LaravelTsPublish\Ast\Arrays\Shape\ShapeObserver;
use AbeTwoThree\LaravelTsPublish\Ast\Arrays\Shape\ShapeSignature;
use AbeTwoThree\LaravelTsPublish\Ast\Contracts\ExpressionHandler;
use AbeTwoThree\LaravelTsPublish\Ast\Values\ValueResult;
use AbeTwoThree\LaravelTsPublish\Facades\TsTypeString;
use AbeTwoThree\LaravelTsPublish\Support\PhpArrayKey;
use AbeTwoThree\LaravelTsPublish\Support\TypeStrings\IndexSignatureKey;
use AbeTwoThree\LaravelTsPublish\Support\TypeStrings\VisibleGaps;
use ArrayObject;
use Closure;
use PhpParser\Node;
use PhpParser\Node\ArrayItem;
use PhpParser\Node\Expr;
use PhpParser\Node\Expr\Array_;
use PhpParser\Node\Expr\Variable;
use PhpParser\Node\Scalar\Int_;
use PhpParser\Node\Scalar\String_;

/**
 * The keys a returned variable holds as its walk lands each write, after PHPStan's constant array builder, held as an
 * ArrayShape that ShapeWrites writes as MethodAnalysis would. The statement walker decides what each statement writes
 * and which bodies join; the host's reads arrive as closures.
 *
 * @template TAnalysis of MethodAnalysis
 *
 * @phpstan-import-type ValueExpressionResult from ExpressionHandler
 * @phpstan-import-type HeldNulls from ExpressionHandler
 * @phpstan-import-type Entry from ShapeWrites
 * @phpstan-import-type PlusLeftOut from ArrayUnion
 * @phpstan-import-type UnreadCounts from UnreadSpreads
 *
 * @phpstan-type UntypedKeyWrite = array{string, Expr}
 *
 * @internal
 */
final class ArrayWalk
{
    /** @var array<string, WalkKeyState> what some path leaves each key holding, as `??=` reads it */
    private array $paths = [];

    /** @var list<UntypedKeyWrite> each key the walk wrote a value the engine cannot type, with that value, in order */
    private array $untyped = [];

    /** @var list<OpaquePart> each part that brings keys the walk holds unread, in the order the walk met them */
    private array $opaque = [];

    /**
     * Whether a join of bodies that each held a key, or a whole value whose mark is paid, proves the walk holds one,
     * until a write may leave one unsent.
     */
    private bool $nonEmptyProof = false;

    /** @var array<int, true> each write an arm read, by node id, which the default doubt skips */
    private array $landed = [];

    /** @var list<WalkExit> each path that left early, until the loop or the return it leaves to */
    private array $exits = [];

    /** The keys the walk holds and what it holds beside them; its opaque parts are kept apart, in $opaque. */
    private ArrayShape $held;

    /** @var UnreadCounts what stood unread where the walk began */
    private readonly array $unread;

    /**
     * Hold a walk's reads beside the host's. Every branch of the walk shares $vanishing: a mark any path makes stays
     * for the rest of the walk.
     *
     * @param  ArrayObject<string, true>  $vanishing  each key given a value that may be removed, as `when()`'s is
     * @param  Closure(): TAnalysis  $fresh  a new, empty analysis of the host's type
     * @param  Closure(ValueExpressionResult): ValueExpressionResult  $arrayValue  a value as an array sends it
     * @param  Closure(Expr): ?string  $namedKey  the key a literal's item names, as the host names one
     */
    private function __construct(
        private ArrayObject $vanishing,
        private readonly string $varName,
        private readonly Closure $fresh,
        private readonly Closure $arrayValue,
        private readonly Closure $namedKey,
        private WalkProvenance $provenance,
    ) {
        $this->held = new ArrayShape;
        $this->unread = UnreadSpreads::mark();
    }

    /**
     * A walk of a variable, holding the keys $seed gives a parameter on entry or none.
     *
     * @template T of MethodAnalysis
     *
     * @param  Closure(): T  $fresh
     * @param  Closure(ValueExpressionResult): ValueExpressionResult  $arrayValue
     * @param  Closure(Expr): ?string  $namedKey
     * @param  WalkProvenance  $provenance  what no read says of the variable where the walk starts
     * @return self<T>
     */
    public static function from(
        ?ArrayShape $seed,
        string $varName,
        Closure $fresh,
        Closure $arrayValue,
        Closure $namedKey,
        WalkProvenance $provenance = new WalkProvenance,
    ): self {
        $walk = new self(new ArrayObject, $varName, $fresh, $arrayValue, $namedKey, $provenance);

        if ($seed !== null) {
            $walk->held = ShapeWrites::seeded($seed);
            $walk->noteVanishing($walk->held);

            foreach ($walk->held->entries as $entry) {
                if (ShapeWrites::presenceOf($entry)->absent) {
                    $walk->markUnset($entry->writtenName(), $entry->value->type());
                }
            }
        }

        return $walk;
    }

    /**
     * Each item of an array literal whose key its analysis types `unknown`, with its value; none for another value.
     *
     * @param  Closure(Expr): ?string  $namedKey
     * @return list<UntypedKeyWrite>
     */
    public static function untypedItems(Expr $array, MethodAnalysis $analysis, Closure $namedKey): array
    {
        return self::untypedItemsOf($array, array_column($analysis->properties, 'type', 'name'), $namedKey);
    }

    /**
     * Whether an array literal spreads the named variable into itself, as `[...$data, 'k' => $v]` does.
     */
    public static function spreadsVariable(Expr $value, string $varName): bool
    {
        return $value instanceof Array_ && array_any(
            $value->items,
            static fn (ArrayItem $item): bool => $item->unpack
                && $item->value instanceof Variable && $item->value->name === $varName,
        );
    }

    /**
     * The keys the walk holds, lowered into a new analysis of the host's type: what a write that reads the variable
     * reads, and the walk's result.
     *
     * @return TAnalysis
     */
    public function state(): MethodAnalysis
    {
        return $this->lowered($this->shape());
    }

    /**
     * The keys the walk holds, as a shape naming the site of each part it holds unread, with any proof a join gave that
     * it holds a key, and each key a join beside `[]` left sent wherever the walk holds one.
     */
    public function shape(): ArrayShape
    {
        $held = $this->held;

        return new ArrayShape(
            $held->entries,
            $held->extras,
            [...$held->opaque, ...$this->opaque],
            $this->nonEmptyProof,
            $held->wide,
            $held->presentUnlessEmpty,
            $held->arms,
            $held->list,
        );
    }

    /**
     * Each key the walk wrote a value the engine cannot type, with that value, in write order.
     *
     * @return list<UntypedKeyWrite>
     */
    public function untypedWrites(): array
    {
        return $this->untyped;
    }

    /**
     * Whether the walk holds a key.
     */
    public function holds(string $key): bool
    {
        return ShapeWrites::firstOf($this->held->entries, $key) !== null;
    }

    /**
     * Whether a value the walk read left a spread unread below a key, which the type it holds for the key does not say.
     */
    public function leftUnreadBelowKey(): bool
    {
        return UnreadSpreads::since($this->unread)['below'] > 0;
    }

    /**
     * Whether a write only adds named keys to keys the walk knows: it spreads the variable into itself first, and no
     * doubt stands but those such writes left. A parameter, or a value read in part, may hold a key no write names, and
     * the spread renumbers an int key the walk holds.
     */
    public function growsByNamedKeys(Expr $value): bool
    {
        return $this->addsNamedKeys($value)
            && array_all($this->provenance->doubts, fn (WalkDoubt $doubt): bool => $this->addsNamedKeys($doubt->site))
            && array_all(
                $this->held->entries,
                static fn (ShapeKey|ShapeSignature $key): bool => PhpArrayKey::storedInt($key->writtenName()) === null,
            );
    }

    /**
     * What the walk could not read, and the claims it made because nothing unread could touch a key.
     */
    public function provenance(): WalkProvenance
    {
        return $this->provenance;
    }

    /**
     * Whether every key the walk holds was read, and every value it holds too: no doubt, no open key, and no part,
     * signature, list or spread arm that brings a key no name names.
     */
    public function readsEveryKey(): bool
    {
        $held = $this->held;

        return $this->provenance->complete() && $this->opaque === [] && $held->arms === []
            && $held->wide->readsCompletely && $held->isSealed() && ! $this->provenance->opensAny($held);
    }

    /**
     * What the walk's result may hold of merge() items at an int key (MergeHold): what its record says, or any where
     * what it holds is not merge-free (WalkProvenance).
     */
    public function merges(): MergeHold
    {
        return WalkProvenance::mergeFreeShape($this->shape()) ? $this->provenance->merges() : MergeHold::Any;
    }

    /**
     * Whether a key the walk's result calls sure may still be missing: its start or a value it took in whole may be
     * `null`, or was read by no stamp that knows it is not, and a key written past it leaves its keys as they were.
     */
    public function unsure(): bool
    {
        return $this->provenance->valueUnsure;
    }

    /**
     * Record a write the walk could not fully read.
     */
    public function doubt(WalkDoubt $doubt): void
    {
        $this->provenance = $this->provenance->doubted($doubt);
    }

    /**
     * Keep what a path holds where it leaves early, past $levels loops and `switch`es, or past them all for a
     * `return`. No write after it lands on that path, so what the walk reads next says nothing of what it sends.
     *
     * @param  bool  $unread  whether the path also ran writes the walk skipped
     */
    public function leaves(Node $site, int $levels, bool $unread = false): void
    {
        $record = $unread ? $this->provenance->doubted(new WalkDoubt($site, DoubtEffect::Whole)) : $this->provenance;
        $this->exits[] = new WalkExit($site, $levels, $this->held, $this->paths, $record);
    }

    /**
     * A copy of the walk to read a body with and throw away: the one thing a clone shares that a write changes, the
     * keys marked as removable, is its own.
     *
     * @return self<TAnalysis>
     */
    public function apart(): self
    {
        $copy = clone $this;
        $copy->vanishing = clone $this->vanishing;

        return $copy;
    }

    /**
     * Take each path that returned early into the record, where the walk gives its one reading for every return.
     */
    public function returned(): void
    {
        $this->takeIn(...$this->exits);
    }

    /**
     * Mark a plain write site as read by the statement's arm, so the default doubt skips it.
     */
    public function landed(Node $write): void
    {
        $this->landed[spl_object_id($write)] = true;
    }

    /**
     * Mark a write that builds on a named key's own value as read, as `??=`, `.=` and `++` do. Where an unread write
     * may have set that value, the key may keep its type, and where one may have taken the key, it starts anew.
     */
    public function landedOn(string $key, Node $write): void
    {
        $this->landed($write);

        if ($this->provenance->doubts($key, DoubtEffect::Adds, DoubtEffect::Whole, DoubtEffect::Removes)) {
            $this->doubt(new WalkDoubt($write, DoubtEffect::Retypes, $key));
        }
    }

    /**
     * Doubt everything at each plain write site of a statement that no arm landed.
     *
     * @param  list<Node>  $sites
     */
    public function doubtUnread(array $sites): void
    {
        foreach ($sites as $site) {
            if (! isset($this->landed[spl_object_id($site)])) {
                $this->doubt(new WalkDoubt($site, DoubtEffect::Whole));
            }
        }
    }

    /**
     * End each doubt before a whole write that always runs, and drop each seal, which stays to be delivered where the
     * written value names the variable ($readsVar), as does whatever may have held a merge().
     */
    public function replaced(bool $readsVar): void
    {
        $kept = $readsVar ? $this->merges() : MergeHold::None;
        $this->provenance = $this->provenance->replaced($readsVar)->merging($kept);
    }

    /**
     * Land a whole write `$var = value` of a value read as $whole. A write that always runs replaces every key held
     * before it, and every part held unread, unless its value spreads the variable into itself. A value whose every
     * key was read brings its claims, which stand on all it holds.
     *
     * @param  bool  $readsVar  whether the value names the variable
     * @param  KeyMark|null  $mark  the value's valid mark: whether each key and value it holds was read, and its claims
     */
    public function assign(
        ArrayShape $whole,
        bool $conditional,
        Expr $value,
        bool $readsVar = true,
        ?KeyMark $mark = null,
    ): void {
        $complete = $mark !== null && $mark->complete;
        // A whole value its mark proves never empty starts a proof, which every write that may unsend a key ends.
        $this->nonEmptyProof = ! $conditional && $complete && $mark->paid;

        if (! $conditional) {
            $this->replaced($readsVar);
        }

        if ($complete) {
            $this->inherit($mark, ['*']);
        }

        // A literal whose items name its every key needs no mark, nor a guard's read behind one, to say which it holds.
        $named = ($complete && ! $mark->rests) || $this->namesEveryKey($value, $whole);

        if (! $complete && ! $named) {
            $this->doubt(new WalkDoubt($value, DoubtEffect::Whole));
        }

        $merges = $mark->merges ?? MergeHold::Any;
        $this->provenance = $this->provenance->resting($complete && ! $named)
            ->merging($merges, $merges === MergeHold::Named ? $this->mergedKeys($whole, $value) : []);

        if (! $complete || ($named && $mark->rests)) {
            $this->openValues($whole, ! $complete);
        }

        $skipped = $this->held;
        $paths = $this->paths;
        $kept = self::spreadsVariable($value, $this->varName) ? $skipped : new ArrayShape;

        if (! $conditional) {
            $this->held = $kept;
            $this->opaque = $kept === $skipped ? $this->opaque : [];
        }

        $this->noteUntypedItems($value, $whole);
        $this->merge($whole, $conditional, $value, $mark);

        if ($conditional) {
            $ran = ShapeWrites::merged($kept, $whole, false);
            $this->takeIn(new WalkExit($value, 0, $skipped, $paths), new WalkExit($value, 0, $ran, $this->paths));
        }
    }

    /**
     * Land a `$var += value` of a value read as $added: PHP's union keeps every key already set, so a held key takes
     * the value only where some path left it unset (ArrayUnion::plus()), and the claims of a value whose every key was
     * read stand only on the keys it may lay.
     *
     * @param  PlusLeftOut|null  $leftOut  hears of each value ArrayUnion::plus() leaves out
     * @param  KeyMark|null  $mark  the value's valid mark: whether each key and value it holds was read, and its claims
     */
    public function plus(
        ArrayShape $added,
        bool $conditional,
        Expr $value,
        ?Closure $leftOut = null,
        ?KeyMark $mark = null,
    ): void {
        $complete = $mark !== null && $mark->complete;

        if ($complete) {
            $this->inherit($mark, $this->keysLaid($added));
        }

        $this->doubtAdded($added, $value, $complete);
        $merges = $mark->merges ?? MergeHold::Any;
        // PHP's `+` drops the merge() item of the right side where the left holds one at the same int key.
        $merges = $merges === MergeHold::Named && $this->merges() !== MergeHold::None ? MergeHold::Any : $merges;
        $this->provenance = $this->provenance->resting($complete && $mark->rests)
            ->merging($merges, $merges === MergeHold::Named ? array_keys(ShapeWrites::typesOf($added)) : []);

        if (! $complete) {
            $this->openValues($added, true);
        }

        $this->layOnUnset($added, $conditional, $value, $leftOut);
        $write = ShapeWrites::withoutKeys($added, array_map(static fn (ShapeKey|ShapeSignature $entry): string => $entry->writtenName(), $this->held->entries));
        $this->noteUntypedItems($value, $write);
        $this->merge($write, $conditional, $value, $mark);
        // Asked last, so a merge() the value itself brings counts too.
        $this->touched($added->isSealed() && $added->arms === [] ? array_keys(ShapeWrites::typesOf($added)) : null);
    }

    /**
     * Land a key write. A signature key is one more runtime key its signature covers; a named key lands as writeName()
     * lands it. $written, where given, is the value the statement writes, noted where the engine cannot type it.
     *
     * @param  ValueExpressionResult  $result
     * @param  bool|null  $readsVar  whether the value or the key names the variable; null where the write builds on the
     *                               key's own value, so what was recorded of the key still holds
     */
    public function write(
        string $key,
        array $result,
        bool $conditional,
        ?Expr $written = null,
        ?bool $readsVar = null,
    ): void {
        if (! IndexSignatureKey::is($key)) {
            [$skipped, $paths] = [$this->held, $this->paths];

            // Spared first, so the value written is what decides whether the key stays open.
            if ($readsVar !== null && ! $conditional) {
                $this->provenance = $this->provenance->sparing($key, $readsVar);
            }

            $this->writeName($key, $result, $conditional, $written);

            if ($readsVar !== null && $conditional) {
                $this->takeIn(new WalkExit($written ?? new Variable($this->varName), 0, $skipped, $paths));
            }

            return;
        }

        $this->noteUntyped($key, $result, $written);
        // A signature key may be any held key, so a value that may be left unsent ends a join's proof.
        $this->nonEmptyProof = $this->nonEmptyProof && ! $result['optional'];
        $this->held = ShapeWrites::signatureWritten($this->held, $key, ($this->arrayValue)($result));
    }

    /**
     * Note a statement whose key a constant that constant() hides spells: the walk rests on it, and within a unit at
     * its floor counts it as one that names no key.
     */
    public function restsOn(Expr $key): void
    {
        $this->provenance = SealLedger::withinFloor()
            ? $this->provenance->doubted(new WalkDoubt($key, DoubtEffect::Whole))
            : $this->provenance->resting(true);
    }

    /**
     * Land a write of the key PHP stores under this very name, as an appended attribute name is, whatever text it
     * spells: written again, it keeps its first position and takes the last value.
     *
     * @param  ValueExpressionResult  $result
     */
    public function writeName(string $key, array $result, bool $conditional, ?Expr $written = null): void
    {
        $this->touched([$key], replaces: true);
        $this->noteUntyped($key, $result, $written);
        $this->held = $this->written($this->held, $key, $result, $conditional);
        $this->openValue($key, $result);
    }

    /**
     * Fill a key as `??=` does: a held value that is not null stays, and the default lands where it is unset or null.
     * A key the walk does not hold is filled only where fillLacking() proves it unset; false where it is not.
     *
     * A value left out itself, as `when()` is, or a closure or Inertia prop object, is set and not null, so it stays as
     * published, and the default lands only past a plain null or a path that leaves the key unset.
     *
     * @param  Closure(MethodAnalysis): ValueExpressionResult  $default  the default, read against the keys held
     * @param  Expr|null  $written  the default's expression, noted where the engine cannot type it, as a write's is
     * @param  bool  $pastReturn  whether a `return` that sends the variable may run before the write
     */
    public function coalesce(
        string $key,
        Closure $default,
        bool $conditional,
        ?Expr $written = null,
        bool $pastReturn = true,
    ): bool {
        $this->touched([$key]);
        $at = ShapeWrites::firstOf($this->held->entries, $key);

        if ($at === null) {
            return $this->fillLacking($key, $default, $conditional, $written, $pastReturn);
        }

        $heldType = $this->held->entries[$at]->value->type();
        $heldOptional = ShapeWrites::presenceOf($this->held->entries[$at])->optional;
        $signature = IndexSignatureKey::is($key);
        $paths = WalkKeyState::in($this->paths, $key, $heldType);
        $leftOut = isset($this->vanishing[$key]);
        // PHP holds an object, never null, where Inertia later resolves it, so only a plain value's null runs `??=`.
        $nullLands = $paths->object ? $paths->plainNull : ValueResult::mayBeNull($heldType);
        $keptType = $paths->objectNull ? $heldType : TsTypeString::withoutNullArm($heldType);

        if (! ($signature || $nullLands || ($heldOptional && ($paths->unset || (! $leftOut && ! $paths->object))))) {
            return true;
        }

        // The default takes the null's place in the rows, where filter() still sends a null a merge() laid.
        if ($nullLands) {
            $this->touched([$key], replaces: true);
        }

        $filling = $default($this->state());

        // A signature stands for many runtime keys, so the default is one more it may cover.
        if ($signature) {
            $this->held = ShapeWrites::signatureWritten($this->held, $key, ($this->arrayValue)($filling));

            return true;
        }

        // A join that leaves the default out beside a typed value warns of it, as of any untyped write.
        $this->noteUntyped($key, $filling, $written);
        $this->openValue($key, $filling);

        $kept = ShapeWrites::mapped(
            $this->held,
            $key,
            static fn (ShapeKey|ShapeSignature $entry): ShapeKey|ShapeSignature => ShapeWrites::withValue(
                $entry,
                ShapeWrites::retyped($entry->value, $keptType),
                ShapeWrites::presenceOf($entry)->held(),
            ),
        );
        $filled = $this->written($this->held, $key, $filling, false);
        [$heldBare, $heldGaps] = VisibleGaps::aside($heldType);
        $onlyNull = ! $paths->objectNull && TsTypeString::splitTopLevelUnion($heldBare) === ['null'];
        $joined = $this->joined($conditional ? [$this->held, $filled] : ($onlyNull ? [$filled] : [$kept, $filled]));
        $untyped = (! $onlyNull && $keptType === 'unknown') || $filling['type'] === 'unknown';

        if ($untyped) {
            $joined = ShapeWrites::withoutChannels($joined, $key);
        }

        // A value left out itself may still be on each path the default does not land, as a `when()` holding null is.
        // A gap held beside the null is a value `??=` keeps, which the default's lone branch would drop.
        $this->held = ShapeWrites::mapped($joined, $key, static function (ShapeKey|ShapeSignature $entry) use (
            $untyped, $onlyNull, $heldGaps, $leftOut, $heldOptional,
        ): ShapeKey|ShapeSignature {
            $type = $entry->value->type();
            $presence = ShapeWrites::presenceOf($entry);

            return ShapeWrites::withValue($entry, ShapeWrites::retyped(
                $entry->value,
                $untyped ? 'unknown' : ($onlyNull ? VisibleGaps::restored($type, $heldGaps) : $type),
            ), new KeyPresence(
                $presence->optional || ($leftOut && $heldOptional),
                $presence->absent,
                $presence->removed || ($leftOut && $heldOptional),
            ));
        });
        $fills = WalkKeyState::ofValue(ValueResult::heldNullsOf($filling), $filling['type']);
        $this->paths[$key] = new WalkKeyState(
            $conditional && $paths->unset,
            $paths->object || $fills->object,
            $paths->objectNull || $fills->objectNull,
            $fills->plainNull || ($conditional && $paths->plainNull),
        );

        return true;
    }

    /**
     * End a `do` body this walk read itself: forget the keys a join named as sent unless the walk is `[]`, read on the
     * first pass only, and the keys a doubt spares that the body may leave unset for the next.
     *
     * @param  self<TAnalysis>  $start  the walk before the body
     */
    public function repeated(self $start): void
    {
        $this->held = $this->held->withPresentUnlessEmpty([]);
        $passes = self::passes($this, $start);
        $this->provenance = $passes[0]->provenance;
        $this->takeIn(...array_slice($passes, 1));
        $this->exits = [...$start->exits, ...WalkExit::outward($passes)];
    }

    /**
     * End a `switch` this walk read itself, case by case.
     *
     * @param  self<TAnalysis>  $start  the walk before the `switch`
     */
    public function switched(self $start): void
    {
        $exits = array_slice($this->exits, count($start->exits));
        $this->takeIn(...$exits);
        $this->exits = [...$start->exits, ...WalkExit::outward($exits)];
    }

    /**
     * Take what a write of a loop lands, or doubts, as a later pass reads it, into the record and into each path that
     * left the loop early, where the first reading did not say it.
     *
     * @param  self<TAnalysis>  $before  the later pass before the write
     * @param  self<TAnalysis>  $past  the later pass past it
     * @param  self<TAnalysis>  $start  the walk before the loop
     */
    public function reread(self $before, self $past, self $start, Node $site): void
    {
        // The body may still overwrite a key this write left alone, so only what it landed is held to the claims here.
        $stood = array_flip(array_map(spl_object_id(...), $before->held->entries));
        $landed = new ArrayShape(array_values(array_filter(
            $past->held->entries,
            static fn (ShapeKey|ShapeSignature $entry): bool => ! isset($stood[spl_object_id($entry)]),
        )));
        $held = ShapeWrites::typesOf($landed);
        $known = [...$this->provenance->doubts, ...$before->provenance->doubts];
        $opened = array_intersect_key($past->provenance->open, $held);
        // A key the write leaves out, not one whose value may be removed, may be one the body sets after it.
        $more = new WalkProvenance(array_values(array_filter(
            new WalkExit($site, 0, $landed, $past->paths, $past->provenance)->within($this->held, $this->paths)->doubts,
            static fn (WalkDoubt $doubt): bool => ($doubt->effect !== DoubtEffect::Removes || $doubt->key === null
                    || isset($held[$doubt->key]))
                && ! array_any($known, $doubt->repeats(...)),
        )), open: array_diff_assoc($opened, $this->provenance->open));

        if ($more->complete() && $more->open === []) {
            return;
        }

        $this->provenance = WalkProvenance::joined($this->provenance, $more);
        $left = array_map(
            static fn (WalkExit $exit): WalkExit => $exit->leaving(
                $exit->levels, WalkProvenance::joined($exit->provenance, $more),
            ),
            array_slice($this->exits, count($start->exits)),
        );
        $this->exits = [...$start->exits, ...$left];
    }

    /**
     * Hold the keys a part brings that no name the walk reads names, so the walk is not read completely. An unnamed key
     * write may also set a held key, to a value of type $stored where it is known.
     *
     * @param  DoubtEffect  $effect  Whole where the write may take or replace the keys held, too
     */
    public function holdOpaque(OpaquePart $part, DoubtEffect $effect = DoubtEffect::Adds, ?string $stored = null): void
    {
        $numbered = $part->kind === OpaqueKind::ByReferenceAppend;
        $spares = $effect === DoubtEffect::Adds && ! $numbered ? $this->provenance->certainKeys($this->held) : [];
        $this->doubt(new WalkDoubt($part->site, $effect, spares: $spares, numbered: $numbered));

        if ($part->kind === OpaqueKind::UnnamedKeyWrite) {
            $this->doubt(new WalkDoubt($part->site, DoubtEffect::Retypes, stored: $stored));
        }

        $this->opaque[] = $part;
        $this->held = ShapeWrites::withFlags($this->held, readsCompletely: false, holdsUnreadKeys: true);
    }

    /**
     * Take a key an unset() names from the walk, with its channels and cast, or make it optional where the unset() may
     * not run. One that names no key may take any, so the walk is no longer read completely, though it brings none.
     *
     * @param  Node|null  $site  where it stands; null for the variable
     */
    public function unset(?string $key, bool $conditional, ?Node $site = null): void
    {
        $this->touched($key === null ? null : [$key], replaces: true);
        $this->nonEmptyProof = false;

        if ($key === null) {
            $this->doubtRemoval($site);
            $this->held = ShapeWrites::withFlags($this->held, readsCompletely: false);

            return;
        }

        // The key taken may have stood before a merge() that lays it too, so nothing proves the walk lacks it now.
        $this->provenance = $this->provenance->merging($this->provenance->valueMerges, [$key]);

        if (! $conditional) {
            $this->held = ShapeWrites::without($this->held, $key);

            return;
        }

        $type = ShapeWrites::typesOf($this->held)[$key] ?? null;

        if ($type !== null) {
            $this->markUnset($key, $type);
        }

        $this->held = ShapeWrites::mapped($this->held, $key, self::mayLose(...));
    }

    /**
     * Make each key the walk holds optional before a whole write it cannot read, which may replace them all, and hold
     * the keys $brought brings unread, doubted as $effect; an unset() brings none.
     *
     * @param  Node|null  $site  where an unset() stands; null for the variable
     */
    public function loosen(?OpaquePart $brought, ?Node $site = null, DoubtEffect $effect = DoubtEffect::Whole): void
    {
        $this->nonEmptyProof = false;
        $this->held = ShapeWrites::mapped($this->held, null, self::mayLose(...));

        foreach ($this->held->entries as $entry) {
            $this->markUnset($entry->writtenName(), $entry->value->type());
        }

        if ($brought === null) {
            $this->doubtRemoval($site);
        } else {
            $this->holdOpaque($brought, $effect);
        }
    }

    /**
     * Join the walks of exclusive bodies, copies of this walk that each wrote one, where one runs or none ($mayRunNone,
     * this walk's keys then leading each union). A key takes each body's value, a key in every branch proves one held,
     * and $recordDrops records, and may retype, each value left out beside the bodies' own untyped writes.
     *
     * @param  non-empty-list<self<TAnalysis>>  $bodies
     * @param  Closure(TAnalysis, non-empty-list<TAnalysis>, list<list<UntypedKeyWrite>>): void  $recordDrops
     * @param  bool  $mayLeaveEarly  whether a body may stop before its end, as at a `break`, so the join names no key
     * @param  bool  $repeats  whether the bodies may run again, as a loop's do, so each body's named keys are dropped
     */
    public function branches(
        array $bodies,
        bool $mayRunNone,
        Closure $recordDrops,
        bool $mayLeaveEarly = false,
        bool $repeats = false,
    ): void {
        $walks = $mayRunNone ? [$this, ...$bodies] : $bodies;
        $shapes = array_map(
            fn (self $walk): ArrayShape => $repeats && $walk !== $this
                ? $walk->held->withPresentUnlessEmpty([])
                : $walk->held,
            $walks,
        );
        $added = [];
        $opaque = [];

        foreach ($bodies as $body) {
            array_push($added, ...array_slice($body->untyped, count($this->untyped)));
        }

        // Each body copies the parts held before it, so a part every branch holds is one part.
        foreach ($walks as $walk) {
            foreach ($walk->opaque as $part) {
                if (! in_array($part, $opaque, true)) {
                    $opaque[] = $part;
                }
            }
        }

        $paths = $this->pathsPast($shapes, array_map(static fn (self $walk): array => $walk->paths, $walks));
        $notes = array_map(static fn (self $walk): array => $walk->untyped, $walks);
        $branches = array_map(static fn (self $walk): MethodAnalysis => $walk->state(), $walks);
        $proven = array_all($walks, static fn (self $walk): bool => $walk->shape()->nonEmpty()->yes());
        $held = $this->joined(
            $shapes,
            static fn (MethodAnalysis $joined) => $recordDrops($joined, $branches, $notes),
        );
        $this->held = $mayLeaveEarly ? $held->withPresentUnlessEmpty([]) : $held;
        $this->untyped = [...$this->untyped, ...$added];
        $this->paths = $paths;
        $this->opaque = $opaque;
        $this->nonEmptyProof = $proven;
        $this->joinRecords($bodies, $mayRunNone, $repeats);
    }

    /**
     * Each item of an array literal whose key the write types `unknown`, by the type each key holds.
     *
     * @param  array<array-key, string>  $types  each key's type, by name
     * @param  Closure(Expr): ?string  $namedKey
     * @return list<UntypedKeyWrite>
     */
    private static function untypedItemsOf(Expr $array, array $types, Closure $namedKey): array
    {
        if (! $array instanceof Array_) {
            return [];
        }

        $untyped = [];

        foreach ($array->items as $item) {
            $key = $item->key === null || $item->unpack ? null : $namedKey($item->key);

            if ($key !== null && ($types[$key] ?? null) === 'unknown') {
                $untyped[] = [$key, $item->value];
            }
        }

        return $untyped;
    }

    /**
     * What a body that may run again leaves the next pass, its end first, then each path that left it early. A later
     * pass starts from any of them, so each may leave as far as the one that goes furthest.
     *
     * @template T of MethodAnalysis
     *
     * @param  self<T>  $body
     * @param  self<T>  $start  the walk before the body
     * @return non-empty-list<WalkExit>
     */
    private static function passes(self $body, self $start): array
    {
        $exits = array_slice($body->exits, count($start->exits));
        $end = new WalkExit(new Variable($body->varName), 0, $body->held, $body->paths, $body->provenance);
        $ends = [$end, ...$exits];
        $levels = max(array_map(static fn (WalkExit $exit): int => $exit->levels, $ends));
        $certain = array_values(array_intersect(...array_map(
            static fn (WalkExit $end): array => $end->provenance->certainKeys($end->held),
            $ends,
        )));

        return array_map(static fn (WalkExit $end): WalkExit => $end->leaving(
            $levels, $end->provenance->repeating($start->provenance, $certain),
        ), $ends);
    }

    /**
     * How the walk joins a key's values across paths, as a ternary's arms join: an untypable value drops out beside a
     * typed one, and a lone `null` stays.
     */
    private static function joinOptions(): JoinOptions
    {
        return new JoinOptions(dropsUntypedBranches: true, keepsLoneNull: true);
    }

    /**
     * A held key where some path may leave it unset: the join of the path that keeps it and one that lacks it.
     *
     * @param  Entry  $entry
     * @return Entry
     */
    private static function mayLose(ShapeKey|ShapeSignature $entry): ShapeKey|ShapeSignature
    {
        $lost = KeyPresence::join([ShapeWrites::presenceOf($entry)], inEveryBranch: false);

        return ShapeWrites::withValue($entry, $entry->value, $lost);
    }

    /**
     * Join the bodies' records as their keys join. A loop also takes in each path that left its body early, which ends
     * there or goes on with fewer to leave, while one that left a body that runs once goes on as it is.
     *
     * @param  non-empty-list<self<TAnalysis>>  $bodies
     */
    private function joinRecords(array $bodies, bool $mayRunNone, bool $repeats): void
    {
        $records = $mayRunNone ? [$this->provenance] : [];
        $exits = $this->exits;
        $left = [];

        foreach ($bodies as $body) {
            if (! $repeats) {
                $records[] = $body->provenance;
                array_push($exits, ...array_slice($body->exits, count($this->exits)));

                continue;
            }

            $passes = self::passes($body, $this);
            $records[] = $passes[0]->provenance;
            array_push($left, ...array_slice($passes, 1));
            array_push($exits, ...WalkExit::outward($passes));
        }

        $this->provenance = WalkProvenance::joined(...$records);
        $this->exits = $exits;
        $this->takeIn(...$left);
    }

    /**
     * Take paths the walk did not go on reading into the record where they land, as the keys it claims there must say
     * what each one holds.
     */
    private function takeIn(WalkExit ...$exits): void
    {
        foreach ($exits as $exit) {
            $this->provenance = WalkProvenance::joined($this->provenance, $exit->within($this->held, $this->paths));
        }
    }

    /**
     * Whether the walk proves the variable lacks a key: it holds every key it may by name, with no part, signature,
     * list or spread arm that brings one no name names, and not this one. An int key a keyless item may number never.
     */
    private function lacks(string $key): bool
    {
        $held = $this->held;

        return ! IndexSignatureKey::is($key) && (string) (int) $key !== $key && ! $this->holds($key)
            && $this->opaque === [] && $held->arms === [] && $held->wide->readsCompletely && $held->isSealed();
    }

    /**
     * Fill a key the walk proves the variable lacks with `??=`'s default: only while sealing, past no unread write and
     * no `return` of the variable, where the default reads complete with no arm left out. Its seal is unproven where a
     * merge() may void the key, and no such key is filled where the walk or the default rests (KeyMarks::rests()).
     *
     * @param  Closure(MethodAnalysis): ValueExpressionResult  $default
     */
    private function fillLacking(string $key, Closure $default, bool $conditional, ?Expr $written, bool $pastReturn): bool
    {
        $mayVoid = $this->provenance->mayVoid($key);
        $rests = $this->provenance->rests && ($mayVoid || SealLedger::atFloor());

        if ($pastReturn || $rests || ! $this->provenance->complete() || ! $this->lacks($key)) {
            return false;
        }

        // A read outside sealing never reads the default, so a memo entry made there is told to compute again.
        if (! SealLedger::sealing()) {
            SealLedger::noteSealable();

            return false;
        }

        $filling = SealLedger::attempt(
            fn (): array => $default($this->state()),
            static fn (array $filling): bool => KeyMarks::complete($filling) && ! ($mayVoid && KeyMarks::rests($filling)),
        );

        if ($filling === null) {
            return false;
        }

        $this->writeName($key, $filling, $conditional, $written);
        $seal = SealLedger::seal();
        $this->provenance = $this->provenance->sealed($seal, $key, false);

        if ($mayVoid) {
            SealLedger::unproven([$seal]);
        }

        return true;
    }

    /**
     * Answer a statement on keys a merge() the walk holds may void, as filter() renumbers a key past an empty one and
     * sends a merged value over it: the claims a value brought are refused. One that $replaces what a key held leaves
     * its row wrong, so the walk's fills are no longer proven, nor is any later one.
     *
     * @param  list<array-key>|null  $keys  null where it may touch any
     */
    private function touched(?array $keys, bool $replaces = false): void
    {
        $merges = $this->provenance->valueMerges;

        if ($merges === MergeHold::None || ($keys !== null
            && ! array_any($keys, fn (int|string $key): bool => $this->provenance->mayVoid((string) $key)))) {
            return;
        }

        // Not only while joining(): a `return [];` guard read as a value brings its claims with joins refused as well.
        // Nothing says which value held the merge(), so a claim that came beside it refuses too.
        if ($this->provenance->inherits()) {
            SealLedger::refuse();
        }

        if ($replaces) {
            SealLedger::unproven($this->provenance->heldFills());
            $this->provenance = $this->provenance->merging(MergeHold::Any);
        }
    }

    /**
     * Take over the claims of a value whose every key was read, on the keys given. A fill a merge() may void stands for
     * one read of its value, so it stays undelivered here and its unit falls back.
     *
     * @param  list<string>  $keys
     */
    private function inherit(KeyMark $mark, array $keys): void
    {
        if (! SealLedger::withinFloor() && ! SealLedger::holdsUnproven($mark->seals)) {
            $this->provenance = $this->provenance->inheriting($mark->seals, $mark->owes, $keys, $mark->plain);
        }
    }

    /**
     * The keys a merge() a whole value holds may lay: each it holds, save one a literal spells before its first item
     * with no key, which filter() keeps over a merged one.
     *
     * @return list<array-key>
     */
    private function mergedKeys(ArrayShape $whole, Expr $value): array
    {
        $before = [];

        foreach ($value instanceof Array_ ? $value->items : [] as $item) {
            if ($item->key === null) {
                break;
            }

            $before[] = ($this->namedKey)($item->key);
        }

        return array_keys(array_diff_key(ShapeWrites::typesOf($whole), array_flip(array_filter($before, is_string(...)))));
    }

    /**
     * Record that an unset() may take any key.
     */
    private function doubtRemoval(?Node $site): void
    {
        $this->doubt(new WalkDoubt($site ?? new Variable($this->varName), DoubtEffect::Removes));
    }

    /**
     * Record what a `+=` may do past a write the walk could not read: land on a key it names that the write may have
     * taken, and, where the walk does not know every key of the value, leave such a key as that write set it, or add
     * another.
     */
    private function doubtAdded(ArrayShape $added, Expr $value, bool $complete): void
    {
        $sealed = $complete || $this->namesEveryKey($value, $added);
        $certain = $this->provenance->certainKeys($this->held);
        $effects = $sealed ? [DoubtEffect::Removes] : [DoubtEffect::Removes, DoubtEffect::Adds, DoubtEffect::Whole];

        foreach ($added->entries as $entry) {
            if ($entry instanceof ShapeKey && ! in_array($entry->name, $certain, true)
                && $this->provenance->doubts($entry->name, ...$effects)) {
                $this->doubt(new WalkDoubt($value, DoubtEffect::Retypes, $entry->name));
            }
        }

        if (! $sealed) {
            $this->doubt(new WalkDoubt($value, DoubtEffect::Adds, spares: $certain));
        }
    }

    /**
     * The keys a `+=` value's claims stand on: each it names that some path may lack, or `*` where it may hold one no
     * name names, or where it lays none.
     *
     * @return list<string>
     */
    private function keysLaid(ArrayShape $added): array
    {
        if (! $added->isSealed() || $added->arms !== []) {
            return ['*'];
        }

        $named = static fn (ShapeKey|ShapeSignature $entry): string => $entry->writtenName();
        $laid = array_values(array_diff(array_map($named, $added->entries), $this->provenance->certainKeys($this->held)));

        // A value that lays no key still backs the reading of the walk as a whole, so its claims stay owed.
        return $laid === [] ? ['*'] : $laid;
    }

    /**
     * Open the key a value lands on, as opened() is told, where its keys were not all read or it rests.
     *
     * @param  ValueExpressionResult  $value
     */
    private function openValue(string $key, array $value): void
    {
        $unread = ! KeyMarks::complete($value);

        if ($unread || KeyMarks::rests($value)) {
            $this->provenance = $this->provenance->opened($key, $unread);
        }
    }

    /**
     * Open each key a whole write lays a value on whose text does not name every key it may hold.
     */
    private function openValues(ArrayShape $write, bool $unread): void
    {
        foreach ($write->entries as $entry) {
            if ($entry instanceof ShapeKey && ! KeyMarks::closedByText($entry->value->type())) {
                $this->provenance = $this->provenance->opened($entry->name, $unread);
            }
        }
    }

    /**
     * Whether a written value is an array literal whose every key the host names, read completely.
     */
    private function namesEveryKey(Expr $value, ArrayShape $shape): bool
    {
        return $value instanceof Array_ && $shape->isSealed() && $shape->wide->readsCompletely
            && array_all($value->items, $this->isNamed(...));
    }

    /**
     * Whether a node is an array literal that spreads the variable first and names every key after it. A key a local
     * holds is not one: the host names it for a key write, but the literal's reader leaves it out of the type.
     */
    private function addsNamedKeys(Node $node): bool
    {
        return $node instanceof Array_ && $node->items !== [] && self::spreadsVariable($node, $this->varName)
            && array_all(
                array_slice($node->items, 1),
                fn (ArrayItem $item): bool => ! $item->key instanceof Variable && $this->isNamed($item),
            );
    }

    /**
     * Whether an array literal's item sets one key the host names.
     */
    private function isNamed(ArrayItem $item): bool
    {
        return $item->key !== null && ! $item->unpack
            && ($item->key instanceof String_ || $item->key instanceof Int_ || ($this->namedKey)($item->key) !== null);
    }

    /**
     * A shape lowered into a new analysis of the host's type.
     *
     * @return TAnalysis
     */
    private function lowered(ArrayShape $shape): MethodAnalysis
    {
        $analysis = ($this->fresh)();
        ShapeLowering::into($analysis, $shape);

        return $analysis;
    }

    /**
     * Exclusive branches joined as a ternary's arms join: an untypable value drops out beside a typed one, and a lone
     * `null` stays. The join is lowered for the observer and $recorded, which may retype a key, then read back with
     * the keys it sends wherever it is not `[]`, which no row holds.
     *
     * @param  non-empty-list<ArrayShape>  $branches
     * @param  (Closure(TAnalysis): void)|null  $recorded
     */
    private function joined(array $branches, ?Closure $recorded = null): ArrayShape
    {
        $shape = ShapeJoin::exclusive($branches, self::joinOptions());
        $joined = $this->lowered($shape);
        resolve(ShapeObserver::class)->observed($joined);

        if ($recorded !== null) {
            $recorded($joined);
        }

        return ArrayShapes::ofAnalysis($joined)->withPresentUnlessEmpty($shape->presentUnlessEmpty);
    }

    /**
     * What each key holds past a join of branches: no value where a branch leaves it out, and what any branch holds.
     *
     * @param  list<ArrayShape>  $branches
     * @param  list<array<string, WalkKeyState>>  $records  each branch's record, in branch order
     * @return array<string, WalkKeyState>
     */
    private function pathsPast(array $branches, array $records): array
    {
        $types = array_map(ShapeWrites::typesOf(...), $branches);
        $names = [];

        foreach ($types as $held) {
            $names += $held;
        }

        $joined = [];

        foreach (array_keys($names) as $name) {
            $name = (string) $name;
            $paths = new WalkKeyState;

            foreach ($types as $index => $held) {
                $paths = $paths->either(isset($held[$name])
                    ? WalkKeyState::in($records[$index], $name, $held[$name])
                    : WalkKeyState::neverSet());
            }

            $joined[$name] = $paths;
        }

        return $joined;
    }

    /**
     * Note that a path may leave a key the walk holds with no value, beside what other paths leave it holding.
     */
    private function markUnset(string $key, string $type): void
    {
        $this->paths[$key] = WalkKeyState::in($this->paths, $key, $type)->withUnset();
    }

    /**
     * Record what a write of a value leaves a key holding, beside what it held before where the write may not run.
     *
     * @param  string|null  $heldType  the type the key held before the write, null where it held none
     * @param  HeldNulls|null  $held  ValueResult::heldNullsOf() of the value written
     */
    private function recordWrite(
        string $key,
        bool $conditional,
        ?string $heldType,
        bool $unset,
        ?array $held,
        string $type,
    ): void {
        $paths = WalkKeyState::ofValue($held, $type, $unset);

        if ($conditional) {
            $before = $heldType === null ? WalkKeyState::neverSet() : WalkKeyState::in($this->paths, $key, $heldType);
            $paths = $paths->either($before);
        }

        $this->paths[$key] = $paths;
    }

    /**
     * Lay a `+=` value on each held key some path may have left unset, as ArrayUnion::plus() lays it there, noting
     * what the key holds on each path; where the statement may not run, the keys before it stay a branch.
     *
     * @param  PlusLeftOut|null  $leftOut
     */
    private function layOnUnset(ArrayShape $added, bool $conditional, Expr $value, ?Closure $leftOut): void
    {
        $unset = array_flip(ArrayUnion::unsetKeys($this->held));
        $named = [];

        foreach ($added->entries as $entry) {
            if ($entry instanceof ShapeKey && ! isset($unset[$entry->name])) {
                $named[] = $entry->name;
            }
        }

        // A signature entry joins with the new keys below, so only the keys laid here go through the union.
        $kept = ShapeWrites::withoutKeys($added, $named);
        $laid = array_values(array_filter(
            $kept->entries,
            static fn (ShapeKey|ShapeSignature $entry): bool => $entry instanceof ShapeKey,
        ));

        if ($laid === []) {
            return;
        }

        $write = new ArrayShape($laid, wide: $kept->wide, arms: $kept->arms);
        $leftUnset = $this->keysLeftUnset($value, $write);
        $types = ShapeWrites::typesOf($this->held);
        $this->noteVanishing($write);

        foreach ($laid as $entry) {
            $name = $entry->writtenName();
            $before = isset($types[$name]) ? WalkKeyState::in($this->paths, $name, $types[$name]) : WalkKeyState::neverSet();
            // A path that held the key keeps its value, and one that lacked it holds the right's, unless that lacks it
            // too.
            $paths = WalkKeyState::ofValue(
                $entry->value->channels['heldObjectKeys'] ?? null,
                $entry->value->type(),
                isset($leftUnset[$name]) || $entry->presence->mayBeUnset(),
            )->either($before->withoutUnset());
            $this->paths[$name] = $conditional ? $paths->either($before) : $paths;
        }

        $sum = ArrayUnion::plus($this->held, $write, JoinOptions::union(), $leftOut);
        $filled = ArrayShapes::ofAnalysis($this->lowered($sum));
        $this->held = $conditional ? $this->joined([$this->held, $filled]) : $filled;
    }

    /**
     * Note each key a write sets to a value that may be removed, since the walk's own writes go through written().
     */
    private function noteVanishing(ArrayShape $write): void
    {
        foreach ($write->entries as $entry) {
            // A removed value is set and not null, so `??=` leaves it; a key a merge may leave unset takes the default.
            if (ShapeWrites::presenceOf($entry)->removed) {
                $this->vanishing[$entry->writtenName()] = true;
            }
        }
    }

    /**
     * Note a key write whose value the engine cannot type, which a join may leave out beside a typed branch.
     *
     * @param  ValueExpressionResult  $result
     */
    private function noteUntyped(string $key, array $result, ?Expr $written): void
    {
        if ($written !== null && $result['type'] === 'unknown') {
            $this->untyped[] = [$key, $written];
        }
    }

    /**
     * Note each item of an array literal written whole whose key the write types `unknown`.
     */
    private function noteUntypedItems(Expr $array, ArrayShape $write): void
    {
        array_push($this->untyped, ...self::untypedItemsOf($array, ShapeWrites::typesOf($write), $this->namedKey));
    }

    /**
     * Merge a whole-array write into the keys the walk holds, noting what each written key holds on each path. As in
     * PHP, a key set again keeps its first position and takes the last value; it is optional only where a path may
     * leave it unset.
     *
     * @param  KeyMark|null  $mark  the value's valid mark; none is unsure
     */
    private function merge(ArrayShape $write, bool $conditional, Expr $value, ?KeyMark $mark): void
    {
        $this->provenance = $this->provenance->unsuring($mark->unsure ?? true);
        $this->noteVanishing($write);
        $unset = $this->keysLeftUnset($value, $write);

        foreach ($write->entries as $entry) {
            $name = $entry->writtenName();
            // A signature entry is one more runtime key its signature covers, so it replaces no earlier entry.
            $at = IndexSignatureKey::is($name) ? null : ShapeWrites::firstOf($this->held->entries, $name);
            $this->recordWrite(
                $name,
                $conditional,
                $at === null ? null : $this->held->entries[$at]->value->type(),
                // A key a join's arm lacks holds no value on that path, though another arm's may only be removed.
                isset($unset[$name]) || ShapeWrites::presenceOf($entry)->absent,
                $entry->value->channels['heldObjectKeys'] ?? null,
                $entry->value->type(),
            );
        }

        $this->held = ShapeWrites::merged($this->held, $write, $conditional);
    }

    /**
     * The keys a whole write's value may leave with no PHP value.
     *
     * In an array literal, those only a keyless item brings, as `mergeWhen()` does once Laravel filters the array.
     * Another value says nothing of which keys it sets, so it leaves none unset.
     *
     * @return array<string, true>
     */
    private function keysLeftUnset(Expr $value, ArrayShape $write): array
    {
        if (! $value instanceof Array_
            || ! array_any($value->items, static fn (ArrayItem $item): bool => $item->key === null && ! $item->unpack)) {
            return [];
        }

        $named = array_map(
            fn (ArrayItem $item): ?string => $item->key === null ? null : ($this->namedKey)($item->key),
            $value->items,
        );
        $unset = [];

        foreach ($write->entries as $entry) {
            $name = $entry->writtenName();

            if (! in_array($name, $named, true)) {
                $unset[$name] = true;
            }
        }

        return $unset;
    }

    /**
     * A shape with one named key written: a re-assigned key is the last write winning, in the first write's position,
     * missing where its new value vanishes, or where the write is skipped and no key, or a missing one, was held.
     *
     * @param  ValueExpressionResult  $result
     */
    private function written(ArrayShape $shape, string $key, array $result, bool $conditional): ArrayShape
    {
        $at = ShapeWrites::firstOf($shape->entries, $key);
        $held = $at === null ? null : $shape->entries[$at];

        if ($result['optional']) {
            $this->vanishing[$key] = true;
            // The held key may be the one a join proved the walk holds, and the value may leave it unsent.
            $this->nonEmptyProof = $this->nonEmptyProof && $held === null;
        }

        $this->recordWrite($key, $conditional, $held?->value->type(), false, ValueResult::heldNullsOf($result), $result['type']);
        $value = ($this->arrayValue)($result);
        $presence = KeyPresence::written(
            $result['optional'],
            $value['optional'],
            $held === null ? null : ShapeWrites::presenceOf($held),
            $conditional,
        );

        return ShapeWrites::keyWritten($shape, $key, $value, $conditional || $result['optional'], $presence);
    }
}
