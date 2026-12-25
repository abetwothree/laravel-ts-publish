# laravel-ts-publish

A Laravel package that publishes TypeScript from an application's PHP code, so the frontend is typed from the same classes, schema, and routes the backend runs on.

## Language

### Publishing

**Publish**:
To turn a Laravel application's code into TypeScript. A run publishes files, a class publishes declarations, and a property publishes as a type. Copying the package's config or templates out with `vendor:publish` is not publishing.
_Avoid_: generate, emit, convert, recreate, export

**Feature**:
One category of Laravel code the package publishes, such as models, enums, API resources, routes, form requests, broadcasting, Inertia, Vite env, or model metadata.
_Avoid_: file category, content type, output type, phase

**Functional output**:
Published TypeScript that exists at runtime, such as enum objects and route helpers, as opposed to type-only declarations.

**Namespace**:
A PHP namespace, which modular publishing mirrors as a directory. Say "TypeScript namespace" for the TypeScript construct.

**Modular publishing**:
The rule that published files mirror PHP namespaces as a directory tree.
_Avoid_: flat output

**Barrel**:
The `index.ts` in each published directory that re-exports every file beside it.
_Avoid_: index file

**Combined file**:
A single file that gathers every item of one feature across namespaces, such as all broadcast events or all broadcast channels.
_Avoid_: index file

**Globals file**:
An optional file that declares every published type in a global TypeScript namespace, so code can use them without imports.

**Augmentation file**:
A declaration file that extends a third-party library's types, such as Inertia's, Laravel Echo's, or Vite's, with the application's published types.

**Watcher list**:
The list of collected PHP files that file watchers, such as the Vite plugin, read to know when to publish again.

### Feature output

**API resource**:
A Laravel `JsonResource` class, published as an interface for the JSON it returns. A JSON:API resource publishes the resource object it sends as `data`.
_Avoid_: resource

**Resource object**:
The `{ id, type, attributes, relationships?, links?, meta? }` member a JSON:API resource sends as `data`, and as each `included` entry.
_Avoid_: document

**Enum-resolved interface**:
A parallel model interface, such as `{Model}Resource`, that types each enum column as a resolved `AsEnum<>` instance instead of a raw value.
_Avoid_: resource, model resource

**Enum wrap**:
An enum value sent through `EnumResource`, which sends the enum's object instead of its value. It publishes as `AsEnum<typeof X>` where it is read, or as the enum's alias with the tolki package off.
_Avoid_: AsEnum rewrite, enum resource property

**Accessor**:
A model attribute computed by a getter instead of stored in a column. `{Model}Mutators` is only the name of the interface that holds them.
_Avoid_: mutator

**Model metadata**:
The opt-in feature that publishes a runtime companion beside each model interface, carrying values the backend owns.
_Avoid_: metadata

**Companion**:
The `{model}_meta.ts` module that model metadata publishes for one model.
_Avoid_: meta file

**Enum metadata**:
The `_cases`, `_methods`, and `_static` arrays an enum can publish for runtime introspection.
_Avoid_: metadata

**Enum runtime helper**:
One of the built-in functions a published enum gets, such as `.from()`, `.tryFrom()`, and `.cases()`.
_Avoid_: helper

**Published enum**:
An enum a run writes a file for, because enum publishing is on and the configured enum collector lists it. A `->value` or `->name` read publishes an enum's alias only for a published enum, since only its file can be imported.
_Avoid_: collected enum, exported enum

**Route helper**:
The published function for one controller action, which builds its URL and binds its parameters.
_Avoid_: helper

**Broadcast channel**:
A name an application authorizes in `routes/channels.php` for events to broadcast on.
_Avoid_: channel

**Channel builder**:
A published function that builds one broadcast channel's name from its placeholders.
_Avoid_: accessor

### Typing

**Override**:
A type the application states for a class or property, which replaces whatever the package would infer. A class's override comes from itself, its traits, its parents and its interfaces.

**Composed type**:
The `{Basename}Type` interface a class publishes when two or more overrides reach it, extending each of them.
_Avoid_: merged type, combined type

**Custom import**:
An import named inside an override, so a hand-written TypeScript type can be used in published output.

**Import channel**:
One kind of class name a published type carries so its file can import it, such as model, enum, or custom-import names.
_Avoid_: channel, FQCN channel

