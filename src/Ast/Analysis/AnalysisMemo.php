<?php

declare(strict_types=1);

namespace AbeTwoThree\LaravelTsPublish\Ast\Analysis;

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
 * @phpstan-import-type EmittedWarning from DroppedUnionArms
 * @phpstan-import-type DroppedUnionArm from DroppedUnionArms
 * @phpstan-import-type JoinedDrops from DroppedUnionArms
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
 *     unreadSpreads: int,
 *     trusts: int,
 *     reentries: int,
 *     cuts: array<string, int>,
 *     resources: int,
 *     models: int,
 *     enums: int,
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
 *     unreadSpreads: int,
 *     trusts: int,
 *     reentries: int|null,
 *     cuts: array<string, int>,
 *     resources: int,
 *     models: int,
 *     enums: int,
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

    /** How many member reads trusted the object they read to hold no placeholder, or reused an answer that did. */
    private int $trusts = 0;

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
     * to restore: a body memoized apart from its reader's reading, an accessor's, asks valueReading() of it.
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
     * The reading of an accessor's body for the value the innermost read under way types, which `json_encode()` sends:
     * filtered where `JsonResource::filter()` reaches the value, and leaky where its reader's reading is.
     */
    public function valueReading(): Reading
    {
        $site = $this->valueSite;
        $reading = $site !== null && $site[0]->filterReaches($site[1]) ? Reading::EncodedFiltered : Reading::Encoded;

        return $site !== null && $site[0]->isLeaky() ? $reading->leaky() : $reading;
    }

    /**
     * Read an accessor's body for the value the innermost read under way types, as readSent() reads a call's: the
     * leaky read marks the value's reading leaky too, so valueReading() gives it.
     *
     * @template T
     *
     * @param  Closure(Reading): T  $read
     * @return T
     */
    public function readValueSent(Closure $read): mixed
    {
        $site = $this->valueSite;

        return $this->readSent(
            $this->valueReading(),
            static fn (): bool => $site !== null && $site[0]->leaksFrom($site[1]),
            function (Reading $reading) use ($site, $read): mixed {
                if ($site === null || ! $reading->isLeaky() || $site[0]->isLeaky()) {
                    return $read($reading);
                }

                $outer = $this->markValueSite([$site[0]->leaky(), $site[1]]);

                try {
                    return $read($reading);
                } finally {
                    $this->markValueSite($outer);
                }
            },
        );
    }

    /**
     * Read a body a call sends under $reading, then, where its answer trusted an object's member and $leaks says the
     * resource sending it lets a placeholder escape, throw that answer away and read the body under the leaky twin.
     *
     * So only a body whose answer could differ is read apart for a leaky resource, and only then is its scan run.
     *
     * @template T
     *
     * @param  Closure(): bool  $leaks
     * @param  Closure(Reading): T  $read
     * @return T
     */
    public function readSent(Reading $reading, Closure $leaks, Closure $read): mixed
    {
        if ($reading->isLeaky()) {
            return $read($reading);
        }

        $trusts = $this->trusts;
        $resend = null;
        $value = DroppedUnionArms::provisional(
            static fn (): mixed => $read($reading),
            function () use ($trusts, $leaks, &$resend): bool {
                $resend ??= $this->trusts > $trusts && $leaks();

                return ! $resend;
            },
        );

        if ($resend !== true) {
            return $value;
        }

        $this->trusts = $trusts;

        return $read($reading->leaky());
    }

    /**
     * Count a member read that trusts the object it reads to hold no placeholder, for readSent() to find.
     */
    public function trustMember(): void
    {
        $this->trusts++;
    }

    /**
     * A stored answer for a key when computing it again could not differ, else a fresh one, stored with the guards it
     * found held, since only those can cut a fresh computation short somewhere else; one a seed shaped is kept apart.
     * So is one computed while a read needs enum cases as their enums, shows gaps or marks declared arms, each under
     * its own key; the gap mode brings the marks, so its key says both, and an outer declaration too where one is.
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

        $stored = $this->seeded === [] ? $this->entries[$key] ?? [] : [
            ...array_filter($this->entries[$key] ?? [], fn (array $entry): bool => ! $this->seeds($entry['footprint'])),
            ...$this->seededEntries[$key] ?? [],
        ];

        foreach ($stored as $entry) {
            if ($this->reproducible($entry, $enums)) {
                $this->replay($entry);

                /** @var T $value */
                $value = $entry['value'];

                return $value;
            }
        }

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
            'unreadSpreads' => UnreadSpreads::count(),
            'trusts' => $this->trusts,
            'reentries' => $this->reentries,
            'cuts' => $this->cuts,
            'resources' => PublishedResourceRegistry::version(),
            'models' => PublishedModelRegistry::version(),
            'enums' => $enums,
        ];

        try {
            $value = $compute();
        } finally {
            $frame = $this->closeFrame($depth);
        }

        $this->store($key, $value, $frame);

        return $value;
    }

    /**
     * A fact's answer, as remember() gives one, computed with the gap and declaration modes off under its plain key,
     * so a read in either mode and one out of it share it: a fact read through gap text could answer each differently.
     *
     * @template T
     *
     * @param  Closure(): T  $compute
     * @return T
     */
    public function rememberFact(string $key, Closure $compute): mixed
    {
        return $this->hidingGaps(fn () => $this->remember($key, $compute));
    }

    /**
     * Drop every answer, when a run starts or an input they read changes.
     */
    public function reset(): void
    {
        $this->entries = [];
        $this->seededEntries = [];
        $this->computations = 0;
        $this->trusts = 0;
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
        $this->trusts += $entry['trusts'];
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
     * shaped goes with the seeded answers.
     *
     * @param  MemoFrame  $frame
     */
    private function store(string $key, mixed $value, array $frame): void
    {
        $paths = $frame['recording'] ? DependencyRecorder::since($frame['pathMark']) : [];
        $held = array_intersect_key($frame['held'], $frame['footprint']);
        // A guard a cut read entered held is in its footprint uncounted, so such an answer replays its own count.
        $cut = array_any(array_keys($frame['footprint']), fn (string $key): bool => str_starts_with($key, self::LIFTED));
        $dropped = DroppedUnionArms::dropped() - $frame['dropped'];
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
            'unreadSpreads' => UnreadSpreads::count() - $frame['unreadSpreads'],
            'trusts' => $this->trusts - $frame['trusts'],
            'reentries' => $cut ? $this->reentries - $frame['reentries'] : null,
            'cuts' => $this->cutsSince($frame['cuts']),
            'resources' => $frame['resources'],
            'models' => $frame['models'],
            'enums' => $frame['enums'],
        ];

        if ($this->seeds($frame['footprint'])) {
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
     * Whether an answer that entered the guards of $footprint met one a check has seeded.
     *
     * @param  array<string, true>  $footprint
     */
    private function seeds(array $footprint): bool
    {
        return array_intersect_key($footprint, $this->seeded) !== [];
    }
}
