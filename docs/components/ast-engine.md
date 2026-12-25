# AST engine

[`AstEngine`] is the entry point to the package's one php-parser layer. It reads a PHP method body, or an accessor's
closure, and resolves its return shape into TypeScript property types plus the FQCN channels that imports are built
from. Every inference feature runs on it: API resources, broadcast events, Inertia page props and shared data, model
metadata and accessor bodies. Open [`AstEngine`] for the entry points, [`ResourceAstAnalyzer`] for the walk over a
body's return branches, and [`ExpressionDispatcher`] for how one expression reaches the handler that types it.

## Where things live

The `src/Ast/` root holds only the public surface, [`AstEngine`] and [`AnalysisResult`]. Every other class sits in a
folder by role, and a new class joins the folder whose role it shares:

| Folder | Holds |
| --- | --- |
| `Analysis/` | One analysis's state: the scope, the `MethodAnalysis` DTO, the run memo and the dropped-arm record; and the write and fill scans a body's seeding reads |
| `Calls/` | Reading a call: its arguments, an unpacked literal's among them, parameter binding, by-reference writes, callable arrays and macros |
| `Composition/` | Turning a finished analysis into published types and imports, `#[TsCasts]` included, and merging a key with its method's `@return` (`ReturnShape/`) |
| `Concerns/`, `Contracts/` | Shared traits, grouped by what they read (`Narrowing/`, `Collections/`, `Callbacks/`, `Models/`, `Resources/`, `Bodies/`), and the handler and engine interfaces |
| `Dispatch/` | The dispatcher and its ordered handler profiles |
| `Docblocks/` | Docblock tags read by family (`@return`, `@var`, `@param`, `@property`, `@extends`, `@mixin`, `@use`, `@template`) in PHPStan's order, and the forms an inline `@var` may bind |
| `Effects/` | What code between two reads may change: an `instanceof` proof's chain ([`ThisPathWrites`]) and a discriminant's read ([`InterveningWrites`]), which share the code `Trust/` knows only reads. For a discriminant: what a callable value may run ([`ClosureReach`], [`ValueUse`]), the method a callable names ([`CallableTargets`]), the `$this` method and hook bodies read, three levels deep and once a run ([`BodyReads`]), and property hooks and model set mutators ([`PropertyHooks`]). Beside it: whether a `collect()` beside `[]` sends what its items read as, since Laravel's filter skips a Collection: it follows locals, literals, parameters, PHP function results and the resource's own members, one level off `$this` or `$this->resource`, and judges a helper's parameter where its call is written ([`SentAsRead`]) |
| `Effects/Trust/` | What the write checks trust to only read: the framework calls they know ([`ReadOnlyCalls`]), and a resource helper or Eloquent reader walked as the runtime class dispatches it ([`FrameworkDispatch`]), by its family's rules ([`FrameworkFamily`], [`LiteralGetter`]): [Variants § The dispatch walk](variants.md#the-dispatch-walk) |
| `Enums/` | An enum's names and case values, and how an `EnumResource` wrap is read, spelled and imported |
| `Handlers/` | One handler per expression family, grouped as `Values/`, `Operators/`, `Calls/`, `Members/`, `Collections/`, `Resources/`, `Inertia/` |
| `Members/` | Typing a class's own methods and properties |
| `Parsing/` | php-parser access: parsing, locating methods and render calls, matching call syntax, literal returns |
| `Receivers/` | Which class an expression holds, and the methods called on it |
| `Resources/` | API resource facts: backing model, collections, response body and extras, resolved body, JSON:API |
| `Values/` | Value results and the readers that type a value: constants, reflection, aggregates |
| `Variants/` | The keys of one literal that follow a sibling key's value, read and printed one object per variant: [Variants](variants.md) |

These are the classes a change to the engine usually touches:

| Class | Owns |
| --- | --- |
| [`AstEngine`] | The public `analyze()`, and the `@internal` `analyzeMethod()`, `analyzeMethodValue()`, `analyzeExpressionValue()`, `analyzeEncodedValue()`, `analyzePublicProperties()`, `bindingsFor()`, `analyzeModelClosure()` and `analyzeBoundClosure()` |
| [`ResourceAstAnalyzer`] | The `ExpressionEngine`: walks a method's return branches and resolves each value through the dispatcher |
| [`ReadsReturnedVariables`] | The walk over an array built in a variable, for any analyzer that implements its abstract hooks |
| [`ExpressionDispatcher`] | Tries each handler that claims an expression's node class, in registration order, and keeps a result's held-object flags (`heldObject`, `mayHoldObject`, `heldProp`, `returnsCallable`) only from a `KeepsHeldObjects` handler; any other handler reads away from a closure's returned value (`AnalysisScope::$readsCallableReturn`) |
| [`ExpressionHandler`], [`ExpressionEngine`] | The handler contract, and the callback a handler uses for a sub-expression it does not own |
| [`ResourceExpressionHandlers`] | The ordered handler profiles |
| [`src/Ast/Handlers/`](../../src/Ast/Handlers) | One handler per expression family |
| [`AnalysisScope`] | The mutable state of one analysis: subject, backing model and the name-keyed binding tables |
| [`MethodAnalysis`] | The analysis DTO: property rows plus the FQCN channels |
| [`ClassIdentity`], [`TokenKind`] | Which class stands behind each token of a value's type, read per token kind: a model, a resource, an enum read and a wrap's const. A union holding two classes that print one name keeps each arm's own (`membersByClass()`), and a rewrite of its text keeps each token's (`retyped()`) |
| [`AnalysisComposer`], [`AnalysisImports`] | Turn a `MethodAnalysis` into import maps, and the composer also aliases and wraps |
| [`AstParser`], [`MethodLocator`] | Parse a file, cached and recorded as a cache dependency, with a call argument's docblock moved onto the closure it holds, and find one method's AST node, under a trait alias too |
| [`ParentCallChain`] | The classes whose declaration of a method a call returns the keys of, through `parent::` calls |
| [`AnalysisMemo`] | The cycle guards and the per-run memo of analyses |
| [`SealLedger`] | The seals a publish root's units must deliver, and each unit's fallback ([Seal units](#seal-units)) |
| [`DroppedUnionArms`] | The record of union arms the engine left out |
| [`ReturnLiteralReader`] | The string, or list of strings, every return of a method spells, for `broadcastAs()`, `getAuthIdentifierName()` and `uniqueIds()`; whether a method returns a literal `null` itself, or can run to its end, for a caster's `get()`; and the expressions a helper returns, for a case read off a helper that names no class |

[Receiver types](receiver-types.md) covers `ReceiverClassResolver` and the handlers that type `$x->m()` and `$x->prop`.

## A handler declines what it cannot type

`ExpressionHandler::resolve()` returns `null` to decline. The dispatcher then tries the next handler that claims the
node class, and when none answers, the caller degrades to `unknown`. A handler that answers `unknown` pre-empts every
handler after it, so a handler declines a shape it cannot type unless that `unknown` is deliberate. The answer of
`RelationFilterHandler`'s map-proxy arm is one such case, as
[ResourceAstAnalyzer § Attribute filters][attribute-filters] records. `PropertyChainHandler`
tests for a decline with `TsTypeString::isUnknownOnly()`, which ignores `null` arms.

## Handler ordering

When more than one handler claims a node class, registration order decides which one answers. A reorder that changes the
winner changes published types, so treat it as a behavior change, not a refactor.
`ResourceExpressionHandlers::handlers()` is the one ordered list, and three lists filter it:

- **`make()`**: the resource profile, a `JsonResource` subject's.
- **`forNonResourceSubjects()`**: drops `ConditionalMethodHandler` alone, for every other subject
  `AstEngine::analyzeMethod()` reaches, such as a broadcast event, model metadata or a DTO.
- **`forModelClosures()`**: drops `ConditionalMethodHandler` and `ToResourceHandler`, for
  `AstEngine::analyzeModelClosure()`. `RelationFilterHandler` stays as the only handler that types a to-many relation's
  filter, a map proxy, a multi-model accessor's filter, or a filter on a collection-cast column or an
  `Eloquent\Collection` accessor.

`forInertia()` builds the [Inertia profile](#inertia-profile) over a list. `ResourceExpressionHandlers::forSubject()`
gives a `JsonResource` subject `make()` and any other subject `forNonResourceSubjects()`, each through `forInertia()`
where the analysis reads what Inertia sends. `ResourceAstAnalyzer::handlers()` calls it when no profile is injected.
Only `JsonResource::resolve()` drops the `MissingValue` the `when*()` family returns, so on any other subject
`$this->when()` is that class's own method, which `ConditionableCallHandler` types where it is Laravel's
`Conditionable`. Dropping `ToResourceHandler` and `RelationFilterHandler` too was measured to lose typed keys
(`Comment::relationSummary()`'s filters) and to turn an event's `toResource()` into `unknown`, which the payload
contradicts.

`ReceiverPropertyFetchHandler` and `ReceiverMethodCallHandler` sit last, with only `KnownMethodRuleHandler` after them,
so every specific handler answers first. `ConditionableCallHandler` sits right before `ReceiverMethodCallHandler`, so a
`Conditionable` `when()` or `unless()` reads as Laravel runs it, not as the method's `@return`.
`CollectionPipelineHandler` sits right after `RelationCollectionChainHandler`, whose op table it shares. See
[ResourceAstAnalyzer § Collection pipelines][collection-pipelines].

`ModelFinderHandler` sits before `StaticCallHandler`, whose last arm claims every static call on a named class and never
declines one, so a query chain rooted at a model types alike in every profile, as the paginator, model, list or column
it returns. It types a terminal against the query `ReceiverClassResolver` reads its receiver as, so a step that
provably leaves the query ends the chain, and a list step reads a list of models that receiver holds. For a terminal
every model-rooted chain was once typed by, a user-defined step the engine cannot prove either way, or a collection step
it does not follow that provably keeps the items' kind, reads as handing the query or models on
(`resolvePresumingSteps()`), and a builder a model's own static returns that Eloquent does not define, such as Scout's,
reads against the root model. `count()` on any `Enumerable` is a number, and a keyed list a step hands on gains the
object arm `json_encode()` writes. A factory's `make()` or `create()` is a list once a count step or argument sets one,
and a model's query with no terminal is the builder object `json_encode()` writes. A paginator's own setter, such as
`withQueryString()`, keeps the paginator it is called on, and `through()` is that paginator over what its callback
returns ([`PaginatorSteps`]). With no published set registered, it declines a result naming a framework or abstract
model, which has no file. With one, it keeps the model channel, so `MethodAnalysis::addProperty()` declines the key
holding a model the set leaves out whole, rather than a ternary or `??` keeping only its other arms.

`ResourceExpressionHandlersTest` pins `make()`'s sequence, the filtered profiles and the behavioral pins below.
`MethodCallOrderingMatrixTest` runs every pair of `MethodCall` claimants in both orders over a curated corpus. A pair in
its `METHOD_CALL_PINNED` map must answer as `handlers()` orders it, and every other pair must agree. When a new
expression shape makes an inert pair disagree, the matrix fails. Pin the pair in the direction `handlers()` lists it.
Its Inertia half does the same for each pair with a handler only the Inertia profile runs, against
`INERTIA_METHOD_CALL_PINNED`.

### Inertia profile

`ResourceExpressionHandlers::forInertia()` builds the profile every value Inertia sends runs, over the subject's own
profile, since Inertia sends a shared value as it sends a page prop. It inserts two handlers, and throws a
`LogicException` for a list that lacks an insertion point:

- `InertiaResourcePropHandler` before `ToResourceHandler`, which types a resource as the value a nested key flattens it
  to where Inertia sends its response, so a spelling the prop handler declines publishes on a page as in shared data.
  It also precedes `StaticCallHandler` and `NewResourceHandler`, which type a single resource as a nested key's value
  and a `ResourceCollection` as its element array.
- `InertiaTableHandler` before `StaticCallHandler`, which types an Inertia UI Table (`PostTable::make()`,
  `new PostTable`, or a chain on either) as the `TableResource<Post>` its `toArray()` sends, the model read from the
  table's `$resource` default or its `query()`, never by instantiating it. Each call of the chain must declare it
  returns the table (`static`, `self`, a table class, or with no native type a `@return` naming one, read against the
  file's use statements, or `$this`). A chain past the table's own `query()` reads as that chain on `query()` of the
  model it queries, and past any other call as the rest of the profile reads it. Where that is `unknown` on a value
  `InertiaPageAnalyzer` marks `TYPED_AS_TABLE` (a string-keyed item of the action's first render call's props literal,
  the one place the reader it replaced typed such a chain), the table type stands. The type is a custom import from the
  configured or installed table package. A table naming no model falls through, to `unknown`. So a table is one more
  prop: the render call's other props, the action's casts, a collaborator's props, shared data and a `->resolve()`d
  body's restated keys all read it.

`InertiaResourcePropHandler` also types a JSON:API resource's single and collection props as their `@tolki/types`
documents. `forInertia()` also swaps in `FirstClassCallableHandler(invoked: true)`: Inertia calls every callable prop,
at any depth, so a first-class callable there types as the call it stands for. `InertiaProfileTest` pins that a page and
a share middleware build this profile, and each ordering above, the method-call claimants that leave `toResource()` and
`toResourceCollection()` `unknown` included.

The [`Reading`] a body is read under, not the class that declares it, picks this profile: `Encoded` (as
`json_encode()` sends it, the default), `EncodedUnfiltered` (the same with no `filter()` over it), `EncodedFiltered`
(the same once a `JsonResource::filter()` ran), `Inertia`, or `InertiaFiltered` (Inertia's, once that filter ran).
`analyzeMethod()`, `analyzeMethodValue()` and `ResourceAstAnalyzer` take it, and `ExpressionEngine::reading()` reports
it; `Reading::encodes()` groups the three encoded ones. Either Inertia reading runs this profile, so
`ResourceAstAnalyzer` refuses an injected profile beside one.

- **Who sets it**: `InertiaPageAnalyzer`, on a page's analyzer and on the collaborator method a page's props come
  from, and `InertiaSharedDataAnalyzer`, on the middleware's `share()`, each `Reading::Inertia`.
- **Who passes it on**: every body read below one: a helper `MethodReturnTypeResolver` reads through the caller's
  `CallSite`, a nested analyzer such as `parent::share()`'s, and a spread resource's `toArray()`. So a share
  middleware's helper an API resource reads runs the resource's reading.
- **Who reads `Encoded`**: a read of what a class publishes for itself (`ResourceResponseBody`, `EmptyReceiverGuess`),
  a property's written value and a macro's body, each memoized under a key with no reading suffix, and an accessor
  body, read `EncodedFiltered` where `filter()` reaches its reader's value. `ResourceAstAnalyzer` marks its body, and
  each value it types, in `AnalysisMemo`, whose `filterReachesValue()` lets `ModelAttributeResolver` key an accessor by
  that reach: a model array a resource sends whole, spread or merged reaches `filter()` too.
  The keys a resource's response adds beside its body (below) reach Inertia already JSON and unfiltered, so they read
  `EncodedUnfiltered`, which `entering()` turns into `Encoded` where it enters a `JsonResource`'s `toArray()` whole.
- **The filtered readings**: `Reading::entering()` turns `Inertia` into `InertiaFiltered` where a read enters a
  `JsonResource`'s `toArray()` whole, which `resolve()` filters, and it holds below. `Reading::calledFrom()` hands a
  call's body `EncodedFiltered` where an encoded caller's filter reaches the call, since a helper on another class
  cannot tell that from its own subject; over a `JsonResource` that reading is `Encoded` (`Reading::over()`), so the
  two share memo entries. `Reading::filterReaches()` says whether `filter()` reaches a value, which
  `ReadsNullablePayloads` asks before a resource around a nullable payload takes that null: under either filtered
  reading in any body, under `Encoded` only in a `JsonResource` subject's own, and never inside a `map()` kept as a
  `Collection`, where a call's body reads unfiltered. An `EnumResource` wrap it does not reach, a page's, an event's
  or a kept map's, sends a null payload as `[]`, its `never[]` arm (`EnumWrapPayload::value()`);
  `ValueResult::filledArms()` and `isListShaped()` read past that arm where a payload's shape is read.
  `TernaryHandler`'s `?:` rule applies only under `Inertia`.
- **A `->resolve()`d resource**: `StaticCallHandler` publishes R, or R's list, with each key Inertia reads otherwise
  than R's own reading does restated over it, `Omit<R, 'k'> & { k: … }` ([`ResolvedResourceBody`]). A key a cast
  retypes keeps R's type, and a JSON:API resource keeps its own: its attributes reach Inertia as a `stdClass` its
  `PropsResolver` does not walk, so `json_encode()` sends the resources in them bare. The result's `resolvedFqcn` lets
  a spread take R's keys, as it takes a plain `R`.
- **A resource's response**: `InertiaResourcePropHandler` only reads the spelling. [`ResourceResponseType`] builds
  what it sends in Laravel's order (wrap, body, pagination, extras), so the key a body sits under is decided once.
- **A resource's response extras**: that builder sets the keys a resource's or named collection's
  `with()` and an `additional()` call add beside the body ([`ResponseExtras`]), joined in one step, as Laravel merges
  them once: merged into a `{ data: R }` literal, else intersected, with the key the body sits under `unknown` beside
  an `Omit<>`. A key both add merges as `array_merge_recursive()` does, and beside keys one side cannot read, every key
  of the other is `unknown`. `with()` is read under `EncodedUnfiltered`, and so is `additional()`'s argument, by the
  caller's analyzer (`AstEngine::analyzeEncodedValue()`), and an empty JSON object among them is the `never[]`
  Inertia sends once it decodes the response. So is a callable or an Inertia prop object a key or a list element holds,
  at any depth (`Reading::arrayValue()`). Under that reading `ConditionalMethodHandler` publishes a value the
  `when()` family leaves out as that `never[]` beside the value, not as an optional key, and a `merge()` or
  `mergeWhen()` merges no key, since Laravel sends each MergeValue whole under a positional key. Once one is sent, a
  body with no live wrap key nests under `data` (`ResourceWrapping::responseKey()`). A JSON:API resource or an
  `EnumResource` collection declines `additional()`.

The reading joins the memo keys ([The run memo replays what it recorded](#the-run-memo-replays-what-it-recorded)).

`InertiaPageAnalyzer` runs this profile over `AstEngine::bindingsFor()`'s scope, seeded from the action's locals and its
parameters, which bind through `ParameterBinder::bindCall()` as a helper's do: a route-bound model, a `Request` and
every other typed parameter. The seeded scope is why `compact()`, a route-bound `$post` and `$request->integer()` type
with no Inertia-specific handler code.

### The honest ordering inventory

This table lists every node class that more than one resource-profile handler claims. A pinned pair must keep its order.
Every other pair is inert: the two handlers never answer the same expression, or they answer it the same way.
[Known gaps][gap-ordering] explains why the pins cover only the divergences a corpus has found.

| Node class | Claimants, in registration order | Pinned, winner first | Why the other pairs are inert |
| --- | --- | --- | --- |
| `MethodCall` | `FirstClassCallableHandler`, `KnownFunctionCallHandler`, `ConditionalMethodHandler`, `ToResourceHandler`, `ModelFinderHandler`, `StaticCallHandler`, `RelationFilterHandler`, `RelationCollectionChainHandler`, `CollectionPipelineHandler`, `VariableHandler`, `ConditionableCallHandler`, `ReceiverMethodCallHandler`, `KnownMethodRuleHandler` | `FirstClassCallableHandler` before `ConditionalMethodHandler` and before `ToResourceHandler`: the loser calls `getArgs()`, which asserts `!isFirstClassCallable()` and fatals. `FirstClassCallableHandler` before `KnownFunctionCallHandler`: otherwise `auth()->user(...)` gets the guard's model, a confident type for a `Closure`. | The matrix proves each pair on its corpus. See the notes below. |
| `NullsafeMethodCall` | `ToResourceHandler`, `RelationFilterHandler`, `ConditionableCallHandler`, `ReceiverMethodCallHandler` | None | `ToResourceHandler` claims `?->toResource()` and `?->toResourceCollection()`, which the others left `unknown`. `ConditionableCallHandler` claims only a `Conditionable` `?->when()` or `?->unless()`, which the receiver rules leave `unknown`. `ReceiverMethodCallHandler` answers every other method chain, and leaves `unknown` any chain a step of which holds no single model. `RelationFilterHandler` and `ReceiverMethodCallHandler` agree on a filter. No matrix runs this class. |
| `PropertyFetch` | `ThisPropertyHandler`, `PropertyChainHandler`, `VariableHandler`, `ReceiverPropertyFetchHandler` | `ThisPropertyHandler` before `PropertyChainHandler`: only `ThisPropertyHandler` threads a multi-model accessor's FQCNs out as `embeddedModelFqcns`, so the swap loses an arm's import | `VariableHandler` never reads a `$this` receiver, which the first two require. `ReceiverPropertyFetchHandler` declines every `$this->prop` leaf, and swapping it ahead of `PropertyChainHandler` or `VariableHandler` leaves the committed types unchanged. |
| `NullsafePropertyFetch` | `PropertyChainHandler`, `ReceiverPropertyFetchHandler` | None | `PropertyChainHandler` declines a chain that is only `unknown`, and the two agree on a chain both type |
| `StaticCall` | `FirstClassCallableHandler`, `InertiaWrapperHandler`, `ModelFinderHandler`, `StaticCallHandler`, `ReceiverMethodCallHandler` | `FirstClassCallableHandler` first: `StaticCallHandler` types `self::collection(...)` as the collection, though the value is a `Closure`. `InertiaWrapperHandler` before `StaticCallHandler`: `StaticCallHandler` never declines a call on a named class other than the subject, so it would reflect the wrapper and floor the prop at `unknown`. `ModelFinderHandler` before `StaticCallHandler`, whose last arm claims every static call on a named class and never declines one | `StaticCallHandler` declines a class expression it cannot name, such as `$record::className()`, and a call PHP sends to the subject's `__call()` that it types nothing for, such as a resource collection's `static::total()`. Those are the shapes `ReceiverMethodCallHandler` reaches. The `Inertia` facade declares no wrapper method, so `ReceiverMethodCallHandler` declines `Inertia::always(...)`. |
| `FuncCall` | `FirstClassCallableHandler`, `ArrayMergeHandler`, `KnownFunctionCallHandler` | `FirstClassCallableHandler` first: `KnownFunctionCallHandler` types `strlen(...)` from the function's return, though the value is a `Closure` | `KnownFunctionCallHandler` rejects `array_merge()`'s reflected `unknown[]`. `ArrayMergeHandler` stays first in case that changes. |
| `BinaryOp\Coalesce` | `BinaryOpHandler`, which claims all of `BinaryOp`, and `CoalesceHandler` | None | `BinaryOpHandler` has no `Coalesce` branch |
| `New_` | `InertiaWrapperHandler`, `NewResourceHandler` | `InertiaWrapperHandler` first where Inertia reads the value: `NewResourceHandler` reads a `new` of a class that is no resource, such as `new AlwaysProp(...)`, as `unknown`. Under `Encoded` the wrapper declines, since `json_encode()` sends the prop object as `{}` | None |

`OffsetReadHandler`, a literal-key read such as `$data['a']` from each object-literal or tuple arm of its holder, an
empty array arm holding none, sits after `MatchHandler` and is the only claimant of `ArrayDimFetch`, so it is in no
pair.

These `MethodCall` pairs are the ones most likely to break under an edit:

- **Attribute filters**: on a model-backed scope, `RelationCollectionChainHandler` and
  `VariableHandler`'s `$variable->method()` arm decline every `only()`/`except()`. `RelationFilterHandler` claims none
  on `$this->resource` itself. On a model-less scope, as on a page, `RelationCollectionChainHandler`
  declines a filter on a property that holds a model, so the receiver rules answer `$this->post->only([...])` with
  `Pick<Post, …>` and `except($keys)` with `Record<string, unknown>`. The same arm declines a method
  `ReceiverMethodReturnResolver::typesByRule()` names, and one it would answer `unknown`, so `ReceiverMethodCallHandler`
  answers `getKey()` or an untyped method on a route-bound or closure-bound model.
- **`RelationFilterHandler` and `ReceiverMethodCallHandler`**: both claim a single-model relation filter, and they agree
  by construction, as [ResourceAstAnalyzer § Attribute filters][attribute-filters] explains. `ReceiverHandlersTest`'s
  "both claim … and answer it the same" cases pin the agreement.
- **`CollectionPipelineHandler` and `VariableHandler`**: both claim a trailing `values()` or `all()` on a `collect()`
  chain. They agree because the peel spells `values()` through `ArrayArms::valuesList()` and peels only an
  `Enumerable` receiver or a `map()` it types itself. Typing the `collect()` argument needs a third handler, so
  `CollectionPipelineHandlerTest` pins this pair instead of the matrix.
- **The map arm**: `VariableHandler` claims a `map()` over any receiver but a bare `$this`, after
  `RelationCollectionChainHandler` and `CollectionPipelineHandler` decline it. It declines a receiver the resolver names
  outside a collection or a paginator, which runs its own `map()`, and a resource collection's items, and adds the
  `null` a `?->` in the receiver sends. Each map writer reads its callback through `ClosureHandler`, so the matrix gives
  every handler one; it claims no `MethodCall`, so it joins no pair.
- **`$this->method()`**: `SubjectMethodTypeResolver` declines when nothing in scope declares the method, or when the
  declaration PHP runs types nothing, so `RelationCollectionChainHandler` never floors `$this->when()` or `$this->can()`
  at `unknown`. It rejects `Model::getKey()`'s `mixed`, so only `ReceiverMethodCallHandler` answers a forwarded
  `$this->getKey()` or `$this->resource->getKey()`.

`VariableHandler` types `$x->member` only from an attribute of the model `varModelBindings` binds to `$x`. It declines
anything else, a relation included, so `ReceiverPropertyFetchHandler` types the relation from what `$x` holds.

The Inertia profile adds `InertiaResourcePropHandler` to the `StaticCall`, `New_`, `MethodCall` and
`NullsafeMethodCall` claimants, and `InertiaTableHandler` to the `StaticCall`, `New_` and `MethodCall` claimants, in the
places [§ Inertia profile](#inertia-profile) gives. The prop handler and `ModelFinderHandler`, which every profile runs,
claim disjoint method names on a `MethodCall`, and the three claim disjoint roots on a `StaticCall`, an API resource, a
model and a table, though each claims `::make()`. The matrix's resource half runs `ModelFinderHandler`'s pairs over
model-rooted query chains; its Inertia half runs each `MethodCall` pair either page-prop handler joins, over a page's
model-less scope, and pins only the prop handler before `ToResourceHandler`.

## AnalysisScope

[`AnalysisScope`] is one mutable object shared by a whole analysis, not a value copied down the walk. Its field
docblocks say what each binding table holds. These nine facts span other classes:

- **Three classes stand for the body under analysis**: `subjectReflection` is the subject; `runtime` holds the runtime
  class, the one `$this` and `static` are and whose model `$this` reads; `declaringClass` is the declaring class, the
  one `self` names and whose parent `parent` names, which is the using class for a trait's method, where
  `declaringFileClass` names the trait. The runtime class differs from the subject when `ResourceAstAnalyzer` reads an
  ancestor's body for a subclass, a helper for a caller's runtime class, or a method of an instance the body builds. A
  `$this->m()` call or a `$this->prop` read reaches its member on `thisMemberClass()` (`memberClassOf()`): the declaring
  class when it declares that member private, else the runtime class. A method on a built instance takes the same rule,
  its preserve check included, but an object whose class does not extend the declaring class runs its own, as one
  `OtherResource::make()` builds does. A static-syntax call reads `staticCallClass()`, which applies no private rule and
  names no class for a named one, a `$var::` or a `parent` the declaring class lacks, so each caller says what those
  reach. Every other `self`, `static` or `parent` reads `relativeClass()` (`relativeClassOf()`), while a call that
  forwards the runtime class hands it to its callee as `static` (`forwardsRuntimeClass()`). The write scans take the
  same two classes (`VariableWrites::of()`), through `detached()` for a body no analysis holds. Whether the runtime
  class is known is [its own rule](#known-or-assumed-runtime-class).
- **`modelClass` is scoped, not fixed**: `NarrowsInstanceofSubjects::resolveNarrowed()` narrows it, with
  `forwardsUndeclaredMembersTo` and `provenProxy`, while a ternary's proven arm, or a value inside a block an `if`
  proves on `$this->resource`, resolves, for `TernaryHandler`, `ReceiverClassResolver` and `ResourceAstAnalyzer` alike,
  then restores all three. The narrowing happens below `AstEngine`'s `analysis:` memo key, so the key does not describe
  the model a nested resolution ran under. A subject method read as a value under a one-model proof is the exception:
  its `method-return:` key gains `@backing:<model>`.
- **`varGuardBindings` keys each proof by its subject** (`proofKey()`): a variable's name; for an API resource's
  `$this->resource`, `PROXY_GUARDS`; for a chain of property reads on `$this`, `'$this->'` and its names. No variable
  spells the last two, so no parameter claim or `copyBindings()` reaches them. `enterMethod()` sets the proxy's aside
  with every name table, `provenProxy` carrying what holds. A chain's proofs (`thisPathProofs()`) reach a closure's
  body, and the arm proofs a ternary binds (`armProof()`, `isArmProof()`) a subject method's, except a path the body
  writes whole or one through it; with `provenProxy`, none does once the body replaces `$this->resource`
  (`CollectsInstanceofGuards::rewrittenThisPaths()`).
- **The resource proxy has one home**: `hasResourceProxy()` says whether `$this->resource` is the proxy, true on every
  API resource, model or not, and nowhere else. `proxyTargetFor()` derives `forwardsUndeclaredMembersTo` for the
  constructor, `rebase()` and `ResourceAstAnalyzer`. Handlers ask through
  `InspectsAstNodes::isProxyFetch()` and `isModelMemberFetch()`.
- **`rebase()` moves a scope to another subject**: a builder calls it rather than writing `subjectReflection` or
  `modelClass`, so the proxy target and the subject's collection facts, `reindexesNumericKeys` and
  `collectedElement`, follow, as `AstEngine::analyzeModelClosure()` does. The narrowing changes only the backing,
  through `setBackingModel()`, since those facts are the runtime class's. `ResourceAstAnalyzer` seeds them from its
  runtime class on any scope, through `seedCollectionFacts()`, so a supplied scope or an ancestor's body reads a
  collection's items as the class Laravel builds does. A built collection's method changes only `collectedElement`,
  through `seedBuiltElement()`; see [A method called on a new resource types its payload][built-payload].
- **`requestVarNames` skips a resource's `Request` parameter**: `ParameterBinder::bindCall()` seeds it for any subject
  but a `JsonResource`. Typing the calls on a resource's `toArray(Request $request)` would move committed resource
  output.
- **`carriesImports` is false only for a getter `AstEngine::analyzeModelClosure()` reads without imports**, for a reader
  that keeps no FQCN channel. **`casesAsLiterals` is true only for the body fallback's analysis and a getter it reads
  whole**, which type a plain enum's case as the literal it sends, except while a read that needs the case's enum, such
  as an `EnumResource` payload, is under way (`AnalysisMemo::readingCasesAsEnums()`). See
  [Receiver types § The body fallback][body-fallback].
- **`varDeclaredBindings` holds a parameter's declared classes**: the floor every narrowing refines, so
  `ReceiverClassResolver` reads it after `varModelBindings`, and a guard narrows it, as `GuardWritePostResource` pins.
- **`trustsThis` marks a body no resource runs**, where `SentAsRead` trusts a member of `$this` beside `[]`:
  `ResourceAstAnalyzer` sets it for what a class publishes for itself, such as an event's payload, and `SentAsRead` for
  a method of a resource's subject. A body read for a call is not marked, since a resource may be its caller, and its
  `analysis:` key says so (`@call`).

### Known or assumed runtime class

The runtime class travels as one [`RuntimeClass`]: the class, and whether the analysis knows it or only assumes it.
`AstEngine`'s and `MethodReturnTypeResolver`'s entries take one, where null reads the class itself, known.
Only a known runtime class types a property write that names `static`, so `SubjectPropertyTypeResolver::resolve()`
reads a property for an assumed one as the subject's own. The runtime class is known:

- in the published class's own scope;
- in a helper that scope reaches through `$this->`, `$this::`, `self::`, `static::`, `parent::` or a non-static
  `Ancestor::m()` from an instance of it, and in a body run on what a `$this->` call declared `: static` returns: each
  is known where the caller's is (the forwarding calls hand on `$scope->runtime`; `AnalysisScope::calleeRuntime()` does
  so for the `: static` receiver);
- for a class the route or config names: a controller, an Inertia middleware, a metadata provider;
- for a `final` collaborator the container fills (`RuntimeClass::injected()`);
- for a static method called through a class's name, since PHP binds `static` to that class;
- for an exact construction, `new X` or `X::make()`, and a method a chain calls on it
  (`AnalysisScope::builtRuntime()`), except the class an assumed scope's `static` stands for, which stays assumed.

Anywhere else it is assumed (`RuntimeClass::assumed()`, or `held()` from a class name), since the object may be a
subclass: a receiver's declared class, the model `$this->resource` forwards to and a method macro's object, a
collaborator that is not final, and an instance method a class's name calls without forwarding, which runs on `$this`
wherever the object is one.

### Writing a scope binding

A writer that binds a name for one body, arm or value, such as a closure, a spread or a narrowing, has one primitive:
`AnalysisScope::within()`. Every change, every seeding step that can throw included, runs inside `within()`, in its
`$enter` or its read, and `within()` then puts back every name table and ambient field in a `finally`.

The scope outlives the expression, so a binding an exception leaves behind raises nothing. The binding answers a later
property with a wrong but plausible type, far from the writer that leaked it. So no writer restores only the key it
believes it wrote, and a new ambient field joins `within()`'s list, which `AnalysisScopeTest` enforces.

A closure a call passes values to, such as a conditional's value, a `map()` callback or a merge closure, is read through
`readClaimedClosure()`, which claims its parameters inside `within()`. A subject method's body is read with
`enterMethod()` as the `$enter`. `beforeGap()`, `resolvingBinding()` and `resolvingName()` stay apart, since each
restores one name's entry. State outside the scope saves and restores itself the same way: the analyzer's walk notes and
`readsKeylessAttributeNames`, `DroppedUnionArms::$held` and its extents, and `AnalysisMemo`'s frames and gap mode.
`ResolvesModelRelationTypes::bindForeachLoopVariables()` takes no snapshot, because a `foreach` binding holds for the
whole body by design, and `ClosureHandler` calls it inside its own `within()`. The closure writers' reads restore over
it, so a same-named closure parameter still resolves against its own binding, as `ClosureParamShadowResource` pins.

#### One lookup for the write a read sees

`AnalysisScope::writesSeenBy()` answers which writes a read of a local sees: its one top-level write, or the values the
gap it falls in holds, a block's write or a branch join's. It answers null where a parameter's binding may still hold,
or a gap's write assigns no value the scan reads; `soleWriteSeenBy()` answers a reader that takes one write.
`VariableHandler`, `ReceiverClassResolver`, `CallableForms::heldCallable()` and `ParentCallChain` read it.
`VariableHandler::joinedValue()` and `ReceiverClassResolver::fromGap()` type a gap's writes themselves: a parameter's
gap joins its old binding, and a write that reads the name lifts the gap (`beforeGap()`). A reader that takes a local by
its syntax goes through `InspectsAstNodes::spelledWrites()` or `soleSpelledWrite()`, which also decline past a
by-reference form or a write that reads what an earlier write left in the local: the `+` operand (one union literal per
write, joined, up to `MAX_SPELLED_LITERALS`), an `EnumResource` payload, a props local, an `array_merge()` argument and
`ResourceAstAnalyzer`'s written local. `HeldCallables::mayHold()` still reads a local's one top-level write.

#### A closure parameter owns its name

Readers rank the name-keyed tables differently. `VariableHandler` reads `varDocBindings` first and `varValueBindings`
last, while `ReceiverClassResolver::fromVariable()` reads `varClassBindings` first and `varValueBindings` only for an
enum case. So an outer binding of a parameter's name, left in any table, outranks the parameter's own binding for some
reader. Nested in `map(fn (Comment $c) => …)`, a `collect(...)->map(fn ($c) => …)` would read its string element as a
`Comment`.

Every writer that binds a closure parameter therefore reads the closure through `readClaimedClosure()`, whose
`claimParameters()` drops each parameter name from every table, its binding end included, and marks the closure claimed.
The writer reads the value the call passes before it claims, since the claim can release a name that value shares, then
binds the parameter to it. `ClosureHandler` calls `releaseUnclaimedParameters()`, which makes the same drop for a
closure no writer claimed, such as a `whenNull()` value closure. It then binds each parameter whose native type names
one class and that no writer bound to a class, or to a value that names one or is `null`: a non-null concrete model in
`varModelBindings`, any other class in `varDeclaredBindings`, before it seeds the body, so a write that replaces the
parameter ends that binding.

Each writer binds the first parameter to what Laravel passes the closure, through [`ParameterBinder`]:
`elementBinding()` names a collection element's binding, which `bindPassed()` makes, and `bindCallbackArgument()` binds
an expression or a value at a position. `whenLoaded()`'s relation classes and `transform()`'s passed variable and filled
model bind in `ConditionalMethodHandler`, whose value closures read through `ResolvesCallbackValues::callbackValue()`.

| Writer | Laravel passes | First parameter bound to |
| --- | --- | --- |
| `BindsMapCallbacks::resolveArrayCallback()`, for every `map()` and `array_map()` | `($value, $key)`, or one element of each array | The element's model, or a concrete model hint it does not extend, in `varModelBindings`; else the element's value, and nothing for an element nothing types, beside the classes a property's `@var list<X>` declares its array's elements as, in `varDeclaredBindings`, where the parameter declares no class. The second holds the key only where the caller passes one |
| `whenLoaded()` | The loaded relation | Its model, its collection in `varCollectionBindings`, or its `morphTo` targets |
| `whenHas()`, `whenExistsLoaded()` | The attribute, the `{relation}_exists` flag | That property read |
| `whenCounted()`, `whenAggregated(…, 'count')` | The count | `number` |
| `whenAggregated()`, other aggregates | The aggregate | The aggregate without its `null`, as the model's declaration or [`AggregateValueType`] types it; nothing when neither does |
| `transform()`'s callback | The filled value | A `$this->prop` read, a passed variable's bindings, or the value's type, a nullable model read as the model. The call proves the parameter non-null, so a bare read of it drops the `null` arm, like any read a guard proves non-null ([Narrowing](#narrowing)) |
| `transform()`'s default | The blank value | The value's full type, `null` included |
| `whenNotNull()`'s closure or first-class callable | Nothing, and always, since a closure is never `null` | Nothing beyond the unpassed-parameter rule below |
| `when()`, `unless()`, `merge()`, `mergeWhen()`, `mergeUnless()`, `whenAppended()`, other defaults | Nothing | Nothing beyond the unpassed-parameter rule below |

A first-class callable in a position where Laravel passes one value binds the same way:
`CallableForms::passingOneValue()` reads it as `fn ($v) => m($v)`. A `map()` or `array_map()` callback also reads a
function or `Class::m` string and a `[$object, 'm']` or `[Foo::class, 'm']` pair so
(`CallableForms::asOneValueClosure()`).

These rules settle the cases the table leaves open:

- **A to-many `whenLoaded()` parameter holds the collection**: binding it to the element model would type a bare `$x` as
  a wrong singular type.
- **An unpassed parameter holds its default**: every conditional and merge writer calls
  `AnalysisScope::bindUnpassedParameters()`, which binds an optional one to its default's type, evaluated as PHP does,
  so `when($this->title, fn ($t = null) => $t)` publishes `null`, as Laravel returns. It binds a variadic one to
  `never[]`, a static closure or first-class callable default to `Record<string, never>`, the `{}` Laravel sends, and
  leaves one whose default it cannot type unbound. A readable `new X` default also binds the `new` in
  `closureParamExprBindings`, which the receiver resolver reads as an unsaved `X`. A map closure's parameters past the
  first, and a `whenNull()` value closure's, which never runs, stay unbound.
- **A variadic first parameter collects its one argument**: `whenLoaded('author', fn (...$a) => $a)` is `User[]`, and a
  `morphTo` `whenLoaded()` binds the list of its targets, its element never `null`. The map binder skips one, since
  `map()` passes two values of different types.
- **`when()` and `unless()` bind a required first parameter anyway**: they bind the condition's `$this->prop`, although
  Laravel passes nothing and the call throws `ArgumentCountError`. The workbench pins it with
  `ConditionalParamPrimitiveResource` and `ConditionalParamEnumResource`, so it stays, and `ts:publish` warns that the
  call throws.
- **`whenAggregated()` types its aggregate as the model declares it**: the model's own accessor or `@property` on
  `{relation}_{function}_{column}`, as declared, then its built-in cast, then, for `MIN()` and `MAX()`, a user's
  `custom_ts_mappings` entry for the related column's type, then what the connection's driver returns for the related
  column ([`AggregateValueType`]), else `number`. Every aggregate but a count or one whose function the call computes
  keeps `| null`, the SQL `NULL` over no rows, unless the model's declaration rules it out.

`ClosureHandlerTest` pins the release, and each writer's own tests pin its claim. `ShadowedClosureParamResource` stays
green with either mechanism alone, so it pins neither.

#### A called method's parameters

A method body read apart from its call, such as a spread helper, the body fallback, a method read as a value or any
analyzer that builds its own scope, binds its parameters with
[`ParameterBinder`]'s `bindCall()`, by the type they declare: the native type, else a whitelisted `@phpstan-param`,
`@psalm-param` or `@param` where the native type is vague. One concrete, non-null model goes in `varModelBindings`; a
`@param` collection generic naming a concrete model the run publishes goes in `varCollectionBindings` with its classes
and kind of key (`DeclaredClasses::collectionGeneric()`), over no native type or any native class or interface its
collection class is within, or narrower than, such as `Enumerable` or `Arrayable`; any other parameter puts its
classes, when it names only classes, in `varDeclaredBindings`; each puts its value in `varValueBindings`. A `Request`
goes in `requestVarNames`, except in an API resource, and a name already bound stays as it is.

A docblock holds only what its author wrote, so a known argument outranks it: a method with a `@param` collection takes
what its call passes (`takesPassedValues()`), and an argument holding a collection binds in the declaration's place
(`CallSite`, `ParameterBinder::passedCollection()`). Its class wins where it is the class the value is, from
`collect()`, `new`, a relation read, a `static` return over one, or a body read; where only a declaration names it, a
method's or a macro's return, a typed or documented property, or a local's inline `@var` (`CallSite::boundsArgument()`),
the narrower of that class and the `@param`'s binds. Either way the native type's class binds where the argument's is
wider. Its element wins where it names one, narrower or another model, else the declaration's binds. Known keys win: a
receiver's, a list an element's collection or a list-only value holds, a record-only value's, the declaration naming
only the kind a moved key is. Where nothing names the keys, the declaration spells them for the value and the receiver
alike: `int` a list, a bare `string` a record, either kind both; a docblock whose key kind the data contradicts
publishes what it says. A value that does not spell the bound keys, such as a list beside a known moved key, is spelled
again from the element. The declaration binds whole for an argument nothing types, one a `?->` can end as null, and a
guarded one not read off an `unread` callback parameter, and a native type keeps binding natively, since PHP enforces
it.

`bindClosure()` binds a closure's parameters from the declaration the AST holds through `bindClosureParameter()`, which
`ClosureHandler` shares for a parameter no writer bound, and differs in two ways: its class goes through
`bindClosureClass()`, so a union of classes binds no class, `X|null` binds as `?X` does, a `@param` the local gate
admits names the class where no native type does, and a `Request` binds as its class in `varDeclaredBindings`; and its
`@param` is read only from a docblock attached to the closure itself, where `AstParser` also moves one written before
the call argument holding it. An untyped one binds nothing, since no call is read. A `map()` callback's model
(`ParameterBinder::elementBinding()`) reads the same declaration: a `@param` model binds where the element names none
and gives way to any the element names, so one naming the element's model clears the guard as a native one does. A
closure's native `self` and `parent` name the classes `relativeClass()` names, there and in that model, and mark the
name in `relativeParameters`, so its receiver reads members as a spelled inline `@var`'s does. A by-reference
parameter, a method's or a closure's, is marked in `referenceParameters`: a reference its caller holds may write it.
`CollectsLocalVarBindings::seedBody()` then seeds the body's own bindings, ends and guards from one `VariableWrites`
scan, in every body reader, a closure's included.

A parameter the body writes keeps its class binding, which ends at the write as [Declared locals](#declared-locals)
says, and a write holding fewer of a declared union's classes ends it as well. Its value binding holds for a read
before its own `$x = …;` and gives way to the written value past it. The binding reads only the
declaration, so the `analysis:` and `method-return:` keys stay valid. A call, spread or read as a value, also binds each
parameter whose declaration binds nothing (no class, no type precise enough to publish, natively or by `@param`) to what
its argument binds, through `CallSite::passedTo()` and `bindCall()`, read before `AnalysisScope::enterMethod()`
sets the caller's tables aside. A value read keys its memo on what the call binds ([The run memo replays what it
recorded](#the-run-memo-replays-what-it-recorded)). A model no row backs yet binds as a `new` of its class, so its key
keeps `| null`, as a `transform()` callback's does. An argument holding narrower classes than a declared abstract class,
interface or union, such as a post passed to `Model $m`, replaces the declared binding the same way. A call binds
nothing for an argument that may hold a closure, whose value hangs on whether the method calls it: the closure itself,
an arm of `?:`, `??` or `match`, or a local the caller's scope binds to one (`HeldCallables::mayHold()`).
Only a caller that calls every callable it reads, as Inertia does (`ExpressionEngine::reading()`), binds it. A
value read binds nothing for a first-class callable either; a spread binds it to the `Closure` it creates, which Laravel
sends as `{}`. A method a parameter of which reaches a `collect()` in its body (`SentAsRead::collectedParameters()`)
has its body read per call too, where no declared return answers (`MethodReturnTypeResolver::passedToBody()`): each
such parameter carries the verdict on whether its argument sends what its read types (`CallSite::passedTo()`), and the
memo keys on it.

### Narrowing

Two mechanisms decide which class a variable, `$this->resource` or a `$this->prop` read holds at one point in a body,
and each restores its binding in a `finally`:

- **An `if` chain's tests**: [`CollectsInstanceofGuards`] reads every `if` in every block of the body, and binds what
  its `instanceof` tests prove in `varGuardBindings`, each proof with the offsets it holds between: a branch's block,
  where its test holds and every earlier one failed, and past the chain to the end of its block, where the tests of its
  leading branches that always leave failed. A branch leaves a whole body by a last `return`, `throw` or `exit()` no
  `break` or `continue` skips, and a nested block also by a last `break` or `continue`, whatever its level.
  `instanceofProofs()` reads a test on a variable or a chain of property reads on `$this` through `!`, an `&&` that
  holds, an `||` that fails, or an `||` chain on one subject. An earlier `return` and a guard's own body read `$x`
  unnarrowed, and a proof inside another holds what both prove (`InstanceofNarrowing::proven()`). A chain's proof is
  read as a ternary's is. On an API resource a test on `$this->resource` binds under
  `AnalysisScope::PROXY_GUARDS`, and `NarrowsInstanceofSubjects::resolveUnderProxyProof()` resolves a value inside one
  of its spans through `resolveNarrowed()`, as a ternary's proven arm, and a value nested in it reads that proof as
  applied.
- **A ternary's proven arm**: `TernaryHandler` resolves it under `NarrowsInstanceofSubjects::resolveNarrowed()`, which
  binds a variable in `varGuardBindings` past its test, or records `provenProxy` for `$this->resource`, setting
  `modelClass` too when one model is left, or binds a chain of property reads on `$this` under its key with an
  `AnalysisScope::armProof()`, which holds at every offset while the arm resolves.
  `ReceiverClassResolver::fromPropertyFetch()` reads a chain under the latest proof in force as what it holds with that
  proof set aside, narrowed by the proof's classes, so every proof around it applies too. A
  test that rules out no class `$resource` is redeclared as, and no `null` it admits, records nothing, and an arm that
  writes its subject is not narrowed.

`AnalysisScope::guardAt()` gives the proof a read falls within, the one that starts latest. `fromVariable()` narrows
whatever binds the variable by it, so a `morphTo` parameter's targets narrow and a collection keeps its element, and a
model-bound variable read bare publishes the subclass a proof names. A parameter a call passes `$x` to takes the proof
in force at the call, for every read of the parameter.

A test binds `$x` only when no write to it can land between the test and the end of what it narrows; a write before the
test, such as the `foreach` assigning the value it tests before each pass, or past the block a nested proof ends with,
is fine; a by-reference `foreach` binds nothing. `GuardWritePostResource` pins both cases. Both see an argument a call
passes to a by-reference parameter of a callee the scan can name, but a built-in's that keeps the value in some form
([By-reference calls](#by-reference-calls)); neither sees one on a receiver it cannot name. An assignment through a
member or key of `$x` leaves its class, so `keepsProvenClass()` keeps a class proof past one that stores a value the
member's column holds, as `ModelFills::keepsModelThrough()` decides, or names a member no column or relation of the
proven models types; a write of `$this->resource` itself always ends the proxy's proof, and a non-null proof ends at
each. [`ThisPathWrites`] answers for a chain on `$this` by an allowlist: an assignment to it or to a chain it reads
through, a by-reference argument or `unset()` of either, a write or `unset()` through any local, a write to a local
bound by reference, a by-reference destructuring included, or to any local once code no scan reads may bind one (`eval`,
`include`, `extract()`, a variable variable), and a write or `unset()` through another `$this` chain of a member the
tested chain reads through (`mayShareObject()`), since two chains can hold one object, end its proof, and so does every
call `safeCall()` does not know to be safe, a call naming the subject's own or an ancestor's class among them
(`bindsThis()`). `safeCall()` takes the framework calls it knows from [`ReadOnlyCalls`], which [`InterveningWrites`]
shares. A closure argument counts by its whole body; the first parameter of a helper callback handed a member
of the resource reads as that member's chain (`handedMember()`). Only a write through the chain itself keeps it, by
`keepsProvenClass()`'s rule. On an API resource a chain the subject does not declare reads through `$this->resource`. An
`if` proof on a chain no class names reads as its classes, guarded, so no conditional guess publishes.

A guard also proves reads non-null, in `AnalysisScope::$nonNullReads`: a `when()`, `unless()`, `mergeWhen()` or
`mergeUnless()` condition for its value, a ternary's for each arm, `transform()`'s filled value for its callback, an
`if` chain's for each block it runs, and the failed conditions of the chain's leading branches that always exit for the
rest of the block holding it. `ReadsNonNullGuards::nonNullReads()` lists the condition forms it reads. A bare read
the scope proves non-null drops its `null` arm, unless that would leave only `null`. A closure or a spread method that
writes a name drops the proofs of that name it came in with. A call between a guard and its read, such as a method
that assigns the read or `setRelation()`, is not seen as a write, so the proof survives it (#115).

`ClosureHandler` runs both passes over a `Closure`'s statements after unsetting every name the body writes from the
outer `localVarBindings`, `varDocBindings`, `byReferenceForms` and `keyBuiltLocals`, and from `bindingGaps` where no
parameter or seeded binding holds it (`AnalysisScope::bindsName()`). So a body-local shadows an outer one even when
written twice. Any other outer binding of a name the body assigns, and neither declares nor imports by reference, ends
where the body first assigns it, as do that name's outer gaps and guards: past that `$x = …;` when it is a statement of
the body, else before the statement holding it. A write inside a nested function reaches the body around it only through
a `use (&$x)`: an arrow function or a by-value `use` writes its own copy.

[Receiver types § A ternary's `instanceof` condition][ternary] covers how a proven arm's classes narrow, and
[known gaps][gap-narrowing] records what each spelling publishes.

### Declared locals

An inline `/** @var T $x */` on a top-level `$x = …;` records a `varDocBindings` span through
`CollectsLocalVarBindings::bindDeclaredType()`. The span runs from after that statement to the next top-level statement
that writes `$x`, and `T` resolves against `AnalysisScope::$declaringFileClass`, a trait's file for a trait's method.
Before it does, each `self`, `static` and `parent` in it is spelled as the class `relativeClass()` names. `self` and
`parent` are the declaring class, the using class in a trait, and its parent; `static` is the runtime class the body is
seeded for, which `AstEngine::bindingsFor()` takes from a value read. The receiver such a tag types, and every value a
member call or property read on it returns, reads a member a subclass can override by its declaration alone
([Receiver types § `self` and `parent`][receiver-self]): a declared type stands even where the runtime class narrows
it, and an untyped member stays `unknown`.

A `$x = …;` nested in a block binds `$x` past its statement, to the end of that block or to the start of the block's
statement holding the next write (`bindBlockLocals()`), as a binding gap holding the value; a `@var` on it spans the
same reads, and types that value where a join carries it past the block (`AnalysisScope::declaredWrite()`), as a
top-level `@var` types its write's value in a join past its span, a bound name's block-final write's included; where the
value names no class, `$this` included, the tag's classes join as `tagOnly`, a `static`, `self` or `parent` tag's
included, so a read they cannot answer keeps the binding's reading and warns. The one exception is a class a `static`,
`self` or `parent` over `$this` names, each class of a union tag on its own, where it declares the member, typed or not:
the subject runs that member or an override, which the binding's reading may not admit, so the class's reading by
declaration stands. A parameter's write that ends its block (`boundLast`) gets no exception: past it the parameter's own
reading carries the member
([Receiver types § Property access on a receiver](receiver-types.md#property-access-on-a-receiver)). A block may not run
and a loop runs it again, so a read before the write or past the block stays unbound, as does a name a reference can
write through (`=&`, `use (&$x)`, `foreach (… as &$x)`, `global`, `static`). Past an `if` that assigns a local on every
path, the join below binds it. A name a parameter or a seeded binding holds takes its gaps from the join below instead.
A body drops the outer gaps of each name it writes that holds no binding, so a closure's own `$x` never reads its
enclosing block's, while a bound name keeps its exit-block gap for the value a closure captures, up to the closure's own
first `$x = …` of it.
`AnalysisScope::copyBindings()` passes a closure parameter the value of the gap one write opened, a block local's or a
parameter's, and in a gap the old binding may still hold past, that binding joined with the gap's writes.

A name with no binding that the body writes more than once is joined statement by statement (`bindJoinedLocals()`), each
span a binding gap: past a top-level `$x = …;` a read takes that value, past a statement whose writes are all nested
`$x = …` the values before it and theirs, and past a `try` what its body or a catch leaves, then its finally. Past an
`if` whose every branch, `else` included, ends with its own `$x = …;` or such an `if`, or always leaves the function, a
read takes only those branches' values, a local written once there included (`branchValues()`); a value that may be a
callable (`HeldCallables::mayHold()`, a variable it cannot follow counted) leaves it unbound, since a returned Closure
object reads apart. A member read leaves out a joined `null`, as it does a ternary's `null` arm, and a write naming no
class beside a value that names one (`ReceiverClassResolver::fromGap()`), which warns where it publishes a type and no
rule types the write. A write in a block that always exits reaches no read past it; inside that block, past the
statement holding it, a key-built local's value read and render props walk first (`AnalysisScope::$walkFirstSpans`),
and take the join's value only where the walk declines. A walk to a read in a block takes a base there, or a value
naming it in any form (a key read, literal, `??`, ternary, `match`, cast or call) or through a local an earlier write
spells from one, as a copy or a key written from it, only as the walk reads that local, declining with it, as for a
local a call the engine cannot name or an `&` item may write first (`ReadsArrayBases::carriesUnreadBase()`). While a
value walk is under way, any read of its local but the walk's own direct read, through an alias or inside another
local's walk, cannot walk again, so a write reading it declines too. Any other write leaves the name unbound until its
next top-level `$x = …;`, and a name a reference can write through is never joined. A parameter takes the same walk from
its own binding, for values only, and walks each block a statement holds too, so a read there past the block's own `$x =
…;` takes that value: an `if` branch starts from what the name held before the statement, a
loop body or a `switch` case also from every value the statement writes. Its own `$x = …;` replaces the value it binds,
alone or beside a class, and a model's where the write is a typed value naming no class, so `$t = json_decode($t)` reads
`unknown` past it while a model's untyped write keeps the model (O11); any other class binding alone, or any other
write, stops the walk, though in a block a write that leaves such a binding standing joins it, as past the block. An
expression binding the receiver resolver names a class for, such as a relation read, holds that class beside its value.
Its gaps carry `receiversKeep`: past a write naming no class a member read keeps the old binding, until the write
`endBindingsAtWrites()` returns as ending it, but past a model's own write of a value the scan types, such as a column
read, it does not. A value read leaves out a nested write the engine cannot type wherever an earlier value, the
binding's or its own `$x = …;`'s, still reaches the read, and an old value it cannot type beside writes that all type. A
closure parameter nothing binds, as `transform($this->opaque(), …)` leaves its callback's, walks from the value its call
passed, which has no type, once a nested write needs the join; `AnalysisScope::$passedValues` keeps that argument, which
no reader binds from, for the join to name. `VariableWrites` classifies each write once, as its scan records it, and
`VariableWrites::scanned()` keeps each body's scan for its first statement's life, which is sound only because no pass
mutates an AST node in place. The cycle guard, `AnalysisScope::resolvingBinding()`, keys a binding by its name and
the bound expression, so `$s = $s . 'x'` reads the value `$s` held before.

Inside the span the assigned value's reading merges with `T` position by position ([§ Declared arms](#declared-arms)),
and `T` fills whole where that reading is vague or only the `null` a dropped arm left. It also replaces a `never[]` a
drop left where it lists, and fills a literal's member that its own item's drop left `null` or `never[]` where `T`'s
member admits that, importing only what the filled member spells.
A union `T` gives the member every arm's type but `null`'s, in one fixed order, and none where an arm lacks the key.
`VariableHandler::declaredLocalValue()` applies that to a value, and `ReceiverClassResolver::fromVariable()` to a
receiver. Each states its own test for vague. A parameter's own binding holds until the body's first write that replaces
it with a value naming another class. A collection binding also ends at a step that replaces its models with other
values, such as `pluck()`, `map()` or `groupBy()` (`CollectionSteps::replacesItems()`), and holds through any
other collection, such as `collect()`'s or `merge()`'s. `AnalysisScope::$bindingEnds` records where, and past it every
read takes the body's own binding, a ternary narrowing it only past its test, as `ReassignedClosureParamResource` pins.
Past a top-level write that keeps a collection binding, such as `$c = $c->keyBy('id');`, a receiver reads the keys it
moved (`ReceiverClassResolver::rekeyedBefore()`). A write in an `if`, `elseif`, `else` or `case` block that always
leaves the function, outside a `try` whose `catch` or `finally` could resume past it, ends it only inside that block, in
`AnalysisScope::$bindingGaps`, where a read takes the value the block's own `$x = …;` assigned. Past a write nested
there in a block that falls through, a read takes that value or the old binding's. A span still outlives a write through
a by-reference parameter of a callee the scan cannot name.

`VarTypeWhitelist` lists the forms a tag may use, a `T[]` list, a one-parameter collection, an `int|string` or
`array-key` key and an alias the file's class sees among them. An alias admits only what its definition would, spelled
directly in the file that wrote it, so one naming an unimported global class declines. A callable inside a shape reads
`unknown` by design, so `extractVarTag()` and `extractParamTag()` accept a reading with as many `unknown` leaves as the
tag has callables, and no more. A `@var` with no reading, an interface's, passes too, since it still names a receiver,
and a closure's `@param` read for its class (`extractParamTag()`'s `$namesReceiver`) passes in any whitelisted form,
its reading partial or absent. A collection local's bare read is what its `all()` sends, so a record keyed of either
kind keeps its list arm.

### By-reference calls

`ByReferenceArguments::effect()` names what a known built-in leaves in the variable its by-reference parameter takes, as
a [`ByReferenceEffect`]: `ksort()` keeps any value, unless flags it cannot read or a string comparison can reorder int
keys; `sort()`, `array_pop()` and `array_shift()` a list; `asort()` and `uksort()` an object, and a list keyed out of
order as `Record<number, T>`, except where `AnalysisScope::$reindexesNumericKeys` says an API resource re-indexes it
back to the list it was, a tuple to the list of its members; a count out-parameter a number; `array_push()` and
`array_splice()` a list of the values they add; `array_walk()` or a by-reference `foreach` each element its writes stay
within, and `array_walk_recursive()` each leaf. A written value's [gaps](#visible-gaps) are set aside as the effect
decides and carried into the element it lands in, unless the text misses what one of the calls on the local wrote: a
value of another class of a name the local spells, or a write under a key another arm of the local holds another member
at, where the call does not leave both members as they were. An empty list holds nothing for a walk to write, and a
wider list holds a value pushed that the read one holds. The local is given up there, and the `@return` answers whole. A
walk's callback values are read in the callback's own scope, its parameters bound to the element and its key, and `.=`
or an arithmetic operator as the operation it performs.
A `foreach` element written before the loop counts only when a loop around both can run it again. A call on a literal
key of a local, such as `sort($groups['x'])`, needs the member at that key to keep the form. `preg_match()` and
`preg_match_all()` with a literal pattern and constant flags write their `$matches` variable the type
[`PregMatches`](../../src/Ast/Calls/PregMatches.php) reads, `WritesMatches`, carried as the form's `matches`: PCRE
itself names the pattern's groups, from a probe that wraps the pattern in a `(?(DEFINE)…)` group PCRE never enters. The
probe drops the leading `(*NOTEMPTY)` and `(*LIMIT_…)` options, which PCRE's JIT and interpreter enforce apart. A verb
that names a mark, told from its text by renaming it to one PCRE rejects, adds `MARK?: string`, merged into a group
named `MARK`, and declines pattern order, which keys the marks by match. A call may not run, so the matches replace a
held value only where that is an empty list or a value they stand for, and a parameter's binding ends only at a call
that is a statement of the body. A name no other write reaches, the form's `sole`, holds the matches past the call
wherever no binding still holds, a parameter's included: a skipped call leaves an unbound name undefined, which Laravel
throws on and `??` replaces. The matches carry `absentKeys`, so `$m['name']` reads a group PHP may leave out as
required: its bare read throws, and `??` replaces it. Every other callee, a computed pattern or flag, or a computed key
replaces the value. `seedBody()` counts no keeping call as a write and records its form in
`AnalysisScope::$byReferenceForms`, with the span of reads it holds for, placed as a binding end or gap is: a copy taken
before the call reads the value as it was. `VariableHandler` reads the value the forms leave, or drops a read whose
value lacks one. A class binding ends there, since no form but `ksort()`'s is an object's. A reader that takes a local
by its syntax, such as an array literal's keys, reads `InspectsAstNodes::spelledWrites()`, which declines a read past
such a call.

### What deliberately stays unbound

These shapes stay unbound on purpose, so they resolve as `unknown` rather than as a guess:

- **A local past a write the join cannot read**: a `foreach`, `unset($x)`, `.=` or a by-reference call other than a
  keeping one leaves it unbound until its next top-level `$x = …;`. A key write, such as `$data['k'] = …`,
  `unset($data['k'])` or `+=`, does too; a returned variable's walk reads one, and so does a value read of a local the
  body assigns whole (`AnalysisScope::$keyBuiltLocals`), over the statements before the one holding the read, or, where
  that one writes it too, over those on the read's path into it (`StatementBlocks::pathTo()`), which may leave it `[]`
  (`| never[]`), unless the body writes it in a way the walk does not read (`VariableWrites::walkReadsEvery()`). Where
  that walk holds `unknown`, a join may lay it beside another return's typed value, so such a read keeps its reading
  only as a returned literal's keyed value no other return of its body names, or as a whole `return` whose walk holds
  only the whole-body walk's keys, typed alike; a caller's join is not seen, and can keep the arm (#162). A render's
  props keep a key whose whole value is `unknown` unless one of the component's other renders, as first read, names a
  dotted key over or under it, or those that type it give it only a placeholder, which the render join does not keep
  beside `unknown` (`InertiaPageAnalyzer::untypedStands()`); a declined block read's warnings do not stand, a `+`
  render's second read declined on a later operand included. A local a reference can write through, made by `=&`,
  `use (&$x)`, `global`, `static` or `foreach (… as &$x)`, stays unbound past every write. A member or key write on a
  local holding only models, such as `$p->title = 'x'`, is no write of it, since Laravel stores the value in that model,
  where the scan shows the column holds it (a constant, `.=`, `+=` or `++`) and no key write lands on a local that may
  be `null`. Neither is the key a variable reads, `$k` in `$a[$k] = …`, nor a variable variable's write.
- **A first-class callable**, such as `->map(...)`: there is no closure body to bind a parameter into.
- **A `map()` whose argument is no callable form**, such as a variable holding a closure: the same reason.
- **A parameter past a write that names another class**: its binding ends there. A write whose value names no class,
  or an operator such as `.=`, leaves a class binding standing, since only the old binding is known, though a value
  read takes what its own `$x = …;` writes where it binds a value, or a model the write gives a typed value, and past
  a write nested in a block the old value or the one written; a `foreach`, `catch` or by-reference write ends it, but
  a call that keeps the value's form.

### Key marks

A [`KeyMark`](../../src/Ast/Arrays/Shape/KeyMark.php) says whether every key a value or an analysis may hold was read.
[`KeyMarks`](../../src/Ast/Arrays/Read/KeyMarks.php) stamps and reads it. A value's mark holds while its `of` is still
the value's `type`. An analysis's mark holds while its rows and read flags hash to `of`, so any later change voids it. A
text that names every key it may hold (`KeyMarks::closedByText()`) is complete with no mark.

- **Who stamps.** The returned-variable walk stamps its analysis, and the value an inline read of it gives, complete
  only where `ArrayWalk::readsEveryKey()` holds and no left-out value warned while it ran. `AstEngine::analyzeMethod()`
  copies the mark onto its clone.
- **Who may trust it.** The walk, for a parameter's start, a whole write, a key's write (`ArrayWalk::writeName()`), a
  `+=` operand and a `??=` fill (`ArrayWalk::coalesce()`), which a complete mark lets write its default. A merge call,
  whose reads per return stand only beside complete branches (`settlePerReturnReads()`) and whose complete branch
  opens no key (`mergeOpenTo()`). A literal's items (`LiteralMark`), where a complete item or merge keeps the seals
  before it.
  A local's binding or spelled write is what was assigned, so a read a write no scan records may reach takes no claim
  (`VariableWrites::unreadWriteReaches()`).
- **Where it may not go.** `AnalysisScope::bindValue()` is the one writer of `varValueBindings` and strips the mark. A
  passed argument's mark stays as a template in `$sealTemplates`. A value read (`boundValue()`) takes it back only
  while it holds and the body writes the name in no form (`$writtenTemplates`, noted once as the body is seeded); where
  the body writes it, the read re-mints the template's seals and drops the mark, so its unit falls back. A walk's start
  (`seedValue()`) takes it whatever the body writes, since the walk reads those writes. A closure capture
  copies it as incomplete. A memo key reads `KeyMarks::fingerprint()`, never the object
  (`CallSite::signature()`), and a fixpoint seed is stored without its mark.
- **May lift.** `KeyMark::$merges` ([`MergeHold`](../../src/Ast/Arrays/Shape/MergeHold.php)) says what a read may hold
  of `merge()` items at an int key: none, named ones alone, or any. A resource's `filter()` keeps the keys before a
  spread of it, sends its values over the keys after it, and renumbers those keys where the merged array is
  empty or a list, which a named one never is. A read with no mark, or a mark that does not say, may hold any
  (`KeyMarks::merges()`); `KeyMarks::mayLift()` is "not none". `LiteralMark::unpacked()` treats a spread over an earlier
  name as beaten, passing only plain seals, only where that spread may lift; a value's text lists its names
  (`shownBy()`), and past any key it passes no merged fill that is unproven; `mergeBeats` still follows whether the
  literal lifts merges at all.
  - A literal holds any at an unread item, an item that writes any key and a key under a numeric name. A merge item is
    named only by proof (`KeyMarks::mergeOf()`): each array the call may merge is read whole, sure, holds no `merge()`
    and has a key under a name that is always set, a `when()` value's too, as Laravel tests the array before it removes
    one. A spread holds what its read and classifying read do, a named one any where another item lays a key it may lay.
    A value under a string name keeps its merge inside it.
  - A join (`KeyMarks::joined()`, `joinedValues()`) holds the most any branch does; a copy or re-mint keeps it.
  - The walk's (`ArrayWalk::merges()`) is never set by a write; it is read off what the walk ends with, so a write path
    it misses holds any. It is what the start and each value taken whole hold, by their marks (`ArrayWalk::assign()`,
    `plus()`, `$valueMerges`), unless a doubt, which is every write it could not read (`mergeFreeDoubt()`), or the shape
    a path holds, the walk's own or an early exit's (`mergeFreeShape()`, `WalkExit::within()`), is off the merge-free
    list in `WalkProvenance`. A whole write that never reads the variable drops the start's
    (`WalkProvenance::replaced()`).
- **Rests.** `KeyMark::$rests` says a read is complete only as something in it reads as whole: a `return [];` guard
  (`emptyBranch()`), a join, or a key a private or protected constant spells (`AnalysisScope::hidesKey()`). A literal or
  a walk rests where a value under a key it holds does; the walk's record marks that key in `$open`, until a write that
  always runs replaces the value (`WalkProvenance::restsIn()`).
- **Past a merge.** `WalkProvenance::mayVoid()` says a `merge()` the walk holds may void a write of a key: any may, a
  named one only at a key it may lay (`$mergedKeys`). There `ArrayWalk::touched()` refuses the claims a value brought,
  and a `??=` fill (`fillLacking()`) is unproven (`SealLedger::unproven()`), and not made at all where a whole value the
  walk took in, or the default, rests. A write or `unset()` of a key a named one may lay makes the walk's fills unproven
  too, and what it holds any. The claims a walk starts with are unproven past any `merge()`, unless that start rests,
  and so is a re-mint of an unproven one. An unproven seal stands only where the same read with no guard and no join
  passes it on: not in a join or a walk's result beside a read that rests (`voids()`), not where such an item of a
  literal may write over it (`LiteralMark::restsOn()`, which spares the item's own seals), not from a spread's
  classifying read, and not past a whole write or a `+=` (`ArrayWalk::inherit()`).
- **Spreads past a merge.** Past a merge item that may be empty, `filter()` may renumber the keys a spread brings, so a
  spread claims there only what develop's read, with no guard and no join, claims. `LiteralMark::spreadClaims()` says so
  ([`SpreadClaims`](../../src/Ast/Arrays/Shape/SpreadClaims.php)) before the spread is read, and
  `ResourceAstAnalyzer::spreadRead()` reads it as a unit of its own, so a claim it may not make costs no sibling its
  own. It claims nothing past an item that rests or a spread that holds a merge, nor where
  it is a value bound before the body or one `InlineArrayHandler::planArms()` classified. The plan reads before the item
  loop does, so it reads the keyless items before such a spread ahead (`ResourceAstAnalyzer::claimsPast()`), where
  the spread claims or stands on a `+`'s right, and keeps the answer for its later spreads
  (`InlineArrayHandler::askedOnce()`). The literal a `+` equals puts the right's spreads first, each with the left's
  items PHP lays before it (`LiteralArms::laidBefore()`). As the item loop reads those later, one read whole leaves the
  spread what develop claims, a spread that holds a merge too. A value under a key and a later merge keep their claims.
  At a unit's floor no unproven fill stands past a spread, whatever that holds, as on develop.

### Seal units

A complete mark carries seals: run-unique ids for a claim no unsealed read makes. [`SealLedger`] tracks them inside a
publish root (`SealLedger::publishing()`, opened by the resource and route transformers). A unit (`SealLedger::unit()`:
a method, value or closure read, a resource subject, spread or merge, a page's `+`, an Inertia page from props to the
render join and the rewrites after it) passes only where its result carries every id its reads registered. Otherwise it
settles its drops as `DroppedUnionArms::unitRead()` does, retires its ids, rolls `AnalysisWarnings` back to its mark (a
`durable()` entry, which a cache outside the memo will not replay, stays, moved by `AnalysisWarnings::reorder()` to
follow the warning the re-read raises again), evicts the memo answers it stored (`AnalysisMemo::evictSince()`), and
puts back what readers compare a count of: the spreads left unread (`UnreadSpreads`) and the reads of a variable by its
own write that missed (`MissedSelfReads`), as a `parent::` spread or a page's props would decline for a read that does
not stand. `SealLedger::attempt()` puts the same back for a read it declines. A new count or flag a caller compares
belongs there too. The drops' warning log is the exception: a withdrawn entry stays in its length, which
`DroppedUnionArms::warningMark()` returns, so a reader asks whether a read warned with `warningsSince($mark) === []`,
never by comparing two marks. Only `BaseReadMemo` compares two: one moved in vain costs it a remembered answer, no type.
The unit then reads again one step down: with joins refused, then at its floor, then with sealing off. A frame that
refuses joins from its first read starts at the second step, as does a `'part'` whose first read met no base it may join
(`SealLedger::noteJoinable()`), and the `joinless` and `floored` stats count the units each re-read passes. A unit holds
only a gap's warnings and raises the rest where the unsealed read does, so a unit that passes prints its warnings in the
same order. A page's `+` instead holds each left-out arm's until it is read, so those print after its other warnings,
and only those go, where it declines for an arm left out; with an operand it cannot read it keeps them. While sealing,
the memo keeps a sealed answer in a second slot, so a sealed read never replays an unsealed one, and computes a key at
most `SealLedger::RECOMPUTE_CAP` times a root, past which its reads claim nothing. It stores no answer that holds a read
past the cap (`AnalysisMemo::store()`), so none reaches the next root. A walk's start re-mints a passed template's seals
and owes, tied to the whole value, none plain and no owe paid, and `ParameterBinder` retires the argument's. A `??=`
fill mints; a merge closure's body reads its captures as a closure does, incomplete.

Each component of an Inertia action is a root of its own within the action's (`SealLedger::rooted()`), with one page
unit in it, so its ids, its refusals and its budget are its own: a claim one page loses, in its props, their join or a
rewrite after it, costs no other page. The budget is the cap for each of the page's render calls, and spans every read
of the page, so a page that reads again step by step stops claiming what it keeps losing. An analyzer that overrides
`collectComponentBranches()` or `buildPageData()` has its action read as one, so there a claim one page loses may cost
another.

- **Owes and `paid`.** A mark's owes say its read may be empty, and every join owes. Each stamp decides afresh whether
  they are paid: a row the read always sends pays them, an exclusive join (a branched base or a joined local) is paid
  where every arm is never empty (`KeyMarks::neverEmpty()`), and a walk's whole paid value or a literal's never-empty
  spread carries a proof that any write which may leave one of its keys unsent ends. `sealsIn()` and `passedIn()` read
  every owe, so a spread or merge unit passes one along; `deliveredIn()` and `LiteralMark::keyed()` read only paid ones,
  so a subject, method, value, closure or page unit whose read may still be empty falls back. A mark is unsure
  (`KeyMark::$unsure`) until a literal's stamp, a join's seal or a walk that took in no unsure value says otherwise,
  and `KeyMarks::unsured()` re-marks the read of a method that can end without a value unsure. An unsure mark pays no
  owe and is never "never empty", and a join takes an unsure arm's rows as optional.
- **The floor.** With joins refused, a read may still make a claim that is lost: past a `return [];` guard, or in a
  helper whose value is dropped outside it. Lost, it would cost the unit each claim beside it. At a unit's floor
  (`SealLedger::atFloor()`) a mark that rests says its keys were not all read (`KeyMarks::asRead()`), so nothing rests:
  no `??=` fills past a guard and nothing is refused for one. Every unit inside is at its floor from its first read. A
  unit whose read there holds a fill a `merge()` may void reads once more, as one within a floor: develop publishes such
  a fill only where it keeps every claim beside it, which the wider claims of a unit's own body would hide.
- **Within a floor.** Inside a unit that a unit at its floor reads (`SealLedger::withinFloor()`), nothing says a claim
  that leaves is kept, so no place hands one on that the least read of the same code would lose there. A walk takes
  over no claim of a value (`ArrayWalk::inherit()`), a lone return the sweep cannot read is read suspended
  (`ResourceAstAnalyzer::loneReturnAnalysis()`), a key a hidden constant spells counts as one no name spells
  (`LiteralMark::keyed()`, `ArrayWalk::restsOn()`), a spread past a `merge()` and an array base's `+` read with no unit
  of their own (`ResourceAstAnalyzer::spreadRead()`, `ReadsArrayBases::plusBase()`), and any spread may lift a
  `merge()`, so a later item passes no claim (`LiteralMark::unpacked()`). The unit that took the step keeps all of
  these for its own body, as does a unit that reads a part of that body (`SealLedger::PARTS`). A new place that hands
  on a claim must ask the same. `AnalysisMemo` keys an answer read at a floor apart, as the units inside it are within
  one, and `BaseReadMemo` keys both apart.
- **Dropped reads.** A read whose value is thrown away, or kept without its mark, would leave a claim no result carries
  and fail the unit around it, so it reads through `SealLedger::unclaimed()`: the read that tells a `+` operand's kind
  or binds it, each of several unions a `+` may be, the arm `yieldToNamedArm()` reads for its keys, a spread past a
  `merge()` no claim passes (`spreadRead()`), the right of a `+` an array base is (`plusBase()`). That is a unit with
  no join, which stands where a later write took each of its claims over, as one that replaces a `??=` default does,
  and reads unsealed at once where a claim is left, as its floor would leave the same one. Within a floor it is no unit
  and may claim: the claim is lost, so the unit around it reads unsealed and hands on none of its others. An array
  base's `+` is a unit too, save within a floor, as its sum carries the left's mark only where the right adds no key.
  The gate (`readsAsArray()`) asks of each side what `plusBase()` reads of it, so of the right with no join: a gate
  that admits more than its reader reads costs a second read. Where a join on the left fails, the sum gives no keys
  though the gate said it reads, so it refuses for its caller, as a walk would else publish the keys of the local's
  other writes without the sum's.
- **Refused frames.** A value, method-value or closure unit, and every unit below one, refuses joins
  (`SealLedger::joinsRefused()`): no branched or merged base reads as a join there, so a value keeps its union of arms,
  and `AnalysisMemo` keys an answer read in one apart. `SealLedger::joining()` holds in the other sealing frames.
- **Refusals.** `ArmJoin` reads a ternary, `?:`, `match` or closed `array_merge()` base as one join only while
  `joining()`, and only from arms its allowlist admits: by syntax at the gate (`ArmJoin::form()`), where no arm reads a
  variable under way, then read whole, typed and keyed by names with no `merge()` it may lift, nothing dropped or
  warned. `ArmJoin::localForm()` admits a local's spelled writes (`spelledWrites()`) as a join's arms under the same
  gate. Outside a joining frame either gate notes the read would have sealed (`noteSealable()`). An arm that fails at
  read time calls `SealLedger::refuse()`, an id no carrier holds, so its unit falls back to the read with joins refused.
  The walk of a local whose gate takes a write only as a join is a unit of its own
  (`ReadsReturnedVariables::pastGate()`), so a join that fails there costs that local its joins and nothing beside it.
  An arm the gate stops mints no id, so the unit's other joins pass unless beside its spread, or with it in a returned
  local. A whole write the walk lands nowhere, as in a condition, is admitted through no join
  (`ReadsReturnedVariables::readsWhole()`). A statement on a key a `merge()` may void, in a local that holds a claim a
  value brought, refuses too (`ArrayWalk::touched()`). A join mints one seal and one owe, always rests, and is never
  plain. A spread or subject unit whose body can end without a value refuses joins from its first read
  (`SealLedger::unit()`'s `$refusesJoins`). `ResourceAstAnalyzer` reads a `toArray()` whose returns the sweep cannot
  read sealed only where its lone own return is the one value the body can end with.
- **Declined reads.** A reader may set a finished read aside for what it holds: a value that reads the local it is
  written to, an `unknown` in a block's render, an unread spread. Where only a claim read that, the read without it may
  stand, so it goes through `SealLedger::declinable()`: a unit that refuses where its caller declines the read, so that
  read alone is made again. A new reader that declines a finished read must too, and names what it reads again for:
  - `'joins'`, where the read met a base it may join (`noteJoinable()`, which both memos replay): a local's walk to the
    block that reads it (`walkedLocal()`) and a `parent::` spread (`relativeMethodSpread()`). Each local read again
    doubles the reads of the locals below it, so one that met no such base is not.
  - `'claims'`, for a join or any id it registered: `walkedAnalysis()` and a page's whole `+` (`pathProps()`).

  A claim lost in a read that stands is for the unit around it to miss, which then reads again without it.
- **Remembered base reads.** [`BaseReadMemo`], one per scope, keeps the gates and joins of one base read, so a chain of
  locals whose writes read earlier ones reads each link once, not once a path. A session lasts the outermost remembered
  read; a call into the host's readers (a literal, a host base, a walk) is a barrier, and a remembered read behind one
  opens a session of its own, as only between barriers do the scope's tables, the guards, the open unit and the read
  modes stand still. An answer is reused only while each local it asked about (`AnalysisScope::readsLocal()`) is under
  way as it was, and only where its read left nothing behind but dependencies and ids; a reused analysis is a copy, its
  ids re-minted one per group (`KeyMarks::rereadInto()`). A unit that passes inside a read leaves nothing behind, one
  that falls back does. A helper's body is read afresh at each call, so a chain of helpers that each read the one before
  twice doubles with each link. A chain of locals that each spread the one before in a nested literal,
  `['x' => [...$previous]]`, grows about as fast, as a literal is a barrier, and keeps its type. Where each such link is
  a ternary given a key, the chain passes `BaseReadMemo::BUDGET` computed reads in one outermost session at five or six
  links, or from three where both arms spread: each read past it refuses its join, and its unit re-reads with joins
  refused.

`InlineArrayHandler::planArms()` reads each spread to classify it, and that read registers claims of its own.
`LiteralArms::$values` hands it to `ResourceAstAnalyzer`'s item loop, so a spread written in place carries both reads'
claims (`LiteralMark::spread()`); a spread the print keeps as an arm delivers neither, and its unit falls back. Past a
merge that may be empty the classifying read is a unit too, unsealed where it claims ([Key marks](#key-marks)).

## Subject mode

Subject mode types `$this->prop` from the declaration `thisMemberClass()` reaches, the runtime class's or the declaring
class's private one ([§ AnalysisScope](#analysisscope)). It always applies when `AnalysisScope::$modelClass` is `null`,
as for a broadcast event, a DTO or any plain class. On those `$this->resource` is the subject's own property,
since only an API resource has the proxy. On a model-backed subject, it applies to a property
`SubjectPropertyTypeResolver::declaresOwnProperty()` claims, which answers before the model's attributes and relations.
PHP reads a declared property before `JsonResource::__get()` forwards to the model, so a resource's own `$stats`
publishes that object, not a same-named attribute. A result naming a model the run does not publish declines rather
than emit a token nothing imports, and with no published set to read, an abstract or `Illuminate\` model is still
known to have no file. [ModelAttributeResolver § Models a run publishes][published-models] covers the set.

A name the framework declares is never the subject's own, however the subject redeclares it: `JsonResource`'s
`resource`, `with` and `additional`, `ResourceCollection`'s `collects` and `collection`, every `Model` property, and
every static property. The exclusion keeps `$this->resource` meaning the backing model. `preserveKeys` is deliberately
outside that set, because Laravel reads it with `property_exists()` rather than declaring it.

[`SubjectPropertyTypeResolver`] is the one home for how such a property types, for
`AstEngine::analyzePublicProperties()` and both handler arms:

- It reads the `@var` docblock, then the native type, then an untyped property's default, typed by
  `ValueResolver::resolveConstantValue()` as a parameter default is.
- A non-public property declared without a value publishes `null`; a public one left `null` declines, since code
  outside the class fills it.
- The default joins the type of each value a method the class runs assigns the property whole or by a compound
  operator, an ancestor's, a trait's or, through the runtime class, a subclass's included, each write found by
  [`PropertyWriteSites`] once a run per class and property.
- A write counts only where the class runs its body: a trait's method the class overrides is skipped, unless an alias,
  the class's or a used trait's, still runs it, typed then under that alias in the trait method's own scope. An
  ancestor's method a subclass overrides still counts, since `parent::` may run it.
- A constant expression is evaluated as one; any other value is read in the writing method's scope
  (`AstEngine::analyzeExpressionValue()`), where a read of the property itself takes the default and constant writes
  under an `AnalysisMemo` guard.
- A write inside a nested class, a named function or a static closure is skipped, since `$this` there is never the
  object.
- A write a closure or arrow function in the method holds joins even where the closure may never run, read in that
  closure's scope: its declared parameters through `ParameterBinder::bindClosure()`, its body's locals and, for a
  closure, only its imports, as the method held them there, which leaves a by-reference import `unknown`.
- That closure read declines where it leaves out a union arm it cannot type, as `$n ?? 'z'` over an untyped parameter
  does, or reads an import that a closure it passes through reassigns anywhere in its body, which the scope reads as
  that assignment's value wherever the read sits.
- Any other write declines: a value the engine cannot type, a whole `unset()`, a computed `$this->{$name}` write in
  application code, or an argument to a by-reference parameter of a callee the scan can name ([`ByReferenceArguments`],
  which the local write scan shares), such as `array_push($this->tags, 5)`, except the pointer functions `end()`,
  `next()`, `prev()` and `reset()`.
- A value naming `static` is typed against the scope's runtime class where it is known, and declines where the scope
  only assumes it, on a receiver or in its method's body.
- The check cannot see a by-reference parameter on a receiver it cannot resolve, a write by a subclass of a receiver's
  declared class (`$this->holder()->views`), or a write from outside the class.

A helper the value calls while it is already being read is read again under `AnalysisMemo::reenterOnce()`, so its own
read of the property takes the default and constant writes too. Where reading the property as the type that joins, under
`AnalysisMemo::seeding()`, would join an arm that type lacks, as a write nesting what the helper returns does, each such
write reads the helper cut instead. Only the outermost property typed reads a helper again: one typed inside it reads
its writes under `AnalysisMemo::cut()`, as before the re-entry. The work is the cut read's plus one read per call and
property the outermost writes reach for the check and one for the fallback; a property typed inside adds none.

An element write, an element `unset()` and a by-reference `foreach`, whose values
`VariableWrites::foreachElementValues()` reads, apply to each list or object arm of the joined type in any order until
none changes, and decline on any other arm or on a path to a member an arm may lack ([`ArrayArm`]). An object the class
may send as a list also publishes that list unless its members admit it, which in a re-indexing resource
(`ResourceCollections::reindexesNumericKeys()`) needs one type or the array's order, and order is known only for the
default and constant writes.

The dispatcher never hands a chain's inner node to a handler, so there are two arms. `ThisPropertyHandler` types a leaf
such as `$this->teamId`. `PropertyChainHandler` receives `$this->post->title` whole and resolves its root itself. With
no backing model, only a `Model` root hands off to the relation walk. On a model-backed subject it declines a root
`declaresOwnProperty()` claims, so `ReceiverPropertyFetchHandler` follows `$this->stats?->views` through `PostStats`.

## Dependency recording policy

Every file an analyzer parses goes through `AstParser::parseFile()`, directly or through [`MethodLocator`]. It records
the file with `DependencyRecorder::record()` before it checks its AST cache, so a cache hit records the dependency too.
A read that bypasses it leaves the generation cache serving stale output when that file changes.
The 256-file AST cache never evicts a dependency's file (`DependencyFiles`), so a framework file is parsed once per run.
`AstParser::parseSource()` records nothing, so use it only for source that is not on disk.

A type read from reflection records the class it reads with `DependencyRecorder::recordClass()`, parents, traits and
interfaces included, so an override or a trait edit counts. Each reader records before it looks the member up, so a
member that does not exist yet still records its class. The readers are `ReceiverMethodReturnResolver::resolve()` and
`ReceiverMemberReader::value()` per receiver class, `DeclaredClasses::returnClasses()`,
`ReceiverMemberReader::classes()`, `LaravelTsPublish::toTsType()` and its three member readers,
`StringSerialization::jsonStringType()`,
`ModelAttributeResolver`'s contexts and caster reads, `ModelAttributeResolver::subclassKeyTsType()`, which records every
published model, `ByReferenceArguments` for the class or user function file it reads by-reference parameters from, and
`MacroCallResolver::reflect()`, which records the file that declares a closure or function macro. A cache in front of
such a read records before its lookup, or replays what it recorded, as `resolveAttributeClass()` and
`TypeAliases::find()`, which reads each class an alias import names, do. Recording never
deduplicates, because a memo frame keeps the paths recorded after its mark.

`MethodLocator` records nothing itself: it hands a method's file to `parseFileMethods()`, which reads it through
`parseFile()` and walks it for its methods once while it stays cached. `locate()` finds a method wherever it is
declared, matching the name case-insensitively as PHP dispatches. `locateOwn()` searches the class's own file only. A
method inherited from another file is a deliberate miss, the signal callers use to detect delegation, while a parent
declared in the same file is a hit. Both memoize misses. `locateDeclared()` searches the class's own file, then a trait
the class itself uses, composed of those two memoized lookups.

The body fallback records its dependencies the same way, because `MethodReturnTypeResolver` re-enters `analyzeMethod()`,
which reads the helper's file through `MethodLocator`, and `analyzeMethodValue()` locates the method through
`MethodLocator::locate()`. So a resource typed from a helper's body is invalidated when that helper changes.

### The run memo replays what it recorded

[`AnalysisMemo`] is a container singleton holding the engine's cycle guards and a per-run memo of four analyses:
`AstEngine::analyzeMethod()`, `MethodReturnTypeResolver::resolve()`, `AccessorBodyAnalyzer::analyze()` and
`ModelAttributeResolver`'s accessor waterfall. The two accessor keys gain an `@importless` suffix for a read that
carries no imports, and all three gain `@casesAsLiterals` for the body fallback's reading. Every key gains
`@casesAsEnums` while a read that needs each case's enum is under way (`readingCasesAsEnums()`), and `@gaps` while the
[gap mode](#visible-gaps) is on (`showingGaps()`), so their answers stay apart. A fact, such as a class set or a bool,
goes through `rememberFact()`, which computes it with the mode off under its plain key, so both modes share one answer:
read through gap text, a fact could answer each mode differently. It also holds the per-class reads each resource prop
repeats: `JsonApiResources::relationships()` and `includedResources()`, `ResourceCollectionBody::sendsCollectedList()`,
`ResourceResponseBody::holdsWrapKey()`, and the two model guesses in `GuessesModelResources`.

`analysis:` and `method-return:` also key on what a value read's call binds: `CallSite::signature()` adds an `@args:`
suffix spelling the bindings its arguments make for the parameters whose declarations bind nothing, so two calls that
bind alike share one answer, and a call that binds nothing keeps the plain key. The arguments are read in the caller's
scope before the callee's frame opens, so what they record is the caller's. A subject method read under an `instanceof`
proof that holds `$this->resource` to one model adds `@backing:<model>` to its `method-return:` key, so the read with
the proof and the one without never share an answer. A body read for a caller whose runtime class is not the method's
class, as a private `$this->m()` or a `self::m()` is, adds `@runtime:<class>` to its `method-return:` and `analysis:`
keys, so two siblings never share an inherited helper's `static`. A `macro:` key names the class the call reaches,
which decides whether `__call()` runs, and adds the runtime class, whose macros decide what runs, the same way. A read
that only assumes its runtime class adds `@assumed` to them and to `macro:`, so a receiver's read of a body never
shares one that knows the class. `RuntimeClass::memoKey()` spells both suffixes for all three keys. The `method-body:`
cycle guard stays per method, so a recursion that passes a new value each time stops at its first repeat.
A body read for Inertia adds `Reading::memoKey()`'s `@inertia` to its `analysis:` and `method-return:` keys, and
`@filtered` after it under a resource's filter; a response's extras read adds `@unfiltered`. So a helper read for a page
never shares the answer a read for anything else gets ([Inertia profile](#inertia-profile)).

A stored answer keeps the dependency paths, the dropped-arm count, the `UnreadSpreads` counts, the ids of the gaps it
made, replayed or spelled and of the ones a merge filled, and the drop warnings it raised or held, all recorded while it
was computed, and every reuse records them again (`DroppedUnionArms::replay()` for the gaps and warnings). A warning a
read thrown away withdrew after the answer was stored is raised again where a read that stands reuses it, and
`AnalysisWarnings::addOnce()` keeps a replay from printing a line twice. The generation cache, the accessor `null` rule,
a `parent::` spread's read and the run output therefore see what a fresh computation would have shown them. A cycle can
cut an answer short, so each answer is stored with the guards it found held, and `AnalysisMemo::reproducible()` reuses
it only where nothing it read has changed and exactly those guards are held again. No answer depends on which entry
point read it first. `AnalysisMemo::reenterOnce()` lifts each guard entered before the one its caller holds, so a
property write's value enters a method already under way once more, and the `typing-property:` guard bounds the cycle.
It never nests, and throws if a call would: `cut()` holds the lifted guards again for a property typed inside, and
records a marker for each, so an answer it shaped is reused only where the same guards are lifted. A lifted guard counts
as not held, so an answer computed under the lift is never reused where that guard is held. `reentries()` counts each
entry into a lifted guard, and each reuse of an answer that entered one, so a caller can tell a read that went through
an analysis under way whatever was read first. `cuts()` counts, the same way and by guard key prefix, each read that met
a guard already on the stack, which `LaravelTsPublish` compares around a caster's `get()` read; `reset()` keeps both
counts. `seeding()` marks a guard that answers a seed in place of its cut: no answer that met it outside the check is
reused there, and one computed there is reused only until the check ends. `computations()` counts the answers a run
computes, which a test bounds.

`AnalysisMemo::reset()` drops every answer. `BaseRunner::resetRunState()` calls it when a run starts, and
`ModelAttributeResolver::buildMorphTargetMap()` calls it too, so no answer outlives a run or a morph map. A guard
outside `AnalysisMemo`, such as an `AnalysisScope`'s `visitedSpreadMethods` or `resolvingLocalVars`, may span a
memoized call, since that call builds its own scope, but a memoized analysis must never read one, or the reuse rule
cannot see it.

## MethodAnalysis

[`MethodAnalysis`] carries a method's property rows plus the FQCN channels that imports and aliases are built from. Its
constructor docblock describes each channel.

### `addProperty()` is the only way a value becomes a property

`MethodAnalysis::addProperty()` turns a handler's `ValueExpressionResult` into one property row and routes every channel
the result carries. Every collector goes through it, so a channel added to `ValueExpressionResult` reaches all of them
at once. A collector that built rows by hand would miss a new channel silently. Nothing throws, the property still
types, and only the generated TypeScript shows the missing import or alias.

The row also keeps the result's `keepsKeys`: the value is an object, such as a `Collection`, whose keys `json_encode()`
writes as they are, so a resource's re-index skips it.

A row's `optional` is its printed `?`. Two facts on the row say why, each kept only where true: `absent`, the key is
missing on some path and a value held before it survives there (a write that may not run, a member of a spread that
may be `[]`, a branch lacking the key), and `removed`, its value may be removed (a `when()` MissingValue, an Inertia
`optional()` prop) and no held value survives. A `?` a cast or a docblock puts on a row sets neither. A `?` read back
from a printed type cannot tell them apart: `InlineObjectResult::of()` records each optional key's facts in the value's
`keyPresence`, a declared `@return` shape and `resolve()`'s keys record each `?` as `absent`, a union keeps every arm's
record, a spread reads them back (`ObjectMembers::writtenMembers()`), and a `?` with no record is read as either. A
seed reads them back the same way where it was read whole and can lift no `merge()`; in any other its `?` reads as
`removed` (`ObjectMembers::members()`), so the walk's `??=` keeps the key's type.

`merge()` takes only keys the analysis does not hold, a signature entry aside, and throws otherwise: a literal's fold
writes each key once ([ResourceAstAnalyzer § One fold per literal](resource-ast-analyzer.md#one-fold-per-literal)), and
every other caller hands it a disjoint analysis or one whose rows it lays itself.

Never deduplicate the four inline queues, `inlineEnumFqcns`, `inlineModelFqcns`, `inlineResourceFqcns` and
`inlineEnumResourceFqcns`. `addProperty()` appends to them, and `merge()` concatenates them per occurrence, for return
branches and a spread parent alike. `TsTypeString::aliasPropertyType()`, or `aliasTypeofConst()` for
`inlineEnumResourceFqcns`, walks each as a positional queue against the type's tokens, so a property naming the same
class twice needs two entries.

`forgetChannels()` drops every import channel entry, and the `casts` entry, keyed by one property, when another value
takes the key over, such as a `#[TsCasts]` override or a child key over a spread parent's. A site that unset import
channels by hand would miss the next import channel added. `merge()` lets the later analysis's `casts` entry win, with
or without an import, and drops the entry where the later analysis sets the key without a cast.

Branch merging joins every channel by `merge()`'s rules, and
[ResourceAstAnalyzer § `mergeReturnBranches()`][merge-branches] owns them; `ShapeJoin` is the one join of a key across
branches or sources, `BranchJoin::joinInto()` its adapter.

### An attribute read carries the attribute's channels

A read that publishes a model attribute's type hands on the attribute's `classFqcns`, `enumFqcns` and `customImports`
through `ValueResult::withAttributeChannels()`. The file then imports every class, enum and `#[TsType]` name that type
spells. Every read position hands them on, from `$this->accessor` and relation chains to closure parameters, `pluck()`,
`whenHas()`, `whenAppended()` and a model spread's columns, unless `#[TsCasts]` overrides the name.
[AccessorBodyAnalyzer][accessor-reads] covers the model side.

A key the resource's own `only()` or `except()` selects keeps only part of these channels, and
[ResourceAstAnalyzer § A resource's imports follow its published types][resource-imports] covers the rest.

## Enum wraps

An `EnumResource` wrap spells itself where it is read ([`EnumWrapPayload`]`::spelledWrap()`). With the tolki package
on, `make()`, `new` and a `whenHas()` or `whenAppended()` wrap print `AsEnum<typeof C>`, and `::collection()` prints
`AsEnum<typeof C>[]`, where `C` is the enum's own const name and the publisher aliases it. With it off, the wrap prints
the enum's `…Type` on the enum queue and never sets `directEnumFqcn`. A null payload keeps `| null` where `filter()`
reaches the wrap and takes `| never[]` where it does not (`EnumWrapPayload::value()`). The wrap carries two channels:

- `embeddedEnumResourceFqcns`, the const queue: the enum behind each `typeof` token, in print order. It answers only
  which const each token names, and `TsTypeString::aliasTypeofConst()` respells those tokens by it.
- `wrappedEnumFqcns`, the set of enums a value wraps, never printed. A reader asking which enums a key wraps reads it:
  `DiscriminantValues`, which never splits on such a key, `CastChannels`, the redundant-arm rules and the model bridge.

A union publishes each arm as it publishes alone, in arm order (`ValueResult::unionResults()`). Two members are one only
where their text and the class behind every token match, over all four [`TokenKind`]s, so a wrap beside a read of its
enum keeps both arms, and wraps of two enums that print one name keep both consts. A file imports `type AsEnum` from
`@tolki/ts` where a type spells `AsEnum<`, and, as values, exactly the consts its types spell after `typeof`
([`EnumWrapImports`]); every publisher reads its imports through it. The globals file folds each wrap to its enum's
value type ([known gaps][gap-globals-wrap]).

## Dropped union arms

A union arm the engine cannot type is left out, never widened to `unknown`, so `$cond ? <untypable> : null` publishes
`null`. `unknown` would be more honest but less specific, and no change may make a published type less specific. Close
the gap instead with a return type, a `@return` docblock or `#[TsCasts]`. [Known gaps][gap-union-arm] records what users
see. The exception is a key the method's own `@return` types: there the arm stays in the type as a
[visible gap](#visible-gaps), which the docblock types in place, and only what the docblock leaves untyped is left out.
A method's own returns, a page's renders, a helper's returns read as a value and a closure's returns drop an untyped
branch too, and a value holding `unknown` one level down where a fully typed value covers it
([§ Covered values](#covered-values)). A drop there that leaves only a placeholder, `null`, `never[]` or an object or
list holding nothing else, keeps the key `unknown` and declines a helper's read, so a declaration still fills it, as
[ResourceAstAnalyzer § A spread helper drops an untypable branch][spread-branches] explains.
A list element is not a union arm, since every response carries it: an element no rule types makes the list `unknown[]`.
An arm left out still makes the union optional when it can be a `MissingValue`. `ValueResult::unionResults()` leaves out
an empty `[]`'s `never[]` beside a list or the empty tuple `[]`, since both already admit the empty array: `$rows ?? []`
over a list publishes the list. Beside a `Record`, an object or a non-empty tuple the `never[]` stays, as
[§ Redundant arms](#redundant-arms) explains.

[`DroppedUnionArms`] records the drops made at a fixed set of sites, and each entry names its site, so a site that goes
silent shows. The sites are `ValueResult::analyzeClosureUnion()`, `TernaryHandler`'s narrowed arm,
`KnownFunctionCallHandler`'s `data_get()` default, `CoalesceHandler`,
`ConditionalMethodHandler::applyConditionalDefault()`, `MatchHandler`'s arms, `VariableHandler`'s join of a parameter
past its block (`binding-join`: an old value no rule types beside writes that all type, or a nested write no rule types
where an earlier value still reaches the read), `ReceiverClassResolver::warnOfLeftOut()` for a receiver's join
(`binding-join` too: a write no rule types, or an object no class names, that `fromGap()` left out beside a value naming
a class, recorded once a read through it publishes a type), `ReceiverMemberReader::value()` and
`ReceiverMethodReturnResolver`'s read of each class (`binding-join` as well: the write of a `tagOnly` class that cannot
answer), the walk's branch join (`walk-branch-join`, naming the last key write or array item the branch saw, never a
sibling's, that it reads as `unknown`) and the join of a merge call's sides or a spread helper's returns
(`merge-branch-join`, naming the same for each walked, literal or joined branch), `ArrayUnion::plus()`'s join of a
`+` or `+=` default (`plus-union`), the join of a method's own returns or a page's renders (`return-join`,
`ReadsReturnedVariables::recordReturnJoinDrops()`) and the join of a helper's returns read as a value
(`method-return`, `AstEngine::returnsValue()`). `analyzeClosureUnion()` records because `unionResults()` receives only
resolved results and cannot name the expression it drops. `CoalesceHandler`
strips its left operand's `null` with `TsTypeString::withoutNullArm()`, because `??` never returns that `null`, which
the ternary union would keep. Under an Inertia reading a left with held-object flags is the exception: `??` returns a
closure or prop object whole, so the `null` its call resolves to stays, and only a plain arm's `null` is replaced. In
what a closure returns (`AnalysisScope::$readsCallableReturn`) only a prop object (`heldProp`) is, since Inertia sends a
callable there as `{}`, uncalled. A left the receiver resolver reads as a collection, its type holding no `null`, is
returned whole where it is read from `$this`, an API resource's `$this->resource` or a call through other collections
alone: `??` tests the whole read, so a relation of a to-one relation or of `first()` is null wherever that model is.
Otherwise it unions both operands through `unionResults()`, which leaves an untyped one out. `applyConditionalDefault()`
records a default only beside a value arm with a type. `BranchJoin::branchUnion()` unions type strings and cannot name
the expression it drops, so the two branch joins name one through the untyped writes `ReadsReturnedVariables` notes,
which a merge call's or a spread helper's walked, literal or joined branch keeps beside its analysis. One arm is never
left out: `$this->resource` read whole under its own `instanceof` proof, as the proven class with no published type,
leaves the ternary `unknown`.

Recording is off until a test calls `start()`, but the count always runs. `AccessorBodyAnalyzer` and `VariableHandler`
compare it around a read to tell a dropped arm's `null` from a literal one, and `AnalysisMemo` replays it for a reused
answer. Three narrower counts serve readers that decline on a drop. `droppedAlone()` leaves out each drop a typed union
stands beside and warns of; `VariantReader` declines a group whose arm reads grew it
([Variants § Where a group declines](variants.md#where-a-group-declines)). `droppedOutsideJoins()` leaves out each part
one of the four joins left out beside a typed value; `ConditionableCallHandler`, `SubjectPropertyTypeResolver`'s
closure-held write and the self-read of a walked local decline on the rest, keeping none of a declined read's warnings.
`droppedUncovered()` leaves out each covered drop, which leaves out an `unknown` leaf, never a `null`, so a caster's
undeclared `serialize()` keeps its `null` on the rest. `AnalysisMemo` replays each drop warning and audit entry a reused
answer raised or held too, through logs `warningsSince()` and `auditSince()` read, so a read thrown away under
`provisional()`, as `ValueResolver::resolveListLiteral()`'s read of a literal that is no list, an unread spread's read
or the read that classifies a top-level spread no arm takes is, withdraws its warnings without silencing a later read
that reuses its answers.

Each site hands its union and each arm it left out, paired with its site, to `DroppedUnionArms::leftOut()`, which
records each arm and adds one run-output warning per arm left out, naming its line and expression: where the drop
leaves the union only `null` and/or `never[]`, of that placeholder, and beside a typed arm, that the published type may
not admit every value the read sends. A union left `unknown` admits every value, so it warns of nothing. The three join
sites call `leftOutOfJoin()` instead, which words a typed union's warning the same way. An arm left out for a path
inside it names that path ("leaves out `$m`, whose `k` could not be typed"), read down the arm's literal items to the
innermost value standing for it, past a later spread that may write the key (`DroppedUnionArms::writingItem()`).
`return-join` warns through `leftOutOfKeys()`: once per site and value, as
`leftBeside()` does, naming every key the value leaves out ("whose `a` and `b` could not be typed"). In the gap mode
each key's drop holds on a gap of its own and names only its own key, since a fill may withdraw it. Every drop message
names a walk
alias (`AnalysisScope::walkAlias()`) as the variable it stands for, so a local's key that defaults to itself, which the
walk also reads under the alias, warns once; the audit keeps the alias. A read under the alias that drops an arm is
thrown away for a read of the source, and raises no warning of its own (`replaceable()`); its count and audit entries
stay, and a helper it read first still warns where the source read reuses the helper's answer. A receiver's join
publishes no type of its own, so a read through it warns through `ReceiverClassResolver::warnOfLeftOut()` once it
publishes one: `ReceiverPropertyFetchHandler`'s and `ReceiverMethodCallHandler`'s read of any receiver holding
`leftOut`, and `VariableHandler`'s read of a bound parameter's attribute only where the parameter is in
`AnalysisScope::$leftOutParameters`, bound from a joined collection's element by a receiver's `map()` or a `collect()`
pipeline's callback. Each warns of a left-out write no rule types, and through `warnOfUnnamedObject()` of one typed as
an object no class names. A scalar, an array literal or cast, a list or `null` holds no object a member read could
answer, and past a write naming no class where `receiversKeep` holds, a member read keeps the old class, so neither
warns. `$this` is typed, so where a read leaves out a `tagOnly` class over it, `warnOfDeclined()` warns instead that the
class it is read as does not declare the member, or, where it declares it, that the member could not be typed.
`replaceable()` holds the warnings of a read whose placeholder its caller may replace, a declared local's `@var` or a
getter body that gives way to the model's declared type, and lets each through only where nothing replaces the
placeholder it names: a filled member withdraws its own warning and keeps the others. `provisional()` does the same and,
for a read thrown away, as a property's fixpoint check is, restores the count and the audit entries too. A class the
generation cache serves prints none, since the cache stores no analysis warnings, until `--fresh` analyzes it again. The
warning names a return type or a `@return` as the remedy, not `#[TsCasts]`, because a cast on the key leaves the
reading, and so the warning, as it is.

`DroppedUnionArmsAuditTest` fails on a workbench arm missing from
`tests/Unit/Ast/Fixtures/dropped-union-arms-baseline.php`, and on a baseline entry the corpus no longer drops. It also
proves each recording site still fires. A `DroppedUnionArms::record()` call, or an `[$arm, '<site>']` pair or
`[$arm, '<site>', $path]` part an entry takes, or a `leftBeside()` call, whose site no baseline row names fails
`a new recording site cannot go unpinned`, so a new site brings its own `UnionHonestyResource` key and row, or, where
no workbench key reaches it, a class in `tests/Fixtures/DroppedArmsCorpus/`, which the audit reads beside the
workbench. Apart from those rows, the baseline only shrinks: teach a rule to type the shape, then delete its entries. A
recorded arm is a candidate known gap, not a proven loss, because `ClosureHandler` and `VariableHandler` fall back to a
return-type annotation or to `null`. Read the
published property before you call an entry a bug.

### Covered values

`ShadowedArms::of()` finds each value of a join that holds `unknown` below its top level where it is covered: every arm
of it is either an arm of a value holding no `unknown`, or one an arm of such a value admits and reaches each `unknown`
path of. Admission is structural, as tsc assigns with `unknown` read as `never`: a union arm by arm, a list by its
element, an object key by key, where the covering arm requires no key the other lacks, names every key the other names,
and keeps a key the other makes optional optional unless its value is `unknown` alone; any other type only where both
spell it alike. So only an `unknown` leaf narrows, and the covering arm is never dropped in its place, which could lose
a key only the other sends. An empty list's `never` element reaches no path, so `never[]` covers no list, and a leaf
that is a placeholder reaches none either: `null`, `never[]`, or an object or list holding nothing else at any depth
(`ShadowedArms::isPlaceholder()`) says nothing of the value there.

A covered value that a value staying in the join admits whole stays, since dropping it would leave out nothing and its
warning would name a value still published. The same walk reads that, with the staying value's `unknown` admitting
anything, a key only the covered value names no bar, and a `Record<string, V>` or a string index signature admitting
an object whose every member `V` admits. It reads only object literals, lists, parentheses and unions; any other type
naming `unknown`, an index signature, a gap or the open marker keeps the value. A declaration's mark reads as what it
stands for, a declared null's as its `null` and the keys hedge's as nothing, since the gap mode marks them with no
declaration to fill them. `ShapeJoin` drops one for a named key's own values under `JoinOptions::$dropsArmsAt`, which
reads no unalike fill as untyped, `AstEngine::returnsValue()` drops one among a helper's returns, and
`analyzeClosureUnion()` among a closure's under `$dropsCovered`. None drops where its values hold two classes that
print one name (`ClassIdentity::spellsTwoClassesAlike()`), whose text reads as one class.

Under an outer declaration (`AnalysisMemo::readsUnderDeclaration()`: a local's `@var`, a closure's `@return`, or a key
`AnalysisScope::declaresKey()` names, whatever the gap gate's switch says) none of the four joins drops, and a helper
whose returns hold `unknown` declines, as before the joins dropped: the declaration fills the `unknown`. A helper whose
keys land at the frame's level, spread or returned whole, takes the frame's declared keys beside its own; a value's own
keys, a nested literal's in that helper included, are a level of their own that no declared key reaches. Under a
declaration `VariantReader` declines a group on any drop, so a nested split literal stays flat for it to fill.

### Visible gaps

Under a `@return` that types a key, a drop keeps the arm it leaves out in the type text, so the docblock types it where
it stands. `AnalysisMemo::showingGaps()` turns this gap mode on for a read, `hidingGaps()` off, and a read of a memo
fact (`rememberFact()`) or a caster body runs with it off. `AnalysisScope::$typedKeys` holds the keys the frame's
`@return` types, where an index signature, standing for many keys, is never one (`typesKey()`): `readingKey()` reads a
typed key's value in the mode, and `readingLevel()` each read landing keys beside one, such as a keyless item, a whole
return or write, a helper's bound arguments or a `merge()` closure's defaults. A value read clears the set.
[ResourceAstAnalyzer § The gap mode](resource-ast-analyzer.md#the-gap-mode) says which frames set it and where each
strips.

In the mode, a drop entry appends a `$gapN` arm to a union it leaves typed and holds its warning; a union it leaves
`unknown` takes no gap and warns at once. Three sites that drop with no entry warn through
`DroppedUnionArms::leftBeside()`. Two are at a spread helper's returns: a branch that leaves a key untyped where no
branch names an untyped write (`merge-branch-join`), and a fill another branch spells unalike, beside a typed value
another branch keeps (`unalike-fill`). The third is a `+` or `+=` whose right lays an untypable value on a key the left
may lack, left out beside the left's typed one (`plus-union`); it names the right's item for the key, or the right, and
spells no gap in the type, so its warning rises where a read consumes the gap or its extent ends. `leftBeside()` audits
the drop without counting an arm, holds its warning in the mode on a gap of its own per key, so a fill of one key leaves
another's warning standing, and warns at once out of it, once per site and node: `AnalysisWarnings::addOnce()` spends
that once-key only as it adds the warning, so a read that does not stand spends none. Two sites add a silent gap, which
holds no warning: a literal's fold (`fold-join`) and a key of a union spread (`union-spread-key`).
`InlineObjectResult::of()` marks an object that may hold unnamed keys with the open marker, `#$open: unknown`.
[`VisibleGaps`] spells both, and every reader decides on the text with both set aside (`VisibleGaps::aside()`,
`members()`, `stripped()`) and carries them on. The merge fills a gap from the declared type
(`DeclaredTypeMerge::merge()`), as [ResourceAstAnalyzer § What the method's `@return` may fill][return-fill] lists, and
`ReturnShapeRefiner` marks each gap a fill took out as filled. What the merge leaves, the frame that turned the mode on
strips (`MethodAnalysis::stripGaps()`) before the type publishes.

`DroppedUnionArms` holds the mode's state. `gap()` gives each gap an id stable for the run, a file parsed again
included, and the gap's warnings wait under it, the same text the drop raises out of the mode. A strip raises them,
even where a merge filled the same gap under another key, and so does the end of the outermost `extent()` for each gap
no merge filled. A read that consumes a gap raises them too, whatever a merge filled before it: `ExpressionDispatcher`
hands `consumed()` each gap a handler's reads made, replayed or carried in (an inner read's result spelled it) that its
result no longer spells, skipping one a merge inside those reads filled; a reused answer replays its fills with its
gaps. `replaceable()` and `provisional()` settle a held warning as they settle a raised one. So a filled gap only stops
warning: its drop entry or `leftBeside()` records the drop whether a merge fills it or not, and a silent gap records
nothing, as its join records nothing out of the mode, so the audit baseline is the same in both.

#### Declared arms

An outer declaration, an inline `@var`, a `toArray()` `@return` key or a closure's `@return`, replaces each arm only a
declaration produced and keeps each arm the body proves. In the declaration mode (`AnalysisMemo::markingDeclared()`,
keyed `@declared`), which the gap mode brings and `hidingGaps()` and `rememberFact()` end, [`DeclaredArms`] marks such
an arm at its source: `$declNull` for a nullable column's, cast's or relation's `null`, a `?T` return's or parameter's
(`AnalysisScope::$declaredParameters` keeps a parameter's declared value for the read), a query's `find()`,
`first()`, `firstWhere()` and `value()`, `auth()->user()` and `auth()->id()`, `tryFrom()`, a `$resource` a docblock
declares nullable, and that of `?->` over a receiver holding no proven `null`; `$declKeys` beside the `Record` a map
over an untyped array hedges its keys with. An accessor's `null`, whatever its body read, runtime nulls and every
source not listed stay proven. A source that adds its `null` beside a value it read, a lookup, `?->` or `whenLoaded()`,
appends the mark (`DeclaredArms::withDeclaredNull()`), so a `null` the value itself holds stays proven.

`VisibleGaps::isGap()` matches both marks, but `aside()` reads `$declNull` as the `null` it stands for and `carried()`
and `ValueResult::gapTransparent()` mark again a `null` the read keeps, so every reader decides as out of the mode.
`DeclaredTypeMerge` sets marks aside: a `$declNull` takes only the declaration's own `null`, and a `$declKeys` drops the
`Record` arms where the declaration names no keyed arm. [`DeclaredFill`] lays an inline `@var` or a closure's `@return`
over a reading as a `@return` merges a key, its gaps aside, and its classes requeued as `ReturnShapeRefiner`'s are; a
merge that reads as the declaration takes it whole with what the reading says the value is
(`ValueResult::withValueFactsOf()`), such as `keepsKeys`. The outermost fill turns the marks it left back into what they
stand for; a nested one keeps them and marks its own declaration's top-level `null`. A frame read in the mode, a
helper's, keeps them past its strip (`MethodAnalysis::stripGaps()`) for the declaration it is read under; any other strip
turns them back as `stripped()` does, and a variant reads its arms unmarked, so none publishes.

Forcing every key into the mode moves no published byte, as
[Type inference gates § `gap-gate.sh`](../testing/type-inference-gates.md#gap-gatesh) proves.

## Redundant arms

A union arm that a sibling arm admits adds no value PHP can send, so it is left out. [`RedundantArms::admits()`] is the
rule, and it admits only two kinds of arm. Neither spells a class, so leaving one out shifts no token queue:

- **`never[]`** beside a single list arm, `X[]`, `Array<X>` or `ReadonlyArray<X>`, or beside the empty tuple `[]`.
  `never[]` and `[]` both describe only the empty array PHP sends. A `Record`, an object, a non-empty tuple,
  `AsEnum<…>`, a named collection and an intersection keep the `never[]` beside them, since `tsc` rejects it against
  each.
- **A case literal** beside an enum alias whose literals hold it. [`EnumValueTypes::aliasLiterals()`] maps each alias of
  the enums a key reads directly to the literals it admits. An alias admits none when a model or resource on the key
  prints its name, or when `EnumValueTypes::aliasUsable()` rules that it does not spell what PHP sends. A wrap spells its
  const, never the alias, so a key that wraps the enum absorbs too: `v` beside `w: AsEnum<typeof MediaType>` publishes
  `MediaTypeType`, not `'image' | MediaTypeType`. Two enums printing one alias name admit only the literals both hold,
  so `App\Status` beside `Crm\Status` admits none ([known gaps][gap-alike-alias]).

A literal leaves only where the key's channels are final, so the rule runs at three points:

- Each publisher's last key pass calls `MethodAnalysis::absorbRedundantArms()`: [`AnalysisComposer`],
  `ResourceTransformer`, `BroadcastEventTransformer`, `InertiaPageAnalyzer`, `InertiaSharedDataAnalyzer` and
  `ModelMetadataAnalyzer`. It runs after the index-signature reconcile and before `CastChannels::fit()`. It skips a key
  a method cast types, and a publisher's own cast replaces the key's text after it.
- `ModelTransformer::withRedundantArmsAbsorbed()` absorbs an accessor's type where the model publishes it, as a column,
  a mutator or an append. [AccessorBodyAnalyzer](accessor-body-analyzer.md) hands every reader the body unabsorbed, so
  a resource or getter reading the attribute absorbs at its own publisher's pass. `ResultTypeInfoBridge` copies the
  result's `wrappedEnumFqcns`, so the model's dedupe below counts a wrapped enum's names too.
- `ValueResult::unionResults()` and `RedundantArms::joined()`, which the `(array)` cast, `array_values()` and
  `ResourceReindexing::reindexedType()` call, drop only a top-level `never[]`, with no alias map. `joined()` also merges
  arms spelled alike, as those joins did before. Neither rewrites an arm's inside, because `armsKeyPresence()` keys each
  arm's facts by its object's text.

Absorbing can leave two arms alike: two returns writing `{ s: 0 | StatusType }` and `{ s: StatusType }` leave
`{ s: StatusType }` twice. The publisher pass and the model keep only the first where all three of these hold:

- No printed name on the key spells two classes. `EnumValueTypes::namesTwoClasses()` decides it over the key's enums,
  read or wrapped, and its model and resource channels.
- The key keeps no list of the class behind each token: no `declaredTokenFqcns` entry at a publisher, and no
  `classTokenFqcns` token queue at the model.
- The publisher queues no class on the key after the pass. `ResourceTransformer::queuesAccessorClasses()` answers it
  for a key named after a model attribute.

Elsewhere both stay, since the text cannot tell two same-named classes apart before aliasing.
[Known gaps][gap-alike-arms] records what users see.

A model's `…Resource` interfaces print `AsEnum<typeof X>` for a property typed as one enum, which fits only a value that
sends the case. `sendsEnumScalar` marks a value whose every enum arm sends a scalar instead: a `->value` or `->name`
read, or, at the model, an alias that took a case literal in. `ModelTransformer::soleEnumFqcn()` then keeps the alias in
the model's `…Resource` and `…MutatorsResource` interfaces, for a column as for a mutator. A union keeps the flag only
when every arm carrying an enum has it. `mergeTypeScriptInfos()` drops it, which is safe while nothing merges an
accessor's info before the model absorbs it.

The [redundant-arm gate](../testing/type-inference-gates.md#redundant-arm-gatepy) fails on a published union holding
either kind of arm, or two arms spelled alike.

## Public API

`AstEngine::analyze()` and the [`AnalysisResult`] it returns are the engine's whole public surface. The
[Analyzer API](https://tolki.abe.dev/ts/analyzer-api.html) page documents them for users, including the shapes
`analyze()` cannot answer. Everything else under `src/Ast/` is `@internal`, and
`tests/Architecture/InternalBoundaryTest.php` enforces three rules:

- Every other class under `src/Ast/` carries the tag.
- No untagged class extends a tagged one.
- No untagged public signature names an internal type.

`AstEngine`'s other public methods each carry their own `@internal` tag, because each names `MethodAnalysis`,
`MethodContext`, `AnalysisScope` or `RuntimeClass`, and the signature rule skips a tagged method.
[Known gaps][gap-non-goals] records why the engine offers no extension point.

`analyze()` re-indexes an API resource's `toArray()` as `ts:publish` does, then hands `analyzeMethod()`'s DTO to
[`AnalysisComposer`], which aliases same-basename collisions, the consts after `typeof` among them, and imports only the
names the types spell.

`AnalysisComposer` tests each name with `TsTypeString::typeNameOccursIn()`, which keeps the import of a name only a
string or a comment spells, unused at worst. See [known gaps][gap-spelled-name]. Where its identifier boundary departs
from TypeScript's, the test either keeps an import unused or misreads syntax TypeScript rejects anyway. A name right
after a numeric literal is one such case, and a name beside a character TypeScript refuses there, reported as TS1127, is
another. `TsTypeString`'s identifier-character constants record which Unicode tables the boundary follows.

`ResourceTransformer` applies the same test to a resource's own imports, as
[ResourceAstAnalyzer § A resource's imports follow its published types][resource-imports] describes.

Three consumers rewrite a `MethodAnalysis`'s channels before importing, so they call `analyzeMethod()` and
`AnalysisImports::build()` themselves: `InertiaSharedDataAnalyzer`, `ModelMetadataAnalyzer` and
`BroadcastEventTransformer`. [`AnalysisImports`] decides what to import but never aliases, so a caller whose file can
spell two same-named tokens runs `ImportNameRegistry` over the result. See
[ImportNameRegistry](import-name-registry.md).

A body-less collection whose live wrap key is null or empty comes back from `analyze()` with all three fields empty,
its singular resource's import included. Its whole answer lives in `MethodAnalysis::$flatTypeAlias` and
`$flatTypeAliasFqcn`, which neither `AnalysisImports` nor `AnalysisComposer` reads.

`tests/Feature/AnalyzeApiProbeTest.php` renders `analyze()` results into
`workbench/resources/js/types/data/testing/analysis-probe/`, so the
[unimportable-token gate](../testing/type-inference-gates.md) type-checks the public API's output with `tsc`.

## Which entry each consumer uses

Each consumer enters the engine at the point that fits its subject:

| Consumer | Entry | Why that entry |
| --- | --- | --- |
| `ResourceTransformer` | `ResourceAstAnalyzer::analyze()` on the resource profile | A resource's `toArray()` is that profile's own subject |
| `BroadcastEventTransformer` | `analyzeMethod($event, 'broadcastWith')`, else `analyzePublicProperties()`, and `ReturnLiteralReader` for `broadcastAs()` | `hasMethod()` counts an inherited or trait `broadcastWith()`, as Laravel does |
| `InertiaPageAnalyzer` | The Inertia profile over `bindingsFor()`'s scope, a props local read as the literals its read sees or walked from its writes before the render call (`variableAnalysis()`) or inside the block that writes it (`walkedFirstAnalysis()`), and `analyzeMethod()` only for props delegated whole to a collaborator, which assumes its runtime class unless that class is final | Page props are expressions in an action, not a method's return; the container may inject a subclass |
| `InertiaSharedDataAnalyzer` | `analyzeMethod($middleware, 'share')` and `AnalysisImports::build()` | It rewrites channels before importing |
| `ModelMetadataAnalyzer` | `bindingsFor()` on the provider's `provide()`, then `ResourceAstAnalyzer` on the non-resource profile | It locates `provide()` itself, and the analyzer reads the scope `bindingsFor()` seeded as it is. See [Model metadata][metadata-consumer]. |
| `AccessorBodyAnalyzer` | `analyzeModelClosure()` on `forModelClosures()` | The model is the subject, so a trait's accessor reads `$this` as the model using it |
| `MethodReturnTypeResolver` | `analyzeMethod()`, then `analyzeMethodValue()`, both with `casesAsLiterals` unless `AnalysisMemo::readsCasesAsEnums()` | It is the body fallback: the literal shape, then the value read, both carrying imports. See [Receiver types][body-fallback]. |

Every consumer that reaches `ResourceAstAnalyzer::analyze()` without a context locates through
`MethodLocator::locateDeclared()`, as both Inertia analyzers do for an action.

## Related

These pages cover the engine's neighbors:

- [Receiver types](receiver-types.md): how the engine names the class a `$x->m()` or `$x->prop` receiver holds.
- [ResourceAstAnalyzer](resource-ast-analyzer.md): the resource-specific rules the handlers implement.
- [Variants](variants.md): the keys of a literal that follow a sibling key's value, printed one object per variant.
- [AccessorBodyAnalyzer](accessor-body-analyzer.md) and [Model metadata](model-metadata.md): the two model-side
  consumers.
- [ImportNameRegistry](import-name-registry.md): aliasing two same-basename imports.
- [Known gaps § Handler ordering is pinned pairwise][gap-ordering]: why a green ordering suite is narrower than it
  looks.
- [Generation cache](generation-cache.md): how recorded dependencies decide a hit.
- [Type inference gates](../testing/type-inference-gates.md): the CI checks that read the generated types.
- [ADR: freeze Laravel Surveyor/Ranger and exit in stages](../decisions/2026-08-31-surveyor-staged-exit.md): why every
  inference feature moved onto this engine.

[`AggregateValueType`]: ../../src/Ast/Values/AggregateValueType.php
[`AnalysisComposer`]: ../../src/Ast/Composition/AnalysisComposer.php
[`AnalysisImports`]: ../../src/Ast/Composition/AnalysisImports.php
[`AnalysisMemo`]: ../../src/Ast/Analysis/AnalysisMemo.php
[`BaseReadMemo`]: ../../src/Ast/Analysis/BaseReadMemo.php
[`AnalysisResult`]: ../../src/Ast/AnalysisResult.php
[`AnalysisScope`]: ../../src/Ast/Analysis/AnalysisScope.php
[`ArrayArm`]: ../../src/Ast/Members/ArrayArm.php
[`AstEngine`]: ../../src/Ast/AstEngine.php
[`AstParser`]: ../../src/Ast/Parsing/AstParser.php
[`BodyReads`]: ../../src/Ast/Effects/BodyReads.php
[`ByReferenceArguments`]: ../../src/Ast/Calls/ByReferenceArguments.php
[`ByReferenceEffect`]: ../../src/Ast/Calls/ByReferenceEffect.php
[`CallableTargets`]: ../../src/Ast/Effects/CallableTargets.php
[`ClassIdentity`]: ../../src/Ast/Values/ClassIdentity.php
[`ClosureReach`]: ../../src/Ast/Effects/ClosureReach.php
[`CollectsInstanceofGuards`]: ../../src/Ast/Concerns/Narrowing/CollectsInstanceofGuards.php
[`DeclaredArms`]: ../../src/Ast/Analysis/DeclaredArms.php
[`DeclaredFill`]: ../../src/Ast/Composition/ReturnShape/DeclaredFill.php
[`DroppedUnionArms`]: ../../src/Ast/Analysis/DroppedUnionArms.php
[`EnumValueTypes::aliasLiterals()`]: ../../src/Ast/Enums/EnumValueTypes.php
[`EnumWrapImports`]: ../../src/Ast/Enums/EnumWrapImports.php
[`EnumWrapPayload`]: ../../src/Ast/Enums/EnumWrapPayload.php
[`ExpressionDispatcher`]: ../../src/Ast/Dispatch/ExpressionDispatcher.php
[`ExpressionEngine`]: ../../src/Ast/Contracts/ExpressionEngine.php
[`ExpressionHandler`]: ../../src/Ast/Contracts/ExpressionHandler.php
[`FrameworkDispatch`]: ../../src/Ast/Effects/Trust/FrameworkDispatch.php
[`FrameworkFamily`]: ../../src/Ast/Effects/Trust/FrameworkFamily.php
[`InterveningWrites`]: ../../src/Ast/Effects/InterveningWrites.php
[`LiteralGetter`]: ../../src/Ast/Effects/Trust/LiteralGetter.php
[`MethodAnalysis`]: ../../src/Ast/Analysis/MethodAnalysis.php
[`MethodLocator`]: ../../src/Ast/Parsing/MethodLocator.php
[`ParameterBinder`]: ../../src/Ast/Calls/ParameterBinder.php
[`PaginatorSteps`]: ../../src/Ast/Receivers/PaginatorSteps.php
[`ParentCallChain`]: ../../src/Ast/Parsing/ParentCallChain.php
[`PropertyHooks`]: ../../src/Ast/Effects/PropertyHooks.php
[`PropertyWriteSites`]: ../../src/Ast/Members/PropertyWriteSites.php
[`ReadOnlyCalls`]: ../../src/Ast/Effects/Trust/ReadOnlyCalls.php
[`Reading`]: ../../src/Ast/Analysis/Reading.php
[`ReadsReturnedVariables`]: ../../src/Ast/Concerns/Bodies/ReadsReturnedVariables.php
[`RedundantArms::admits()`]: ../../src/Support/TypeStrings/RedundantArms.php
[`ResolvedResourceBody`]: ../../src/Ast/Resources/ResolvedResourceBody.php
[`ResourceAstAnalyzer`]: ../../src/Analyzers/ResourceAstAnalyzer.php
[`ResourceExpressionHandlers`]: ../../src/Ast/Dispatch/ResourceExpressionHandlers.php
[`ResourceResponseType`]: ../../src/Ast/Resources/ResourceResponseType.php
[`ResponseExtras`]: ../../src/Ast/Resources/ResponseExtras.php
[`ReturnLiteralReader`]: ../../src/Ast/Parsing/ReturnLiteralReader.php
[`RuntimeClass`]: ../../src/Ast/Analysis/RuntimeClass.php
[`SealLedger`]: ../../src/Ast/Analysis/SealLedger.php
[`SentAsRead`]: ../../src/Ast/Effects/SentAsRead.php
[`SubjectPropertyTypeResolver`]: ../../src/Ast/Members/SubjectPropertyTypeResolver.php
[`ThisPathWrites`]: ../../src/Ast/Effects/ThisPathWrites.php
[`TokenKind`]: ../../src/Ast/Values/TokenKind.php
[`ValueUse`]: ../../src/Ast/Effects/ValueUse.php
[`VisibleGaps`]: ../../src/Support/TypeStrings/VisibleGaps.php
[accessor-reads]: accessor-body-analyzer.md#a-getter-that-reads-another-models-accessor
[attribute-filters]: resource-ast-analyzer.md#attribute-filters-on-any-model-receiver
[body-fallback]: receiver-types.md#the-body-fallback-carries-channels-as-an-inline-literal-does
[built-payload]: resource-ast-analyzer.md#a-method-called-on-a-new-resource-types-its-payload
[collection-pipelines]: resource-ast-analyzer.md#collection-pipelines
[gap-narrowing]: ../known-gaps.md#instanceof-narrowing-depends-on-the-spelling-in-four-different-ways
[gap-alike-alias]: ../known-gaps.md#a-case-value-beside-two-enums-that-print-one-alias-name-stays-in-the-union
[gap-alike-arms]: ../known-gaps.md#a-key-holding-two-classes-of-one-name-can-publish-one-union-arm-twice
[gap-globals-wrap]: ../known-gaps.md#in-laravel-ts-globalts-an-enumresource-wrap-publishes-its-enums-value-type
[gap-non-goals]: ../known-gaps.md#deliberate-non-goals
[gap-ordering]: ../known-gaps.md#handler-ordering-is-pinned-pairwise-corpus-bounded
[gap-spelled-name]: ../known-gaps.md#a-tscasts-value-that-spells-an-imported-name-inside-a-string-template-or-comment-keeps-the-import
[gap-union-arm]: ../known-gaps.md#a-union-arm-the-engine-cannot-type-is-left-out-so-the-union-publishes-the-other-arm
[merge-branches]: resource-ast-analyzer.md#mergereturnbranches-carries-every-methodanalysismerge-channel-plus-two-flat-scalars
[metadata-consumer]: model-metadata.md#body-inference-is-an-engine-consumer
[published-models]: model-attribute-resolver.md#models-a-run-publishes
[receiver-self]: receiver-types.md#self-and-parent
[resource-imports]: resource-ast-analyzer.md#a-resources-imports-follow-its-published-types
[return-fill]: resource-ast-analyzer.md#what-the-methods-return-may-fill
[spread-branches]: resource-ast-analyzer.md#a-spread-helper-drops-an-untypable-branch
[ternary]: receiver-types.md#a-ternarys-instanceof-condition
