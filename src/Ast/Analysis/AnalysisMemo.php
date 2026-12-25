<?php

declare(strict_types=1);

namespace AbeTwoThree\LaravelTsPublish\Ast\Analysis;

use AbeTwoThree\LaravelTsPublish\Ast\Arrays\Read\KeyMarks;
use AbeTwoThree\LaravelTsPublish\Cache\DependencyRecorder;
use AbeTwoThree\LaravelTsPublish\Cache\PublishedModelRegistry;
use AbeTwoThree\LaravelTsPublish\Cache\PublishedResourceRegistry;
use AbeTwoThree\LaravelTsPublish\Collectors\PublishedEnums;
use Closure;
use LogicException;

/**
 * Cycle guards and a memo for one publish run, with the read modes that key its answers apart: enum cases read as
 * enums, the gap mode, the declaration mode and an outer declaration's fill. An answer is reused only where it could
 * not differ, and a reuse replays the dependencies, drops, gaps, fills, drop warnings, audit rows and unread spreads.
 *
 * Each key keeps a plain slot and a sealing slot (SealLedger): an answer holding a seal is never replayed within the
 * root that registered it, so each id has one carrier, and a read outside sealing never meets a sealed answer.
 *
 * @phpstan-import-type EmittedWarning from DroppedUnionArms
 * @phpstan-import-type DroppedUnionArm from DroppedUnionArms
 * @phpstan-import-type JoinedDrops from DroppedUnionArms
 * @phpstan-import-type UnreadCounts from UnreadSpreads
 *
 * @phpstan-type MemoFrame = array{
 *     footprint: array<string, true>,
 *     held: array<string, true>,
 *     pathMark: int,
 *     recording: bool,
 *     dropped: int,
 *     droppedAlone: int,
 *     droppedOutsideJoins: int,
 *     droppedUncovered: int,
 *     warningMark: int,
 *     auditMark: int,
 *     gapMark: int,
 *     unreadSpreads: UnreadCounts,
 *     reentries: int,
 *     cuts: array<string, int>,
 *     resources: int,
 *     models: int,
 *     enums: int,
 *     sealMark: int,
 *     sealables: int,
 *     capped: int,
 *     joinables: int,
 * }
 * @phpstan-type MemoEntry = array{
 *     value: mixed,
 *     footprint: array<string, true>,
 *     held: array<string, true>,
 *     paths: list<string>,
 *     recording: bool,
 *     dropped: int,
 *     droppedAlone: int,
 *     joined: JoinedDrops,
 *     warnings: list<EmittedWarning>,
 *     audit: list<DroppedUnionArm>,
 *     gaps: list<int>,
 *     fills: list<int>,
 *     unreadSpreads: UnreadCounts,
 *     reentries: int|null,
 *     cuts: array<string, int>,
 *     resources: int,
 *     models: int,
 *     enums: int,
 *     seals: list<int>,
 *     sealable: bool,
 *     joinable: bool,
 *     root: int,
 *     generation: int,
 * }
 * @phpstan-type ValueSite = array{Reading, AnalysisScope}
 *
 * @internal
 */
final class AnalysisMemo
{
    /** The prefix of the marker held for each guard a re-entry lifts, so an answer a cut read shaped tells it apart. */
    private const string LIFTED = 'lifted:';

    /** @var array<string, true> guard keys of the analyses on the stack, in the order they were entered */
    private array $active = [];

    /** @var array<string, true> the guard keys the re-entry under way lifted */
    private array $lifted = [];

    /** @var array<string, true> the guard keys answering a seed in place of their cut, while a fixpoint check reads */
    private array $seeded = [];

    /** How often a read entered a guard a re-entry under way lifted, or reused an answer that entered one. */
    private int $reentries = 0;

    /** @var array<string, int> how often a read met each guard already on the stack, or reused an answer that did */
    private array $cuts = [];

    /** How many answers this run computed rather than reused. */
    private int $computations = 0;

    /** How many reads under way need each enum case as its enum: readingCasesAsEnums(). */
    private int $enumReadings = 0;

    /** Whether the read under way keeps the gap each dropped arm leaves in its type text: showingGaps(). */
    private bool $showsGaps = false;

    /** Whether the read under way marks each arm only a declaration produced: markingDeclared(). */
    private bool $marksDeclared = false;

    /** How many reads under way an outer declaration will fill: markingDeclared(), never the gap mode alone. */
    private int $declarations = 0;

