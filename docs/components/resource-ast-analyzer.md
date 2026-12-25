# ResourceAstAnalyzer

`ResourceAstAnalyzer` reads a method body as PHP AST, not reflection, and returns a `ResourceAnalysis`: each returned
key with its TypeScript type, optional flag and import channels.
[`ResourceTransformer`](../../src/Transformers/ResourceTransformer.php) runs it on a resource's `toArray()`, then
aliases the imports, the const each `AsEnum<typeof C>` wrap spells among them. `AstEngine`, `InertiaPageAnalyzer` and
`ModelMetadataAnalyzer` run it on other method bodies, as [AST engine](ast-engine.md) describes. Start at
[`ResourceAstAnalyzer::analyze()`](../../src/Analyzers/ResourceAstAnalyzer.php), and read what users see in the
[API resources docs](https://tolki.abe.dev/ts/api-resources.html).

## Where things live

These are the classes a change to resource analysis usually touches:

| Class | Owns |
| --- | --- |
| [`ResourceAstAnalyzer`](../../src/Analyzers/ResourceAstAnalyzer.php) | The walk over a method body: return branches, spreads, `merge()`, arrays built in a variable, delegation |
| [`ReadsReturnedVariables`](../../src/Ast/Concerns/Bodies/ReadsReturnedVariables.php) | An array built in a variable: the walk over its writes, and whether a returned one is read completely |
| [`FiltersModelAttributes`](../../src/Analyzers/Concerns/FiltersModelAttributes.php) | A top-level `$this->only()` or `$this->except()` on the resource's own model |
| [`ResolvesModelTypes`](../../src/Analyzers/Concerns/ResolvesModelTypes.php) | Whole-model delegation: the property set of a resource with no `toArray()` |
| [`InspectsResourceCalls`](../../src/Ast/Concerns/Resources/InspectsResourceCalls.php) | Which classes are resources, the published-set gate, and whether a resource built around an API resource's own `when*()` may be left out |
| [`BuildsJsonApiResourceObject`](../../src/Analyzers/Concerns/BuildsJsonApiResourceObject.php) | A JSON:API resource's resource object, composed from the analyzer's reads of the runtime class |
| [`JsonApiResources`](../../src/Ast/Resources/JsonApiResources.php) | Whether a class is a JSON:API resource, its `type` literal and the relationships an include can send |
| [`ResourceCollections`](../../src/Ast/Resources/ResourceCollections.php) | A collection's facts: the API resource it collects, its kept keys, `R[]` or `Record<string, R>` |
| [`ResourceCollectionBody`](../../src/Ast/Resources/ResourceCollectionBody.php) | Whether a collection's `toArray()`, wherever declared, sends its collected list, and whether a nested one sends its own body |
| [`ResourceExpressionHandlers`](../../src/Ast/Dispatch/ResourceExpressionHandlers.php) | The ordered handler profile every value goes through |
| [`RelationFilterHandler`](../../src/Ast/Handlers/Collections/RelationFilterHandler.php) | `only()` and `except()` on a relation, a model accessor or a `map` proxy |
| [`ConditionalMethodHandler`](../../src/Ast/Handlers/Resources/ConditionalMethodHandler.php) | The `when*()` family, `unless()` and `transform()` |
| [`ConditionableCallHandler`](../../src/Ast/Handlers/Calls/ConditionableCallHandler.php) | `Conditionable::when()` and `unless()` on any object but an API resource, a model or a query, in every profile |
| [`ToResourceHandler`](../../src/Ast/Handlers/Resources/ToResourceHandler.php) | `toResource()`, `?->toResource()` and `toResourceCollection()`, adding `\| null` after a `?->` in the chain |
| [`StaticCallHandler`](../../src/Ast/Handlers/Calls/StaticCallHandler.php) | `X::make()`, `X::collection()` and a method chained on a new resource |
| [`EnumWrapPayload`](../../src/Ast/Enums/EnumWrapPayload.php) | The enum an `EnumResource::make()`, `new` or `::collection()` payload holds, and the wrap spelled where it is read |
| [`InlineArrayHandler`](../../src/Ast/Handlers/Values/InlineArrayHandler.php) | A nested array literal, its spread arms and its `AsEnum` wraps, and a keyless list |
| [`ReturnShapeRefiner`](../../src/Ast/Composition/ReturnShape/ReturnShapeRefiner.php) | Each key merged with the method's own `@return` member: a vague key takes it whole |
| [`DeclaredTypeMerge`](../../src/Ast/Composition/ReturnShape/DeclaredTypeMerge.php) | One typed key's reading merged with its `@return` member, position by position |
| [`BranchJoin`](../../src/Ast/Composition/BranchJoin.php) | One key's branch types joined into one type beside its token slots, and the casts every branch agrees on |
| [`IndexSignatureReconciler`](../../src/Ast/Composition/IndexSignatureReconciler.php) | Index signatures against the keys and signatures beside them |
| [`CertainMisfit`](../../src/Ast/Composition/CertainMisfit.php) | Whether `tsc --strict` is sure to reject one type where another is expected; a rule added here needs an oracle run against `tsc` |
| [`ModelInterfaceKeys`](../../src/Ast/Composition/ModelInterfaceKeys.php) | The columns a model's interface is sure to require, and whether another model lacks one |
| [`ReflectedTypeAcceptor`](../../src/Ast/Values/ReflectedTypeAcceptor.php) | A reflected type into the FQCN channels, or a decline |
| [`MethodAnalysis`](../../src/Ast/Analysis/MethodAnalysis.php) | The property list and the FQCN channels; `ResourceAnalysis` extends it |

The model-getter profile drops `ConditionalMethodHandler` and `ToResourceHandler`, any other non-resource subject drops
`ConditionalMethodHandler` alone, and the Inertia profile, which every body Inertia sends runs, adds the page-prop
handlers to the subject's own. `ModelFinderHandler` runs in every profile, so a query chain rooted at a model types
alike on a resource, an event, a page and a model getter. In every profile, the order handlers run in decides which one
answers; see [AST engine § Handler ordering](ast-engine.md#handler-ordering).

## How `analyze()` reads a method

`analyze()` builds the analysis in a fixed order, and each step carries a rule:

- **A JSON:API resource's `toArray()` is never its response**: `analyze()` publishes the resource object
  ([below](#jsonapi-resources)), unless a caller located the body or the read is an ancestor's for a subclass. A plain
  resource that overrides `toAttributes()` publishes it, whatever its `toArray()`, since Laravel sends it from 12.45.
- **A `toArray()` that sends the collected list is the collection's body-less response in return position, and the
  bare list anywhere else**: [`ResourceCollectionBody`](../../src/Ast/Resources/ResourceCollectionBody.php) says which bodies
  send it, and `buildCollectionDelegatedAnalysis()` publishes the response under the method's own `@return` and casts
  ([below](#a-stacked-body-less-collection-collects-what-its-own-class-names)). Code that builds on the list reads it
  as `[key: number]: R` (`collectedListAnalysis()`).
- **The class's own declaration counts, a trait it uses included**:
  [`MethodLocator::locateDeclared()`](../../src/Ast/Parsing/MethodLocator.php); a method only an ancestor declares still walks
  `analyzeParentCall()`. An ancestor's analysis wins only when it has properties or a flat type. An empty one falls
  through to `buildCollectionDelegatedAnalysis()` or `buildModelSerializedAnalysis()`.
- **A `parent::` or `$this->` call reaching JsonResource's own `with()`, `resolve()` or `jsonSerialize()` reads that
  body for the runtime class** (`frameworkMethodAnalysis()`). A body only the runtime class declares is still read as
  the subject's, which takes only the runtime class's
  [collection facts](#a-stacked-body-less-collection-collects-what-its-own-class-names).
- **Every array-literal `return` is a branch, and so is a returned variable the walk reads completely**
  (`ReadsReturnedVariables::sweptReturnVariables()`): `analyzeAllReturnBranches()` merges them through
  `mergeReturnBranches()`, so a key one branch lacks publishes optional, and a guard's `return []` is an empty branch.
  A key the branches type with different classes queues each branch's class in branch order, and lists the enums they
  wrap it in per token, so each keeps its import (`KeyValue::joined()`). The walk joins the bodies of an `if` chain or
  a loop the same way (`ArrayWalk::branches()`), the keys held before them one more branch where none need run,
  dropping an untypable value beside a typed one and keeping a lone `null`, as a ternary's arms do. `ShapeJoin` first
  drops what a branch repeats from an earlier one, so a key's queue grows by one entry per write of it, not per join.
  A body that ends in a `throw`, or a `return` of anything but the variable, stays out of the join, and a whole write
  that always runs in a branch replaces its keys, as at the top level.
  A variable the walk does not read completely is skipped, unless no branch read completely has a key and every
  `return` is a literal or a variable, none inside a `try`, a `switch` or a bare block: then it is read leniently as a
  branch, as a lone variable is. A variable skipped only for a lenient read still adds, optional, each key and signature
  entry no read branch sets (`BranchJoin::addKeysOnlySkipped()`). Otherwise, with no branch read completely holding a
  key, the sweep declines and the first `return` is read; any other return is skipped. "Read completely" is
  `MethodAnalysis::$readsCompletely`, which `merge()` ANDs, so a base, spread helper, merge or ancestor body read only
  partly leaves the variable built on it read only partly. A value read types only its own key, and a spread
  resource's published keys stand as given, so neither clears it; the exception is a JSON:API resource object, whose
  inlined `attributes`, `links` and `meta` carry their flag onto it and onto the document `resolve()` wraps it in.
- **Any other body falls back to its own first `return`** (`analyzeFirstReturn()`), never a closure's, shaped by the
  method's own `@return` and `#[TsCasts]` as a branch is. `analyzeArrayExpression()` lists the forms it reads, which
  are also the base of a variable `ReadsReturnedVariables` walks;
  [`ArrayWalk`](../../src/Ast/Arrays/Build/ArrayWalk.php) holds the write rules, such as a key first written in a
  branch publishing optional. The walk starts at the last top-level whole write it reads, a chained `=` included. A
  parameter that no top-level write replaces, whether an assignment, one inside another expression,
  destructuring, a `foreach` target, `unset()` or a by-reference call that can drop a key, starts from the keys of the
  object its bound value spells (`parameterSeed()`), unless `ObjectMembers::seed()` finds a member would lose its text.
  A local whose read sees one write reads as its value (`writtenLocal()`), and the walk names a key such a local holds
  (`literalLocal()`); an `unset()` removes each key it names, and only one it cannot name leaves the variable not read
  completely. A `??=` of a key the walk holds joins the value it keeps with the default, the key optional only where a
  value it held may be left out itself, as a `when*()` or `Inertia::optional()` value is. A default the join leaves out
  beside a typed value warns, as an untyped key write does. A `??=` of a key a complete walk proves the variable lacks
  writes its default (`ArrayWalk::fillLacking()`) and mints a seal; the joins (`KeyMarks::keptAlone()`/`joined()`) and
  literals (`LiteralMark`) on its way carry it, and a unit it does not reach reads again with joins refused, at worst
  unsealed, without the fill ([Seal units](ast-engine.md#seal-units)). A placeholder, a closure and an Inertia prop
  object (a result's `heldObject`, which `MethodAnalysis::$heldObjectKeys` keeps for a literal's key) are set and not
  null where `??=` runs, so it leaves them, and the `null` a closure or prop resolves to; a ternary, `??` or `match`
  with only some such arms (`mayHoldObject`) keeps the null its objects resolve to, and joins the default only past its
  plain arms' null; the default joins only past a plain `null`, or where a path may leave the key unset, as a branch, a
  `switch` case or a keyless `mergeWhen()` item can (`WalkKeyState`). A whole write's key, and one of a seed read whole
  that can lift no `merge()`, may be unset where its row says `absent`; the keys of any other seed count as set. A
  written value that reads the variable itself reads the keys the walk holds there (`readAgainstWalk()`), or, where the
  walk cannot spell them, reads as the body's other reads do, which a page declines. A merge closure's body is seeded as
  `ClosureHandler` seeds a closure's, so a local it assigns shadows the method's of its name. A closure's returns and a
  method's read as a value share the walk through `ResolvesReturnedValues::resolveReturned()`, which walks a seeded
  parameter the body writes rather than reading its binding; a value read of a local built by keys shares it through
  `walkedLocal()`, and an Inertia props local its literal writes do not spell, read from its writes before the render
  call, through `variableAnalysis()`, or inside the block that writes it, through `walkedFirstAnalysis()`.
- **A spread method sweeps every `return` too**: `analyzeThisMethodSpread()` merges array literals, arrays built in a
  variable, `[]`, and each ternary, `match` or `array_merge()` that `joinsArms()` admits as branches, and falls back to
  `analyzeFirstReturn()` when any `return` is something else. It finds the method in its class, a trait or a parent
  through `MethodLocator::locate()`; `...self::m()`, `...static::m()` and `...parent::m()` spread the same way
  (`relativeMethodSpread()`), the last only for a user-land parent's method PHP can call there: a private or abstract
  one throws, and Laravel's is read only where `readParentCall()` or the spread-arm classifier reads it. A `parent::`
  spread falls through to the arms below, as the release read it, when it is read only partly or its read meets a spread
  item no arm reads, or a spread of the subject's own method read only partly, which may overwrite an earlier key:
  anywhere, in its body, a nested array, an argument, a helper read as a value or a nested analyzer's body, as the
  `UnreadSpreads` count shows. A re-entry of a method on the stack adds no key, and so does a declined read that met
  one, rather than fall through into the cycle. The runtime class stays the caller's, as PHP forwards it. It sets every
  name-keyed table aside through `AnalysisScope::enterMethod()`, keeping only the guard proofs
  `ReadsNonNullGuards::proofsAcrossCall()` names, and empties the `resolvingLocalVars` and `readingLocals` guards. It
  re-derives `requestVarNames`, `declaringFileClass` and `declaringClass`, binds the method's parameters, and what the
  call passes them through `CallSite::passedTo()`, as
  [AST engine § A called method's parameters](ast-engine.md#a-called-methods-parameters) says, and
  `AnalysisScope::within()` restores all of them.
  `AnalysisScope::$visitedSpreadMethods` turns a self-spread or a cycle into an empty analysis instead of recursing
  until memory runs out.
- **The body, merged with `@return`, then `#[TsCasts]`**: `ReturnShapeRefiner::refine()` fills a key the body left
  vague and merges one it typed, so a docblock refines what the body sends and types in place what it could not read,
  each [visible gap](#the-gap-mode) the body kept. `applyTsCastsFromMethod()` then
  applies the method's own casts to every entry of a key, except on the `share()` the shared-data analyzer reads. Both
  can change a key after the merge, so `IndexSignatureReconciler::reconcile()` runs again after them.

### A spread helper drops an untypable branch

`analyzeThisMethodSpread()` merges with `dropsUntypedBranches: true`, as do a merge call's sides (`merge()`,
`mergeWhen()`, `mergeUnless()` and a merge closure's returns), so `BranchJoin::branchUnion()` leaves out a branch that
resolved to `unknown` and unions the rest, as a ternary drops its untypable arm. A key still publishes `unknown` when
every branch is `unknown`, or, for a spread helper alone, when only `null` is left, since that `null` says nothing
about the dropped value; a merge call keeps that `null` (`keepsLoneNull`), as a ternary does.
`toArray()`'s own branches and `InertiaPageAnalyzer`'s merge drop one too, through `droppingReturnJoin()`
(`JoinOptions::$dropsArmsAt`), which reads no unalike fill as untyped, and drop a value holding `unknown` one level
down where a fully typed value covers it ([AST engine § Covered values](ast-engine.md#covered-values)); a lone `null`
leaves the key `unknown`. `recordReturnJoinDrops()` warns of each drop (`return-join`), naming the untyped write its
branch saw, else the item writing the key or the one spread bringing it, else the returned or rendered value, with the
path inside it.
A branch with no value to name joins strictly, and so does a key the method's `@return` types, or every key under an
outer declaration: the declaration fills what the join leaves vague.

In the [gap mode](#the-gap-mode), the branch a spread helper's join drops beside a typed one stays as a gap arm on the
key (`merge-branch-join`): held with the warning of the untyped write the branch names (`recordedMergeJoin()`), or,
where the branch names none for that key, with the warning `DroppedUnionArms::leftBeside()` gives its return
(`recordJoinDrops()`), which out of the mode prints at once. A fill another branch spells unalike reads as a gap
there rather than `unknown` (`ShapeJoin::exclusive()`), warned of the same way beside a typed value. The helper's own
`@return`, or the host's where the helper's frame is read in the host's mode, then types each dropped branch in place.
A key every branch left `unknown`, or only a `null` beside them, still reads `unknown`, which a member fills whole. A
merge call names no returns, so only a named untyped write leaves a gap there, and only such a drop warns.

### What the method's `@return` may fill

`ReturnShapeRefiner` reads a `@return array{…}` shape per key, or the `V` of a `@return array<string, V>` that is one
`Record<string, V>`, for every vague key. A `key?:` entry also marks the key optional. A key is vague where every arm
but `null` is `unknown`, `unknown[]`, `never[]` or `Record<string, unknown>` (`TsTypeString::isVagueOnly()`), its gap
arms set aside, as an `'array'`-cast column reads: the member replaces those arms and the gaps, which count as filled,
and the `null` stays. A member that is vague itself fills only an exact `unknown`.

A key the body typed merges with its member at every position (`DeclaredTypeMerge::merge()`), with no decline:
- at a gap arm (`$gapN`), the arm a union left out, the rest of the union merges by the rules below and the gap then
  takes each member arm the result does not cover, after it, every container arm of the member included; a gap alone
  or beside only `null` takes the member whole, the `null` kept, and under a member that tells nothing it stays for the
  strip;
- where the client gets it re-listed, a shape keyed `0` to n-1, every value `unknown` and only its last key optional,
  takes a declared n-tuple's elements in its own key order, the body's `null` kept
  (`DeclaredTypeMerge::relistedTuple()`). It is re-listed where `filter()` runs over the body
  (`Reading::filtersBodyOf()`) for a resource that keeps no keys, but under a key whose value keeps its own
  (`keepsKeys`: a kept Collection, an object cast); elsewhere it keeps its keys;
- where either side tells no more than `unknown`, or than its container, as `unknown[]` or a `Record` of `unknown`
  does, the side telling more is taken whole, the body's `null` kept (`DeclaredTypeMerge::tells()`); a body reading
  only `null` takes a vague member;
- a shape keeps the members the body sends, in its order and with its `?` flags, each merged with the member of the
  key it names (`0`, `"0"` and `'0'` are one key, printed as declared), the best matched shape of a declared list's
  element, or a declared `Record`'s value or list's other element, as fits it best
  (`DeclaredTypeMerge::acrossFromShape()`). An intersection of objects, as a spread beside keys prints, merges as the
  one object it sends (`TsTypeShape::intersectedObjects()`). A member only the declaration has merges with the union of
  the values of every body index signature whose pattern covers it, each widening to admit it; else it follows where
  it is optional or the shape holds the open marker, and goes where the body never sends it;
- a list merges its element and a `Record` its value with a declared list's element or `Record`'s value; among several
  declared arms of its kind a body arm merges with the ones whose members match it best, the discriminant literals
  both spell first, then the keys both name (`DeclaredTypeMerge::bestMatches()`), each result an arm of its own;
- the other arms decide by subtyping: where the member's arms are each within one of the body's, as `'a' | 'b'` is
  within `string` and a declared subclass within a body class (any class is within `object`,
  `DeclaredTypeMerge::classWithin()`), or all but its `null` are and the body's are not within the member's, each body
  arm takes the member's arms within it and keeps itself where none is, so a member never drops the body's `null` or a
  class of a union, and the member's `null` is added; else the body's, with an `unknown` arm taking the member's arms
  no other body arm covers (`DeclaredTypeMerge::armWithin()`);
- an arm only a declaration produced ([AST engine § Declared arms](ast-engine.md#declared-arms)) is set aside first: a
  declared `null` comes back only where the member has a `null`, and the key hedge beside an untyped array's `Record`
  drops each `Record` arm where the member names no keyed arm (`DeclaredTypeMerge::unhedged()`).

A shape is open only where the engine cannot name every key it holds: the array literal walk flags a key no literal
or constant names and a spread whose value is no closed shape (`MethodAnalysis::$holdsUnnamedKeys`), and a variable's
walk an unnameable write (`$holdsUnreadKeys`). The merge reads a shape open by the open marker the gap mode prints on
it (`InlineObjectResult::of()`), which every reader carries with the object.

Classes compare by the class behind each token, never by spelling: the body's as the publisher reads the key's channels
or declared slots (`ReturnShapeRefiner::readSlots()`), the member's from its slots, and an enum the body wraps in an
`EnumResource` never equals the bare enum, since the wrap spells its const after `typeof` where the bare enum spells its
type. The merged classes are queued on the key's channels in print order, as a
body spelling them is (`ReturnShapeRefiner::requeued()`), so the key keeps its enum wraps and declares no slots; only an
override spelled like a class beside it declares them, through `CastChannels::fit()`. The analyzed `share()` or
`provide()` itself merges no typed key, since its analyzer lays that docblock over every key it types
(`ResourceAstAnalyzer::docblockOutranksBody()`), and reads none in the gap mode. A helper either spreads merges its
own typed keys, read in the mode, since neither analyzer reads the helper's `@return`.

It fills a value only where
[the shape rule](model-attribute-resolver.md#a-shape-keeps-a-member-only-where-its-own-imports-cover-it) holds, each
token a class stands behind left to that class (`LaravelTsPublish::shapeMemberForKey()`), so a model, an enum or an API
resource fills with its import at any depth. Each filled key goes through `CastChannels::fit()` as a cast in force with
the member's `tokenFqcns`, which queues its classes and records the slots in `MethodAnalysis::$declaredTokenFqcns`.
`merge()` carries them, and a nested literal or local that folds them into a value reads every such key with no class
(`InlineObjectResult::readFillsClassLess()`), as a key no rule types read before its fill. `mergeReturnBranches()`
joins a declared text's arms whole, past the branches it drops, so a branch spelling none of the text's own names
joins beside it:
`User | User | string`, its slots `[null, User]`. Every joined arm takes one slot per token of the joined names, a
literal's `'User'` a null one (`TokenSlots::joinedSlots()`). An arm cut from a declared text reads its share of the
slots against the whole text's own names (`declaredArms()`), since the share may hold no class of a name it spells, as
`{ a: User; p: Post }`'s `[null, Post]` beside `| User`. Where another branch spells those names outside a literal, with
other slots or none, no join can bind them (`BranchJoin::declaredBranches()`): a strict join publishes the key `unknown`
with no class, and a dropping one first reads that fill as the untyped value it stood in for
(`KeyValue::untyped()`), so it drops the fill and publishes the other branches, as before the fill.
`ResourceTransformer` reads a key's tokens from its slots where one holds an override's null, so `either: Person|User`
publishes `User | WorkbenchUser`, each with its import, as an Inertia page does through `FileImportNames`; a per-name
queue cannot hold that null.

A spread helper's `@return` may also name a type no PHP class answers to, which the app declares as a global:
`IncludesExtras`'s `custom_val: CustomObject` publishes `CustomObject`. A name that resolves through the file's `use`
statements to a class, interface, enum or trait is never kept, since it needs an import. The analyzed method's own
`@return` keeps no such name (`keepsUnresolvedNames: false`), because there an unresolved name is as likely an
unimported class, which `tsc` rejects with TS2304.

### The gap mode

The analyzer reads its subject's body, and each spread helper's, with the keys whose member in that method's own
`@return` tells something (`ReturnMembers::typedKeys()`) as the scope's typed keys, so each read reaching one runs in
the [gap mode](ast-engine.md#visible-gaps). There an arm a union leaves out stays a `$gapN` arm for the merge above to
fill, and an open shape carries the open marker, so the merge keeps a member only the docblock declares. `share()` and
`provide()` set no typed key (`docblockOutranksBody()`), and a value read sets none for its own keys
(`dispatchValue()`). A spread helper's bound arguments read in the helper's mode, since what they bind may reach a key
the helper types.

A frame entered with the mode off is an extent of its own (`inGapExtent()`, the helper's argument reads included) and
strips what its merge leaves: each key its `@return` does not type at each return (`untypedKeysStripped()`), since no
merge fills it and the joins past the return read it as the frame publishes it, and every other key after the refine
(`methodShaped()`). Each stripped gap raises the warning its drop holds. A frame entered with the mode on, as a helper
spread beside the host's typed keys is, strips nothing, so its gaps and markers reach the host's merge.

### A stacked body-less collection collects what its own class names

Take `LeafCollection extends MidCollection extends ResourceCollection`, neither declaring `toArray()`. Laravel's
`collects()` reads the class's own `#[Collects]`, then the `$collects` it inherits, then the naming convention on its
own name, and `sendsCollectedList()` lets `LeafCollection` resolve that before its walk reaches `MidCollection`. Its
wrap key is the live `$wrap` of the nearest class that declares one (`ResourceWrapping::key()`). It reads
`#[PreserveKeys]` off its own class only, as Laravel does; an inherited `$preserveKeys` property still applies. When its
own `collects()` finds nothing, Laravel sends raw models, which `ResourceCollections::collectedElement()` names from the
nearest ancestor's pick. A `toArray()` an ancestor or a trait declares still wins, and runs with the runtime class's
facts (`ResourceAstAnalyzer::$runtimeClass`), so its `$this->collection` reads `LeafCollection`'s element. The
`Handover*Collection`, `F38*Collection` and `StubSprocket*Collection` fixtures pin it.

### An inherited shape needs an inherited model

A subclass's inherited analysis types its columns only when a model backs it.
[`ModelClassResolver::resolve()`](../../src/Ast/Resources/ModelClassResolver.php) takes the model
[`ProxyDeclaration::model()`](../../src/Ast/Resources/ProxyDeclaration.php) reads, an ancestor's `@extends`, `@mixin` or
`@property … $resource` when the class has none of its own; its docblock lists the full precedence. That step runs for
any resource without its own tag, not only a body-less one. `BodylessOrderResource` pins the body-less case.

A declaration naming a [held class](../../GLOSSARY.md) rather than a model, as `@extends JsonResource<PostStats>` does,
stops the naming-convention and `#[UseResource]` guesses unless the guessed model already is a class it names, as with
`@mixin Arrayable`; otherwise the resource has no model and its proxy reads the held class. A tag naming only a class
nothing loads, `Model` or `\Eloquent`, which IDE helpers write, declares nothing and the guess stands. Beside
`#[TsResource(model:)]` a tag keeps only the classes that model is. `HeldStats*Resource`, the IDE-helper and interface
`*PostResource` and `ExplicitPostOverHeldStatsResource` test fixtures pin these.

An intersection such as `@extends JsonResource<Post&HasLabel>` names its primary member, the first that is no
interface, as its model, and a guessed model that extends that member narrows it. One of interfaces only keeps a guess
that is any member. `ExplicitPostOverIntersectionResource` and the `*Intersection*`, `LabelingPost`, `CountedPost`,
`CastablePost` and `LabeledEntry` resource fixtures pin these.

## JSON:API resources

A `JsonApiResource` subclass publishes the resource object Laravel sends as `data`, read off the runtime class:

- **`id` and `type`**: `id` is `string`, as Laravel casts `toId()`. `type` is Laravel's own expression over the class
  name, run when `ts:publish` runs, or the one literal a `toType()` override returns
  (`JsonApiResources::typeLiteral()`), else `string`.
- **`attributes`**: the first source `toAttributes()` reads in Laravel's order, an override, `$attributes`, an own
  `toArray()` or whole-model delegation (`BuildsJsonApiResourceObject`). The model's `#[TsCasts]`, then the resource's,
  lay over its members and never over `id` or `type`, so `ResourceTransformer` lays neither at the top level. It is
  optional unless one member is always sent, since Laravel drops an empty one.
- **`relationships`, `links`, `meta`**: every relationship `$relationships` or a `toRelationships()` literal declares,
  each optional, as only an `include` sends it (`JsonApiResources::relationships()`); `links` and `meta` read a
  `toLinks()` or `toMeta()` override, else the `$jsonApiLinks` or `$jsonApiMeta` default.
- **`resolve()` and `jsonSerialize()`**: a read reaching JsonApiResource's own `resolve()` is the resource object
  under `data`, declined inside a method that builds the object, where Laravel never returns. A call to the
  resource's `toArray()` read as a value (`MethodReturnTypeResolver`'s `readsCall`) is its body, never the object.
- **Positions**: an instance read as a value, a named collection's item included, is `{ data: R }`
  (`JsonApiResources::instanceType()`), and `R::collection()` is `R[]`. An Inertia prop is the `@tolki/types`
  document (`TolkiTypes`), whose `I` is every resource object an include can reach
  (`JsonApiResources::includedResources()`): `never` for a resource that declares no relationship, and the generic's
  default where an include may add one the package cannot read.

## Attribute filters on any model receiver

`only()` and `except()` type against any receiver holding a model, and two owners answer them:

- **[`RelationFilterHandler`](../../src/Ast/Handlers/Collections/RelationFilterHandler.php)**: a relation or model
  accessor read as `$this->relation` or `$this->resource->relation`, and the `map` proxy, as in
  `$this->comments->map->only([...])`.
- **[`ReceiverMethodReturnResolver::attributeFilterRule()`](../../src/Ast/Receivers/ReceiverMethodReturnResolver.php)**: every
  other receiver holding one model class, such as a bare `$this->only([...])` the resource forwards to its model, a
  `whenLoaded()` closure parameter or a local variable.

Both prefer a reference to the model's own interface, `Pick<Model, …>`, over an inline shape. That interface already
carries the model's `#[TsCasts]` and `@property` refinements, which a shape rebuilt here would lose.

The two owners agree by construction. Both call `ResolvesFilteredRelationTypes::literalKeyFilterResult()` (the
`Pick<>`, else the inline shape) and `attributeRecordResult()` (`Record<string, unknown>` for a runtime key list). They
pass the same model, keys and `AnalysisScope::$carriesImports`, behind the same `typesAsModelFilter()` override check.
For a `Support\Collection` member, both ask `FiltersAttributeKeys::runsCollectionFilter()`. Three differences remain:

- **`?->`**: the relation arm adds `| null` itself, and the receiver rule leaves it to `ReceiverMethodCallHandler`.
- **A literal key list that types no member**: the relation arm declines, and the receiver rule, which runs later,
  publishes `Record<string, unknown>`, since `Model::only(['nope'])` returns `['nope' => null]`.
- **An abstract or `Illuminate\` model**: the receiver rule declines through `ValueResult::namesOnlyPublishedModels()`,
  while the relation arm still emits a `Pick<>`. `RelationFilterHandler` runs first, so a single-model relation
  publishes its `Pick<>`; see
  [AST engine § The honest ordering inventory](ast-engine.md#the-honest-ordering-inventory).

In a model-backed scope the generic reflectors decline every `only()` and `except()`. Laravel declares
`HasAttributes::except()` as `@return array`, which reflects to the list `unknown[]`, and a many-relation's filter keeps
models by primary key. [AST engine § The honest ordering inventory](ast-engine.md#the-honest-ordering-inventory) lists
those handlers. It also records the controller scope, which has no model, where one of them still reflects a filter.

A model's own method or accessor body is analyzed with the model as its subject. There `$this->resource` is the
model's own member, because only an API resource has the proxy (`AnalysisScope::hasResourceProxy()`). How filters
answer in that body, and in a reader that carries no imports, is in
[receiver types § The body fallback carries channels as an inline literal does](receiver-types.md#the-body-fallback-carries-channels-as-an-inline-literal-does).

The relation arm publishes by member kind, adds `| null` through `?->`, and declines (`null`, so a later handler
answers) on anything else:

- **A single-model relation or model-returning accessor**: the `Pick<>` or inline shape for a literal key list, and
  `Record<string, unknown>` for any other. It declines when the model overrides the filter with a return reflection
  can type, or when a literal list names nothing it can type.
- **A many-relation**: the relation's own read, `Comment[]` with its model channel, whatever the key list, because
  `Eloquent\Collection::only()` and `except()` keep whole models by primary key.
- **A member holding a `Support\Collection`**: `Record<string, unknown>`, because that class's filters select entries
  by key. The collection class wins over any element model an accessor names, so
  `Attribute<Collection<int, User>, never>` publishes the record, not a `User` pick. A collection cast (`'collection'`,
  `'encrypted:collection'`, `AsCollection`, `AsEncryptedCollection` or a `using()` class) is read from the cast string,
  since Laravel's casts declare no return type.
- **An accessor holding an `Eloquent\Collection`**: a list of its models, such as `Comment[]` or `(Comment | User)[]`,
  or `unknown[]` when no element model is named or the scope carries no import. A cast that builds one holds decoded
  JSON with no key to filter by, so it declines.
- **An accessor typed as a union of models**: one arm per model; see
  [Multi-model accessor unions reference each arm's own model](#multi-model-accessor-unions-reference-each-arms-own-model).

Three filters stay `unknown`, because neither owner can type them:

- a collection-cast column read through another receiver, as in `$this->twin->options->only([...])`
- an `AsEnumCollection` column, whose value is a list of enum cases
- a relation typed as a union of models, such as `MorphTo<CrmUser|User, $this>`

The `map` proxy arm types `$var->map->only([...])` as a list of the filtered shape when it can bind the element model.
It binds a to-many `whenLoaded()` parameter, or a to-many relation read as `$this->comments` or
`$this->resource->comments`. A model that overrides the filter with a typed return publishes that return as a list,
such as `string[]` for `only(): string`. It publishes `unknown` with no element model, as for `$this->resource->map`,
with a runtime key list, or with keys that name nothing. A model with a real `map` relation gets the relation arm
first.

### `$this->resource` spells the same filter

A resource forwards what it does not declare to `$this->resource`, so every filter publishes the same type under
`$this->only([...])` and `$this->resource->only([...])`. That holds in spread and value position, with a literal or a
runtime key list, on the resource's own model, a single-model relation and a many-relation. Each shape has one owner:

- **Spread on the own model**: `FiltersModelAttributes::filtersOwnModel()` accepts `$this` or `$this->resource`, and
  both `analyzeReturnArray()`'s spread branch and `analyzeThisAttributeFilter()` ask it. Change the test there, since
  widening only the branch leaves `analyzeThisAttributeFilter()` declining.
- **Value on the own model**: the receiver rule, for both spellings. `RelationFilterHandler` never matches
  `$this->resource` itself, since PHP reads the declared `JsonResource::$resource` before any `__get()`, even on a
  model with a `resource` relation.
- **Value on a relation**: `RelationFilterHandler`, which matches `$this->resource->relation` wherever it matches
  `$this->relation`. A `?->` on the proxy, as in `$this->resource?->comments->only([1])`, adds `| null` once, since
  the resource can wrap nothing.

`ProxyFilterDirectResource` and `ProxyFilterWrappedResource` write the same filters both ways, and
`ResourceAstAnalyzerTest` asserts they publish identical properties and imports. Two shapes stay outside the pair.
A top-level `...$receiver->only([...])` on another receiver holding one concrete model flattens
(`analyzeReceiverModelFilter()`, sharing `ReceiverMethodReturnResolver::singleModel()` with the value rule), while
`except()` does not, since its pool would list accessors and relations `Model::except()` never returns.
`$this?->only($keys)` publishes
`Record<string, unknown>`, while `$this->resource?->only($keys)` adds `| null`, since only the resource can wrap
nothing.

### When a `Pick` reference is emitted

`ResolvesFilteredRelationTypes::relationFilterModelReference()` emits `Pick<Model, …>` only when every filter key is
in `ModelAttributeResolver::publishedColumnNames()`. For `only()` the picked keys are the caller's list. For `except()`
they are the complement, in schema order, so the type names what the value holds. A key that is an accessor, a mutator
or a relation, which `only()` can request, falls back to the inline shape.

The gate reads the emitted interface, not the schema. `Pick<T, K>` requires `K extends keyof T`, and with
`exclude_hidden` on, the model interface omits `$hidden` columns, so a hidden key there fails with TS2344.
`publishedColumnNames()` subtracts them in that case; see
[model attribute resolver § `publishedColumnNames()` and the `exclude_hidden` coupling](model-attribute-resolver.md#publishedcolumnnames-and-the-exclude_hidden-coupling).

The reference picks the survivors instead of omitting the excluded keys, for two reasons:

- **It reads the same under every model template**: the key set comes from `publishedColumnNames()` alone. An
  `Omit<Order, …>` would re-widen under `model-full` to every member `keyof Order` holds there, relations included.
- **Its key list is its member set**: `tests/Feature/ModelOnlyExceptSemanticsTest.php` diffs that list against a real
  `$post->except()` result. An `Omit<>` names only what it removes, so it cannot be checked that way.

The include and except branches diverge on purpose, as Eloquent's do. `HasAttributes::except()` iterates
`getAttributes()`, so it returns database columns only. It never returns a relation, or a get-only accessor, which
`mergeAttributeFromAttributeCasts()` does not merge back. `HasAttributes::only()` calls `getAttribute()` per key, so it
also returns accessors and relations. `resolveFilteredRelationType()` follows both. Its except branch lists the related
model's database columns alone, so naming a relation or an accessor in `except()` changes nothing. Its include branch
resolves accessors and relations by name.

A write-only mutator, which `ModelAttributeResolver::isOmittedMutator()` reports (no getter and no docblock `Get`), has
no read type. The relation filter's inline shape and the implicit property sets, whole-model delegation and
`$this->except()`, leave it out, as `ModelTransformer` does. A top-level `$this->only(['search_index'])` keeps it as
`unknown`, because `getAttribute()` still returns the key (`OrderOnlyResource`). A real database column is never
dropped, even when its type is `unknown`.

### Top-level `only()` and `except()` start from the whole model

`return $this->only([...])`, `return $this->except([...])` and their spreads filter `buildModelDelegatedAnalysis()`:
every attribute, accessors included, and every relation under its method name. Whole-model delegation does not start
from this pool. `buildModelSerializedAnalysis()` publishes `Model::toArray()`'s set: the columns and the appended
accessors, each relation optional under the key `toArray()` writes (snake_case while `$snakeAttributes` is on).
`$visible` and `$hidden` filter that set only while `exclude_hidden` is on. A relation keyed like an attribute makes one
required key typed with both. The two filters use the pool differently:

- **`only()`**: keeps each requested key the set has, in the model's own order. It then appends, in request order, a
  key the set lacks when `ModelAttributeResolver::resolveAttribute()` can type it, such as a `withCount()` virtual or
  an `@property` name, because `HasAttributes::only()` returns whatever `getAttribute()` finds. A key nothing can type
  is dropped, never published as `unknown`.
- **`except()`**: subtracts from the full set. That set holds accessors and relations, which `Model::except()` never
  returns, so the type lists keys the payload does not carry: `OrderExceptResource` publishes `user` and `items`. Only
  the relation filter's except branch is columns-only.

`exclude_hidden` follows Eloquent's split between keys the caller named and keys derived for it. `Model::only()`
returns a `$hidden` attribute, while `toArray()` and `except()` strip it:

- **Dropped when hidden**: `return $this->except([...])`, `$this->relation->except([...])` and whole-model delegation
  (no `toArray()`, or `parent::toArray($request)` returned or spread), which then also keeps only what `$visible`
  lists, a relation by its method name.
- **Kept**: `return $this->only([...])`, `$this->relation->only([...])` (as an inline shape, not a `Pick<>`),
  `$this->whenHas('column')` and a plain `$this->column` read.

`analyzeOnlyFilter()` is the one caller that passes `excludeHidden: false` to `buildModelDelegatedAnalysis()`. The
relation except branch drops hidden columns itself.

### Multi-model accessor unions reference each arm's own model

`RelationFilterHandler` types a filter on an accessor whose type is a union of models, such as
`Attribute<CrmUser|User, never>`, with one arm per model. Each arm tries the `Pick<>` first, so it keeps its model's
`#[TsCasts]` refinements. It falls back to its own inline shape when a key is not that model's published column. An
arm whose model overrides the filter publishes the override's return, as in `string | Pick<User, 'id'>`. An
override that resolves to `unknown` declines the whole filter.

The arms' FQCNs feed the positional import queues that
[AST engine § `addProperty()` is the only way a value becomes a property](ast-engine.md#addproperty-is-the-only-way-a-value-becomes-a-property)
describes, so two rules keep each arm's FQCN beside its own token:

- **Dedupe arms on the FQCN, never the rendered string**: `relationFilterModelReference()` renders `class_basename()`,
  so two `User` models picking the same columns render alike. A string dedupe would drop the second arm and its
  import. `WarehouseResource::$last_user_activity_by_partial` pins
  `Pick<CrmUser, 'id' | 'name'> | Pick<ModelsUser, 'id' | 'name'> | null`.
- **A declining arm adds only the FQCNs nested in its inline shape**: that shape spells no bare model name, so the
  arm's own FQCN would shift the queue onto the next arm. `WarehouseResource::$probe_mixed` pins
  `{ id: number } | Pick<ModelsUser, 'id' | 'phone'> | null`.

## The `when*()` family

[`ConditionalMethodHandler`](../../src/Ast/Handlers/Resources/ConditionalMethodHandler.php) maps each call against
`JsonResource`'s own signature with `CallArguments`, so a positional or named argument lands where Laravel binds it.
Its rules follow Laravel's `ConditionallyLoadsAttributes` and the global `transform()` helper:

- **No explicit default, optional key**: without a `default` argument the value can be a `MissingValue`, which Laravel
  removes, so the key publishes optional.
- **An explicit default makes the key required**: `explicitDefault()` reads the `default` the call binds, by position
  or by name, so a `null` written there counts. PHP allows no positional argument after a spread, so a bound default
  is the one Laravel gets, but past three arguments Laravel 12.0's `when()`, `whenAppended()`, `transform()` and
  `mergeWhen()` send a `MissingValue` for it, so with a spread or a fourth argument their key stays optional.
  `applyConditionalDefault()` then unions the default's type in through `ValueResult::unionResults()`, which carries
  its import channels. Joining the type strings by hand would emit a token with no import.
  The key stays optional when the value or the default can itself be a `MissingValue`, as in
  `when($c, $this->whenLoaded('author'), 'x')`.
- **A `MissingValue` passed on stays optional**: `ValueResult::unionResults()` makes a union optional when an arm is, so
  `??`, a ternary, `match` and a closure's several returns carry it, and `CoalesceHandler` counts the right operand only
  past a left that can be `null`. A form-request field absent from the request reads `null`, so `??` and a short `?:`
  replace it (`ValueResult::checkedOperand()`); a ternary or closure over it stays optional, as a direct read does.
- **An `unknown` arm is never unioned in**: an `unknown` default leaves the value arm's type, and an `unknown` value
  arm, such as `whenPivotLoaded()`'s or an untypable `whenHas()` or `whenAppended()` value, keeps the key `unknown`,
  since `T | unknown` is `unknown`. The key is optional only if the value arm is. A default left out is recorded in
  `DroppedUnionArms` as `conditional-default`; see
  [AST engine § Dropped union arms](ast-engine.md#dropped-union-arms) for the policy.
- **A default closure that needs more arguments than Laravel passes is skipped**: Laravel calls a default as
  `value($default)` with no arguments, except `transform()`, whose helper calls `$default($value)`. A closure requiring
  more parameters would throw `ArgumentCountError`, so `InspectsAstNodes::closureRequiresArguments()` keeps it out of
  the union, and the key keeps the value arm's type and optionality.
- **A `never[]` arm drops beside a list or the empty tuple `[]`**: a literal `[]` is `never[]`, since `json_encode([])`
  is `[]`, and a list already admits it. So `whenLoaded('children', $this->children, [])` is `Category[]`. Beside a
  `Record`, an object or a non-empty tuple it stays, as [AST engine § Redundant arms](ast-engine.md#redundant-arms)
  explains. The drop is sound only because `never[]` means provably empty; typing an empty literal as `unknown[]` would
  break it.
- **`whenNotNull()` and `whenNull()` test their value for `null`**: both call `when()` on `is_null($value)`.
  `whenNotNull()` strips the top-level `| null` from its value with `TsTypeString::withoutNullArm()`, which leaves a
  nested one. A closure or first-class callable is never `null`, so `whenNotNull()` always calls it, with nothing: the
  key is required and keeps what it returns, `null` included. `whenNull()`'s value arm is `null`.
- **`unless()` and `mergeUnless()` reuse `when()` and `mergeWhen()`**: negating the condition changes which arm runs,
  never either arm's type.
- **`mergeWhen()` and `mergeUnless()` merge their default**: `ResourceAstAnalyzer::analyzeMergeExpression()` reads the
  value and a passed default as branches through `mergeReturnBranches()`, so a key both set is required with both types
  and a key one sets is optional. An untypable side drops out of the union, as
  [a spread helper's branch does](#a-spread-helper-drops-an-untypable-branch). A closure's returned arrays, `[]`
  included, a returned variable the walk reads completely, or returns alone with no `unset()` it cannot name, and any
  other value `mergedValueAnalysis()` reads are branches: the resource's own model, as `Model::toArray()` writes it, or
  a whole array `analyzeArrayExpression()` reads, such as `$this->method()`. While sealing, a variable the walk reads
  partly is read again where each `return` sends it (`returnedThere()`), as a lenient branch or a skipped read whose
  keys join optional. `returnedClaim()` judges each read by the walk's record there: a removal's keys turn optional, a
  typed store under an unnamed key widens every key the call's reads name, and any other doubt declines the read. The
  merge call settles its reads together (`settlePerReturnReads()`): they stand, with their drops
  (`DroppedUnionArms::deferred()`) and seals, only where every `return` on either side was read and every other branch
  is complete; else `withoutPerReturnReads()` drops them all. The items before the call rule the rest, as Laravel sends
  an earlier item's key over a later merge's. An item that may send any value under a key the call names drops its reads
  (`LiteralMark::mayBeatLaterMerge()`): a merge open to more than typed stores and appends, a key the analysis cannot
  name or a spread not read whole. Past merges open only to typed stores or appends (`LiteralMark::mergedOpenTo()` and
  `mergedAppends()`), `widenedPastMerges()` widens each key the call sends by the stored types and each int-named key by
  the appended types; an append of no known type drops the call's int-named keys from its reads instead. A call open
  only so keeps the earlier merges' reads: `sentUnderAnyKey()` records beside it each key they name, optional, with its
  stored types, and an int-named key with its appended types too. Where it appends a value of no known type and an
  earlier merge names an int key, no claim before it stands. The same values passed without a closure merge alike, since
  Laravel merges `value($value)`. A side read as no array is an empty branch; one the analysis cannot read leaves the
  merge, and a variable holding it, not read completely. A key set before a merge keeps its value and presence, as
  `mergeData()` unions the merged keys after it; `MethodAnalysis::dropKeysHeldBy()` applies that rule, keeping each
  signature entry.
- **A `whenLoaded()` value arm takes `| null`** unless `ModelAttributeResolver::relationLoadsNull()` rules it out:
  Laravel returns `null` for a relation loaded as `null` before it reads the value. A to-many never loads `null`; a
  relation the model does not declare can, under `nullable_relations`, unless the value hands it to a resource's
  `collection()`, as `X::collection(...)` or `fn ($r) => X::collection($r)` does, since only a to-many relation fits
  that call.
- **`whenHas()`, `whenAppended()` and `whenExistsLoaded()` type from their value argument**: each returns
  `value($value, …)`. A closure's first parameter binds to `$this->{attribute}`, to the `{relation}_exists` flag or,
  for `whenAppended()`, to nothing. The attribute answers `whenHas()` and `whenAppended()` only for a value-less call or
  an `EnumResource` wrap, whose payload is the attribute's own enum, spelled as the wrap (`EnumWrapPayload`). A value
  the engine cannot type publishes `unknown`: the attribute's type is wrong for a value that transforms it.
  `whenExistsLoaded()` keeps its flag for such a value.
- **A skipped or literal `null` value publishes `null`**: none of those three swaps in an identity closure as
  `whenLoaded()` does, so `whenExistsLoaded('user', null, 'absent')` is `string | null`.
- **`whenExistsLoaded()` publishes `boolean`**: the type `ModelAttributeResolver` gives a model's own `*_exists`
  attribute, so a resource and its model agree on the flag.
- **A `whenAggregated()` aggregate follows the driver, and takes `| null` unless the model's declaration rules it
  out**: the model's own declaration of `{relation}_{function}_{column}` types it, else for `MIN()` and `MAX()` a
  user's `custom_ts_mappings` entry for the related column's type, else
  [`AggregateValueType`](../../src/Ast/Values/AggregateValueType.php) reads the related column's type and the connection's
  driver, so a decimal `SUM()` is `number` on SQLite and `string` on MySQL, else it is `number`. Any aggregate but a
  count is `NULL` over no rows, which Laravel returns before it calls a value closure; one whose function the call
  computes takes no arm.
- **`transform()` types from the callback**: the helper returns `$callback($value)` for a filled value, with the
  callback's first parameter bound to the value. A callable string or pair, or one whose value reads as such literals as
  `when()` reads it below, types as the union of the calls it names; any other callable that is no closure types as the
  value it is. Its default receives the value too, `null` arm included:
  `transform($this->rating, fn ($r) => 'x', fn ($r) => $r)` publishes `string | null`.
- **A first-class callable types as the call it stands for in a `value()` position**: Laravel calls the `Closure`, so
  `when($c, $this->label(...))` types as `$this->label()`. Anywhere else the key holds the `Closure`, which
  `json_encode()` writes as `{}`, so it publishes `Record<string, never>` and `ts:publish` warns.

`InspectsResourceCalls::$conditionalMethods` names the family a second time, for a resource constructed around a
conditional call, such as `Resource::make($this->whenLoaded(...))`, which publishes optional.
`ReadsNullablePayloads::resourceWrapType()` adds `| null` to a resource built around a payload that can be `null`,
such as `Resource::make($this->parent)`, and publishes `null` alone for a payload that is only ever `null`, such as
`new Resource(null)` or a parameter holding a `null` default, inside a resource only; a collection never takes either,
and neither does a payload a guard proves non-null ([AST engine § Narrowing](ast-engine.md#narrowing)). Nor does a wrap
in a `map()` body, unless a trailing `->all()`, `->toArray()` or `->jsonSerialize()` turns the mapped `Collection`
into an array: `JsonResource::filter()` recurses into arrays only (`AnalysisScope::$filtersNestedResources`).

Any other subject's `$this->when()`, and a `when()` or `unless()` on an object a body holds, is Laravel's
`Conditionable`, which returns `$callback($this, $value) ?? $this`, else `$default($this, $value) ?? $this`, else
`$this`. [`ConditionableCallHandler`](../../src/Ast/Handlers/Calls/ConditionableCallHandler.php) types it, required, as
the callback's and the default's values with the object's own JSON (`ValueResolver::resolveSerializedObject()`) in place
of a `null` either returns and of a default not passed. It calls any callable, so a callable string or pair reads as the
call it names, as `transform()` does. One whose value reads as such literals (through a ternary, `??`, `match`, a
local's writes, a literal key, a `$this` property, a constant or a method's literal return) reads as the union of those
calls (`CallableForms::calledCallables()`); any other reads `unknown`. Each callable is passed the object, with the
receiver it holds, and the condition as the caller reads them (`ParameterBinder::bindReadArguments()`), so neither a
parameter named like a variable either reads nor a write in its body changes them. It declines with fewer than two
arguments, which return a `HigherOrderWhenProxy`; on a model, a query or a relation
(`ReceiverClassResolver::conditionalQuery()`); on a class declaring its own `when()`; and where a call's value or the
object's JSON reads an `unknown` arm, drops an arm, or holds a closure Laravel hands back uncalled. A declined read
keeps neither the arms it dropped nor their warnings (`DroppedUnionArms::provisional()`); a warning added directly, such
as a first-class callable's, can remain.

A model-level `#[TsCasts]` wins over every rule here in the published file, because
`ResourceTransformer::applyOverrides()` runs after analysis. `Address` casts `latitude`, so check conditional typing
on a key no cast covers.

## `$this->resource` inside a relation closure is the resource's own model

Inside a `whenLoaded()` closure `$this` is still the resource.
[`PropertyChainHandler`](../../src/Ast/Handlers/Members/PropertyChainHandler.php) and `ReceiverMethodCallHandler` root
every chain at `$modelClass`, and `RelationCollectionChainHandler` and `StaticCallHandler` type a `$this->prop` call
from it too, never from the model the closure's parameter holds. A model that declares a real `resource` relation
reaches it only as `$this->resource->resource`. `ClosureResourceRootResource` pins a property chain and a method call on
`$this->resource` inside such a closure.

## Collection pipelines

Two handlers type a chain of collection operations.
[`RelationCollectionChainHandler`](../../src/Ast/Handlers/Collections/RelationCollectionChainHandler.php) takes a chain
rooted at `$this->{manyRelation}` or `$this->resource->{manyRelation}`; a `?->` on the proxy adds `| null` once.
[`CollectionPipelineHandler`](../../src/Ast/Handlers/Collections/CollectionPipelineHandler.php) takes one rooted at
`collect($arg)`, and reads the element type off `$arg` when it resolves to `X[]`; any other array `$arg` holds takes
only a `map()`, `all()`, and a leading `values()` or `keys()` that lists it. A top-level `|` declines, since the
elements could come from either arm, but for a `null` arm: `collect(null)` holds no items, as does `collect()` of the
`MissingValue` a `when*()` call leaves, so a list stays itself and a `Record` or a shape adds `never[]`. Both walk their
steps through `CollectionSteps::walk()`, which tracks whether the keys are still `0..n-1`. Once they are not, the
handler adds the object arm `json_encode()` emits, from `ArrayArms::keyedList()`. A bare `collect($arg)` is typed by
[`KnownFunctionCallHandler`](../../src/Ast/Handlers/Calls/KnownFunctionCallHandler.php): no argument is `never[]`, and a
constant is its element types. A list literal, bare or collected, is typed by
[`ValueResolver::resolveListLiteral()`](../../src/Ast/Values/ValueResolver.php).

Both read the steps that keep the items from `CollectionSteps`, so they agree on each; a relation chain adds `pluck()`,
`concat()` and a `first()`/`last()` terminal through the walk's hook. These rules hold around them:

- **`keys()` and `array_keys()` list the keys PHP holds**: a constant array's or a literal's own keys, read from the
  literal where each is a constant (`ValueResolver::literalKeys()`), else `ArrayArms::keysList()`'s `Record` key types
  and a list's numbers where the value is marked `listKeys`: a list literal, a `list<T>`, `array<int, T>` or
  `array<array-key, T>` docblock, or a collection's items. PHPDoc's `T[]` and `array<T>`, a native `array` and a cast
  take any key, so their list declines. An object literal's type and a `Record<string, unknown>` decline, since the
  engine prints a literal without the keys it cannot name, and so does any value marked `unnamedKeys`, a literal with
  such a key however it is reached. The walk takes one `keys()` before any `map()` and only while no step moved the
  keys, so `keyBy()->keys()` declines. `array_keys()` of an object declines, since PHP throws a `TypeError` on it; a
  `Collection` also warns, as `array_map()` does below.
- **A step that hides attributes declines**: `makeHidden()`, `setVisible()` and the others that drop what a model
  serializes leave models their interface no longer describes, so the walk declines them.

- **`values` restores `0..n-1`, and `all` keeps the keys**: `all()` hands back the underlying array, and a
  `Collection<X>` and its array both render `X[]`, so it is identity on the published type.
- **`concat($source)` is identity only on exact type equality**: anything but the receiver's own collection type
  declines the chain, since `Comment[]` joined with `Tag[]` is a different collection, not a longer one.
- **A `collect()` pipeline maps as `array_map()` does**: `BindsMapCallbacks::mappedArrayResult()` keeps each arm's
  keys, a list as a list, a `Record` or an object literal with its keys, and a value nothing types as
  `R[] | Record<string, R>`, unless the receiver resolver names it a list of one model, as a local whose join left a
  write out holds. Its parameter binds to the model the receiver resolver names for `$arg`, or that its value
  carries, in `$varModelBindings`, as a relation chain does; any other element as a value in
  `AnalysisScope::$varValueBindings`, and an element nothing types not at all, so the parameter's declaration binds.
  A parameter declaring no class also binds, in `$varDeclaredBindings`, the classes a property's `@var list<X>`,
  `X[]` or `array<K, X>` declares its elements as (`ReceiverClassResolver::elementClasses()`), so `$r->name` reads
  `X::$name`. All bind through one binder, as
  [AST engine § A closure parameter owns its name](ast-engine.md#a-closure-parameter-owns-its-name) says.
- **`array_map()` keeps one array's keys and lists two or more**: `KnownFunctionCallHandler` maps one array as a
  `collect()` pipeline does, and two or more into a list, each parameter bound to its array's element `| null`, as a
  shorter array pads with `null`. An element nothing types leaves its parameter what it declares, as with one array,
  and an inline `@var` around the call merges with what the body leaves partly `unknown`. A `null` callback returns
  the one array, or zips several into tuples. An object, a `Collection` included, declines, since PHP throws a
  `TypeError` on it, and a `Collection` records a warning naming the line and its `all()`. `array_values()` and
  `array_filter()` of a `Collection` warn the same way, yet keep its items' type. `array_values()` marks its list keyed
  0..n-1, so `array_keys()` of it lists numbers.
- **`data_get($target, 'a.b')` is the chain `$target?->a?->b`**: `KnownFunctionCallHandler` unions an explicit default
  in beside the chain's `null` arm, since `data_get()` returns the default only for a missing key. A key with a `*`
  segment declines, because it returns a list of every match.
- **`array_filter($a)` is `$a`'s own array, keys kept**: a list adds the `Record<number, T>` its gaps make, which an API
  resource re-indexes away, each member of a shape turns optional, and with no callback no value is `null`, so a
  null-only member drops. A `null` arm is left out, since PHP throws a `TypeError` on it. A tuple declines, and so does
  a shape whose kept keys may re-index into a list: an int key beside a named one, key `0`, or a key marked
  `unnamedKeys`. A shape that keeps no member sends `[]`, a gap
  [known gaps](../known-gaps.md#a-helper-that-returns-an-empty--on-one-path-publishes-an-object-shape-though--encodes-as-an-array)
  records.

`VariableHandler` types a `map()` over any other receiver, such as a local, a model parameter's relation, a query or
`getRelation()`, and peels a trailing `values()` or `all()` off a chain it can type or a variable whose element the
receiver resolver does not name.
[AST engine § The honest ordering inventory](ast-engine.md#the-honest-ordering-inventory) records when, and why it
agrees with `CollectionPipelineHandler`.

## Inline-array spreads become intersection arms

In a nested array literal, [`InlineArrayHandler`](../../src/Ast/Handlers/Values/InlineArrayHandler.php) turns a spread
into an arm of an intersection instead of flattening its keys. `InlineArrayHandler::classifySpreadArm()` recognizes four
kinds:

- **Resource arm**: a spread of one named resource, such as `UserResource::make($m)->resolve($request)`, never an
  array or collection of one.
- **Model arm**: `$var->toArray()` on a closure-bound model, or `$this->relation->toArray()` along real relations.
- **Collection arm**: `$var->toArray()` on a to-many `whenLoaded()` parameter, or a relation chain that ends to-many.
  It publishes `Record<number, User>`, because spreading a collection renumbers its elements from 0.
- **Object arm**: any other value typed as one object, such as a `Record<string, string>` cast or a relation's
  `Pick<User, 'id'>`. It joins as that type, with the imports the value carries. So does a resolved resource whose keys
  Inertia sends restated, an intersection, which the top level flattens as a resource arm by its `resolvedFqcn`. The
  item loop reads some in place instead (`ArrayShapes::of()`, behind `InlineArrayHandler`'s by-value gate, recorded by
  `ShapeSpread`): a value typed as one object or a union of objects, maybe beside `[]`, writes its named keys where it
  stands, an open one's too, and a string map may write each key before it. Only where a later arm follows does such a
  spread stay an arm, and a held key that a later resource, model or collection arm writes is that arm's, as
  [one fold per literal](#one-fold-per-literal) decides.

`InlineArrayHandler::planArms()` classifies each spread once, before the item loop, and decides which stay arms; the
loop records them in the literal's fold, which hands the print its arm list (`MethodAnalysis::spreadArms()`).

`$this->toArray()` and the other spreads `analyzeReturnArray()` already flattens are not arms. At the method's own top
level, the same classifier flattens the spread into the resource's keys instead. A resource arm gives its properties,
a model arm its published columns and appended accessors, and a collection a `[key: number]: Model` member. An object
arm names no class to flatten, so it is left out there, unless the item loop writes its keys in place.

Each arm is `Omit<>`'d against every explicit key and every later arm's `keyof`. PHP's `[...$a, 'k' => $v]` lets the
later write win, while TypeScript's `&` intersects both and makes a disagreeing key `never`. Three rules follow:

- **The subtraction is unconditional**: `Omit<T, K>` does not require `K extends keyof T`, so
  `ShapePrinter::armPrints()` needs only a later arm's name, never its shape.
- **A collection arm is never subtracted, and never subtracts**: its keys are indexes, and every other key is a
  string. The one collision left is a numeric key beside it: the arm keeps
  `[...$members->toArray(), '0' => true]` as `Record<number, User> & { "0": boolean }`, and the publisher's
  [re-index](#numeric-keys) sends `(User | boolean)[]`.
- **Arm order is source order**: every kind travels in one list, split by kind only when imports are dispatched.
  Resource arms go on `embeddedResourceFqcns`, model and collection arms on `embeddedModelFqcns`, and an object arm's
  classes on the import channels its value carried. Grouping by kind any earlier would subtract against the wrong
  arm. `NestedResourceSpreadResource`'s `members_model_then_resource_spread` and `members_resource_then_model_spread`
  pin both directions.

PHP's array union `$a + $b` keeps every key `$a` sets. In value position
[`BinaryOpHandler`](../../src/Ast/Handlers/Operators/BinaryOpHandler.php) types it as the one literal
`InspectsAstNodes::arrayUnionLiteral()` builds, or, where a local operand's read sees several literal writes, one
literal per write, joined. With every key a literal, that literal holds the items PHP keeps, in PHP's order, so int keys
come out as the runtime sends them. Otherwise it is `[...$b, ...$a]`. An operand the literal cannot read from its syntax
is spread as the value it resolves to, so an object joins as an object arm, and an untyped one as
`Record<string, unknown>`, since PHP throws on `+` unless both sides are arrays. For the same reason a nullable list
operand is spread without its `null`, and two nullable lists add `number`, as PHP adds `null + null` as `0`. With no
array on either side, `+` stays `number`. As a whole return, `analyzeArrayExpression()` reads each side and joins them
through `ArrayUnion::plus()`, as `+=` does: the right's value lands only on a key the left may leave unset.

A model arm names the bare model interface, which is a floor, not an exact match. It matches `attributesToArray()`,
since the `model-split` template renders columns and appended accessors into that interface. It omits the relations
`relationsToArray()` adds, which depend on what is loaded, and it keeps `$hidden` columns unless `exclude_hidden` is
set. Only this collector reads `$var->toArray()` as a model, so a model's `toArray()` in value position gets no shape.

## One fold per literal

`analyzeReturnArrayItems()` records every key each item writes into a
[`LiteralWrites`](../../src/Ast/Analysis/Fold/LiteralWrites.php), with whether the item may leave it unset (`absent`) or
writes a value Laravel may remove (`removed`), and whether a merge call wrote it. At the end of the literal, before the
reconcile, [`LiteralFold`](../../src/Ast/Analysis/Fold/LiteralFold.php) decides each key once as PHP builds the literal
and, where `Reading::filtersBodyOf()` holds, as `filter()` lifts each merge over the keys after it; `applyTo()` writes
the key from every value it can send, joined by `ShapeJoin::value()` with every class kept, beside the arms its
print keeps. The last map's arm takes in every earlier map's value, a map that may be `[]` prints only so joined, and a
map's arm after another item stays only where every key fits its value. A merged literal is read through the same loop.
A key's slot sits where its first write landed on each path, so a first write that may not land lets a merge before the
next one win there; the fold test replays what the real `resolve()` sent for 7380 sequences
(`tests/Unit/Ast/Fixtures/fold-oracle.php`).

`LiteralFold` reads positions and presence, never types, so a gap or an open marker rides its source's text into the
key. In the [gap mode](#the-gap-mode), a key the join types without a later source's untyped value keeps a gap for it
(`fold-join`), and a union of objects written in place gives a key one of its objects leaves untyped a gap
(`union-spread-key`, `ArrayShapes`), so the `@return` types what those writes may send.

Once `applyTo()` has written the fold, `VariantReader::read()` reads the same `LiteralWrites` for the keys that follow
a sibling key's value, and sets `$analysis->variants`. It reads every literal, top level and nested, and leaves the
rows `applyTo()` wrote as they are ([Variants](variants.md)).

## Resource classes a value names

### `toResource()` convention guesses are gated on the published set

`Model::toResource()` and `Collection::toResourceCollection()` reach a resource three ways: an explicit class argument,
a `#[UseResource]` or `#[UseResourceCollection]` attribute, or Laravel's naming convention. Only the convention invents
a class name. `InspectsResourceCalls::isResourceClass()` accepts any class that exists, including a `#[TsExclude]`d or
third-party resource that gets no file, and its import would name a missing module. So every site that invents a
candidate also checks [`PublishedResourceRegistry`](../../src/Cache/PublishedResourceRegistry.php);
`ResourceCollections::isPublishedResource()` is the one predicate, and
`InspectsResourceCalls::isPublishedResourceClass()` delegates to it. These are the sites:

- the candidate loop in `GuessesModelResources::resolveResourceForModel()`
- both naming loops in `GuessesModelResources::resolveResourceCollectionForModel()`
- the naming-convention pick of `ResourceCollections::collectedElement()`, the one resolver every `#[Collects]`
  caller shares, where an unpublished pick collects nothing rather than fall through to `FooResource`

A class the developer wrote down stays on `isResourceClass()`: an explicit argument, `#[UseResource]`,
`#[UseResourceCollection]`, `SomeResource::make()` and `new SomeResource()`. `#[Collects]` and `$collects` are taken
as written too, unless they name no API resource ([`#[Collects]` and `#[PreserveKeys]`](#collects-and-preservekeys)).

The registry fails open: while it is empty, `isPublished()` answers `true`, so `RunnerForSource`, which never
registers, analyzes without narrowing. `Runner::run()` and `RunnerForSource::run()` reset it first.
`Runner::generateResources()` registers the whole collected list before generating, because a resource may reference
one collected after it. The registry is process-static, so `Tests\TestCase::setUp()` resets it too.
Models have the same check through `PublishedModelRegistry`, which a source run does fill. See
[ModelAttributeResolver § Models a run publishes](model-attribute-resolver.md#models-a-run-publishes).

In the modular files a leaked guess fails `tsc` with TS2305 or TS2724, or with TS2307 when the run writes nothing into
the guessed class's directory. In `laravel-ts-global.ts` it fails with TS2304 or TS2552. `unimportable-token-gate.sh`
counts each of them, TS2307 in its relative-specifier sub-gate; see
[type-inference gates](../testing/type-inference-gates.md). `ResourceAstAnalyzerTest`'s published-set tests pin the
check itself with the `#[TsExclude]`d `AttachmentResource`, `AttachmentCollection` and `LedgerResource` fixtures.

### A morph union binds every target, and `toResource()` unions their resources

`ConditionalMethodHandler::analyzeWhenLoaded()` binds a `morphTo` closure parameter to every target, in
`AnalysisScope::$varClassBindings`, and a variadic one to the list of them, its element never `null`
(`ImageSubjectsResource`). `ToResourceHandler` then maps each target model to its resource and publishes the union,
such as `reviewable?: ArtistResource | VenueResource`, reporting the classes on `embeddedResourceFqcns`. A relation that
can load as `null` adds the arm every `whenLoaded()` value takes, so `ImageReviewResource.reviewable` ends in `| null`.
The union is all or nothing. If one target has no resource, the key stays `unknown`, since a union missing an arm is
wrong for that arm, not vaguer. Its order is the morph-target order, which sorts by model FQCN or follows a
`@return MorphTo<X|Y>` docblock, never by resource name.
`MethodAnalysis::addProperty()` also queues the union's classes under the property in `inlineResourceFqcns`, one per
token, and `InlineObjectResult` builds the same queue for an inline array. `ImageReviewResource` pins both.

### `#[Collects]` and `#[PreserveKeys]`

[`ResourceCollections`](../../src/Ast/Resources/ResourceCollections.php) holds a collection's facts for the analyzer and the
handlers alike: `collectedElement()`, `preservesKeys()`, `listValue()`, `listType()` and `reindexesNumericKeys()`.
`collectedElement()` reads `Illuminate\Http\Resources\Attributes\Collects` behind `class_exists()`, because Laravel 12
has no such class; see [version-guarded Laravel classes](../laravel-version-guards.md). It follows Laravel's
`collects()` order, and a pick that is no API resource, where Laravel throws a `LogicException`, collects nothing and
adds an analysis warning. `AnalysisScope::seedCollectionFacts()` seeds a scope's `$collectedElement` and
`$reindexesNumericKeys` from the runtime class, once a run per class, so `$this->collection` and `$this->resource`'s
items carry the one element Laravel sets both to. A collection is backed by no model, whatever its docblock or
`#[TsResource(model:)]` names: `ModelClassResolver::resolve()` returns `null` for it.

`preservesKeys()` honors both `#[PreserveKeys]` and `public $preserveKeys = true`.
`ValueResult::collectionListType()` is the one place that spells a collected list: `Record<string, R>` when the
collection keeps its keys, else `R[]`. `ResourceCollections::listValue()` is that list as a value, on the element's
import channel, and `unknown[]` without an element; `only()`/`except()` on the items spell it once with `false` and
once with `true`, since those keep the keys they filter by. `listType()` spells the list alone where a site names its
API resource, keyed by the class Laravel reads the keys off, such as `SomeResource::collection()`'s `SomeResource`.
A site that spelled the list itself would keep emitting `R[]` for a keyed collection, and only a fixture of that exact
call shape would notice.
`grep -rnE 'collectionListType\(|ResourceCollections::(listType|listValue)\(' src/` lists the sites.

A `ResourceCollection` subclass nested by `new`, `make()` or a guessed `toResourceCollection()` is
`ResourceCollectionBody::nestedValue()`. While the run publishes it and its `toArray()` does not send the collected
list, it publishes its own type, the body Laravel sends; otherwise the list over its `collectedElement()`, keyed by
its own `preservesKeys()`. An excluded one keeps that list, so no import names a missing file. Over an empty receiver
the guess builds a plain `ResourceCollection` first, so [`EmptyReceiverGuess`](../../src/Ast/Resources/EmptyReceiverGuess.php)
adds `never[]` beside a guessed collection's own type, and in a prop or shared value that plain collection's response,
unless the guessed one's response is the plain list under the same wrap key.

`InertiaResourcePropHandler` types each API resource spelling, in a prop or a shared value at any depth and inside a
lazy prop wrapper, as its `toResponse()` data, which [`ResourceResponseType`](../../src/Ast/Resources/ResourceResponseType.php)
builds. A single resource and a body without the live wrap key sit inside that
key, such as `{ data: R }`, unless [`ResourceResponseBody`](../../src/Ast/Resources/ResourceResponseBody.php) finds the body
already holds it; `EnumResource` declares `$wrap = ''`, so its `make()` stays bare and publishes `AsEnum<typeof X>`
on a page as in shared data, with `| never[]` for the `[]` a null enum sends where no `filter()` runs; the route file
imports the const with `import type`.
`toResourceCollection(EnumResource::class)` is `EnumResource::collection()` over the receiver's items, the argument of
a `collect()` receiver included. Over items naming no enum it publishes `{ data: unknown[] }`, since
its nested value, `EnumResource[]`, names a type no run publishes. A payload's paginator kind is read from the classes
`ReceiverClassResolver` names it as, else from its type, else from the paginator a setter such as `withQueryString()`
is called on. Over a paginator, a collection's own body sits beside the pagination blocks of the payload's kind, and an
anonymous or flat one is that kind's paginator response, such as `JsonResourceSimplePaginator<R>`, keyed by
`preservesKeys()`; `TolkiTypes::RESOURCE_PAGINATION` names both per kind. A payload of several kinds, or sometimes none,
publishes each. A JSON:API resource is its document ([above](#jsonapi-resources)), and its collection the bare list once
`withoutWrapping()` empties the shared key.

### A method called on a new resource types its payload

`StaticCallHandler` types a method called on `new self($x)`, `self::make($x)` or a chain of them. A method that returns
the same instance keeps the receiver's type, the wrapped value's `| null` included, plus `| null` for a nullable return.
It says so with a native `static`, `self` or the class name, or with a docblock `@return $this`. Otherwise the method
body is the payload. `spreadAnalysis()` analyzes it, and `InlineObjectResult::of()` prints it.
An empty analysis declines, since `{}` would claim the payload has no keys. Either way the method is the one PHP calls
from the body: the declaring class's own private one on an instance of it or a subclass, over a public namesake, else
the receiver's (`AnalysisScope::memberClassOf()`).

Three answers are possible, and only the last is right. Do not change it to the receiver type:

| Emitted type | Verdict |
| --- | --- |
| `FluentSelfResource`, the receiver type | Wrong. The instance never reaches the payload, so this promises keys the response does not have. |
| `unknown` | The floor. True, but it tells the frontend nothing. |
| `{ id: number }`, the method body | Right. `FluentSelfResource::summary(): array` returns `['id' => $this->id]`. |

Only a class the body builds as itself is in scope: `spreadAnalysis()` reads the method on that class, with `$this` as
it, the declaring class for `new self` and the runtime class for `new static`, `static::make()` and `self::make()`,
known since a build is exact, unless it is the class `static` stands for, which is known only where the scope's runtime
class is (`AnalysisScope::builtRuntime()`). A built collection's items, read as the ones `$this->resource` holds in the
analyzed body, are the API resource its own `collects()` picks, which Laravel's `collectResource()` maps them into,
unless the analyzed class's element already is one; a built class that picks none, or an element the run cannot name,
keeps the analyzed class's (`AnalysisScope::seedBuiltElement()`). The keys stay the analyzed class's too, since its
`filter()` re-indexes what the method returns. A foreign receiver such as `new CategoryResource($x)->summary()` keeps
the `unknown` floor instead of the analyzer's own same-named method; `FluentSelfResource::foreign_summary` pins that.
`resolve()` is exempt, since it is Laravel's serializer: `new SomeResource($x)->resolve()` publishes `SomeResource`, as
`SomeResource::make($x)->resolve()` does, never with the wrapped value's `| null`. Where Inertia reads it, each key it
sends otherwise is restated over that type ([AST engine § Inertia profile](ast-engine.md#inertia-profile)).

## Numeric keys

A numeric key goes through two layers:

- **Key spelling**: every literal key publishes as the key `json_encode()` writes, whatever the subject, so `42 =>`
  and `'6' =>` print `"42"` and `"6"`. A literal whose stored keys run 0 to n-1 is a list, which
  `ValueResolver::resolveListLiteral()` types.
- **Re-index**: an API resource sends an array whose keys all pass `is_numeric()` as a list, at any depth, and keeps
  every key beside a named one. `reindexNumericKeyedArrays()` rewrites the property types once, at the publisher, with
  the publishing class's preserve-keys flag, since an inherited `toArray()` runs under the subclass's `$preserveKeys`.
  Each key's queues and declared slots keep to the tokens its new text spells (`MethodAnalysis::rewritePropertyTypes()`,
  `TokenSlots::retyped()`).
  `ResourceTransformer::runAstAnalysis()` calls it, as do `AstEngine::analyze()` for a `toArray()` and a spread
  `R::make()->resolve()` arm, which runs `R`'s own filter. A key a method cast types keeps the cast, and a key whose
  result carries `keepsKeys` keeps its keys, since the filter never enters an object. `collect()` sets it, as does
  `ValueResolver::resolveSerializedNew()` for each `new` it types. A class's override answers there ahead of the string
  and `Arrayable` rules, unless the class is a model or an API resource. `toTsType()` sets it on a class's own JSON
  shape, which `ReflectedTypeAcceptor` and the model attribute reads carry. `Model::toArray()` writes an `Arrayable`
  value as an array, so a delegated or spread model drops it there (`ModelAttributeResolver::serializesAsArray()`). A
  union carries it when each arm that holds an object literal or a `Record<number, …>`
  (`TsTypeShape::holdsKeyedObject()`) does, since the re-index rewrites no other arm. So does an inline literal with a
  key that is not a number and no spread, when each member holding one does (`ShapePrinter::keepsMemberKeys()`):
  the filter keeps a named key's keys.

`DepotTierResource` and its preserve-keys subclass `DepotTierKeyedResource` pin both layers.

## Interpolated keys

`ReadsReturnedVariables::collectVariableArrayAssignments()` publishes a key built from literal text around a variable,
such as `$data["{$name}_label"] = …` or `$data[$name.'_label'] = …`, as a template-literal index signature:
``[key: `${string}_label`]``. `InspectsAstNodes::resolveKeyName()` does the same for such a key written in a returned,
merged or nested literal. `InspectsAstNodes::interpolatedKeyName()` maps the parts to `IndexSignatureKey::fromParts()`,
which needs both a literal and a dynamic part and declines a literal part holding a backtick, because
`IndexSignatureKey::is()` has no escape for one.

Each literal part is escaped the way TypeScript reads template text: a backslash doubled, `${` as `\${`, and a carriage
return as `\r`. Written raw, a backslash would fail to compile (TS1125, TS1337) or match other text, and a CR would
read as a line feed. `IndexSignatureKey::literalSegments()` undoes all three.

A literal key whose text reads as a signature, `'[key: string]'`, is left out by `InspectsAstNodes::literalKeyName()`
with a warning, because printed bare it would type other keys.

A `#[TsCasts]` key may name such a signature by another spelling. `JsEmitter::castTargets()` decides which signature
it retypes, as [support helpers § `JsEmitter`](support-helpers.md#jsemitter) describes.

The key is never optional, since `[key: T]?:` is a syntax error. Its value gains `| undefined` instead, through
`ValueResult::asIndexSignatureValue()`; an optional `#[TsCasts]` on a signature is settled the same way, through
`JsEmitter::signatureSafeMember()`. Nested shapes and broadcast events print a signature bare, as resources do. The
`| undefined` is there for two reasons:

- **Runtime accuracy**: a key matching the pattern is not guaranteed present.
- **Consumer builds**: under plain `strict`, without `exactOptionalPropertyTypes`, a signature beside an optional
  named key it covers fails TS2411 unless its value admits `undefined`.

This repo's `tsconfig.json` sets `exactOptionalPropertyTypes`, so the workbench compiles either way. That is not
evidence the `| undefined` is redundant.

A value the body cannot type reaches `ReturnShapeRefiner` as `unknown | undefined`. The refiner treats that type as
unfilled for a signature name only, fills it from `@return array<string, V>`, and adds `| undefined` back. A
`@return array{…}` shape names literal keys only, so it never fills a signature. The body's own value stays in the
entry's `bodyType` and the fill in its `fillType`, for the reconcile below.

### Index signatures are reconciled with the keys beside them

TypeScript checks a signature against every named key it covers (TS2411), and against each signature it covers
(TS2413). So `IndexSignatureReconciler::reconcile()` joins to a signature's value the value of everything it covers,
classes included, and keeps a docblock's fill only where all of that joins. It runs wherever the keys beside a signature
are all known:

- **In the analyzer**: at the end of `analyzeReturnArray()`, and again after the refiner and `#[TsCasts]` in
  `analyze()` and `analyzeThisMethodSpread()`.
- **In each publisher**, which passes the casts it writes over the keys itself, with their `optional` flags:
  `ResourceTransformer::runAstAnalysis()` the class's and the model's,
  `BroadcastEventTransformer::transformProperties()` the event's, `InertiaPageAnalyzer::buildPageData()` the action's,
  `InertiaSharedDataAnalyzer::buildResult()` the middleware's, and `layJsonApiAttributeCasts()` the ones a JSON:API
  resource lays over its attributes. `AnalysisComposer::compose()`, for `AstEngine::analyze()`, passes none. A
  method's own cast is never passed: it is one more value of its key, on the row's `casts` channel, so its signature
  joins like any other, in whichever reconcile first can. The two transformers also pass whether the interface has an
  extends clause, from `#[TsExtends]` or a `ts_extends.*` config entry. A passed key counts with the cast's text and the
  classes of its own value that text spells, never an import the cast brings. After the reconcile, every publisher fits
  the key's channels to that text through `CastChannels::fit()`; see
  [`#[TsCasts]` overrides](ts-casts.md#a-cast-is-final-for-its-key).

It reads the keys as they will be published. A named key counts once, by its last entry, since a later write replaces
an earlier one, and a cast key counts with its cast type. No signature covers a variant row: it prints as an arm of
an intersection, which TypeScript checks against none, though a conflict inside one of its objects still warns. Every
entry of a signature's own name counts, with its own value: its `fillType`, else its `bodyType`, else its type, so a
covered key a cast retypes leaves no earlier arm.

The two Inertia publishers name the props they print in another form (`unsent`): a dotted key, and the key it is written
into, whose object `DottedTopLevelKeys::nest()` joins to each signature over it. Such a prop joins nothing and conflicts
with no signature beside it, though a conflict inside its own value still warns. Shared data drops the body's `errors`
before the reconcile, as `@inertiajs/core` types it, unless a cast or the docblock types it.

[`SignatureCover`](../../src/Ast/Arrays/Print/SignatureCover.php) says what a signature covers, as TypeScript checks it:

- a template signature covers each key its pattern matches, where `${string}` matches any run of characters, the empty
  one included, and each other template signature all of whose keys its pattern matches
- `[key: number]` covers each name JavaScript prints a number as: `-1`, `NaN` and `1e+21`, but not `1.0` or `1e3`
- `[key: string]` covers every key and every other signature

A signature that covers another covers at least as much as it does, so the ones that cover least settle first, and each
reads the values the ones it covers end with. Two spellings of one pattern, as with two variables side by side, cover
each other: the first to settle reads every entry of the second.

Each signature then gets one outcome:

- **Union**: when its entries and everything it covers can join, the entries fold into the first, typed with every arm,
  each class still behind its own token. A template signature's value ends in `| undefined`; another one's holds
  `undefined` only where a covered key may be absent or holds it. The named keys keep their own types.
- **Put back**: when an entry, a covered key or a covered signature cannot join. Each entry a fill or a union changed
  goes back to its `bodyType`, which for a union holds its entries' body values joined where they can join; then the
  entries fold into the first where those values can join. The fill stays in `fillType`, and the next reconcile re-arms
  it before it decides.
- **Left alone**: a signature with no other entry that covers nothing, or whose own value is `any` or `unknown`.

Under an extends clause each signature starts from its `bodyType` instead, as a fill may refuse a key the interface
inherits. A union still forms there: it only widens the body's value, so it admits whatever that value admitted.

A publisher passes its subject, so [`SignatureConflicts`](../../src/Ast/Composition/SignatureConflicts.php) warns about
the keys the settled types still leave beside a signature they do not or may not fit (TS2411, TS2413), at any depth of
an object type, by path (`row.x_a`, `rows[].x_a`). A signature that kept its own value names only the keys that kept the
union out; where none did, or a publisher's cast types the signature, a key warns only where
[`CertainMisfit`](../../src/Ast/Composition/CertainMisfit.php) is sure `tsc` rejects it. A cast's text names the classes
the signature's own value holds; any other name in it settles nothing. One model is no misfit under another whose
columns it has, as `tsc` compares the columns and not the class
([`ModelInterfaceKeys`](../../src/Ast/Composition/ModelInterfaceKeys.php)). Inside an object type, a JSON:API resource's
`attributes` included, the text does not say which signature a cast types, so a key nothing types hides the typed
misfits beside it until it has a type. The analyzer passes no subject, since a later write or cast may still make a key
joinable.

A key cannot join a union when any of these holds:

- its type has a top-level `unknown` arm, which would swallow the typed arms
- it holds a token `shapeValueHasUnimportableToken()` rejects, such as a cast's class name, that no channel of its own
  imports; a string or number literal and a template literal's text are fine

A signature a publisher's own cast types joins nothing: that text publishes as written. Only the object Inertia nests a
dotted prop into joins it, as that object is made after the reconcile (`DottedTopLevelKeys::nest()`).

One analysis is reconciled several times, and is merged, joined and sliced in between, so what a reconcile added must
come off again. The row keeps the signature's own value for that: `fillType` and `bodyType` its text, and
`ownChannels` the classes behind it, set only where the published value's differ. `KeyValue::uncovered()` reads it
back. So a pass that judges, retypes or forgets a key by its classes or its text runs through
`IndexSignatureReconciler::overOwnValues()`, which shows it each signature's own value and joins again after: a
helper's unpublishable members, a declared fill read class-less, a resource's re-indexed arrays and an event's
`Partial<>`. A merge of two entries of one pattern, which share one channel set by name, stamps each row with its own
first (`MethodAnalysis::sideBySide()`, `ShapeWrites::apart()`) where one names a class or their casts differ, so
neither's token takes the other's class, nor its value the other's cast.

`bodyType` is how a later conflict finds the body value. The refiner sets it on a fill, and a union sets it
to its entries' body values joined, or to the last entry's where they cannot join. `mergeReturnBranches()` unions it
across branches, and a method's `#[TsCasts]` clears it, since that type is the app's own. `fillType` follows it: the
refiner sets it, a union and a put-back fold keep their entries' fills joined, `mergeReturnBranches()` unions it, and
a method's `#[TsCasts]` clears it. `SamePatternKeysResource` and `SignatureCoverResource` pin the unions, and the
test-only `SignatureClassesResource`, `IndexSignatureConflictResource` and `SamePatternDeclinedResource` pin the merges
and the conflicts.

## Import dispatch rules

A reflected type becomes an engine result only through `ReflectedTypeAcceptor::accept()`, which holds one invariant:
a type token never outruns its import. A result naming a class the package cannot import is rejected whole, and the
value degrades to `unknown`.

| Reflected shape | Accepted? | Dispatch channel |
| --- | --- | --- |
| Primitives and their unions (`string`, `int \| null`) | yes | none needed |
| One enum | yes | `directEnumFqcn`; an enum channel carries the enum behind each `…Type` or `…Kind` token |
| Several enums (`Status\|Priority`) | yes | `embeddedEnumFqcns` |
| One `Model` subclass | yes; a method return then declines an abstract, `Illuminate\` or unpublished model | `modelFqcn` |
| Several `Model` subclasses | yes | `embeddedModelFqcns` |
| Models and enums together (`Order\|Status`) | yes | `embeddedEnumFqcns` and `embeddedModelFqcns`, never the single-entry channels |
| A `#[TsType(import: ...)]` class | yes | `customImports` |
| A composed class, whose override joins two or more | yes | `customImports`, keyed by `ComposedClassTypes::marker()` |
| An `EnumResource` wrap an accessor returns (`AsEnum<typeof C>`) | yes | `embeddedEnumResourceFqcns` from `wrapConstFqcns`, one per `typeof` token; `wrappedEnumFqcns` |
| A non-`Model` class token, one `toTsType()` did not turn into a shape | **no**, `unknown` | none: no published file to import |
| `void`, `never`, `unknown`, `unknown \| null` or an empty type | **no**, `unknown` | none: no TypeScript shape |

A single-entry channel needs exactly one FQCN of its kind and none of the other kind, so a union of models and enums
always rides the multi-entry channels. Every class token must be a `Model`, or the whole result is rejected. Keeping
the enum half of `Order|SomeDto` would still leak the unimportable `SomeDto`.

A composed class's marker is not a module specifier. Every publisher keeps it in the imports it stores, which
`composedClassTypes()` reads back from a cached snapshot, and turns it into the path of the class's namespace directory
with `ComposedClassTypes::importPath()` only as it writes its import lines. `AnalysisImports::build()` keeps it too, so
the event, metadata and shared-data code that calls it resolves it there.

### The reverse direction: a result carried back into a `TypeScriptTypeInfo`

[`ResultTypeInfoBridge::toTypeInfo()`](../../src/Ast/Values/ResultTypeInfoBridge.php) is the inverse, for a consumer such as
`AccessorBodyAnalyzer` that needs an engine result in the model layer's `TypeScriptTypeInfo`. It imports only through
the five channels the acceptor writes, `directEnumFqcn`, `modelFqcn`, `embeddedEnumFqcns`, `embeddedModelFqcns` and
`customImports`, and through the const queue, `embeddedEnumResourceFqcns`, which it hands on as `wrapConstFqcns` for the
consts a wrap's type spells. It unions `customImports` rather than replacing them. It also copies `wrappedEnumFqcns`;
the acceptor and the model-attribute readers carry both wrap channels back, so a resource reading the accessor imports
its consts. It copies facts only the model reads: `enumTokenFqcns`, the enum behind each enum token where two of its
enums share a name, and `sendsEnumScalar`, which keeps the alias in its `…Resource` interfaces
([AST engine § Redundant arms](ast-engine.md#redundant-arms)). Reading any other channel, such as a resource channel,
changes behavior and needs its own audit.

The bridge merges the classes the result names, replaces the merged type with the result's, and drops the merge's
`classTokenFqcns`, which queued the old type. Where the result spells one name for two classes, it sets the result's own
queue instead, unless that queue outruns its tokens.
[Import name registry § Rewriting aliased type references](import-name-registry.md#rewriting-aliased-type-references)
states the queue's contract. `Handover::parties` pins it through the model file, a resource that reads the accessor and
one that delegates.

### `directEnumFqcns` holds two kinds of entry

`MethodAnalysis::addProperty()` keys `directEnumFqcns` by property name for a value's own `directEnumFqcn`. It also
self-keys each FQCN of the value's `embeddedEnumFqcns`, through `DispatchesFqcnResults`. `modelFqcns` and
`nestedResources` mix the same two kinds. A consumer that tests a key must treat only property names as properties.

### A resource's imports follow its published types

`ResourceTransformer` fits the analysis's imports to the types it publishes. It tests each name with
`TsTypeString::typeNameOccursIn()`, because an unused import fails `tsc` with TS6196 under `noUnusedLocals`. Two
steps depend on it:

- **After a `#[TsCasts]` override**: `pruneOverriddenAnalysisImports()` and `pruneOverriddenEnumImports()` drop each
  model, resource, `#[TsType]` and enum type import that no property type or extends clause still spells, and
  `keepWrittenInlineWraps()` keeps only the wrap consts a key's type still spells after `typeof`, so a cast that
  displaces a wrap imports no const. Before aliasing, `keepSpelled()` keeps a class for a key whose type spells it only if
  that key's import channels carry it or no other class of its name, so a class no key reads forces an alias only
  where a type or an extends clause spells its name with no class of that name behind it.
  After aliasing, `pruneUnspelledImports()` drops each import whose local, aliased name no type spells.
- **After the resource's own `only()` or `except()`**: `FiltersModelAttributes::filterAnalysisByKeys()` rebuilds the
  analysis from the kept keys alone: their properties, their enum and model channels with the per-key queues, and the
  `#[TsType]` imports their types spell. A key naming two enums or two models imports and aliases each, through
  `analyze()` too, and a left-out key's classes force no alias (`OnlyTwoClassAccessorsResource`,
  `ExceptAppStatusesResource`). `resolveMultiClassAccessorFqcns()` and `resolveMultiEnumAccessorFqcns()` import back,
  by the key's name, which is the attribute's own, what no per-key queue covers. A class or a `#[TsType]` import comes
  back only while the key's type spells it, and for a cast key only what its text spells and its import does not
  bring. The `Stockroom` and `Bulletin` resources pin these reads.

The token test matches a name wherever it stands, inside a string or a comment too, so it can keep an import that ends
up unused; see
[known gaps](../known-gaps.md#a-tscasts-value-that-spells-an-imported-name-inside-a-string-template-or-comment-keeps-the-import).

### `mergeReturnBranches()` carries every `MethodAnalysis::merge()` channel, plus two flat scalars

`mergeReturnBranches()` is public for `InertiaPageAnalyzer`, which merges one component's renders through it, and
delegates to `BranchJoin::joinInto()`, which joins the branches' shapes with `ShapeJoin::exclusive()`; a literal's fold
joins a key's sources with `ShapeJoin::value()`. A key several branches set joins by `KeyValue::joined()`, which a
field-by-field merge cannot express. The rest joins by `MethodAnalysis::merge()`'s rules, restated over shapes in
`ShapeJoin`, so a channel added to `merge()` is added there too, beside the lift and the lowering.

The inline queues are never deduped, in `merge()` as in `addProperty()`, for the reason
[AST engine § `addProperty()` is the only way a value becomes a property](ast-engine.md#addproperty-is-the-only-way-a-value-becomes-a-property)
gives. Dropping duplicates would be lossless only when a queue is its distinct FQCNs in first-appearance order,
followed by repeats of the last one, and nothing holds a resource to that shape. `BranchedInlineFqcnResource` pins the
branch merge, and `ChildInlineFqcnResource` a spread parent.

`ValueResult::mergeUnion()` is the one producer that skips a repeat. `analyzeClosureUnion()` has already deduped
identical branch strings, so a second branch naming the same whole model renders no second token. `mergeUnion()` queues
that model on first sight, in loop position beside the branch's own embedded FQCNs. Hoisting it to the front would
swap same-basename models silently. `SameBasenameModelTrioResource`'s `collapsed_arms`, `reversed_arms` and
`control_arms` pin both halves.

[`ClassIdentity::spellsTwoClassesAlike()`](../../src/Ast/Values/ClassIdentity.php) decides when `unionResults()` hands
a union to `ClassIdentity::membersByClass()`: one name spells two classes of one
[`TokenKind`](../../src/Ast/Values/TokenKind.php), two wraps' consts among them, or a model and a resource. Both read
each kind through its own
[`ClassTokenQueue`](../../src/Support/ClassTokenQueue.php), by the rule in
[Import name registry](import-name-registry.md#rewriting-aliased-type-references).
`CoalesceHandler`, `ConditionalMethodHandler::applyConditionalDefault()` and the two receiver sites enter through
`unionResults()`. `KeyValue::joined()` reads a key's branches by class the same way, over all four kinds, wherever
the join kept a type with no declared slots (`keepsClassesApart()`): a method's returns, a merge call's value and
default, a returned variable's branches and a literal's fold alike. A queue a branch only repeats of an earlier one is
dropped inside the join, so repeats do not pile up.
`HandoverResource` pins the `??`, ternary, to-many and inline-array shapes, and `HandoverNoticeResource` the `when()`
and `whenNull()` ones.

Three more rules keep each FQCN beside its own token:

- **Inline members keep their own arms**: `ThisPropertyHandler` carries a multi-class accessor's FQCNs through
  `ValueResult::withAttributeChannels()`. `ShapePrinter` walks members in order, taking each member's
  `inlineModelFqcns` over the self-keyed `modelFqcns` map. `WarehouseResource::$probe_nested` pins it.
- **An overriding key clears its parent's channels**: when a key overrides a spread parent's key,
  `analyzeReturnArray()` clears every channel for it through `MethodAnalysis::forgetChannels()`, the inline ones
  included. The child's occurrences then never consume the parent's queue.
- **Arm order is kept**: the branch union hoists one trailing `| null` through `TsTypeString::hoistNull()` and moves
  no type-name token relative to its queue.

`flatTypeAlias` and `flatTypeAliasFqcn`, the two scalars `merge()` never touches, take the first non-null branch
value. Only `buildCollectionDelegatedAnalysis()` sets them, and it never merges branches, so no fixture exercises that
rule.

## Enum resources

### A wrap substitutes its token; it never rebuilds the type

[AST engine § Enum wraps](ast-engine.md#enum-wraps) gives a wrap's spelling and its two channels.
`EnumWrapPayload::spelledWrap()` substitutes the payload's `…Type` token in place with
`TsTypeString::substituteEnumType()`, so a richer shape survives, such as `RoleType[] | Record<string, RoleType>` or a
default's extra `string` arm, where rebuilding from the FQCN could express only `X`, `X[]` and their nullable forms. The
token pattern skips a namespace-qualified `foo.RoleType` and a longer `RoleTypeExtra`.
`RelationChainResource::$member_role_resources_filtered` and `$wrapped_filtered` pin a top-level key and a nested one
on the same PHP shape. `ResourceWriter` imports `AsEnum` only for a type that spells it.

### An enum `toTsType()` names no enum for publishes that type as a value, and its own names in a wrap

`toTsType()` answers an enum carrying `#[TsType]` with its override, and one keyed in `custom_ts_mappings` with the
mapping, naming no enum. So a case, a constant holding one, a declared type, a cast or an accessor publishes that type,
an override with its `customImports`. A case keeps its enum channel (`ValueResolver::resolveConstantValue()`), so a
receiver, a wrap and every carrier that moves a channel still know the enum, and each sink drops the `…Type` the text
never spells. A union arm spelling no `…Type` rides the embedded queue (`EnumNames::readsType()`), so a ternary of a
wrap and a case keeps the case's override. An `EnumResource` sends the enum itself, so its payload takes
`EnumNames::typeName()`, which its wrap spells as `AsEnum<typeof C>` with the tolki package on. The enum comes from the
class a case or `from()` names, the payload's channel, `ModelAttributeResolver::resolveAttributeClass()` for an
attribute, and the receiver class for a value of a declared type (`EnumWrapPayload::heldEnum()`). `->value` and `->name`
keep the enum's names through `EnumValueTypes`, except a case's own, which publish its literal.
`LaravelTsPublish::retypedEnumType()` is the one test for such an enum, and the type it publishes as. An
`AsEnumCollection` cast's `EnumResource::collection()` and a model's `{Model}Resource` column still miss the wrap
([known gaps](../known-gaps.md#two-reads-of-a-column-cast-to-an-overridden-enum-miss-its-asenumtypeof-x)).

### A wrap's const token is aliased by the transformer

A wrap writes its enum's bare const name into `AsEnum<typeof Role>` before `resolveImportConflicts()` has assigned any
alias. `ResourceTransformer::rewriteEnumResourceTypes()` and `AnalysisComposer` then alias each key's const tokens with
`TsTypeString::aliasTypeofConst()` over the key's const queue, `inlineEnumResourceFqcns`, in print order.
`aliasTypeofConst()` changes only the name after `typeof`. The same name bare is another enum's type.

The order matters because two members can wrap different enums that share one const name. `DealResource::$status_pair`
pins two `Status` enums, each keeping its own alias:
`{ app: AsEnum<typeof EnumsStatus>; crm: AsEnum<typeof CrmStatus> }`. `rewriteTypeReferences()` cannot do this,
since its name map holds type names and never `enumConstMap`. See
[import name registry § `ResourceTransformer`](import-name-registry.md#resourcetransformer) for the registration side.

### A wrap beside other arms

A ternary, a `match` or a `when()` that wraps an enum in one arm publishes each arm as it publishes alone
([AST engine § Enum wraps](ast-engine.md#enum-wraps)): `$flag ? EnumResource::make($this->status) : $this->status`
publishes `AsEnum<typeof Status> | StatusType`, and each arm keeps its own `[]`, as
`TeamStatusAuditResource::$audit` pins with two array-shaped arms. On an Inertia page and in shared data a wrapped
collection publishes its response, `{ data: AsEnum<typeof Status>[] }`, beside the other arms.

A short `?:` whose checked operand builds a resource, as `new X(…)`, `X::make(…)` or `X::collection(…)`, never reaches
its other arm, since an object is always true, so `TernaryHandler` types it as that operand alone where the operand
types and the engine reads under `Reading::Inertia`: a page's props, the shared data or a body they read, which no
`JsonResource::filter()` reaches. Anywhere else, an API resource, a helper it reads, or a resource body Inertia reads
through `resolve()`, both arms stay, since filter() sends a resource around null as null; they stay too beside an
operand the engine cannot type.

In `laravel-ts-global.ts`, `TsTypeString::rewriteAsEnumToType()` folds each wrap to its enum's qualified value type,
then keeps one of two arms the fold leaves alike, at every depth. `AsEnum<typeof X> | XType[]` and
`AsEnum<typeof X>[] | XType` stay two arms
([known gaps](../known-gaps.md#in-laravel-ts-globalts-an-enumresource-wrap-publishes-its-enums-value-type)).

### An enum reached through a local or a helper

`EnumWrapPayload::fromArgument()` follows a local assigned once as it follows a `when()` parameter, so
`$case = Status::Draft` wraps that case. Any other payload, such as a coalesce or a method's return, goes to
`fromResolvedPayload()`. It wraps the resolved type only when that holds one enum and nothing else, or a list of it for
`::collection()`. Two enums, even two that share a name, stay `unknown`. A static call such as `Status::tryFrom()` whose
declared return admits null keeps that null. The payload's own `| null` stays where `filter()` reaches the wrap, since
an enum branch returns before `resourceWrapType()`; anywhere else, `value()` spells the `[]` the wrap sends as
`never[]`. A `map()` reaches `filter()` through `->all()`, `->toArray()` or `->jsonSerialize()`
(`CollectionSteps::mappedSerializer()`, `BindsMapCallbacks::serializedMapResult()`), inside a relation closure or not;
`->jsonSerialize()` resolves a wrap its callback returns bare as a kept map does.

A `$this->helper()` whose returns wrap an enum types from its declaration or, when that is vague or missing, is
[read as a value](receiver-types.md#a-method-read-as-a-value-carries-import-channels) in a fresh scope that carries none
of the caller's proofs; each wrap spells itself inside the helper. `PostStatusSourcesResource` pins a local, a helper
and a method's return.

## Related

These pages own the rules this page links to:

- [AST engine](ast-engine.md): dispatch, handler ordering, `AnalysisScope` bindings and closure parameters, the run
  memo, and dropped union arms.
- [Receiver types](receiver-types.md): how a receiver's class is found, the receiver rules for `only()` and
  `except()`, and the body fallback.
- [Model attribute resolver](model-attribute-resolver.md), [accessor body analyzer](accessor-body-analyzer.md),
  [import name registry](import-name-registry.md) and [support helpers](support-helpers.md).
- [`#[TsCasts]` overrides](ts-casts.md): cast precedence, the final-text rule and the imports a cast keeps.
- [Variants](variants.md): the keys of a literal that follow a sibling key's value, and a resource's top-level arms.
- [Type-inference gates](../testing/type-inference-gates.md): the CI checks for a type regressing to `unknown` and for
  a token emitted without its import.

These [known gaps](../known-gaps.md) come from the rules on this page:

- [A union arm the engine cannot type is left out](../known-gaps.md#a-union-arm-the-engine-cannot-type-is-left-out-so-the-union-publishes-the-other-arm)
- [A helper that returns an empty `[]` on one path publishes an object shape](../known-gaps.md#a-helper-that-returns-an-empty--on-one-path-publishes-an-object-shape-though--encodes-as-an-array)
- [`#[TsCasts]` and the top-level spread flatten disagree by scope](../known-gaps.md#tscasts-and-the-top-level-spread-flatten-disagree-by-scope-in-three-separate-ways)
- [A variable the package cannot name, holding a non-collection with its own `map()`, publishes a list](../known-gaps.md#a-variable-the-package-cannot-name-holding-a-non-collection-with-its-own-map-publishes-a-list)
- [`Model::toArray()` on a receiver publishes `Record<string, unknown>`, deliberately](../known-gaps.md#modeltoarray-on-a-receiver-publishes-recordstring-unknown-deliberately)
- [On Laravel 12, `#[Collects]` cannot be resolved](../known-gaps.md#on-laravel-12-collects-cannot-be-resolved-so-use-the-collects-property)
- [An index signature its body types can fail to compile beside a key it cannot take in](../known-gaps.md#an-index-signature-its-body-types-can-fail-to-compile-beside-a-key-it-cannot-take-in)
- [In `laravel-ts-global.ts`, an `EnumResource` wrap publishes its enum's value type](../known-gaps.md#in-laravel-ts-globalts-an-enumresource-wrap-publishes-its-enums-value-type)
