# Array model

[`ArrayShape`](../../src/Ast/Arrays/Shape/ArrayShape.php) is how inference reads one array: entries in first-write
order (`ShapeKey` for a named key with its `KeyValue` and `KeyPresence`, `ShapeSignature` for an index signature),
typed string `extras`, `OpaquePart`s that bring keys no name names, a literal's printed `arms` (`ShapeArm`), a
`ListPart` for positional elements, and `ShapeWide` for what the array holds beside its keys (custom imports, carried
classes, the read flags, the flat type alias, variants and each channel map's order). See the
[ADR](../decisions/2026-11-22-one-array-model.md).

- **Derived answers.** `certainty()`, `isSealed()`, `nonEmpty()` and `isList()` are computed from the entries, never
  stored; only a proof that the array is never empty is stored, and the keys it sends wherever it is not `[]`
  (`presentUnlessEmpty`). A lifted analysis keeps its unread and unnamed keys as the `ShapeWide` flags, which unseal the
  shape as an opaque part does.
- **Presence.** `KeyPresence` splits a key's `?` into absent and removed, beside the printed `?` a cast may set alone.
  Each derivation keeps its own default for a bare `?`: `fromRow()` reads it as absent, `fromValue()` as removed. A
  `ShapeKey`'s own presence is the key's and wins where the two differ; `ShapeJoin::exclusive()` states it on the
  joined value's row too, since `KeyValue::joined()` joins and compares rows by it.
- **Who builds it.** [`ArrayShapes::ofAnalysis()`](../../src/Ast/Arrays/Read/ArrayShapes.php) lifts a
  `MethodAnalysis`, `ArrayShapes::of()` reads a spread value from its text once (an object's keys, or a map's value as
  `extras`), `ShapeJoin` joins shapes, [`ShapeWrites`](../../src/Ast/Arrays/Ops/ShapeWrites.php) writes into one,
  `ArrayWalk::shape()` gives the walk's, and [`LiteralWrites::build()`](../../src/Ast/Analysis/Fold/LiteralWrites.php)
  a literal's fold, which `applyTo()` lowers.
- **A spread into a literal.** [`ShapeSpread::onto()`](../../src/Ast/Arrays/Ops/ShapeSpread.php) records a spread's
  shape where it stands: its keys, or a map's extras under each key written before it, opening the literal at the
  spread where the value holds unnamed keys. A printed arm's keys stay the arm's, and its `ShapeArm` keeps them as
  `members` where `ObjectMembers` read them. Nothing reads `members` yet, and `recordShape()` folds no
  `readsCompletely` into the literal, so the fallback's stand-in keys move no output; folding it would.
- **A spread's openness.** Two questions, each a `Certainty`: whether the value holds unnamed keys
  (`ArrayShapes::holdsUnnamedKeys()`, the literal's, which also reads the `unnamedKeys` flag) and whether its text is
  one closed shape (`ObjectMembers::isClosed()`, the analyzer's). A union of objects is `Maybe` to both, and both
  callers read only `yes()`, so the literal holds no unnamed key for it while the analyzer treats it as open.
- **The literal's fold.** Each key is one entry; a pattern's signature entries are laid through `addSignatureEntry()`
  and `merge()`, so each carries the channels the whole pattern shares, as a lift reads them. An unread source, an
  unread or open spread and an unnamed key each record an `OpaquePart` at their item, which warns nowhere yet; the fold
  still sets the read flags itself.
- **The walk.** [`ArrayWalk`](../../src/Ast/Arrays/Build/ArrayWalk.php) holds the returned-variable walk as an
  `ArrayShape` and lands its whole writes, `+=`, key writes, `??=`, `unset()`s, loosenings and exclusive joins on it,
  with what each path leaves a key holding in `WalkKeyState`; `ReadsReturnedVariables` decides what each statement
  writes and reads the walk's lowered `state()` only where a written value reads the variable. A join is lowered for
  the observer and the host's drop recorder, which may retype a key, then read back. Every cause of unread keys the
  walk meets itself records an `OpaquePart` with its site; an unnamed `unset()` records none. A compound write or an
  increment of a key it holds lands the operator's result, an array's `+=` through `ArrayUnion::plus()`. A join of
  bodies that each hold a key, or a whole value whose mark is paid written unconditionally, proves the walk holds one
  until an `unset()`, a whole write or a loosening; the lowering drops that proof, so `ReadsReturnedVariables` keeps it
  beside the walk's analysis for an in-block read's `| never[]`. A join beside `[]` names each key every other path
  sends, its row still optional; every write lands a shape that names none, and each join, the walk's own `??=` and `+=`
  joins too, names them again. A join of bodies a `break` or `continue` may leave names none, and past a loop only a key
  its body sends on every path is named, since the walk reads the body once while a later pass may enter it holding
  keys. An in-block read prints them required beside the `| never[]`, as PHPStan reads `array{}|array{k: 1}`.
- **The walk's provenance.** [`WalkProvenance`](../../src/Ast/Arrays/Build/WalkProvenance.php), from
  `ArrayWalk::provenance()`, records what the walk could not read: a `WalkDoubt` per cause, with its site, its
  `DoubtEffect`, the key it may touch and the keys it spares, and each key whose value was not read whole, or rests on a
  guard or a join (`$open`). It also holds the seals and owes of each value the walk took, and what their marks say of a
  `merge()` and of a key that may be missing. The walk's [key mark](ast-engine.md#key-marks), its `??=` fill and its
  refusals past a `merge()` read it, and only that fill mints a seal into it. A walk starts with a `Whole` doubt, which
  the first unconditional replacement ends; a reference or an unseen write makes a sticky one, which no later write
  ends, as do a by-reference parameter and an `&` item in any array of the body. The default is doubt: each plain write
  `unreadWrites()` sorts out that no arm marks with `landed()` records `Whole` at its statement
  (`VariableWrites::unreadSites()`), so a new arm marks the writes it reads. A whole write of a call whose value's
  `keysWithin` ([`KeptKeys`](../../src/Ast/Values/KeptKeys.php)) names the variable, as `array_filter($m)` or
  `collect($m)->except(['a'])->all()` does, records `Removes` instead: it keeps some keys, each as it was. Where the
  record is complete, or a doubt spares a key, no write the walk missed or dropped can have changed that key. A doubt
  spares a key held on every path that no doubt may have taken, or one written whole after it, from a value that cannot
  read what the doubt left, by the variable's name or through a local (`CarriedReads`); past a loop, only one each pass
  starts from. A path that leaves early (`break`, `continue`, a `return` of the variable), or skips a write that may not
  run, is kept as a [`WalkExit`](../../src/Ast/Arrays/Build/WalkExit.php) where it leaves, and where it lands each key
  it holds otherwise than the walk then claims gets a doubt. A loop's body is read again in turn from where the loop
  leaves the variable, for doubts only: each write that builds on it is held to what the walk claims past the loop.
- **What the walk reads.** [`VariableWrites::walkReadsEvery()`](../../src/Ast/Analysis/VariableWrites.php) is the one
  fail-closed allowlist of the writes the walk reads, over the same scan; `unreadWrites()` sorts the rest into plain,
  reference and unseen writes. A read the walk adds gates on it. A write it does not read keeps the walk's earlier
  reading with no warning (#162). Only the whole-body walk reads a compound write or an increment of a key (`.=`, `++`,
  `--`); a read inside a block declines on them and keeps the earlier value. In a flat read (a `switch` case, a `try`, a
  `catch`, past a `return` of the variable) a compound write joins what it held.
- **Write rules.** `ShapeWrites` lands each write as `MethodAnalysis::merge()`, `addProperty()`, `addSignatureEntry()`,
  `forgetChannels()` and `dropKeys()` land it, per channel map and in each map's key order, so the walk lowers to the
  analysis those methods would build; `ShapeWritesTest` holds it to them over random write sequences, and a join of the
  shapes to `BranchJoin::joinInto()` over the analyses, which lifts them into `ShapeJoin` itself: that step shows a
  shape and its lowering agree under a join, not that two joins agree. A seed's or a write's extras and opaque parts
  fold into the read flags as `ShapeLowering::folded()` folds them; a written shape keeps its own, and no never-empty
  proof. A new channel map is added there as in `ShapeJoin`.
- **PHP's `+`.** [`ArrayUnion::plus()`](../../src/Ast/Arrays/Ops/ArrayUnion.php) keeps the left's entries, then the
  right's new ones; a left key some path may leave unset joins the right's value, and a key held on every path, a
  `when()` value included, keeps its own. The `+` base, the walk's `+=` and Inertia's `+` props all go through it. The
  first two join with `JoinOptions::union()`, which leaves an untypable right value out beside the left's typed one and
  warns of it (`plus-union`); Inertia's join keeps such a key `unknown`. Inertia's reads no props where the left may
  hold a key it does not name: under an index signature, or in a spread left unread at the left's own level
  ([`UnreadSpreads::atLevel()`](../../src/Ast/Analysis/UnreadSpreads.php)). One below a key hides none beside that key
  (`belowKey()`), unless a value read takes that key's value out (`inValue()`), or a local's own write takes it out of
  the keys its walk holds (`ArrayWalk::leftUnreadBelowKey()`), as its type does not say what it hides. A spread of the
  whole local takes none out.
  Where either operand's ternary leaves an arm out, as a helper's call, one at any depth of the left declines the `+`,
  even one a walk held the keys of (`UnreadSpreads::held()`): that operand's props are one arm's alone
  (`InertiaPageAnalyzer::leavesArmOut()`). With no such spread the `+` publishes that arm's keys. An arm that throws is
  not left out, and an operand read from a local's walk leaves none out, whatever the local held before a block replaced
  it.
  A write that spreads the whole local into itself first and names each key it adds, `$props = [...$props, 'n' => 1]`,
  lands on the keys its walk holds; `$key => 1` names none, as a literal's reader leaves out a key a local holds. That
  spread is none left unread (`UnreadSpreads::HELD`) where the walk knows every key it holds
  (`ArrayWalk::growsByNamedKeys()`): it has no doubt but those such writes left, so not where a parameter's caller, or a
  value read in part, may have given the local more, and the local holds no int key, which the spread renumbers. Any
  other spread of it counts as unread, and a ternary's local given a key makes that `+` alone read again, joins refused.
  So `$props + [...]` past either publishes no prop, or in an `if` the keys a ternary set before it. A spread in its
  place, `[...$props, ...]`, publishes each, but a key a local holds, any key of props that spread an int key, and those
  held before a spread into themselves that is the last write of props given a key first.
- **Who reads it.** [`ShapeLowering::into()`](../../src/Ast/Arrays/Print/ShapeLowering.php) writes a shape back into
  the `MethodAnalysis` publishers read; `BranchJoin::joinInto()` lifts its branches, joins and lowers them.
  [`ShapePrinter::inline()`](../../src/Ast/Arrays/Print/ShapePrinter.php) prints one as the inline object type it
  publishes, from the shapes `InlineObjectResult::of()` lifts, the gap mode read once.
- **The channel.** A print whose text loses a fact (a map arm or extras beside named keys, a list part, a presence a
  `?` cannot say) carries its shape as `ValueExpressionResult['shape']`, its map arm as the extras.
  `ArrayShapes::carried()` trusts it while `of` is the value's type, as `unsplit` is, with the value's `keyPresence`,
  `absentKeys` and `unnamedKeys` laid over it; `ArrayShapes::textShape()` reads what the text alone says,
  `Omit<Record<string, V>, K> & { … }` included, and declines where `V` names a class. No reader takes the channel
  yet: `ArrayShapes::of()` reads it only for a checking observer, never under `NullShapeObserver`. The shape holds the
  fold and its scope, which serialize to no stable key or to none, so a call's memo key reads each bound value without
  it (`ValueResult::withoutChannel()`, in `CallSite::signature()`), the one place a value is serialized. No row copies
  it; a spread arm keeps its value whole. No transformer holds a value, so none reaches a snapshot or the cache.
- **The per-key join.** [`KeyValue::joined()`](../../src/Ast/Arrays/Shape/KeyValue.php) joins one key's values across
  branches: their union and slots, the cast they agree on, their classes split or read by class, and their presence
  through `KeyPresence::join()`. `ShapeJoin::exclusive()` calls it per key, and `ShapeJoin::value()` for a literal's
  key with several sources.
- **The exclusive join.** [`ShapeJoin::exclusive()`](../../src/Ast/Arrays/Ops/ShapeJoin.php) joins shapes field by
  field, as PHPStan unions constant arrays; its extras, list-part and non-empty rules are inert until a builder makes
  them. A dropping join first reads every write of a key another branch spells unalike as untyped, or as a gap in the
  gap mode, the one such rule for branches and a fold's sources. The wide data joins as `MethodAnalysis::merge()`
  merges it, each channel map in merge order.
- **Print rules.** `Arrays/Print` is their home. `ShapeLowering` holds the top-level one: entries become rows, extras
  and the walk's opaque parts become `holdsUnreadKeys` (`folded()`), a literal's opaque parts leave the flags its fold
  set, a list part becomes `holdsUnnamedKeys`, and the arms become the analysis's spread arms. No field holds the
  never-empty proof or the keys sent unless the array is `[]`. `ShapePrinter` holds the inline object's as ordered
  private steps (P1–P3, P10, P11), each arm's text and queue entries built in one pass; its `arms()` (P4) joins a
  literal's maps into one arm and drops a map its keys do not fit, called from `LiteralWrites::build()`.
  [`SignatureCover`](../../src/Ast/Arrays/Print/SignatureCover.php) says which keys and signatures an index signature
  covers, and joins their values to it.
- **The guard.** `BranchJoin::joinInto()`, `LiteralWrites::applyTo()`, `ArrayUnion::plusAnalyses()` and the walk hand
  each analysis to the `ShapeObserver`, and `ArrayShapes::carried()` each shape it reads back. The package binds
  `NullShapeObserver`; `tests/Pest.php` binds `RoundTripShapeObserver`, which lifts, lowers and fails on any field that
  differs, for `tests/Unit/Analyzers`, `tests/Unit/Ast` and the publish command's tests, and wraps every test's observer
  in `ChannelParityObserver`, which fails where a carried shape says other keys, types, presence or extras than its
  text, counting a text that cannot say as a miss; it compares no arm, list part or class behind a token, which no
  reader takes yet. Neither runs in the one test `publish-bench.sh` times, and each fails a test whose read caught the
  failure too. While `KEY_JOIN_PARITY` names a directory, `KeyJoinParityRecorder` wraps the observer and records every
  analysis per test, so two runs compare join by join; CI never sets it.
- **Layering.** `Arrays/Shape`, `Arrays/Ops` and `Arrays/Print` use no expression node, `Arrays/Print` reads nothing
  from `Arrays/Build`, `Arrays/Read` or the fold, whose arm types live beside `ShapeArm`, and no file under `src/Ast`
  reads an environment variable (`tests/Architecture/ArraysLayeringTest.php`).