    /** @var ValueSite|null the reading and scope of the value the innermost read under way types */
    private ?array $valueSite = null;

    /** @var list<MemoFrame> the answers being computed, innermost last */
    private array $frames = [];

    /** @var array<string, list<MemoEntry>> each key's answers, one per set of its guards held when it was computed */
    private array $entries = [];

    /** @var array<string, list<MemoEntry>> the answers a seed shaped, reused only until the check that seeds ends */
    private array $seededEntries = [];

    /** @var array<string, list<MemoEntry>> each key's sealing slot: answers computed while sealing that hold a seal */
    private array $sealingEntries = [];

    /** How many answers this run has stored, which numbers each one for evictSince(). */
    private int $generation = 0;

    /**
     * Enter a guarded analysis. Entering one already on the stack returns false instead, which cuts every answer being
     * computed short, so each is reused only while the same guards are held.
     */
    public function enter(string $key): bool
    {
        $innermost = array_key_last($this->frames);

        if ($innermost !== null) {
            $this->frames[$innermost]['footprint'][$key] = true;
        }

        if (isset($this->lifted[$key])) {
            $this->reentries++;
        }

        if (isset($this->active[$key])) {
            $this->cuts[$key] = ($this->cuts[$key] ?? 0) + 1;

            return false;
        }

        $this->active[$key] = true;

        return true;
    }

    /**
     * Leave a guarded analysis entered with enter().
     */
    public function leave(string $key): void
    {
        unset($this->active[$key]);
    }

    /**
     * Run a read with each guard entered before `$key`, which the caller holds, lifted, so it enters an analysis
     * already under way once more. SubjectPropertyTypeResolver's `typing-property:` guard is that key, so a read of the
     * property inside ends the cycle at the type it held before.
     *
     * It throws inside a re-entry that lifted a guard, since it replaces the lifted set: a property typed inside one
     * reads through cut() instead.
     *
     * @template T
     *
     * @param  Closure(): T  $read
     * @return T
     */
    public function reenterOnce(string $key, Closure $read): mixed
    {
        if ($this->lifted !== []) {
            throw new LogicException('A re-entry cannot nest inside one that lifted a guard.');
        }

        $position = array_search($key, array_keys($this->active), true);
        $lifted = $position === false ? [] : array_slice($this->active, 0, $position, true);
        $marks = self::marks($lifted);
        $liftedBefore = $this->lifted;
        $this->active = array_diff_key($this->active, $lifted) + $marks;
        $this->lifted = $lifted;

        try {
            return $read();
        } finally {
            $this->active = $lifted + array_diff_key($this->active, $marks);
            $this->lifted = $liftedBefore;
        }
    }

    /**
     * Run a read with each guard the re-entry under way lifted held again, so an analysis under way is cut short there
     * as it was before the re-entry.
     *
     * @template T
     *
     * @param  Closure(): T  $read
     * @return T
     */
    public function cut(Closure $read): mixed
    {
        $lifted = $this->lifted;
        $innermost = array_key_last($this->frames);

        // Its answer holds a lifted guard where a fresh read in which that guard is absent would enter it.
        if ($innermost !== null) {
            $this->frames[$innermost]['footprint'] += self::marks($lifted);
        }

        $held = array_diff_key($lifted, $this->active);
        $this->active += $held;
        $this->lifted = [];

        try {
            return $read();
        } finally {
            $this->active = array_diff_key($this->active, $held);
            $this->lifted = $lifted;
        }
    }

    /**
     * How often a read has entered a guard a re-entry under way lifted, or reused an answer that entered one; a caller
     * compares two readings to tell whether a read went through an analysis already under way.
     */
    public function reentries(): int
    {
        return $this->reentries;
    }

    /**
     * How often a read has met a guard already on the stack, or reused an answer that did, among the guards keyed with
     * $prefix; a caller compares two readings to tell whether a read went through such a cycle. reset() keeps it, as a
     * caller may compare across one.
     */
    public function cuts(string $prefix = ''): int
    {
        $cuts = 0;

        foreach ($this->cuts as $key => $count) {
            $cuts += str_starts_with($key, $prefix) ? $count : 0;
        }

        return $cuts;
    }

