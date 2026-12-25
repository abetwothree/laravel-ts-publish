# ImportNameRegistry

[`ImportNameRegistry`](../../src/Support/ImportNameRegistry.php) assigns each class that a generated `.ts` file imports
a local TypeScript name that collides with nothing else in the file. A transformer reserves the names the file declares
itself, registers each FQCN it imports, and reads a `FQCN => local name` map back from `resolve()`.
[`ResolvesImportConflicts::applyResolvedImportNames()`](../../src/Transformers/Concerns/ResolvesImportConflicts.php)
turns that map into `import { X as Y }` aliases and rewrites the property types that spell them.

## Where things live

The registry and its consumers live in these files:

- [`ImportNameRegistry`](../../src/Support/ImportNameRegistry.php): the naming algorithm.
- [`ResolvesImportConflicts`](../../src/Transformers/Concerns/ResolvesImportConflicts.php): the shared trait that
  applies a resolved map and formats aliased imports.
- [`TsTypeString::aliasPropertyType()`](../../src/Support/TsTypeString.php): rewrites each occurrence of a type name in
  one property's type to its own alias.
- The consumers, each with its own `resolveImportConflicts()`:
  [`ModelTransformer`](../../src/Transformers/ModelTransformer.php),
  [`ResourceTransformer`](../../src/Transformers/ResourceTransformer.php),
  [`BroadcastEventTransformer`](../../src/Transformers/BroadcastEventTransformer.php), and
  [`AnalysisComposer`](../../src/Ast/Composition/AnalysisComposer.php), which serves `AstEngine::analyze()`.
- [`FileImportNames`](../../src/Ast/Composition/FileImportNames.php): `AnalysisComposer`'s registries run over every
  type a file prints that no one analysis holds: a route file's page types, the shared data or a metadata companion.
- [`TokenSlots`](../../src/Ast/Composition/TokenSlots.php): the one reading of a declaration's token slots, which
  `FileImportNames` and every other writer and reader of them goes through.

## How a name is chosen

A type name registered once, and not reserved, keeps its bare name. Every other FQCN climbs this ladder only as far as
it must:

1. **Preferred alias**: a name the caller suggests, such as the relation-derived `OwnerUser`. It survives only if it
   is unique.
2. **Nearest namespace segment**: the immediate parent segment, in StudlyCase, prefixes the type name. A configured
   `ts-publish.namespace_strip_prefix` is stripped first, then segments in `$skipSegments` (default `Models`, `Enums`,
   `App`) are dropped. When every segment is skip-listed, as in `App\Models`, the unfiltered segments are used.
3. **One segment deeper per round**: each round advances every member whose candidate still collides with a group-mate
   or a taken name. A member that is already unique keeps its alias, so `A\B\Foo`, `C\Foo` and `D\C\Foo` resolve to
   `BFoo`, `CFoo` and `DCFoo`. Advancing only the newest collider could leave a member on a shallow alias that looks
   unique only against another member's previous candidate.
4. **Numeric suffix**: a member that runs out of segments takes `2`, `3` and so on, in FQCN order. The first keeps the
   unsuffixed name.

One segment is not enough to be unique. Two unrelated `Rate` models, each in a `Rate\Models` namespace, both come out of
step 2 as `RateRate`, a TypeScript duplicate identifier (`TS2300`). Step 3 extends both until they differ.

The result holds two invariants:

- **Global uniqueness**: no two values of `resolve()` are equal, and none equals a reserved name. A reserved name forces
  even a lone import to alias, so `App\Models\Order` becomes `ModelsOrder` in a file that declares its own `Order`.
- **Determinism**: an FQCN's alias depends only on the set of FQCNs and type names registered, never on the order of
  `register()` calls. Groups are processed in type-name order and members in FQCN order.

## Rewriting aliased type references

`applyResolvedImportNames()` aliases a type and a const each on its own account, since an enum reached only through an
`EnumResource` wrap has no type import to alias. It calls the consumer's `rewriteTypeReferences()` once if a type was
aliased.

