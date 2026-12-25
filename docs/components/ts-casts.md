# `#[TsCasts]` overrides

A `#[TsCasts]` entry is an override: it replaces the type the package infers for one key, and can bring a custom
import. This page owns how the sources rank, what a cast does to the key's import channels, and which imports follow.

## Where things live

| File | Role |
| --- | --- |
| [`TsCastsReader`](../../src/Ast/Composition/TsCastsReader.php) | Unpacks `#[TsCasts]` instances into types, import paths and optional flags, a later one winning. |
| [`ParsesTsCasts`](../../src/Concerns/ParsesTsCasts.php) | Reads a class's three locations: the class, `$casts` and `casts()`. |
| [`ResourceAstAnalyzer::applyTsCastsFromMethod()`](../../src/Analyzers/ResourceAstAnalyzer.php) | Applies a method's own casts during analysis and records each one. |
| [`MethodAnalysis::$casts`](../../src/Ast/Analysis/MethodAnalysis.php) | Each method cast's text, its import path and its `optional` flag, if any; `merge()` lets the later one win. |
| [`MethodAnalysis::$carried`](../../src/Ast/Analysis/MethodAnalysis.php) | The classes a cast displaced and its text does not spell, kept apart from every queue. |
| [`CastChannels`](../../src/Ast/Composition/CastChannels.php) | Fits each cast key's import channels to the cast in force. |
| [`ResourceTransformer::collectCastsInForce()`](../../src/Transformers/ResourceTransformer.php) | Picks the cast in force per key from the method, model and resource casts. |
| [`JsEmitter::castTargets()`](../../src/Support/JsEmitter.php) | Decides which published key a cast key retypes. |
| [`ParentCallChain`](../../src/Ast/Parsing/ParentCallChain.php) | Finds each `share()` whose keys shared data returns, through `parent::share()`. |

## Sources and precedence

Each row lists a publisher's sources, lowest first. A later source wins the key, whatever spelling either gives it.

| Publisher | Sources |
| --- | --- |
| Model | class < `$casts` < `casts()` |
| API resource | its model's casts < the resource's own: a spread helper's method < `toArray()` < class < `$casts` < `casts()` |
| Broadcast event | `broadcastWith()` < class < `$casts` < `casts()`; a class-level cast on a key the payload lacks adds nothing |
| Inertia shared data | inference < `@return` docblock < each class from the deepest `share()` it reads to the middleware: a class < its own `share()` |
| Inertia page | inference < the action's `#[TsCasts]` |
| Model metadata `provide()` | inference < docblock < `#[TsCasts]` |

An API resource's method casts outrank its model's, so `modelCastsOver()` skips every key a method casts.

Shared data reads a parent's `share()` when the middleware inherits it or returns its keys through `parent::share()`.
PHP never hands a class its parent's attributes, so each class on that chain is a location of its own, and a parent
whose `share()` the middleware never reads, or nests under a key, adds no cast.

`optional` follows the same order on every publisher: a cast's own flag wins, even over shared data's `key?`, and a cast
that says nothing about it keeps the next source's flag (an earlier location's, a resource's model cast, shared data's
docblock `?`, else the inferred one).

## Matching a key