    /**
     * Run a read while the guard `$key`, which the caller holds, answers a seed in place of its cut, as
     * SubjectPropertyTypeResolver's `typing-property:` guard answers a joined type to check it is a fixpoint. An answer
     * that met `$key` outside it is not reused in it, and one that meets it there is reused only until it ends.
     *
     * @template T
     *
     * @param  Closure(): T  $read
     * @return T
     */
    public function seeding(string $key, Closure $read): mixed
    {
        $seeded = $this->seeded;
        $this->seeded[$key] = true;

        try {
            return $read();
        } finally {
            $this->seeded = $seeded;
            $this->seededEntries = $seeded === [] ? [] : $this->seededEntries;
        }
    }

    /**
     * Run a read that needs each enum case as its enum, such as an `EnumResource` payload: for its whole extent the
     * body fallback of every method it reaches, however many frames deep, reads its cases so, not as literals.
     *
     * @template T
     *
     * @param  Closure(): T  $read
     * @return T
     */
    public function readingCasesAsEnums(Closure $read): mixed
    {
        $this->enumReadings++;

        try {
            return $read();
        } finally {
            $this->enumReadings--;
        }
    }

    /**
     * Whether a read under way needs each enum case as its enum.
     */
    public function readsCasesAsEnums(): bool
    {
        return $this->enumReadings > 0;
    }

    /**
     * Run a read in the gap mode: every arm it drops leaves a gap in the type text, however many frames deep, for a
     * declared type to fill in place.
     *
     * @template T
     *
     * @param  Closure(): T  $read
     * @return T
     */
    public function showingGaps(Closure $read): mixed
    {
        return $this->readingGaps(true, $read);
    }

    /**
     * Run a read with the gap mode off, whatever the read around it shows.
     *
     * @template T
     *
     * @param  Closure(): T  $read
     * @return T
     */
    public function hidingGaps(Closure $read): mixed
    {
        return $this->readingGaps(false, $read);
    }

    /**
     * Whether the read under way is in the gap mode.
     */
    public function showsGaps(): bool
    {
        return $this->showsGaps;
    }

    /**
     * Run a read in the declaration mode, as an outer declaration does over the value it types: every arm only a
     * declaration produced is a mark in the type text (VisibleGaps), however many frames deep, for it to replace.
     *
     * @template T
     *
     * @param  Closure(): T  $read
     * @return T
     */
    public function markingDeclared(Closure $read): mixed
    {
        [$around, $this->marksDeclared] = [$this->marksDeclared, true];
        $this->declarations++;

        try {
            return $read();
        } finally {
            $this->marksDeclared = $around;
            $this->declarations--;
        }
    }

    /**
     * Whether the read under way is in the declaration mode, which the gap mode brings.
     */
    public function marksDeclared(): bool
    {
        return $this->marksDeclared;
    }

    /**
     * Whether an outer declaration will fill the read under way: a local's `@var`, a closure's `@return`, or a key the
     * frame's `@return` types with a member that tells something; never the gap mode alone, which a check may force.
     */
    public function readsUnderDeclaration(): bool
    {
        return $this->declarations > 0;
    }

    /**
     * Mark the value a read under way types by its reading and scope, handing back the mark it replaces for the reader
     * to restore: a body memoized apart from its reader's reading, an accessor's, asks filterReachesValue() of it.
     *
     * @param  ValueSite|null  $site
     * @return ValueSite|null
     */
    public function markValueSite(?array $site): ?array
    {
        [$previous, $this->valueSite] = [$this->valueSite, $site];

        return $previous;
    }

    /**
     * Whether `JsonResource::filter()` reaches the value the innermost read under way types, as its reading says there.
     */
    public function filterReachesValue(): bool
    {
        return $this->valueSite !== null && $this->valueSite[0]->filterReaches($this->valueSite[1]);
    }

    /**
     * A stored answer for a key when computing it again could not differ, else a fresh one, stored with the guards it
     * found held, as only those can cut a fresh one short somewhere else. A read in another mode, with joins refused or
     * at a unit's floor has its own key: see docs/components/ast-engine.md § The run memo replays what it recorded.
     *
     * @template T
     *
     * @param  Closure(): T  $compute
     * @return T
     */
    public function remember(string $key, Closure $compute): mixed
    {
        // The declaration mode always reads under a declaration, and the gap mode may.
        $key .= ($this->enumReadings > 0 ? '@casesAsEnums' : '').match (true) {
            $this->showsGaps => $this->declarations > 0 ? '@declared@gaps' : '@gaps',
            $this->marksDeclared => '@declared',
            default => '',
        };
        $enums = PublishedEnums::version();
        $sealing = SealLedger::sealing();

        if ($sealing && SealLedger::joinsRefused()) {
            $key .= SealLedger::atFloor() ? '@floor' : '@joinsRefused';
        }

        return $sealing
            ? $this->rememberSealing($key, $compute, $enums)
            : $this->rememberPlain($key, $compute, $enums);
    }