**Const queue**:
The enum behind each `typeof` token a key's enum wraps print, in print order, so each token takes its own enum's alias where two enums share a name.
_Avoid_: wrap queue, enum-resource queue

**Alike record**:
The model or API resource behind each token of a name that both a model and an API resource print, in print order, so each token takes its own class's alias.
_Avoid_: alike queue, kind order

**Index signature**:
A published key pattern, such as ``[key: `${string}_tag`]``, that types every runtime key it matches.
_Avoid_: signature key, pattern key

**Printed key**:
An object key as a generated file spells it, quoted and escaped by `JsEmitter::validJsObjectKey()`.
_Avoid_: escaped key

**Type scanner**:
The one reader of a TypeScript or PHPDoc type string's nesting and literals.
_Avoid_: tokenizer, type parser

**Subject**:
The class or method being analyzed, such as an API resource or a controller action. A warning names the subject it came from.

**Runtime class**:
The class `$this` and `static` are when a body runs; for a collection, the one Laravel instantiates. Where it is known and where only assumed: [AST engine § Known or assumed runtime class](docs/components/ast-engine.md#known-or-assumed-runtime-class).
_Avoid_: leaf, publishing collection, called class

**Declaring class**:
The class that declares the method body being read, which `self` names and whose parent `parent` names; for a trait's method, the class that uses the trait. See [AST engine § AnalysisScope](docs/components/ast-engine.md#analysisscope).
_Avoid_: defining class, lexical class, scope class

**Resource proxy**:
An API resource's `$this->resource`: the model or value the API resource wraps, which every member the API resource does not declare forwards to. No other subject has one, so elsewhere `$this->resource` is an ordinary property.
_Avoid_: wrapper, resource property

**Held class**:
A class other than a model that a resource proxy is declared to hold, such as a value object named by an API resource's `@extends JsonResource<PostStats>`. An API resource declaring one has no model guessed for it, unless the guessed model is one of the classes it names.
_Avoid_: wrapped class, backing class

**Inference**:
Working out a property's type from PHP code when no override or docblock states it.

**Inertia profile**:
The handlers that read a value Inertia sends, a page prop, a shared value or a body either reads, typing it as Inertia sends it: [AST engine § Inertia profile](docs/components/ast-engine.md#inertia-profile).
_Avoid_: controller profile, page-prop profile

**Reading**:
How the values a body returns reach the client, which decides how inference types them: as `json_encode()` sends them, as Inertia sends them, or as Inertia sends them once an API resource's `filter()` ran: [AST engine § Inertia profile](docs/components/ast-engine.md#inertia-profile).
_Avoid_: flag, read mode

**Vague type**:
A declared PHP type too broad to publish usefully, such as `mixed` or `array`, which sends inference to look further.

**Narrowing**:
Proving a value's class for the reads a test covers, such as an `instanceof` check in an `if` or a ternary.
_Avoid_: type guard, refinement

**Dropped arm**:
A union arm inference cannot type, left out of the union rather than widening it to `unknown`, so the property publishes the arms that are left. Where the method's `@return` types the key, the arm is a visible gap instead.
_Avoid_: lost arm, untyped branch

**Redundant arm**:
A typed union arm that a sibling arm already admits, such as an empty list beside a list or an enum case's value beside the enum's alias, left out because it adds no value the property can send.
_Avoid_: folded arm, subsumed arm

**Discriminant**:
A required key of one array whose value is one of a finite set, such as a boolean or an enum's cases, and decides what other keys of that array send. A key that follows it is a dependent.
_Avoid_: discriminator, tag, flag key

**Variant**:
One object of a discriminated union: the discriminant's values for which every dependent sends the same type, beside the type each dependent sends for them. An API resource with variants publishes as a type alias, its shared keys intersected with the union of its variants.
_Avoid_: case, branch, split

**Visible gap**:
A dropped arm, or the keys an object may hold that inference cannot name, kept in a key's type so the method's `@return` can type it where it stands. A gap the docblock leaves untyped is dropped before the type publishes.
_Avoid_: placeholder

**Gap mode**:
How inference reads the keys a method's own `@return` types, the analyzed method's or a spread helper's, keeping each visible gap for that docblock. It brings the declaration mode. Unlike a reading, it changes what a type keeps, not how values reach the client.
_Avoid_: showing gaps, gap flag

**Declared arm**:
A union arm only a declaration produced, such as a nullable column's `null`, a `?T` return's `null`, or the `Record` beside a map over an untyped array. An outer declaration, an inline `@var`, a `toArray()` `@return` key or a closure's `@return`, replaces it where it leaves it out. While the declaration mode reads it, it is a mark in the type: [AST engine § Declared arms](docs/components/ast-engine.md#declared-arms).
_Avoid_: soft arm, signature null

**Proven arm**:
A union arm the body itself proves, such as a literal `null`, `?? null`, or a ternary's or `match` arm's `null`. An outer declaration never replaces it. Every arm that is not a declared arm is proven.
_Avoid_: hard arm, body null

**Declaration mode**:
How inference reads a value under an outer declaration, marking each declared arm so the declaration can replace it. The gap mode brings it.
_Avoid_: soft mode, softening

**Array shape**:
One array as inference reads it: its named keys and index signatures in first-write order, each with its value and presence, beside its extras and opaque parts. An analysis lifts into one, and the analysis publishers read is its lowering: [Array model](docs/components/array-model.md).
_Avoid_: array type, shape object

**Extras**:
The typed string keys an array shape may hold beside the keys it names, as a typed map's spread brings them.
_Avoid_: rest keys, extra keys

**Opaque part**:
Keys an array shape may hold that no name inference reads names, beside the site that brings them, such as an unread spread or a key write it cannot name. A shape with one, extras or a signature is not sealed, which has nothing to do with a seal.
_Avoid_: unread keys, unknown part

**Presence**:
Whether a key is sent, split by cause: absent, missing on some path, where a value held before it survives; or removed, its value may be removed, as a `when()` MissingValue is, which no held value survives. The printed `?` may stand for either, or for neither where a cast or a docblock sets it.
_Avoid_: optionality, required flag

**Re-index**:
What an API resource does to an array whose keys all pass `is_numeric()`: Laravel sends its values as a JSON list.
_Avoid_: reindex, renumber (renumbering is what `array_merge()` does to int keys)

**Walk provenance**:
What a walk of a variable's writes knows of where the variable's keys came from: the doubts its unread writes leave, and the seals it holds.
_Avoid_: history, write log

**Doubt**:
What one write the walk did not read may have done to a variable's keys: added some, removed some (Removes), retyped some, or replaced the whole value. A walk provenance with no doubt is complete.

**Removes**:
A doubt whose write can only take keys away, as `array_filter()` or `Arr::only()` does, so each key it leaves keeps the type it had.

**Key mark**:
Whether every key a value or an analysis may hold was read, held only while that value or analysis is unchanged. A complete mark may carry seals: [AST engine § Key marks](docs/components/ast-engine.md#key-marks).
_Avoid_: completeness flag

**Seal**:
A run-unique id for a claim that rests on a complete key mark, which the unsealed read, one that mints no seal, never makes. Unrelated to a sealed array shape, which is one with no opaque part.
_Avoid_: claim id, token

**Owe**:
A run-unique id saying that a read may be empty, which every join carries. It reaches a seal unit's result only where it is paid: by a key that is always sent, or by a join whose every arm is never empty.
_Avoid_: debt

**Seal unit**:
A read, such as a method, closure, spread, merge or Inertia page, that publishes its claims only where every seal it registered reaches its result, and otherwise reads again with joins refused, then at its floor, where no read past a `return [];` guard or of a key a hidden constant spells counts as whole, then unsealed: [AST engine § Seal units](docs/components/ast-engine.md#seal-units).
_Avoid_: transaction, sealed read

**Seal ledger**:
The run's record of seals: each one minted, each one an open seal unit must still deliver, and each one retired.

**Unknown regression**:
A property that published a real type and now publishes `unknown`.

**Known gap**:
A case the package knows it publishes wrongly or as `unknown`, recorded until it is fixed or declared a non-goal.

### Development

**Workbench**:
The Laravel test application inside this repo that tests publish from.

**Golden workbench output**:
The TypeScript published from the workbench, committed to the repo and diffed to catch regressions.
_Avoid_: committed type trees, generated tree, output examples

**Workbench fixture**:
A class in the workbench, written to exercise one case, that publishes into the golden workbench output.
_Avoid_: fixture

**Test fixture**:
A class under `tests/Fixtures/` that tests use directly and that never reaches the golden workbench output. Where a
new one goes: [Test fixtures](docs/testing/test-fixtures.md).
_Avoid_: fixture
