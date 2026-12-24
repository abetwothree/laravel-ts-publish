# Support helpers: `JsEmitter`, `TsTypeString`, `TsNaming`

[`JsEmitter`](../../src/Support/JsEmitter.php), [`TsTypeString`](../../src/Support/TsTypeString.php) and
[`TsNaming`](../../src/Support/TsNaming.php) emit JavaScript source, answer and rewrite TypeScript type strings, and
turn PHP names into TypeScript names. They were split out of [`LaravelTsPublish`](../../src/LaravelTsPublish.php),
which keeps the PHP-type-to-TypeScript engine, and each is reached through its own `@internal` facade in
`src/Facades/`. Every `LaravelTsPublish::` helper name still works through a delegation, the compatibility promise
from `abetwothree/laravel-ts-publish#69`, so moving a helper here is never only a move.

## Where things live

The helpers and the test that pins them live in these files:

- [`Support\JsEmitter`](../../src/Support/JsEmitter.php): PHP values and docblock text in, JavaScript source out.
- [`Support\TsTypeString`](../../src/Support/TsTypeString.php): TypeScript type strings in, answers or rewrites out.
- [`Support\TsNaming`](../../src/Support/TsNaming.php): FQCNs, paths and keys in, TypeScript names and paths out.
- [`Support\StringSerialization`](../../src/Support/StringSerialization.php): whether `json_encode()` writes a string
  for a class. Static, with no facade.
- [`Support\ClassTokenQueue`](../../src/Support/ClassTokenQueue.php): which class each token of a type string names,
  for aliasing. No facade, and `@internal` like `StringSerialization`.
- [`Support\ResourceReindexing`](../../src/Support/ResourceReindexing.php): whether an API resource response
  re-indexes an array into a list, and what it sends a published type as. Static and `@internal`, read by the
  resource publisher and the enum-value warning.
- [`Support\ResourceWrapping`](../../src/Support/ResourceWrapping.php): the key an API resource response wraps its
  body in, read from the live `$wrap` of the class Laravel instantiates, the key it nests in beside a `with()` or
  `additional()` key, and each slot the booted app changed. Static and `@internal`, read by the collection analysis,
  the Inertia resource props and the cache header.
- [`Support\TopLevelRenumbering`](../../src/Support/TopLevelRenumbering.php): which key Laravel's top-level
  `array_merge()` renumbers an int key to, for a page, shared data and a `broadcastWith()`
  payload. Static and `@internal`.
- [`Support\DottedTopLevelKeys`](../../src/Support/DottedTopLevelKeys.php): the object Inertia sends once it writes
  each top-level dotted key of a page or shared data into its path with `Arr::set()`, printed from pieces that name the
  key each prints, and each signature covering a head it wrote widened to admit it. A head marked `closed`, a resource
  or prop object Inertia replaces, prints as a scalar does. Static and `@internal`.
- [`Support\PhpArrayKey`](../../src/Support/PhpArrayKey.php): which int PHP stores a string array key as, and which
  list index it names. A type reader's int-key check reads it rather than a regex. Static and `@internal`.
- [`Support\ImportMaps`](../../src/Support/ImportMaps.php): one import map from several, each name once per path, names
  and paths sorted, the name each import binds, `X as Y` binding `Y`, and the part of a map a type spells. Static and
  `@internal`. Every merge of import maps added since goes through it; five older inline merges stay as they are,
  `ComposedClassTypes::resolveImports()` among them, since it keeps key order by contract. Every reader of an import's
  local name goes through `localName()` or `localNames()`.
- [`Support\ClassTypeOverride`](../../src/Support/ClassTypeOverride.php): the override a class publishes, from its own
  `#[TsType]` and its traits', interfaces' and parents', and whether a `new` of the class publishes it. It reads
  attributes by reflection and never calls `toTsType()`, whose step 2 calls it. Static, memoized per run and
  `@internal`.
- [`Support\ComposedClassTypes`](../../src/Support/ComposedClassTypes.php): a composed type's name and custom-import
  marker, the path a file imports its module from, the composed classes values reached this run or the scan found,
  and whether a class may compose at all. That last asks the configured class-types collector, so the scan and the
  composer share one filter. Static and `@internal`.
- [`Support\RoutedControllers`](../../src/Support/RoutedControllers.php): whether a registered route dispatches to a
  class, read from the router once per run. `has()` matches in any case, as PHP reads a class name, for the owned-class
  rule; `dispatchesTo()` matches exactly, as the routes publisher finds a controller's actions, for the controller
  validator. Static and `@internal`.