    /**
     * A fact's answer, as remember() gives one, computed with the gap and declaration modes off under its plain key,
     * so a read in either mode and one out of it share it: a fact read through gap text could answer each differently.
     * A fact mints no claim, as no key of it is published, so it reads under SealLedger::suspended() while sealing.
     *
     * @template T
     *
     * @param  Closure(): T  $compute
     * @return T
     */
    public function rememberFact(string $key, Closure $compute): mixed
    {
        $read = fn () => $this->hidingGaps(fn () => $this->remember($key, $compute));

        return SealLedger::sealing() ? SealLedger::suspended($read) : $read();
    }

    /**
     * How many answers this run has stored, for evictSince() to return to.
     */
    public function generation(): int
    {
        return $this->generation;
    }

    /**
     * Drop every answer stored since generation() gave $generation, in both slots, so a failed unit's re-read computes
     * them again and raises their plain warnings anew.
     */
    public function evictSince(int $generation): void
    {
        if ($generation >= $this->generation) {
            return;
        }

        $this->entries = self::storedBy($this->entries, $generation);
        $this->seededEntries = self::storedBy($this->seededEntries, $generation);
        $this->sealingEntries = self::storedBy($this->sealingEntries, $generation);
    }

    /**
     * Drop every answer, when a run starts or an input they read changes.
     */
    public function reset(): void
    {
        $this->entries = [];
        $this->seededEntries = [];
        $this->sealingEntries = [];
        $this->computations = 0;
    }

    /**
     * How many answers this run has computed rather than reused, the work a publish does that a test can bound.
     */
    public function computations(): int
    {
        return $this->computations;
    }

    /**
     * The key of each answer stored outside a seeded check, in the order it was first stored.
     *
     * @internal for tests, which tell the answers of each mode apart by it
     *
     * @return list<string>
     */
    public function keys(): array
    {
        return array_keys($this->entries);
    }

    /**
     * A slot's answers stored by generation $generation, each key with none left dropped.
     *
     * @param  array<string, list<MemoEntry>>  $slot
     * @return array<string, list<MemoEntry>>
     */
    private static function storedBy(array $slot, int $generation): array
    {
        foreach ($slot as $key => $entries) {
            $kept = array_values(array_filter($entries, static fn (array $entry): bool => $entry['generation'] <= $generation));

            if ($kept === []) {
                unset($slot[$key]);
            } else {
                $slot[$key] = $kept;
            }
        }

        return $slot;
    }

    /**
     * The marker of each guard in $keys, which a re-entry holds while it lifts the guard.
     *
     * @param  array<string, true>  $keys
     * @return array<string, true>
     */
    private static function marks(array $keys): array
    {
        $marks = [];

        foreach (array_keys($keys) as $key) {
            $marks[self::LIFTED.$key] = true;
        }

        return $marks;
    }

    /**
     * A key's answer while sealing: the sealing slot's where it holds no seal, or its ids may be registered in this
     * root; else the plain slot's where it holds none and noted none; else a fresh sealing computation, until
     * the key is past the cap of this root (SealLedger::recompute()), from where it reads as one outside sealing does.
     *
     * @template T
     *
     * @param  Closure(): T  $compute
     * @return T
     */
    private function rememberSealing(string $key, Closure $compute, int $enums): mixed
    {
        $sealing = isset($this->sealingEntries[$key])
            ? $this->reproducibleIn($this->stored($this->sealingEntries, [], $key), $enums)
            : null;

        if ($sealing !== null && ($sealing['seals'] === []
            || ($sealing['root'] !== SealLedger::root() && ! SealLedger::inRoot($sealing['seals'])))) {
            // One carrier per root: an answer another root stored carries its ids here once.
            SealLedger::register($sealing['seals']);

            return $this->replayed($sealing);
        }

        if ($sealing === null) {
            $plain = $this->reproducibleIn($this->plainStored($key), $enums);

            if ($plain !== null && $plain['seals'] === [] && ! $plain['sealable']) {
                $this->replay($plain);

                return $plain['value'];
            }
        }

        if (! SealLedger::recompute($key)) {
            return SealLedger::suspended(fn () => $this->rememberPlain($key, $compute, $enums));
        }

        return $this->computed($key, $compute, $enums, true);
    }