`rewriteTypeReferences()` hands each property's type and FQCN list to `TsTypeString::aliasPropertyType()`. A cast key's
list holds only the classes its text spells and its import does not bring, so a name its import brings is never aliased
([`#[TsCasts]` overrides](ts-casts.md#a-cast-is-final-for-its-key)). The list is a queue per type name, so occurrence N
of a name in the type string takes the Nth FQCN registered under that name. Order and multiplicity are the contract, so
never sort or dedupe the list. Deduping `Crm, App, Crm` to `Crm, App` retypes the third occurrence as the app model.
`WarehouseResource::regional_hub_contacts` pins that interleaved case.

The queue lines up with the type string because each builder writes a union's arms and its FQCN list in one loop:
`LaravelTsPublish::mergeTypeScriptInfos()` for a class union and `ModelAttributeResolver::buildMorphUnionInfo()` for a
morph union. Reorder one without the other and aliases land on the wrong arms.

In `mergeTypeScriptInfos()`, a decorated arm such as `User[]` repeats an earlier one only when its text and the classes
behind its tokens both match, so `User[]|CrmUser[]` merges to `User[] | User[]`. `classFqcns` lists each class once, so
when two classes share a name the merged info also carries `classTokenFqcns`, the class behind each token it kept.
Consumers read the queue through [`ClassTokenQueue::fqcnsOf()`](../../src/Support/ClassTokenQueue.php), which falls back
to `classFqcns`. Where two of its enums share a name, a `TypeScriptTypeInfo` carries `enumTokenFqcns` the same way, the
enum behind each enum token, which a reader aliasing enum tokens reads before `enumFqcns`.

Two more builders write one queue entry per token. `ValueResult::unionResults()` reads a union by class, one member per
class, when its arms spell one name for two classes, and keeps the merge by text when an arm queues a name for two
classes more often than it spells it (`ClassTokenQueue::outrunsItsTokens()`). `ShapePrinter::memberClasses()` and
`memberEnumFqcns()` queue each member of an inline array through `ClassTokenQueue::perToken()`, as
`mergeTypeScriptInfos()` does for each decorated arm. It repairs a queue to one entry per token only for a name with one
class behind it that a model and a resource do not both queue, so `User[] | Record<string, User>` queues its class
twice. A keyed list spells its list arm's tokens again in its `Record` arm, so `ValueResult::keyedList()` and
`spelledTwice()` read each queue twice and the `Record` arm names the classes the list arm names. A later rewrite that
merges those arms, such as a resource's re-index, `array_values()`, `values()` or an `(array)` cast, goes through
`ValueResult::retypedByClass()`: each token carries its class through the text (`ClassIdentity::retyped()`), so arms
merge only where their classes match and each queue keeps the classes of the tokens left.

A model and a resource can print one name, as `Address` and `AddressResource` do. Each kind's channel keeps its own
tokens' order only, so a union or an inline object holding both records which of those tokens is whose
(`alikeClassFqcns`), and `ClassIdentity::queueByToken()` reorders a key's queue by that record wherever it still lines
up with the channels. Where no record lines up, the queue stays as it came. A reader that takes members off such a
value, a spread or a key read back, takes each member's tokens off `ClassIdentity::alikeQueue()` too, so the member
keeps its own record.

Callers fill their queues in one of three ways:

- **Exact**: `ModelTransformer` fills one entry per occurrence.
- **Superset in order**: `ResourceTransformer::mergePropertyFqcnMaps()`,
  `BroadcastEventTransformer::collectPropertyFqcns()` and `AnalysisComposer` concatenate several per-property channels.
  A property in two channels carries both channels' entries, so its queue can run past the real occurrences. That is
  safe only while the prefix lines up, which is why `ResourceTransformer::resolveMultiClassAccessorFqcns()` skips a
  property the inline maps already cover.
- **One entry per token of a whole printed type**: `FileImportNames::objectQueues()` queues null for a token no class of
  its own key stands behind, such as a cast's `User`, a composed `ChartType` or a key. A per-name queue would hand that
  token the next class of its name, so `FileImportNames` respells by position, not through `aliasPropertyType()`. Under
  [the unclaimed-token rule](ts-casts.md#imports), a key's token whose name no custom import brings takes the one class
  of that name on any channel or in `MethodAnalysis::$carried` instead: an import-less cast that spells a class another
  key holds or another cast displaced has none of its own. Neither channel reads a token inside a string literal, a
  template literal's text or a generated index signature key, whose text is a value or a key, and the class channel
  never reads the name after `typeof`, which is a const's. A key a `share()` docblock retypes, or a method's `@return`
  fills, reads each token of its own classes' names from `MethodAnalysis::$declaredTokenFqcns` in order, null
  included, so `Person|User` keeps the override's `User` where another key brings that import.
  `TokenSlots::declaredTokensOf()` is the one reading of
  those slots, and every writer and reader goes through it: `declaredTokens()` reads a whole declaration (the docblock
  engine's keep check, key fill and container slots, `ResourceTransformer`, `FileImportNames`), `joinedSlots()` arms
  joined into one type (a docblock union, shape or container's union, the branch join), a cut arm against its whole
  text's own names, and `classLess()` a fill `InlineObjectResult::of()` folds into a value, which carries no slots.
  Each names a token by `TokenSlots::typeName()`, so a `#[TsResource(name:)]` resource's class name takes no slot.
  None respells a token inside a literal or after `typeof`.
  [Support helpers](support-helpers.md#token-slots-and-the-branch-join-live-in-srcastcomposition) tells these slots
  apart from the other per-token lists.

`aliasPropertyType()` clamps the cursor to the queue's last entry. One FQCN therefore covers every occurrence, as in
`User[] | Record<string, User>` from one `App\Models\User`, and a longer queue's surplus is never read. A queue shorter
than the occurrences also falls back on its last entry, but that is a backstop against a bare token, not the
mechanism. It cannot recover the right model.

**Invariant: no bare colliding token survives `aliasPropertyType()`.** [The unimportable-token
gate](../testing/type-inference-gates.md) depends on it, because a bare `User` in a file that imports only
`User as ModelsUser` and `User as CrmUser` is a `TS2304`.

The trailing `(?![A-Za-z0-9_$])` lookahead, not the longest-first order of the alternation, is what stops `User` from
matching the start of `UserProfile`. A name right after `typeof` is a const's: with no anchor, `queuedTokenPattern()`
skips it, so no `aliasPropertyType()`, type `ClassTokenQueue` or `TokenSlots` class token reads it, and only
`TsTypeString::TYPEOF_ANCHOR` does. A composed module's shadowing import is the one rename that reaches it too, since an
import alias renames a value and a type alike.

## Consumers

Each transformer's `resolveImportConflicts()` reserves the names its file declares, registers the FQCNs from its own
maps, and passes the result to `applyResolvedImportNames()`. `AnalysisComposer` runs the same two registries as
`ResourceTransformer`, with the same skip list, and reserves no interface name because its caller names the interface.
`FileImportNames` runs them once for a whole route file, across its pages, and once for the shared data.
Only `ModelTransformer` suggests preferred aliases, derived from relation names. The others have no relation to derive
one from.

A backed enum's `…Kind` that a type spells registers as a sibling of its enum's entry, and `resolveSiblings()` gives it
the prefix and tiebreak its `…Type` gets, so `StatusKind as CrmStatusKind` sits beside `StatusType as CrmStatusType`.
`aliasPropertyType()` reads a `…Kind` token from its enum's queue, which keeps two same-named enums' tokens in order.

Every consumer unions its FQCN maps with `+`, which is safe only because no FQCN lands in two of them. The analyzers
put only `JsonResource` subclasses in a resource map and only Eloquent models in a model map, and an enum is neither.
PHP does not enforce the resource and model split, and a class extending both would break it.

**Types resolve first, and a const steps aside.** `ModelTransformer`, `ResourceTransformer`, `AnalysisComposer` and
`FileImportNames` resolve enum const names through a second, sibling `ImportNameRegistry` with the same skip list,
because slicing a const name out of a type alias would break at the numeric tiebreak. The two run in lockstep, so
`StatusType` aliased to `CrmStatusType` pairs with `Status` aliased to `CrmStatus`. TypeScript gives value and type
imports one identifier namespace, so `ResolvesImportConflicts::applyImportNameRegistries()` resolves the types first and
reserves every name they took in the const registry. An enum `Role` (type `RoleType`) imported beside an enum `RoleType`
(const `RoleType`) keeps the type and aliases the const, and so does a model `Grade` imported beside the `Grade` enum's
const. The `Badge` fixtures pin both shapes. Before either resolves, both registries reserve the names the file's custom
imports bring (`#[TsType]`, `#[TsCasts]`, `#[TsExtends]`, `#[TsIntersect]`): the app wrote them, so the package's
imports step aside. A resource's clauses leave out a name they only build on that the package or a cast already binds
([`#[TsCasts]` overrides § Imports](ts-casts.md#imports)).

A composed class's `{Basename}Type` is one of those names: it rides `customImports` under its
[marker](model-attribute-resolver.md#step-2-an-override-resolved-and-composed), so an enum or model that spells the
same name is aliased and the composed type never is. Nor is one composed name aliased against another:
`Runner::warnOfSharedComposedNames()` warns of a file reading two composed classes with one basename
([known gaps](../known-gaps.md#two-composed-classes-with-one-basename-read-in-one-file-publish-one-name)).

Both registries reserve the names the file declares, which `declaredNames()` lists, since an enum's module also exports
a type under its const's name. The `Grade` model fixture pins its const's alias. For the same reason the const registry
also reserves `ImportNameRegistry::GLOBAL_TYPES_SPELLED_BARE`, the global types the package spells without an import,
such as `Record`. Two classes in one namespace that publish one name are a different collision, which no alias can
settle.
[Known gaps](../known-gaps.md#two-classes-that-publish-one-name-in-one-namespace-collide) records it.

### `ModelTransformer`

A model that backs exactly one relation gets the preferred alias `Str::studly($relation).$typeName`, such as
`OwnerUser`. A model reached by two or more relations, or by none, starts from namespace segments. The model being
transformed is never registered.

### `ResourceTransformer`

`ResourceTransformer` adds three rules of its own:

- **A declared key's tokens**: a key whose `MethodAnalysis::$declaredTokenFqcns` hold an override's null respells each
  token by its own slot (`aliasSlottedTokens()`), since its per-name queue cannot hold that null.

- **Wrap-only consts**: an enum reached only through an `EnumResource` wrap never enters `$enumFqcnMap`, because it
  needs no bare type import. A second loop registers those consts, so two with one name resolve apart instead of
  shipping as two identical value imports from different files (`TS2300`).
- **A wrap's own token**: aliasing the import does not rename the const inside `AsEnum<typeof …>`.
  `rewriteEnumResourceTypes()` respells it later, through its own `aliasTypeofConst()` call over the key's const queue.
  [ResourceAstAnalyzer § A wrap's const token is aliased by the
  transformer](resource-ast-analyzer.md#a-wraps-const-token-is-aliased-by-the-transformer) explains why it cannot reuse
  `rewriteTypeReferences()`.

### `FileImportNames`

The page and shared-data analyzers print each type from an analysis the file does not keep. Each printer,
`buildMembersWithOverrides()`, returns the members it prints (a key's text, its type's text and the analysis key it came
from), and `FileImportNames::objectMember()` joins the type from exactly those members beside their token queues, so no
queue is rebuilt beside the printer. A dotted key Inertia unpacks prints inside its head's member, which carries the
pieces of its text, each with the analysis key whose type it prints
([`DottedTopLevelKeys`](../../src/Support/DottedTopLevelKeys.php)), so each token still takes its own key's class. A
page hands its type over with `InertiaPageData`'s `pageQueues` and `pageConstQueues`, one per page type. For an analyzer
that returns none, `RouteTransformer` builds them from `classFqcns` and `enumConstFqcns` with
`FileImportNames::typeQueues()`, so each token still takes its class. A `@tolki/types` class is imported from that
module unaliased, and its name is reserved as a custom import's is. A page reserves the names its own branch's imports
bring, so the order of an action's component branches decides nothing.

A metadata companion is the same call with one member per key whose text no cast import owns, after
`CastChannels::fit()` over its casts and docblock keys, so same-named enums alias as in any file. The names its
`#[TsCasts]` and docblock imports bring are reserved, and a cast's own aliases stay with `TsCastsImportResolver`. Only a
composed class and a cast that import one name still collide, and the transformer throws.

### `BroadcastEventTransformer`

A payload's wrap spells `AsEnum<typeof Const>`, so it keeps a const registry beside the type registry, and respells
each key's const tokens with `aliasTypeofConst()` over its const queue, as `ResourceTransformer` does. Before aliasing,
it reserves every name its custom imports bring: its casts' imports, its `#[TsExtends]` imports and the analysis's own
custom imports.

## Related

These pages hold the user docs and the neighboring rules:

- [Classes Sharing a Name Across
  Namespaces](https://tolki.abe.dev/ts/api-resources.html#classes-sharing-a-name-across-namespaces) in the tolki
  docs, for the aliasing users see.
- [Type inference gates](../testing/type-inference-gates.md), whose `TS2300` and `TS2304` counts check this page's
  invariants over the generated trees.
- [ResourceAstAnalyzer](resource-ast-analyzer.md) and [AstEngine](ast-engine.md), which produce the FQCN channels the
  queues are built from.