- [`Support\NamespaceNameCollisions`](../../src/Support/NamespaceNameCollisions.php): which names two classes
  publish in one namespace, from the namespace, class and names of each, the first to list a name owning it. The
  runner's colliding-names warning reads it. Static and `@internal`.
- [`Support\TypeStrings\TypeScanner`](../../src/Support/TypeStrings/TypeScanner.php): the type scanner. It reads a
  type string's bracket depths, its parts between top-level separators, and its string and template literals.
  `TypeScannerCorpusTest` proves it against TypeScript's parser on golden, hand-written and generated types. Static
  and `@internal`. `TsTypeShape` splits, nests and lists on it, `TsTypeString` reads its literal spans and masks, and
  the docblock engine and `DocblockTags` read PHPDoc through it.
- [`Support\TypeStrings\TypeTokens`](../../src/Support/TypeStrings/TypeTokens.php): a type string read token by
  token, each name beside the role it plays, a type, a binder or another word, and the two readers built on it:
  `referencedTypeNames()` and `aliasReferences()`, which `TsTypeString` delegates to with its identifier pattern and
  escape decoder. `@internal`.
- [`Support\TypeStrings\ScanDialect`](../../src/Support/TypeStrings/ScanDialect.php): whether the scanner reads a
  TypeScript type or a PHPDoc type, where a backtick is plain text, no arrow owns a union, and a quote with no closer
  on its line is plain text, as PHPStan's lexer reads it. `@internal`.
- [`Support\TypeStrings\PrintedKey`](../../src/Support/TypeStrings/PrintedKey.php): the key a printed object key
  names, the inverse of every key printer: `validJsObjectKey()`, `shapeKey()` and `toJsLiteral()`. A reader that
  matches a printed key against a PHP key decodes it here rather than unquoting it. `decodeQuoted()` reads one whole
  string literal, as a union arm spells it. Static and `@internal`.
- [`Support\TypeStrings\IndexSignatureKey`](../../src/Support/TypeStrings/IndexSignatureKey.php): the
  template-literal index-signature key grammar: encode from parts, recognize, literal segments, cast spellings and the
  keys a signature covers. Static and `@internal`.
- [`Support\TypeStrings\ArrayArms`](../../src/Support/TypeStrings/ArrayArms.php): an array's published type read arm by
  arm: which arm is an array or a keyed one, the list `array_values()` makes of an arm and `values()` of a type, the
  keys of an arm and the list `array_keys()` makes, what `array_filter()` and `array_map()` make of one, the two
  spellings of a list whose keys left `0..n-1`, the value each element of an arm holds, and the element of a one-armed
  list. Static and `@internal`; an arm walk or a list's element is read here rather than re-wrapping
  `TsTypeShape::elementType()`.
- [`Support\TypeStrings\TypeRewriter`](../../src/Support/TypeStrings/TypeRewriter.php): a type string rewritten arm by
  arm and member by member at every depth, through unions, intersections, parentheses, lists, tuples, objects and
  generic arguments, with literal text and arrows read whole. Text no callback changes comes back byte for byte: an
  object or an intersection keeps the parts a callback left alone, its separators and its padding, and a part emptied
  to `{}` leaves its intersection. A changed list prints through `TsTypeShape::listType()`. A `$union` callback instead
  decides alone which arms of each union stay: no arm spelled like an earlier one is merged away, and a changed list
  prints without `listType()`'s `array_unique()`, since two arms spelled alike may name two classes. Static and
  `@internal`.
- [`Support\TypeStrings\VisibleGaps`](../../src/Support/TypeStrings/VisibleGaps.php): the spelling of a visible gap,
  a `$gapN` union arm and the open marker `#$open: unknown`, and of the declared-arm marks `$declNull` and `$declKeys`,
  and the readers that set gaps aside, carry them over a read, read an object without its marker, and strip all of them
  at any depth through `TypeRewriter`. Static and `@internal`.