    /**
     * A key's answer outside sealing: the plain slot's where it holds no seal, else a fresh computation into
     * that slot; the sealing slot is never read or written.
     *
     * @template T
     *
     * @param  Closure(): T  $compute
     * @return T
     */
    private function rememberPlain(string $key, Closure $compute, int $enums): mixed
    {
        $plain = $this->reproducibleIn($this->plainStored($key), $enums);

        // A seal a re-mint gave an answer is a carrier of its own read, so each read outside sealing makes its own.
        if ($plain !== null && $plain['seals'] === []) {
            $this->replay($plain);

            return $plain['value'];
        }

        return $this->computed($key, $compute, $enums, false);
    }

    /**
     * The plain slot's answers of a key a lookup may replay, read in place outside a seeded check, as most are.
     *
     * @return list<MemoEntry>
     */
    private function plainStored(string $key): array
    {
        return $this->seeded === [] ? $this->entries[$key] ?? [] : $this->stored($this->entries, $this->seededEntries, $key);
    }

    /**
     * The answers of a key a lookup may replay: outside a seeded check, all of the slot's; inside one, those no seed
     * shaped, then those a seed did.
     *
     * @param  array<string, list<MemoEntry>>  $slot
     * @param  array<string, list<MemoEntry>>  $seeded
     * @return list<MemoEntry>
     */
    private function stored(array $slot, array $seeded, string $key): array
    {
        return $this->seeded === [] ? $slot[$key] ?? [] : [
            ...array_filter($slot[$key] ?? [], fn (array $entry): bool => ! $this->seeds($entry['footprint'])),
            ...$seeded[$key] ?? [],
        ];
    }

    /**
     * The first answer computing again now could only reproduce; null where none could.
     *
     * @param  list<MemoEntry>  $entries
     * @return MemoEntry|null
     */
    private function reproducibleIn(array $entries, int $enums): ?array
    {
        foreach ($entries as $entry) {
            if ($this->reproducible($entry, $enums)) {
                return $entry;
            }
        }

        return null;
    }

    /**
     * A stored answer's value, once what computing it recorded is replayed.
     *
     * @param  MemoEntry  $entry
     */
    private function replayed(array $entry): mixed
    {
        $this->replay($entry);

        return $entry['value'];
    }

    /**
     * Compute a key's answer in a frame that records what the computation does, and store it.
     *
     * @template T
     *
     * @param  Closure(): T  $compute
     * @param  bool  $sealing  whether it computes while sealing, so an answer holding a seal goes in the sealing slot
     * @return T
     */
    private function computed(string $key, Closure $compute, int $enums, bool $sealing): mixed
    {
        $this->computations++;
        $depth = count($this->frames);
        $this->frames[] = [
            'footprint' => [],
            'held' => $this->active,
            'pathMark' => DependencyRecorder::mark(),
            'recording' => DependencyRecorder::isRecording(),
            'dropped' => DroppedUnionArms::dropped(),
            'droppedAlone' => DroppedUnionArms::droppedAlone(),
            'droppedOutsideJoins' => DroppedUnionArms::droppedOutsideJoins(),
            'droppedUncovered' => DroppedUnionArms::droppedUncovered(),
            'warningMark' => DroppedUnionArms::warningMark(),
            'auditMark' => DroppedUnionArms::auditMark(),
            'gapMark' => DroppedUnionArms::gapMark(),
            'unreadSpreads' => UnreadSpreads::mark(),
            'reentries' => $this->reentries,
            'cuts' => $this->cuts,
            'resources' => PublishedResourceRegistry::version(),
            'models' => PublishedModelRegistry::version(),
            'enums' => $enums,
            'sealMark' => SealLedger::mark(),
            'sealables' => SealLedger::sealables(),
            'capped' => SealLedger::capped(),
            'joinables' => SealLedger::joinables(),
        ];

        try {
            $value = $compute();
        } finally {
            $frame = $this->closeFrame($depth);
        }

        $this->store($key, $value, $frame, $sealing);

        return $value;
    }