`JsEmitter::castTargets()` decides which published key each cast key of one location retypes
([support helpers § `JsEmitter`](support-helpers.md#jsemitter)). `TsCastsReader::castTargets()` runs it on each
`#[TsCasts]` location alone, in the order above, and a later location's claim on a key nulls every earlier cast key
that took it, so the later location outranks the earlier whatever either spells.
`ResourceTransformer::castsOverAnalysisKeys()` (the resource and its model apart),
`BroadcastEventTransformer::transformProperties()` and `InertiaSharedDataAnalyzer::buildResult()` call it once the keys
are known, then re-key the merged maps with `JsEmitter::retargetCasts()`. On a resource and an event, a key no
attribute names, such as one a transformer subclass injects, decides last, as one more location. An Inertia page has
one location and decides per rendered component. A page's and shared data's imports follow the surviving casts, so a
losing spelling brings none.

A cast key that spells more than one index signature retypes none, and each publisher warns, naming the key
(`JsEmitter::warnAmbiguousCasts()`). A resource, a page and shared data still add the key as they add any other cast
key; an event adds nothing.

A numeric cast key keeps its key: PHP stores `'42'` as an int, which `array_merge()` or a spread renumbers, so every
merge of cast maps uses `array_replace()`. An API resource's class-level cast on `42` then adds `"42": T`, as a method
cast does. At the top level of an Inertia page, shared data or an event payload, Laravel's own `array_merge()`
renumbers int keys from 0, so a numeric cast key there publishes on the key Laravel renumbers it to, with a warning
([`TopLevelRenumbering`](../../src/Support/TopLevelRenumbering.php)). A page renumbers each props array it may send
apart, so a page cast whose key lands on a number another props array fills from another key retypes none, and warns.
A dotted cast key retypes the key as written; the key then nests where Inertia unpacks it.

## A cast is final for its key

A key a `#[TsCasts]` entry retypes publishes that entry's text: of the classes the displaced value carried, the key
keeps only those its text spells and its own import does not bring, to import them and, where two classes share a
name, to alias them, never to reshape the text. Every other displaced class is imported only while some other
published text still needs it.

A method's cast on an index signature is the one exception. It types what the method returns, so where the enclosing
array sends keys the signature covers, their types join it (`number` publishes `number | User` beside a `User` key). One
that imports its type takes in no key: an imported `Money` stands alone, without a warning, as nothing says what it
admits. A class-level, model, action or middleware cast on a signature publishes its text as written, and a key sure not
to fit that text warns. A dotted prop is the exception: the object Inertia nests it into joins even a cast signature,
without a warning. See [Index signatures](resource-ast-analyzer.md#index-signatures-are-reconciled-with-the-keys-beside-them).

`CastChannels::fit()` applies the rule once, over the casts in force, so no `AsEnum` rewrite, `Partial<>` or alias
queue meets the displaced value. `ResourceTransformer::runAstAnalysis()`,
`BroadcastEventTransformer::transformProperties()`, `InertiaPageAnalyzer::buildPageData()` and
`InertiaSharedDataAnalyzer::buildResult()` call it after the reconcile, `AnalysisComposer::compose()` first, for
`AstEngine::analyze()`, `ModelMetadataAnalyzer::composeTypes()` for a companion, and `InlineObjectResult` over an inline
object's members, whose casts no outer cast can retype.
A page's casts in force are a props helper's own method casts under the action's; shared data's are a helper's under
its `@return` shape's and those of each class and `share()` it reads. A class-level event cast whose key names no
payload property adds neither the key nor its import, while a method-level cast on `broadcastWith()` adds the key, as a
resource method cast does.

Shared data's `@return` shape is a cast in force on each key no `#[TsCasts]` entry replaces, with the custom imports it
keeps and the class behind each token it names (`tokenFqcns` from `LaravelTsPublish::docblockReturnShapeInfos()`), as
is an API resource method's on each vague key its refiner fills. The fit keeps exactly those classes and displaces
every other class the value carried, dropping one whose name the shape's own imports bring. A token an override spells
like a class's name names none, which no per-name queue can hold, so the namer, `ResourceTransformer`'s too, reads the
key's tokens in order from `MethodAnalysis::$declaredTokenFqcns`. By
[the shape rule](model-attribute-resolver.md#a-shape-keeps-a-member-only-where-its-own-imports-cover-it), a key there
that names a model or an enum, at any depth, is imported, and an override spelled like it keeps its own import. A value
carries no slots, so `InlineObjectResult::of()` first reads every member a fill typed with no class
(`TokenSlots::classLess()`), as before slots: a leaf a class's token names is `unknown`, an override's or a
literal's token stays ([known gap](../known-gaps.md#a-docblock-fill-spread-inside-a-nested-literal-keeps-no-class)).

A cast entry describes one value of its key. `merge()` drops it where a later source sets the key without a cast, and
`mergeReturnBranches()` keeps it only where every branch that sets the key casts it alike.

The fit runs at publish time, never when the analyzer applies a cast. Dropping a key's import channels there loses the
classes an import-less cast spells, the wraps a cast writes itself, and what a later class-level cast without an import
needs (`ClassCastOverMethodCastResource`). Two fits run at analysis time: `InlineObjectResult::of()`'s, over the
members it folds into one value, whose casts no outer cast can retype, and a key `ReturnShapeRefiner` fills from a
method's `@return`, which held only a vague value ([ResourceAstAnalyzer](resource-ast-analyzer.md#what-the-methods-return-may-fill)).

A later spread's key over an earlier spread's `EnumResource` keeps none of the wrap's channels, so the file imports
neither its const nor `AsEnum`. `SpreadOverSpreadEnumResource` pins it.

## Imports

- A cast with an `import` brings the names `TsTypeString::extractImportableTypes()` reads from its text, its
  top-level union arms only, on every publisher. A name nested in a generic or an object, such as `Meta` in
  `Paginated<Meta>`, gets no import from it.
- An API resource's clauses read deeper, through `ResourceTransformer::clauseTypeNames()` and
  [`referencedTypeNames()`](support-helpers.md#tstypestring), and `settleClauses()` settles them in one alias pass
  over `#[TsExtends]` and `#[TsIntersect]`, once the casts' imports are known. A lib global a clause only builds on
  gets no import. Nor does any other name it only builds on that the file already binds, through a cast's import or
  the package's own. A name it lists whole or in `types` keeps its import, aliased apart from a cast's import of that
  name from another path. Another publisher's clause reads as a cast does.
- The cast's own import is kept, and it binds each name it brings. A displaced class of that name is dropped unless
  another key reads it, and `fit()` drops a custom import of that name from any other path, such as a displaced
  `#[TsType]` import, on every publisher but a companion, whose transformer throws for one name from two paths.
  `ResourceTransformer` also skips a model attribute's import of it.
- A class the text spells stays queued for the key, so it is imported and aliased like any package name.
- Every other displaced class is carried in `MethodAnalysis::$carried`, which an inline array passes on as its own
  result key. Each publisher registers a carried class only where `CastChannels::spelledUnclaimed()` finds a text
  that spells its name with no class of its own behind it: another key's cast without import channels, an extends
  clause, a type alias. So a carried class no such text keeps never forces an alias. A route file, shared data and a
  companion apply **the unclaimed-token rule** instead: such a text's token takes the one class of its name on any
  channel or carried, unless a custom import brings that name. A token inside a string literal or a template literal's
  text, or after `typeof`, names no class and takes none ([`FileImportNames`](import-name-registry.md#fileimportnames)).
  `ResourceTransformer::keepSpelled()` applies the same test to the classes it holds, and `pruneUnspelledImports()`,
  after the `AsEnum` rewrite, drops any import whose local name no published type spells.
- For a cast key, `resolveMultiEnumAccessorFqcns()` and `resolveMultiClassAccessorFqcns()` register through
  `castSpells()` only the accessor classes its text spells and its import does not bring.