- [`Support\TypeStrings\RedundantArms`](../../src/Support/TypeStrings/RedundantArms.php): whether one union arm admits
  another, and a type with each admitted arm left out at every depth through `TypeRewriter`'s `$union` callback:
  `never[]` beside a list or `[]`, and a case literal beside an enum alias the caller's map says holds it. It drops no
  other arm, except one spelled like an earlier arm where the caller asks. Static and `@internal`;
  [AST engine § Redundant arms](ast-engine.md#redundant-arms) says who calls it and with which map.
- [`Support\TypeStrings\ShadowedArms`](../../src/Support/TypeStrings/ShadowedArms.php): which values of a join hold
  `unknown` one level down where a value holding none covers them, so a join drops them with no key lost, and the path
  each holds `unknown` at, as a warning names it. Static and `@internal`;
  [AST engine § Covered values](ast-engine.md#covered-values) says who drops them.
- [`Support\TypeStrings\LiteralArm`](../../src/Support/TypeStrings/LiteralArm.php): the scalar a literal union arm
  spells, a quoted string, a JSON number, `true` or `false`, or null for any other arm. Static and `@internal`.
- [`Support\TypeStrings\CertainMisfit`](../../src/Support/TypeStrings/CertainMisfit.php): whether `tsc --strict` is sure
  to reject one printed type where another is expected. A type it does not recognise is no misfit, so a rule added here
  needs an oracle run against `tsc`. Static and `@internal`; the signature warnings read it.
- [`Support\ModelInterfaceKeys`](../../src/Support/ModelInterfaceKeys.php): the columns a model's published interface is
  sure to require, and whether another model lacks one. `@internal`, read by `CertainMisfit`.
- [`Support\TypeStrings\AsEnumSpelling`](../../src/Support/TypeStrings/AsEnumSpelling.php): the tolki package's
  `AsEnum<typeof Const>` type, written and read back by pattern; the one string in `src/` that spells it, which
  `EnumWrapSpellingTest` guards. Static and `@internal`.
- [`Support\TypeStrings\TsLibGlobals`](../../src/Support/TypeStrings/TsLibGlobals.php): every global name declared
  by the TypeScript lib files that the repo's tsconfigs load, which a type spells with no import: `TYPES`;
  `NAMESPACES` (`Temporal`, and `globalThis`, which no lib file declares), which only a qualifier or a `typeof`
  operand reads; and `VALUES`, the names only a value declares (the DOM's `Image`), which only a `typeof` operand
  reads. Generated:
  after a TypeScript bump, run `php .github/scripts/generate-ts-lib-globals.php`. `TsLibGlobalsTest` compares the
  committed list with the script's output wherever TypeScript is installed, the CI gates job included, so it fails
  until then.
- [`Support\VariantRows`](../../src/Support/VariantRows.php): the reserved row an API resource's top level holds a
  group of keys in, one arm per value of the key the others follow, and the split of a resource's rows into shared
  keys and variants. Static and `@internal`; [Variants](variants.md) covers the groups.
- [`Support\ResourceDeclaration`](../../src/Support/ResourceDeclaration.php): how an API resource's declaration opens
  and closes around its rows and groups of arms, which the `resource` and `globals` templates both print through.
  `@internal`.
- [`LaravelTsPublishDelegationTest`](../../tests/Unit/LaravelTsPublishDelegationTest.php): the only pin on the
  delegations and on the helpers' container bindings.

## Which class owns a new helper

Ask what the helper's input domain is, not what calls it:

| The question the helper answers | Owner |
| --- | --- |
| What does this PHP value or docblock text become in a `.ts` file: a literal, key, identifier or comment? | `JsEmitter` |
| What is true of this TypeScript type string, or what does it become? | `TsTypeString` |
| What is this FQCN, file path or array key called, and where does it live? | `TsNaming` |
| Does `json_encode()` write a string for this class? | `StringSerialization` |
| Does an API resource response re-index this array into a list? | `ResourceReindexing` |
| What does an API resource send a value of this published type as? | `ResourceReindexing::reindexedType()` |
| Which key does an API resource response wrap its body in, live? | `ResourceWrapping` |
| Which key does Laravel's top-level `array_merge()` renumber this int key to? | `TopLevelRenumbering` |
| What object does Inertia send once it unpacks these top-level dotted keys? | `DottedTopLevelKeys` |
| What is one import map, path => names, made of these? | `ImportMaps` |
| Which name does this import, or this import map, bind in the file? | `ImportMaps::localName()`, `localNames()` |
| Which imports of this map does this type spell? | `ImportMaps::spelledIn()` |
| Which override does a value of this class publish: its own, an inherited or a composed one? | `ClassTypeOverride` |
| Does a `new` of this class publish its override, or the class itself? | `ClassTypeOverride::appliesToNew()` |
| What is a composed type called, how is it carried and imported, and which classes need one? | `ComposedClassTypes` |
| Does a registered route dispatch to this class? | `RoutedControllers` |
| Which published names collide inside one namespace? | `NamespaceNameCollisions` |
| What is the list type of these element types? | `TsTypeShape::listType()` |
| Which arm of an array's type is an array or keyed, what do `array_values()`, `values()`, `array_keys()`, `array_filter()` and `array_map()` make of it, how is a list whose keys left `0..n-1` spelled, what does each element of it hold, and what is a one-armed list's element? | `ArrayArms` |
| How do I rewrite a type string arm by arm and member by member? | `TypeRewriter` |
| Which arm of this type is a gap, where does the open marker go, and what does the type read with them set aside or stripped? | `VisibleGaps` |
| Does one union arm admit another, and what is a type without each arm a sibling admits? | `RedundantArms` |
| Which scalar does this literal union arm spell? | `LiteralArm::value()` |
| Is `tsc` sure to reject this type where that one is expected? | `CertainMisfit` |
| Which columns does a model's interface require, and does another model lack one? | `ModelInterfaceKeys` |
| Which names must a file bind for this type to compile? | `TsTypeString::referencedTypeNames()` |
| How do I respell a name only where it stands as a type? | `TsTypeString::aliasReferences()` |
| Does a type spell this name with no import, as a TypeScript or DOM global? | `TsLibGlobals` |
| Which of a resource's rows are its variants, and what is a variant row called? | `VariantRows` |
| How does a resource's declaration open and close around its rows and groups of arms? | `ResourceDeclaration` |
| Which separator do this object literal's members print with? | `TsTypeShape::memberSeparator()` |
| How does this arm join a union beside others, an arrow kept from taking them in? | `TsTypeShape::unionArm()` |
| How does an arm stand alone once the arms beside it are gone? | `TsTypeShape::loneArm()` |
| Does a docblock's type replace this declared one? | `TsTypeString::documentedWins()` |
| Does this type have a top-level `null` arm, and what is it with one, without one, or with another type's? | `TsTypeString::hasNullArm()`, `withNullArm()`, `orNull()`, `withoutNullArm()`, `withNullArmOf()` |
| How does this arm join so the union reads as its arms, an intersection grouped too? | `TsTypeShape::groupedArm()` |
| How does this type stand before a postfix `[]` or `?`, which binds tighter than `\|`? | `TsTypeShape::postfixOperand()` |
| Is this union arm a JSON scalar: a number, string or boolean, or a literal of one? | `TsTypeShape::isScalar()` |
| What are the key and value types of this one `Record<K, V>`? | `TsTypeShape::recordArguments()` |
| What is each member type of this tuple, and which is optional? | `TsTypeShape::tupleMembers()`, `tupleElements()` |
| Does this type hold an object literal or a `Record<number, …>` anywhere? | `TsTypeShape::holdsKeyedObject()` |
| Does this object key, printed or written, pass `is_numeric()`? | `TsTypeShape::isNumericKey()` |
| Which key does this printed object key name, and is it this one? | `PrintedKey::decode()`, `names()` |
| What text does this one whole quoted string spell? | `PrintedKey::decodeQuoted()` |
| Which list index does this array key name? | `PhpArrayKey::listIndex()` |
| How deep does each byte of this type string sit, and which bytes are literal text? | `TypeScanner` |
| Which role does each name of this type play: a type, a binder or another word? | `TypeTokens` |
| Is this type string TypeScript or PHPDoc, for the scanner? | `ScanDialect` |
| Which class stands behind each token of a declaration's type, and what is that type read with no class? | `TokenSlots` |
| Which names does a class's token take: its type's, an enum's `…Kind` or its const's? | `TokenSlots::typeName()`, `namesOf()` |
| Which imports does a map keep once texts are retyped with no class? | `TokenSlots::keptImports()` |
| What is one key's type joined from its branches, beside its slots? | `BranchJoin` |
| What is this PHP type, `ReflectionX` or docblock, as a `TypeScriptTypeInfo`? | stays on `LaravelTsPublish` |

Read the question, not the signature. `JsEmitter::enumScalar()` returns a PHP `int|string`, not JavaScript, but it
prepares the input of `toJsLiteral()`, and moving it would split one emission decision across two classes.
`splitPhpDocUnionType()` and `splitTopLevelUnion()` both split a string on `|`, but only the second splits a
TypeScript type string. The first reads PHPDoc, the engine's input, so it stays on the engine.

The last row is the real test. A helper whose answer needs the engine's config maps or a call back into `toTsType()`
belongs to the engine, however string-shaped its signature looks. Reflection alone does not decide it.
`TsNaming::resourceTypeName()` reads a `#[TsResource]` attribute, but only to get a name, and `TsNaming::enumName()`
reads `#[TsEnum]` the same way. `toTsType()`'s enum step and every enum reference read it, so an enum whose `#[TsType]`
answers `toTsType()` first keeps its own names. `EnumNames::constName()` memoizes it per run and records the enum
for the generation cache.

### `JsEmitter`

`validJsObjectKey()`'s `$allowIndexSignature` flag is a trap. A generated `[key: number]` or `[key: string]` is legal
only in a type position, so every value-position caller must leave the default alone.
[The arbiter](#the-arbiter-is-the-generated-tree) shows what a dropped default does. The type positions that pass it are
the `resource`, `broadcast-event` and `globals` templates, both Inertia `buildMembersWithOverrides()` methods and
`ShapePrinter::objectType()`; each prints `?` only after a key `isIndexSignatureKey()` rejects.

`signatureSafeMember()` sits beside `isIndexSignatureKey()` as the one home for the optional-signature rule: each site
that sets `optional` from a `#[TsCasts]` entry sends it through, so an optional signature publishes required, with a
value that admits `undefined`.

`castTargets()` decides which published key a `#[TsCasts]` key retypes:

- A cast key equal to a published key retypes that key.
- Failing that, a cast key equal to another spelling of an index signature's name retypes that signature. The other
  spellings are the name with each `\\` read as `\` (a single-quoted paste), with each `\r` read as a raw CR (a
  double-quoted paste), or with both, read escape by escape from the left.
- Where two cast keys name one signature, the exact spelling wins, else the first, inside one `#[TsCasts]` location;
  across locations see [`#[TsCasts]` overrides](ts-casts.md#matching-a-key). The loser's target is null.
- A spelling two signatures share retypes neither; `ambiguousCastKeys()` names it, and every publisher warns.

`retargetCasts()` applies those decisions to every map that runs parallel to the casts, so a loser's optional flag and
import are dropped with its type. `castsByKey()` does both steps for a map whose entries are whole. The resource,
broadcast-event and Inertia shared-data paths reach `castTargets()` through `TsCastsReader::castTargets()`, one location
at a time, and an Inertia page calls it per rendered component; each then calls `retargetCasts()`. A method's own casts
and shared data's docblock-and-cast merge go through `castsByKey()`. What a matched cast then does to the key is in
[`#[TsCasts]` overrides](ts-casts.md).

`jsonValue()` turns a PHP value into the data `json_encode()` writes for it, and `toJsLiteral()` sends every object but
a `stdClass` through it. A PHP array keeps its keys, and an object with no string key becomes a `stdClass`, so `{}`
never prints as `[]`. An array whose numeric keys are out of order keeps them, and an `EnumResource` response sends it
the same way, since `EnumResource` and its collection skip Laravel's re-indexing filter. A pure enum keeps its name,
where `json_encode()` fails. A value `json_encode()` cannot write throws `JsonException`, which `EnumTransformer`
publishes as `null` for that case. Model metadata keeps `normalizeMetadataValue()`.

### `TsTypeString`

The engine calls `TsTypeString`, and `TsTypeString` never calls back. Its only outward dependencies are
`TsTypeShape::splitTopLevel()`, `TsTypeShape::recordArguments()`, `TsTypeShape::isWrapped()`,
`TsTypeShape::unionArm()`, `TypeScanner::literalSpans()`, `TypeScanner::maskLiterals()`, `IndexSignatureKey::PATTERN`,
`AsEnumSpelling::pattern()`, `VisibleGaps` (`MARKER_KEY`, `isGap()`, `holds()`), `ImportMaps::localNames()` and
`TypeTokens`;
`TsTypeShape`'s are `TypeScanner`, `PrintedKey` and `PhpArrayKey`, and `VisibleGaps`' are `TypeRewriter` and
`TsTypeShape`. That one-way dependency is
what made the class safe to lift out. A gap arm is no importable name and no unimportable token to it, and
`withoutNullArm()` reads gap arms alone as `unknown`, so no lone gap reaches its callers. A new member that wants
`toTsType()` is not a type-string helper, and would be in the same bind as the
[docblock sub-engine](#what-stayed-on-laraveltspublish-and-why-the-docblock-engine-could-not-follow).

Every reader of a type string's literals goes through the scanner: a string literal's and a template literal's text is
a value, so no split cuts it, `qualifyGlobalType()` and the token readers leave it as written, and
`shapeValueHasUnimportableToken()` masks it, while a template literal's `${…}` is read as type code.
Two readers stay literal-blind: `typeNameOccursIn()`, as its [known gap][literal-blind] says, and
`extractImportableTypes()`, which still splits an override's or cast's type on every `|`.

`referencedTypeNames()`, which `TypeTokens` answers, reads every name a type references at any depth, through
generics and objects, and leaves out a member's own name, literal text, a primitive, a type parameter the type declares
and a `TsLibGlobals` type, namespace before a `.`, or value after `typeof`. Only an API resource's clauses read it,
`#[TsExtends]`, `#[TsIntersect]` and `ts_extends.resources`, through `ResourceTransformer::clauseTypeNames()`. Every
cast and every other publisher's clause keeps `extractImportableTypes()`'s top-level arms, as
[`#[TsCasts]` overrides § Imports](ts-casts.md#imports) says. `aliasReferences()` respells a name only where it stands
as a type or a binder declares it, so a binder and its uses rename together, and an alias of `Meta` leaves the literal
in `Pick<Meta, "Meta">` and the key in `{ Meta: Meta }`.

`hoistNull()`, `orUndefined()`, `TsTypeString::withNullArm()` and `orNull()`, `listType()`, `mergeTypeScriptInfos()`,
`TokenSlots::uniqueArms()` and `BranchJoin`'s slotted union pass each arm through `unionArm()` once two or more join.
The `[]` wrappers, `ValueResult::arrayWrapType()`, `ValueResult::collectionListType()` and `wrapAsArray()`, list
through `TsTypeShape::listType()`. Other joins still append bare, such as `TsTypeString::union()`, FormRequest's
rule unions and a few raw `[]` suffixes.

[literal-blind]: ../known-gaps.md#a-tscasts-value-that-spells-an-imported-name-inside-a-string-template-or-comment-keeps-the-import

The globals template passes `qualifyGlobalType()` each transformer's `globalTypeReferenceMap()`, which
`ResolvesImportConflicts::qualifiedImportNames()` builds from every name the class's file imports, aliased or not, and
`ComposedClassTypes::globalReferences()` extends with each composed `{Basename}Type` it imports, so a name two
namespaces publish resolves as that file's import does. For a name no FQCN map carries, such as one a
`#[TsCasts]` string spells, the current namespace's own type wins, else the first namespace that owns it.
`GlobalsWriterTest` pins both collection orders.

The index-signature key grammar lives in `IndexSignatureKey`; `JsEmitter::isIndexSignatureKey()` is the facade entry
point that delegates to `IndexSignatureKey::is()`, the one home for that test. `TsTypeString::isUnknownOnly()`,
`isVagueOnly()`, `orUndefined()` and the null-arm helpers are likewise the one home for their test or spelling, so a
new caller uses them rather than a local regex, `str_contains()` or `in_array()` over a split. Neither appender
de-duplicates, so `User | User`, two classes, keeps both arms. `withNullArm()` leaves `unknown` as it is, the AST's
reading; `orNull()` prints `unknown | null`, as the engine prints a nullable PHP type.

### `TsNaming`

`namespaceToPath()` and `globalNamespace()` read one namespace two ways, and neither stands in for the other. A path
kebab-cases each segment, and an identifier cannot hold a hyphen. `globalNamespace()` lowers a segment's leading
capital, or its leading acronym as one word, so `ReportCards` is `reportCards` and `HTTPClient` is `httpClient`. It
suffixes `_` to a reserved word in the first position, the only place TypeScript rejects one. The globals file reads it
through `CoreTransformer::globalNamespace()`, and `SummaryCardResource`, under `Http\Resources\ReportCards`, pins it in
every generated tree.

### `StringSerialization`

`StringSerialization` answers for a class only. Its `jsonStringType()` method returns the type of the string
`json_encode()` writes an instance as, `string` or `string | null`, and null when it writes anything else.
`toTsType()` step 5b and `ValueResolver` call it. The `@return` of a `jsonSerialize()` declaring `mixed` needs the
docblock engine, so step 5b reads that itself. The class lives in `src/Support/` because it asks a type question of
reflection alone and never touches a `PhpParser` node. The question a class answers decides its home, not where its
callers sit. The engine calls the class and the class never calls back, a one-way rule
[`SupportBoundaryTest`](../../tests/Architecture/SupportBoundaryTest.php) pins for all of `src/Support/`. The class has
no facade and no delegation because it was never part of the pre-extraction surface. `jsonStringType()` answers from a
class's declarations, and `JsEmitter::jsonValue()` from a live value.

It stays `@internal`. [`InternalBoundaryTest`](../../tests/Architecture/InternalBoundaryTest.php) sweeps `src/Ast/` by
directory, so it names `StringSerialization` explicitly, and another class that leaves `src/Ast/` but should stay
internal needs the same entry.

### `ComposedClassTypes`

`ComposedClassTypes` is the one Support class that asks a collector, which
[`SupportBoundaryTest`](../../tests/Architecture/SupportBoundaryTest.php) pins. The class-types collector's filter
asks `ClassTypeOverride::resolve()`, which asks `composes()`, which asks the collector's `admits()`. Only `admits()`
ends that loop, by reading the filters and `#[TsExclude]` and never the class filter, so a project's collector whose
`admits()` or `allows()` calls `collect()` recurses. `scanned()` is the one list of scanned composed classes and the
files their overrides come from: the watcher lists those files, and `--source` on one republishes each module.

## What stayed on `LaravelTsPublish`, and why the docblock engine could not follow

What stays is the engine, what only the engine uses, and the delegations. The docblock sub-engine is the largest
remaining block and the obvious next candidate, but it cannot move the way the three helpers did, because it and
`toTsType()` are mutually recursive. Five calls close the cycle:

- **Docblock to engine**: `resolveDocblockTypePart()`, `resolveDocblockContainerValue()` and
  `resolvePhpDocTypeToInfo()` each call `toTsType()`.
- **Engine to docblock**: `arrayableShapeType()` calls `docblockReturnShapeInfos()`, and
  `methodOrDocblockReturnTypes()` calls `docblockReturnTypes()`.

`resolvePhpDocTypeToTs()`, `parseArrayShapeToTsTypes()` and `parseDocblockReturnArrayShape()` return a type string, so
they read through `withoutShapeImports()`: a shape, a docblock's or a value object's, keeps no member only an import
makes valid (`shapeKeeps()`), and each answers as before shapes carried custom imports. Every caller in the package
reads their info siblings instead.

The PHPDoc splitters stay on the engine too, `splitPhpDocUnionType()`, `splitAtTopLevelCommas()` and
`splitPhpDocIntersectionType()` among them, but each reads the type through `TypeScanner`'s PHPDoc dialect, as do the
shape and group bracket checks, the alias balancer and `DocblockTags`' tag capture. None walks depth or quotes itself.

A class holding the docblock methods would need an injected resolver that turns a PHP type into a `TypeScriptTypeInfo`,
with `LaravelTsPublish` supplying itself. That is a design change with its own behavior to verify, not a mechanical
move, so the sub-engine was left whole. Treat "break the cycle" as the task, and moving the methods as its consequence.

## Token slots and the branch join live in `src/Ast/Composition`

The class behind each token of a declaration's text, its slots, is read only through
[`TokenSlots`](../../src/Ast/Composition/TokenSlots.php), and one key's branch types join only through
[`BranchJoin`](../../src/Ast/Composition/BranchJoin.php), never on `LaravelTsPublish` or `ResourceAstAnalyzer`. Neither
is a Support helper, since both call the engine, which `SupportBoundaryTest` forbids there. Four lists share
"token…Fqcns" names and count different things:

| Space | The list | One entry per |
| --- | --- | --- |
| A | `TypeScriptTypeInfo['classTokenFqcns']` | class token, by the `classes` labels; one holding a null is in space B |
| B | `TokenSlots`' `Slots`: `ShapeTypeInfo['tokenFqcns']`, `CastInForce['tokenFqcns']`, `$declaredTokenFqcns` | token of a declaration's own names, a literal's too, never the name after `typeof`; null for an override's |
| C | `FileImportNames`' `TokenQueue` | token a channel reads |
| D | `MethodAnalysis::channelFqcns($name)` | class on a key's channels, by kind, not per token |

A, B and C count in print order but over different tokens, so a walk built for one misaligns on another: slots hold
an entry for a literal's token, and a `TokenQueue` none.

## The delegation rule

Two rules point in opposite directions:

- **In-package code**: call the helper's own facade, such as `JsEmitter::toJsLiteral(…)` or
  `TsNaming::resourceTypeName(…)`, in `src/` and in `resources/views/`. Never route a new call through
  `LaravelTsPublish`.
- **Outside callers**: `LaravelTsPublish` still answers. 25 of its methods forward to the three facades, and
  `TS_PRIMITIVES` aliases `TsTypeString::TS_PRIMITIVES`, which makes 26 names, the whole pre-extraction helper
  surface. That surface is frozen, so a helper added since gets no delegation.

None of the 25 delegations has a caller in `src/` or `resources/views/`. That is the finished state, not an oversight:
they are the compatibility surface `#69` required, and their callers live outside the package. A "no callers" search
result is not evidence of dead code, and none of them may be deleted on that basis.

### `LaravelTsPublishDelegationTest` is the only thing holding them up, and must never be swept

Each assertion compares `LaravelTsPublish::x(…)` on the left with `Facade::x(…)` on the right. Rewriting the left
side to the new facade, the obvious move in a caller sweep, turns every assertion into
`Facade::x(…) === Facade::x(…)`, which passes with all 25 delegations deleted.

Each equality test is paired with one asserting that its input is one the helper transforms, such as
`validJsObjectKey('foo-bar')` becoming `"foo-bar"`, because an input returned verbatim makes the equality vacuous.
Those guards also pin defaulted and positional parameters: `$allowIndexSignature`, `$importableNames`,
`qualifyGlobalType()`'s `$skipNamespace` and `$aliasResolution`, `keyCase()`'s `$case`, and `relativeImportPath()`'s
argument order. A delegation that drops a default or swaps two arguments still returns a plausible string.

The guards are also the only direct assertions on `TsTypeString::substituteEnumType()` and
`TsNaming::resolveRelativePath()`. Move those into the owning helper's test file before you trim this one.

### `resolveRelativePath()` is the one `public static` delegation

`TsNaming::resolveRelativePath()` is an instance method, but its delegation is declared `public static`. Keep the
`static`. Outside code that calls it statically on the concrete class breaks without it, though nothing inside the
package needs it. The delegation test pins both the static call and the call through the facade.

### `TS_PRIMITIVES` is an alias, not a copy

A facade forwards calls, and reading a constant is not a call, so the concrete class declares
`TS_PRIMITIVES = TsTypeStringService::TS_PRIMITIVES`. That is one declaration under two names, so the two cannot
drift. Keep it an alias. The delegation test asserts only that the two constants are equal, so a byte-identical
literal copy would pass until someone edited one side.

## The singleton bindings are insurance, not current behavior

`LaravelTsPublishServiceProvider::register()` binds all three helpers as singletons, which changes nothing about how
the package behaves. Every in-package call goes through a facade, and `Facade::resolveFacadeInstance()` already keeps
one instance per accessor.

The bindings matter where the facade's memo is not consulted. Unbound, `app(TsNaming::class)` and constructor
injection would each get a fresh `TsNaming` with an empty `$resourceTypeNames` cache, and a fresh `TsTypeString` with
an empty `qualifyGlobalType()` memo. In a long-lived worker, `Facade::clearResolvedInstances()` runs between requests
while the container's instances survive. The delegation test pins each binding, so nobody deletes them as dead
configuration.

## The arbiter is the generated tree

A change here that is meant to preserve behavior must leave `workbench/resources/js/types/` byte-identical at every
step, not only at the end. The suite proves the helpers behave, and only an unchanged tree proves the package does.

The suite checks the calls it was written for. During the extraction, a delegation that dropped `validJsObjectKey()`'s
`$allowIndexSignature` default passed the whole suite while turning `[key: number]: Tag;` into `"[key: number]": Tag;`
in the generated files. A quoted index signature is an ordinary property with an odd name, and only the tree showed
it. The delegation test's default and argument-order pins exist because of it.

## Related

These pages hold the neighboring rules:

- [Type inference gates](../testing/type-inference-gates.md), which check what these helpers produce through the
  generated tree. The helpers have no user-facing docs.
- [Known gaps](../known-gaps.md), whose entry on overriding a moved helper on a `LaravelTsPublish` subclass says why a
  subclass override leaves the output unchanged, and which container binding does change it.