    /**
     * Run a read with the gap mode set as given, the declaration mode with it, restoring both around it on every way
     * out; with the gap mode off no outer declaration fills the read either.
     *
     * @template T
     *
     * @param  Closure(): T  $read
     * @return T
     */
    private function readingGaps(bool $shows, Closure $read): mixed
    {
        [$around, $this->showsGaps] = [$this->showsGaps, $shows];
        [$marks, $this->marksDeclared] = [$this->marksDeclared, $shows];
        [$declarations, $this->declarations] = [$this->declarations, $shows ? $this->declarations : 0];

        try {
            return $read();
        } finally {
            $this->showsGaps = $around;
            $this->marksDeclared = $marks;
            $this->declarations = $declarations;
        }
    }

    /**
     * Whether computing an answer again now could only reproduce it: nothing it read has changed, the published enums
     * at version $enums included, and each guard it entered is held now exactly where it was held then.
     *
     * @param  MemoEntry  $entry
     */
    private function reproducible(array $entry, int $enums): bool
    {
        // An answer worked out while dependencies went unrecorded has none to replay into a recording run.
        if ($entry['resources'] !== PublishedResourceRegistry::version()
            || $entry['models'] !== PublishedModelRegistry::version()
            || $entry['enums'] !== $enums
            || (! $entry['recording'] && DependencyRecorder::isRecording())) {
            return false;
        }

        foreach (array_keys($entry['footprint']) as $key) {
            if (isset($this->active[$key]) !== isset($entry['held'][$key])) {
                return false;
            }
        }

        return true;
    }

    /**
     * Record what a reused answer recorded when it was computed, handing its guards to the answer around it.
     *
     * @param  MemoEntry  $entry
     */
    private function replay(array $entry): void
    {
        foreach ($entry['paths'] as $path) {
            DependencyRecorder::record($path);
        }

        DroppedUnionArms::replay(
            $entry['dropped'],
            $entry['gaps'],
            $entry['fills'],
            $entry['warnings'],
            $entry['droppedAlone'],
            $entry['joined'],
            $entry['audit'],
        );
        UnreadSpreads::replay($entry['unreadSpreads']);

        // An answer around this one would have sealed where this one would.
        if ($entry['sealable']) {
            SealLedger::noteSealable();
        }

        if ($entry['joinable']) {
            SealLedger::noteJoinable();
        }

        $this->reentries += $entry['reentries'] ?? count(array_intersect_key($entry['footprint'], $this->lifted));
        foreach ($entry['cuts'] as $guard => $count) {
            $this->cuts[$guard] = ($this->cuts[$guard] ?? 0) + $count;
        }

        $innermost = array_key_last($this->frames);

        if ($innermost !== null) {
            $this->frames[$innermost]['footprint'] += $entry['footprint'];
        }
    }

    /**
     * Pop the frame opened at a depth, handing the guards it entered to the frame around it.
     *
     * @return MemoFrame
     */
    private function closeFrame(int $depth): array
    {
        $frame = $this->frames[$depth];
        $this->frames = array_slice($this->frames, 0, $depth);
        $innermost = array_key_last($this->frames);

        if ($innermost !== null) {
            $this->frames[$innermost]['footprint'] += $frame['footprint'];
        }

        return $frame;
    }

    /**
     * The cuts each guard has counted since a frame opened with $before.
     *
     * @param  array<string, int>  $before
     * @return array<string, int>
     */
    private function cutsSince(array $before): array
    {
        if ($this->cuts === $before) {
            return [];
        }

        $since = [];

        foreach ($this->cuts as $guard => $count) {
            if ($count > ($before[$guard] ?? 0)) {
                $since[$guard] = $count - ($before[$guard] ?? 0);
            }
        }

        return $since;
    }

    /**
     * Store a computed answer with what it recorded, in place of one computed under the same held guards; one a seed
     * shaped goes with the seeded answers. One computed while sealing that holds a seal, or minted or noted one, goes
     * in the sealing slot; any other goes in the plain slot, which both modes share.
     *
     * @param  MemoFrame  $frame
     */
    private function store(string $key, mixed $value, array $frame, bool $sealing): void
    {
        // It holds a read made past the cap, which lacks its claim, so no page or root after this one may replay it.
        if ($sealing && SealLedger::capped() !== $frame['capped']) {
            return;
        }

        $paths = $frame['recording'] ? DependencyRecorder::since($frame['pathMark']) : [];
        $held = array_intersect_key($frame['held'], $frame['footprint']);
        // A guard a cut read entered held is in its footprint uncounted, so such an answer replays its own count.
        $cut = array_any(array_keys($frame['footprint']), fn (string $key): bool => str_starts_with($key, self::LIFTED));
        $dropped = DroppedUnionArms::dropped() - $frame['dropped'];
        // An id registered in the window seals the answer, and so does one it carries from outside the window.
        $seals = SealLedger::anyMinted()
            ? array_values(array_unique([...SealLedger::since($frame['sealMark']), ...KeyMarks::sealsIn($value)]))
            : [];
        $sealable = SealLedger::sealables() !== $frame['sealables'];
        $entry = [
            'value' => $value,
            'footprint' => $frame['footprint'],
            'held' => $held,
            'paths' => array_values(array_unique($paths)),
            'recording' => $frame['recording'],
            'dropped' => $dropped,
            'droppedAlone' => DroppedUnionArms::droppedAlone() - $frame['droppedAlone'],
            'joined' => [
                'atJoins' => $dropped - (DroppedUnionArms::droppedOutsideJoins() - $frame['droppedOutsideJoins']),
                'covered' => $dropped - (DroppedUnionArms::droppedUncovered() - $frame['droppedUncovered']),
            ],
            'warnings' => DroppedUnionArms::warningsSince($frame['warningMark']),
            'audit' => DroppedUnionArms::auditSince($frame['auditMark']),
            'gaps' => DroppedUnionArms::gapsSince($frame['gapMark']),
            'fills' => DroppedUnionArms::filledSince($frame['gapMark']),
            'unreadSpreads' => UnreadSpreads::since($frame['unreadSpreads']),
            'reentries' => $cut ? $this->reentries - $frame['reentries'] : null,
            'cuts' => $this->cutsSince($frame['cuts']),
            'resources' => $frame['resources'],
            'models' => $frame['models'],
            'enums' => $frame['enums'],
            'seals' => $seals,
            'sealable' => $sealable,
            'joinable' => SealLedger::joinables() !== $frame['joinables'],
            'root' => SealLedger::root(),
            'generation' => ++$this->generation,
        ];
        $seeds = $this->seeds($frame['footprint']);

        if ($sealing && ($seals !== [] || $sealable)) {
            // A seed shapes an answer only for the check under way, which a sealed answer is computed again in.
            if (! $seeds) {
                $this->sealingEntries[$key] = $this->replaced($this->sealingEntries[$key] ?? [], $entry);
            }

            return;
        }

        if ($sealing && isset($this->sealingEntries[$key])) {
            $left = $this->without($this->sealingEntries[$key], $entry);

            if ($left === []) {
                unset($this->sealingEntries[$key]);
            } else {
                $this->sealingEntries[$key] = $left;
            }
        }

        if ($seeds) {
            $this->seededEntries[$key] = $this->replaced($this->seededEntries[$key] ?? [], $entry);
        } else {
            $this->entries[$key] = $this->replaced($this->entries[$key] ?? [], $entry);
        }
    }

    /**
     * A key's answers with one computed under the same held guards replaced by $entry, or $entry added.
     *
     * @param  list<MemoEntry>  $entries
     * @param  MemoEntry  $entry
     * @return list<MemoEntry>
     */
    private function replaced(array $entries, array $entry): array
    {
        foreach ($entries as $index => $stored) {
            // By key: two held sets are the same whatever order their guards were entered in.
            if (count($stored['held']) === count($entry['held']) && array_diff_key($stored['held'], $entry['held']) === []) {
                $entries[$index] = $entry;

                return $entries;
            }
        }

        return [...$entries, $entry];
    }

    /**
     * A key's answers without the one computed under the same held guards as $entry.
     *
     * @param  list<MemoEntry>  $entries
     * @param  MemoEntry  $entry
     * @return list<MemoEntry>
     */
    private function without(array $entries, array $entry): array
    {
        return array_values(array_filter(
            $entries,
            static fn (array $stored): bool => count($stored['held']) !== count($entry['held'])
                || array_diff_key($stored['held'], $entry['held']) !== [],
        ));
    }

    /**
     * Whether an answer that entered the guards of $footprint met one a check has seeded.
     *
     * @param  array<string, true>  $footprint
     */
    private function seeds(array $footprint): bool
    {
        return array_intersect_key($footprint, $this->seeded) !== [];
    }
}
