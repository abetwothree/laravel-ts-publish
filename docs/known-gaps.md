# Known gaps

This file holds the accepted limits a fresh clone cannot show you. You have the code and the tests, but not the notes
of whoever deferred the work. An entry belongs here when it passes one of two tests:

- **It changes what you get out of the package**: a type the generator leaves `unknown`, `null` or an empty interface,
  gets wrong, or emits in a file that fails to compile, which a user would otherwise file as a bug.
- **It means a green signal is narrower than it looks**: a gate that passes without checking what you would assume
  it checks.

Every entry is a limit someone understood and accepted, not a regression.

Internal refactor debt, test-suite quality notes and release chores do not belong here. They go in the follow-ups
ledger of the plan that deferred them, and work meant for a future plan also gets a `next-plan` GitHub issue, as
[AGENTS.md](../AGENTS.md#known-gaps) says. When you decline something a reviewer raised, add it here only if it passes
one of the two tests.

## Types the generator will not give you

### A union arm the engine cannot type is left out, so the union publishes the other arm

`$cond ? $untypable : null` and `$this->opaque() ?: null` publish `null`, because the engine drops the arm it cannot
type ([AST engine § Dropped union arms](./components/ast-engine.md#dropped-union-arms) lists the sites that record a
drop). A parameter written in a block drops the value it came in with the same way: `transform($this->opaque(), …)`
whose callback may set `$value = $comment->id` publishes `number`. So does the join of a local's branches, for a value
one branch writes, and a member read past such a join: past `if (…) { $user = $this->opaque(); }`, `$user->name` reads
the old model's member alone, and so does a class only an inline `@var` there names that cannot answer the read, a tag
over `$this` included; a class a `static`, `self` or `parent` tag over `$this` names that declares the member but cannot
type it leaves the read `unknown` instead, unless the write ends a parameter's block. Widening the union to `unknown`
would be more honest but less specific. The run output warns of the drop, naming the line and the arm left out: that the
value publishes the placeholder where the drop leaves only `null` or `never[]`, and beside a typed arm, a join's drop
included, that its published type may not admit every value Laravel sends; a class the generation cache serves prints
nothing until a `--fresh` run. A key of a spread helper, a model accessor's getter body, a key of a method's own returns
or of a page's renders and a method read as a value left with only that `null` publish `unknown`, or the vague type the
method declares, instead, the last three for a `never[]`, or an object holding only `null` and empty lists, left alone
as well, while a getter that only ever returns `null` still publishes `null`. The exception is `$this->resource` read
whole under its own `instanceof` test, whose untypable class leaves the whole ternary `unknown`.
A value holding `unknown` one level down is left out the same way where a fully typed value covers it, at a method's or
a page's returns, a method read as a value and a closure's returns: `{ k: unknown } | { k: number }` publishes
`{ k: number }`, warning of the value whose `k` could not be typed. Only a value the typed one admits whole, `unknown`
read as `never`, is covered, so one the typed value would narrow elsewhere stays as it is:
`{ a: number; k: unknown } | { k: number }` would lose `a`, `{ k: unknown } | { k: number; z: string }` a row without
`z`, `{ a: string; k: unknown } | { a: number; k: number }` its `string`, `{ m?: { b: string; k: unknown } }` beside a
required `m` a row without it, and `unknown[] | never[]` every element. A leaf holding only `null` and empty lists, at
any depth, covers nothing either, so `{ k: unknown } | { k: null }` and `{ a: unknown } | { a: { k: null } }` stay as
they are, and so does a value another kept value admits whole, or one beside two classes that print one name, such as
the app's and the CRM's `User`. A key the value makes optional holding `unknown` alone is the one exception:
`{ id: number; raw?: unknown }` beside `{ id: number; raw: number }` publishes `raw` required, though a row without it
is sent, and the warning names the value left out.
Under a declaration that types the value, a local's `@var`, a closure's `@return` or a key the method's `@return` types,
written in the method or landed there by a spread helper or a helper returned whole, nothing is left out, and the
declaration fills the `unknown`; a split literal under such a declaration publishes the flat row the declaration fills.
Type the arm with a return type, a `@return` docblock or `#[TsCasts]`, and it comes back; a cast on the key types it but
leaves the warning. A local's inline `@var` replaces a whole `null` the drop left, a whole `never[]` where the tag
lists, and a literal's member its own item's drop left where the tag's member admits it; a member a nested literal, a
helper or another local left stays as it is.

A `@return` that types the key, on `toArray()` or a spread helper, types the arm where it stands, beside every arm the
body proves is sent: `DeclaredGapsResource`'s `score`, which holds `null`, a length or an untypable value, publishes
`number | null | string` under `int|string|null`. A drop that warned no longer does: `count` in the same resource's
`summary`, `null` or an untypable value, publishes `number | null` under `int|null` with no warning. Only what the
docblock leaves untyped, such as a `mixed` member or a key it does not name, is left out and warned of as above, and so
is an arm in a list whose docblock is a tuple: `['ok', $counts[0] ?? 'z']` publishes `string[]` under
`array{string, int}`. A `+` or `+=` default is left out and warned of even under such a `@return`:
`if ($c) { $d['k'] = 5; }` then `$d += ['k' => cache('k')];` publishes `k: number` under `@return array{k: int|string}`,
while Inertia's `$props + […]` publishes that key `unknown` (#162).

The exception is a key that a spread of a local or of a ternary writes into the literal `toArray()` returns, or into
the one a spread helper returns under its own `@return` where `toArray()` has none: such a literal writes its keys out
of the [gap mode](./components/ast-engine.md#visible-gaps). Under `@return array{k: string|list<int>}`,
`return ['k' => 'x', ...$maybe];`, where `$maybe` may be `['k' => cache('k')]`, publishes `k: string` with no warning,
and so does a spread of `$c ? ['k' => 'a'] : ['k' => cache('k')]`. The same literal assigned to a local before the
return, returned by a spread helper under `toArray()`'s `@return`, or built as each row of a list the docblock types
publishes `k` as `string | number[]`.

A spread helper's or a merge call's join drops a branch whose `@return array{…}` fill names a class whose name another
branch spells outside a literal, such as `k: Person|User` beside `'k' => $this->user`, or
`k: array{a: Person, p: Post}|User` beside `'k' => $this->post`: no join can say which class each of those tokens is, so
the key publishes the other branch's type alone, as it did before the fill, and the fill's arms, the documented
override's among them, are left out. A spread helper's join warns of it, naming the key and the return it left out; a
merge call's prints nothing, and so does a `+` or `+=` whose default is such a fill over a key the left may lack (#162).
In a spread helper, a `@return` that types the key, the helper's own or `toArray()`'s, types the dropped branch in place
instead. A join that keeps such a fill, beside branches sending two same-named models or enums of other names, such as
the app's and the CRM's `User`, keeps one arm for that pair.

### An outer declaration keeps some `null`s only a declaration produced

An inline `@var`, a `toArray()` `@return` key or a closure's `@return` that leaves `null` out replaces a `null` only a
declaration produced, and keeps every `null` the body proves. Three more stay:

- An accessor's `null`, which counts as its body's whatever the body read: `/** @var string $e */ $e = $post->excerpt;`
  over a getter returning `?string` publishes `string | null`.
- A `null` nested in a shape that a helper's `@return`, an inner `@var` or a closure's `@return` spells: over a helper
  documented `@return array{a: string|null}`, `/** @var array{a: string} $x */ $x = $this->meta();` publishes
  `{ a: string | null }`. A top-level one is replaced: over `@return string|null`, `@var string` publishes `string`.
- A `null` beside two classes that print one name, such as the app's and the CRM's `User`:
  `/** @var User|CrmUser $u */ $u = $c ? $w->manager : $w->primaryContact;` over two nullable relations publishes both
  classes beside `| null`.

Drop the `null` with `??` or a type that admits none, and the declaration's type stands.

### A list literal holding an element no rule types publishes `unknown[]`

`[$this->id, json_decode('{}')]` publishes `unknown[]`, not `number[]`. A list element is in every response, so unlike a
union arm it is never left out ([AST engine § Dropped union arms](./components/ast-engine.md#dropped-union-arms)). Type
the element with a return type or a `@return` docblock, or the key with `#[TsCasts]`, and the list takes its type.

### A method whose declaration and body type nothing publishes `unknown`, even when a model or wrapped class declares a typed namesake

`'label' => $this->label()` publishes `unknown` when the resource's own `label(): mixed` returns a value no rule types,
though the backing model declares `label(): string`. PHP runs the resource's method, so the model's type is only right
when the two bodies agree. The same holds for a class other than a model that `$resource` is declared to hold, by an
`@var` on `public $resource` or a tag such as `@extends JsonResource<PostStats>`: the model never answers for it, and a
method that class lacks publishes `unknown`, since Laravel throws. Give the method a return type or a `@return`
docblock, and the call takes it.

### A resource macro typed only by its body publishes `unknown` when its value depends on its arguments

A macro's body is read without what the call passes, so `$this->format($x)` on an untyped macro closure publishes
`unknown`. A closure declared outside a class method, such as in `bootstrap/app.php`, gets no body read, and a macro
registered after the application boots, or by a deferred provider, is not seen at all. Give the closure a return type. A
`@return` docblock works only on a closure declared inside a class, such as in a service provider's `boot()`, because
its short class names resolve against that class's file.

### `config()` on an absent key with no default types as null

`config('unset.key')` with no default publishes `null`, the value on the machine that ran the publish. A `config('key')`
or `config()->get('key')` read follows that machine's configuration, so a `.env` that differs from production changes
the type. The package runs inside the booted app, where the live value is the only answer
([`KnownFunctionCallHandler`](../src/Ast/Handlers/Calls/KnownFunctionCallHandler.php)). Only an absent key types from
its default. A key set to `null`, such as an `env()` value unset on that machine, types as `null` whatever the default.
A typed accessor such as `config()->string('key')` types from its declared return instead.

### A conditional helper's default passed before more arguments can be sent unevaluated

Past three arguments, Laravel 12.69+ and 13's `when()` and `whenAppended()` return their default as written, and
`mergeWhen()` returns it unmerged. So `when($c, 1, fn () => 'x', ...$extra)` with a non-empty `$extra`, or a fourth
argument, sends the closure as `{}`, and `mergeWhen($c, [...], ['k' => 1], 'extra')` sends the default under a key `0`,
while the type publishes what the default gives, optional because Laravel 12.0 sends a `MissingValue` there
([`ConditionalMethodHandler`](../src/Ast/Handlers/Resources/ConditionalMethodHandler.php)). Pass no argument past the
default.

An unpack that fills a helper's arguments is read as no argument, a shape the
[plausible-input bar](../.claude/rules/plausible-inputs.md) leaves out. So `when($c, 1, ...$extra)` with
`$extra = ['off']` publishes no arm for the `'off'` PHP sends, and `whenHas('name', ...$rest, default: 'x')` publishes
the default's type where Laravel sends `null` or the unpacked value. On Laravel 12.0 to 12.68, a fourth argument after a
nested default, as in `when($c, 1, $c ? 'on' : 'off', 'extra')`, publishes the key required where Laravel omits it.

### On Laravel 12, `#[Collects]` cannot be resolved, so use the `$collects` property

On Laravel 12 the `#[Collects]` class does not exist, so a `ResourceCollection` that names its resource only that way
publishes an empty interface instead of `PostResource[]`. An empty interface accepts any value except `null` and
`undefined`, so it looks specific and checks almost nothing. Laravel's own `collects()` cannot read the attribute on
12 either, and the package mirrors the framework rather than guessing. Set `public $collects = PostResource::class;`,
which works on both versions. The `FooCollection` to `FooResource` convention also works while the run publishes
`FooResource` and no class `Foo` sits beside the collection, since Laravel takes `Foo` first
([`ResourceCollections`](../src/Ast/Resources/ResourceCollections.php)), and
[Laravel version guards](./laravel-version-guards.md) records the version floor.

### A collection that collects through an overridden `collects()` or a `$collects` set in its constructor publishes an empty interface

Laravel reads the API resource a collection collects from its `collects()` method at runtime. The package reads the
`#[Collects]` attribute, the `$collects` property's declared default and the naming convention, so a collection whose
own `collects()` returns `PostResource::class`, or whose constructor assigns `$this->collects`, publishes an empty
interface, or what its name or parent implies, though Laravel sends `{ data: PostResource[] }`. Declare
`public $collects = PostResource::class;` instead.

### A method on a collection the body builds can keep the analyzed class's element where Laravel maps the items

A method called on a collection the body builds, as in `new self($this->resource)->summary()`, publishes its items as
the API resource the built class collects, or as the analyzed class's element where that already is one, since Laravel
passes such items through
([built payloads](./components/resource-ast-analyzer.md#a-method-called-on-a-new-resource-types-its-payload)).
Two builds keep the analyzed class's element, though Laravel maps the items into the built class's own pick:

- raw items, as in `new self(collect([1]))`, where the analyzed class collects a subclass of that pick;
- a built class whose pick is a naming-convention guess the run does not publish.

Type the key with `#[TsCasts]`.

### A non-promoted property a constructor always assigns still renders optional

A public property that has no default and is not promoted publishes `?:` even when every constructor assigns it, such
as `DeclaredPropsEvent::$label`. `AstEngine::analyzePublicProperties()` and
`LaravelTsPublish::publicPropertyShapeType()` read the declaration, never the constructor body, and a non-promoted
`readonly` property cannot have a default. Promote the property or give it a default. A fix that reads constructor
bodies moves `DeferredAssignmentDto::$assignedLater`, which `NestedOptionalKeyDto` uses for a nested `?:`.

### A returned variable is read flat: an early return sees later writes, and some writes are not followed

A method that builds an array in a variable and returns it publishes the keys its writes set
(`ReadsReturnedVariables::resolveVariableReturnAnalysis()`), in one pass over the whole body:

- An early `return $data;` publishes the keys written after it too, required when that write always runs.
- The branches of an `if` chain and a loop's body join, so a key holds each branch's value, optional where a branch, or
  a loop that never runs, leaves it unset. A branch that ends in a `throw` or another `return` stays out, but not one
  that ends in `abort()`, and a `continue` or `break` is not followed: after
  `foreach (…) { if (…) { $d['a'] = 1; continue; } $d['a'] = 'x'; }`, `a?: string` publishes, though Laravel can send
  `1`. A `switch` case, a `try` body and a `catch` are read in sequence instead: a key first set there is optional, and
  a key re-set there publishes only its last write's type. A write in a `match` arm is not read at all where the local
  is returned or given a key: `$l = ['a' => 1]; match (true) { $c => $l = ['a' => 'x'], default => null }; return $l;`
  publishes `a: number`, and a key first set there publishes nowhere. A compound write or an increment there, or past an
  early `return $data;`, publishes the operator's result beside the value held before it.
- A `??=` or `+=` of a key held optionally by the shape a docblock declares for a parameter or for the argument passed
  to it, by an argument that may hold a `merge()`, or by the array another key holds, keeps the key's type, as over a
  `when()` value, though the key may be unset there and the default sent: with `@param array{k?: int} $d`,
  `$d['k'] ??= 'x';` publishes `k?: number`, and so does `$d['in']['k'] ??= 'x';` where `$d['in']` took a local whose
  `k` a branch set. Where the branch writes `$d['in']['k'] = 5;` in place, no `k` publishes.
- A `+=` in a helper may publish one side's types alone where its argument is a ternary or a `match`, spreads one, or
  was built by an `if`/`else`: with `$d = $c ? ['a' => 1] : ['b' => 's'];`, a helper that runs
  `$x += ['a' => 'def', 'b' => 2];` publishes `a: string; b: number` for `$d`, and `a?: number; b?: string` for
  `[...$d]`. Write the `+=` where `$d` is built, or spread `$d` over the defaults there,
  `['a' => 'def', 'b' => 2, ...$d]`, and both types publish.
- A `??=` of a key the walk proves the variable lacks publishes its default only where every later write, spread,
  `merge()`, join, helper call and closure on its way keeps the variable's keys. Elsewhere it reads as before: past a
  render's or stored response's `with()`, a closure capturing the variable after a write, or a write no scan records, as
  through `$o = $this; $o->fill($d);` (#161).
- A key a helper fills by `??=`, where the helper is read as a value beside a ternary's array that reads another such
  helper: `['columns' => $c ? ['a' => $this->table('a')] : null, 'sorting' => $this->sorting()]`, both declared
  `array<string, mixed>`, publishes `sorting` with `[key: string]: unknown` in place of the key `sorting()` fills. Write
  that key in the helper's literal, and it publishes (#161).
- A value that reads a key of the variable, as `$d['k'] = $d['k'] ?? $this->fallback();` does, reads it as the walk
  holds it only where nothing else in the value leaves out an arm, a helper's dropped return or a closure's covered one
  aside. Where a ternary in `fallback()` leaves one out, `$d['k']` is left out and warned of too, so `k: string`
  publishes though a branch set `k` to `5` (#161).
- A local given a key and then spread into itself as its last write: after `$m = ['a' => 1]; $m['w'] = 's';`,
  `$m = [...$m, 'n' => 1];` makes `'v' => $m` publish `v: { n: number }` and `...$m` add `n` alone, and nothing warns
  of it. In a call or beside a `+`, `$m = array_merge([...$m, 'n' => 1], ['o' => 2]);`, a returned `$m` publishes `n`
  and `o` alone too, given a key or not. A `??=` of a new key past such a spread leaves that key out; `'v' => $m` then
  publishes `v: unknown`, and `...$m` adds no key. Write `$m['n'] = 1; $m['o'] = 2;`, and every key publishes.
- A variable the walk does not read completely is skipped, as any other non-literal return is: one whose base is
  `$this->resource->toArray()`, a helper or a parent `toArray()` that returns something the walk cannot read, or a
  literal with a `$this->`, `self::` or `static::` helper spread the analyzer declines, and one with a write the walk
  does not read, such as `$data[] = …`, a key no literal or literal local names, a nested key, `sort($data)` or any
  other by-reference call, or a `??=` to a key it does not hold but cannot prove absent. When no branch read completely
  has a key and every `return` is a literal or a variable, none inside a `try`, a `switch` or a bare block, it publishes
  the writes the walk reads instead, beside `[key: string]: unknown` for a helper read as a value whose base or key
  write the walk could not read; with a `return` of another kind, the first `return` is read. A skipped variable adds,
  optional, each key no read branch sets, but a key a read branch sets keeps its type and presence though the skipped
  `return` may not send it. A merge closure that returns only a variable merges what the walk reads too, each key a
  removal such as `array_filter()` may take optional, but nothing where an `unset()` the walk cannot name may remove a
  key. One with several returns reads a variable the walk reads only partly where each `return` sends it, so a key
  written past an earlier one, or one a removal may take, publishes optional, and a typed store under a key no literal
  names widens each key the call reads so. It merges none of those keys past a write that may replace, add or retype a
  key it names, as `sort()`, a by-reference call or an untyped store may; where a `return` of the call, on either side,
  is read not at all or sits inside a `try` or `switch`; or past an earlier item that may send a key it does not name
  with a value no typed store types, as such a merge, a key the analysis cannot name or a spread it cannot read may,
  since Laravel sends those keys over them; a class constant it reads names its key as a literal does. Past a merge only
  typed stores or appends leave open, each key a later merge sends, however it is read, is widened by the stored types,
  and each int-named one by the appended types too. A later merge open so keeps the earlier ones' reads, each key an
  earlier merge may leave out widened by what it may send there, an int-named key by what it appends, however that
  merge is read. Where an append's type is unknown, as `array_push()` of a value no read types, a later merge's read per
  return leaves out its int-named keys and an earlier one's read per return naming one does not stand; a lone variable
  or a literal naming one keeps the type it reads, though PHP may send the appended value there. Either widening may
  widen a key a merged literal spells, such as `b: string` to `b: string | number`, as PHP can send that value there. A
  later merge not read completely and open to more than that makes the resource read every merge closure with no reads
  per return, so a variable one reads only in part beside other returns merges none of its keys.
- A write the walk does not read leaves the keys as the walk read them: a key write inside an expression, as `$d['m'] =
  $d['k'] = 5;` or `$c && ($d['k'] = 5);`, a reference to the variable, as `$r = &$d`, `[&$d]` or a callee that keeps
  one, a by-reference call such as `sort()` or `array_walk()`, an operator with no rule for the key's type, as `+=` of
  an array onto a list, and an item no literal key names, in a literal written whole or in the array a parameter is
  passed. Each keeps the reading it had, and the run warns of none of them; a hint for such writes is tracked on #162.
  The whole-body walk reads a compound write or an increment of a key it holds: `.=` gives a string, arithmetic a
  number, `++` of `null` a number, and `++` or `--` of a string a number or a string. A string literal is read as it
  prints, so `--` of an enum value holding an escape, such as `"\t1"`, keeps the literal where PHP sends `0`. A write
  no scan sees, through a callee the engine cannot name, `extract()`, `eval`, `include` or a variable variable, leaves
  the keys as the walk read them too.
- A returned local rewritten from itself by `array_merge()` or `+`, in an `if` or not, publishes the old type of a key
  the write replaces and misses the keys it adds: `$d = array_merge($d, ['a' => 's', 'b' => 1]);` keeps `a: number` and
  publishes no `b`. `$d = [...$d, 'a' => 's', 'b' => 1];` publishes both.
- A returned local rewritten whole by an array the walk cannot join, such as a ternary with a helper that returns an
  integer key or a `merge()`, publishes the keys the rewrite dropped: after `$m = ['b' => 1, 'id' => 2];`, `$m = $c ?
  ['id' => 3] : $this->row();` still publishes `b: number`.

An `Inertia::render()` props local is read by the same walk, from its writes before the render call, unless every
write the render call sees assigns it a literal whole. It publishes no props where the walk declines, where a `+=`, a
`try`, a `switch` or a loop with a `continue` or `break` writes it first, where a value written to it reads a key of it
the engine cannot type, or where a callback holds the render call. Where an action renders one page from two calls and
one call's props cannot be read, as a `+` with a helper's call on its right, the page publishes the other call's keys
alone, each optional: `count?: number`, where the call left out sends `'many'`. Spread the helper,
`[...$this->shared(), 'count' => 'many']`, and both read.

A local read inside the block that writes it, as `if (…) { $m['k'] = …; return ['row' => $m]; }`, reads the writes
on its path into that block. It keeps the reading it had where a condition, loop head or case evaluated first may write
the local, where a loop body or case reaches the read with no whole write of its own, or a `catch`, `finally` or bare
block holds it. In a block that always exits, past a write the walk cannot read, such as a key written from another
local holding a key of it, a compound write or an increment (`.=`, `++`, `--`) of a key, a value read of the local, or
of a local written from it, keeps the value from before the block, without that write, while a copy or a key written
there from any value naming the local, directly or through another local written or built from it, reads `unknown` or
holds that value as `unknown`, or as the declared type of a helper it passes through.

Where that walk holds a value the engine cannot type, the read keeps the reading it had too, `unknown` or no keys,
except as a returned literal's keyed value no other return of its body names, a whole `return` whose keys and types
match the whole-body walk's, or a render's props whose untyped values are whole keys, unless the page's other renders
type such a key only as a placeholder such as `null`, `[]` or an object of them, or name a dotted key over or under it.
A block render that itself holds an untyped key counts as sending nothing to the page's other block renders, so a key
it sends as such a placeholder can still publish `unknown`. Where such a block write is set aside, a `+` render
publishes the value the key had before the block, such as `x: null`, as a render of the local on its own does, or the
right side's default for it. A spread or a copy of the local leaves out the keys the block writes, and a key the other
renders send only as such a placeholder keeps that type. A key a block that always exits fills from a helper takes the
helper's own reading, so where the helper builds a key from one its own such block rewrites, it can carry the value
from before that block:
`$m['n'] = $this->inner()` publishes `n: { a: number }` where `inner()` sets `a` to `true` and builds `$n['b']` from
it, and a copy of `$m` does the same though no `n` was published before. Tracked on #161.

The first two are judged within the body that holds the read, so a caller's join can still lay that value beside a
typed one: a helper returning `['row' => $m]` from such a block, spread beside a caller's return of `'row' => ['k' =>
1, 'z' => 2]`, publishes `row: { a: number; k: unknown } | { k: number; z: number }`, as the same local built before
the block does, and warns of nothing. Carrying the arm's origin into that join is tracked on #162.

Return a literal on each path, or state the keys in `#[TsCasts]`.

A helper that returns a parameter it writes keys into joins its writes onto the keys of the array it is passed, or of a
declared `array{…}`. It publishes only the keys it writes, beside `[key: string]: unknown` where it is read as a value
and alone where its result is the method's own return, when the argument is not one object literal (a `Record`, a list,
a `{…} | null`, or an array `json_decode()` returns) or names a model no generated file exports. An assignment inside
another expression, a top-level `unset()`, destructuring, `foreach` target or by-reference call of the parameter leaves
only the helper's own writes,
and so does a rewrite of its values in place, `array_walk()`, a by-reference `foreach` or `Arr::set()`, inside a block
too; a `??=`, a key-keeping sort such as `ksort()`, `array_push()` and `array_unshift()` keep the argument's keys.
Inside a block, such a write, or an `=` of a value the walk cannot read, makes each key held before it optional, a
local's too, and, but for an `unset()`, publishes the shape open, unless it keeps every key, as those calls, a local's
rewrite in place and an `=` of `array_merge()` or `array_replace()`, either recursive, or `Arr::add()` taking the array
first, or of a `+` it leads, do. A local rewritten in place keeps its earlier value types, though `array_walk()` may
turn a number into a string. Declare `@return array{…}` on the helper to publish the exact shape.

A local rewritten through a by-reference parameter of a method on a receiver the package cannot name, such as
`$validator->normalize($data)`, or through `extract()`, keeps its earlier type. Such a write also leaves a non-null
proof made before it standing, so after `if ($y === null) { return []; } $cleaner->clear($y);` a read of `$y` drops
the `null` the call can write.

### A spread whose helper the engine cannot read whole can mistype the keys it writes

`['o' => 1, ...$this->opaque()]` publishes `o: number` even when `opaque()` can return `['o' => 'x']`. A `$this->`,
`self::`, `static::` or `parent::` spread whose helper the engine cannot read adds no key, so the keys before it keep
their own types, and a top-level `parent::` one warns of nothing its helper leaves out: `[...parent::row(), 'b' => 1]`
publishes `{ b: number }` with no warning. One read by its first return alone adds that return's keys over them, though
a later return may send others.
So can the spread of a collection, a ternary or a property's `toArray()` inside a merged array, or of a resource inside
a helper read for a nested value, which the package leaves unread: the keys written before it keep their own types.

### A ternary, `match` or `array_merge()` of arrays is joined only where every arm is read in full

`return $c ? ['by' => $this->author] : ['id' => 1];` ending `toArray()`, its only `return`, publishes
`{ by?: …; id?: number }`, where every arm is a literal of named, typed keys, one always sent. So does a `match` or
`array_merge()` of such literals. A literal returned so joins what it spreads, at its top or as a key's whole value
(`'n' => [...$x]`): a helper whose body is one `return` of such a ternary or `match`, or a local holding one of scalars,
built outside any block and given another scalar key (`$d['q'] = 1;`). A local that the branches of an `if` or a loop
write often joins too, so check the type it publishes.

Under `toArray()`'s `@return`, a joined local given a key keeps what its body reads, as one an `if`/`else` writes does,
and so does a helper's joined ternary, `match` or `array_merge()` spread under a key, even if its `@return` is exact.
Declared `array{order: array{by: string, n: int}}`, `$order = $c ? ['by' => $this->author->name] : ['by' => 'x'];` then
`$order['n'] = 1;` publishes `by: string | null` where `name` is nullable, and a key declared as always sent publishes
optional where an arm leaves it out for an `if` to write. Build the whole array in a helper with that `@return`, read as
`'order' => $this->order()`, and it publishes as declared.

A ternary or `match` not joined publishes none of its arms' keys returned. A local holding it, once given a key, reads
`unknown` as a value and adds no key as a spread. It can also keep the method's other arrays from joining. The common
cases follow, not all; `$d` holds a ternary that would join:

- An `EnumResource`, a `Record`, a value object or a list of objects in the local:
  `$d['k'] = EnumResource::make($this->status); return $d;` publishes `k` alone.
- A key whose value the package cannot type, an append, or a key that a `switch` or a `try` writes with unlike types:
  `$d['q'] = $request->input('q'); return $d;` publishes `q: unknown` alone, `'v' => $d` publishes `v: unknown`, and
  `$d['rows'][] = 1; return $d;` publishes no key. Write the key in a literal past the spread,
  `[...$d, 'q' => $request->input('q')]`, and `$d` joins.
- A local that may stay empty, as one with a `[]` arm that only an `if` gives a key:
  `$d = $c ? ['a' => 1] : []; if ($x) { $d['n'] = 1; } return $d;` publishes `n?: number` alone, and `'v' => $d`
  publishes `v: unknown`. Start from `$d = [];` and write `a` in an `if`, or spread `$d` beside a key always sent,
  `['id' => 1, ...$d]`, and every key publishes.
- A local a write spreads into itself, `$d = [...$d, 'n' => 1];`. Written in an `if` and returned, it publishes
  `n?: number` alone; given a key after it, `'v' => $d` publishes `v: unknown`; and as an Inertia page's whole props it
  publishes none, or, in an `if` that holds the render call, at most the keys held before it. Write the key,
  `$d['n'] = 1;`, and `$d` joins.
- One of those beside `$d`, once given a key, in a returned local:
  `$r = ['status' => EnumResource::make($this->status), 'n' => [...$d]]; return $r;` publishes
  `n: Record<string, unknown>`. Return the literal itself and `$d` joins.
- `$d` once given a key, spread in a literal that a closure returns, a list holds or a ternary's arm is:
  `'rows' => $items->map(fn ($i): array => ['id' => $i->id, ...$d])` publishes `rows: { id: number }[]`, and a key
  before the spread keeps its own type. Write the key in that literal, `['id' => $i->id, ...$d, 'q' => 1]`, and `$d`
  joins. A helper that returns the ternary, spread there, reads the same: return each literal from its own `if` branch.
- A statement that writes `$d`, once given a key, under another local's key: `$r['n'] = $d;` publishes `n: unknown`,
  and `$r['n'] = [...$d];` the same `n` as above. Write it in the literal, `$r = ['n' => $d];`, and `$d` joins.
- An early `return [];` in `toArray()`, with `$d` once given a key: `if ($x) { return []; } return ['id' => 1, ...$d];`
  publishes `id` alone. Spread `$d` under a key, `'n' => [...$d]`, and it joins.
- A property's array, a ternary, or one in a local given no key, spread beside `$d` once given a key:
  `return [...$this->resource->labels, 'n' => [...$d]];` publishes the same `n`.
- An arm that is a `self::` or `static::` helper, or has an int key or a `merge()`.
- An arm that is a local given a key after its first write, a `+`, a call such as `array_filter()` or a literal that
  holds a spread: `$r = ['a' => 1]; $r['z'] = 's'; return $c ? $r : ['b' => 1];` publishes no key. Spread the ternary,
  `return [...($c ? $r : ['b' => 1])];`, and every key publishes.
- A local that only the cases of a `switch` write, one a `default`: `[...$b]` adds no key, and `'v' => $b` publishes
  `v: unknown`. Assign it from a `match`, or give it a first value before the `switch`, and it joins.
- An `array_merge()` that takes a ternary or a `match`, spread in place, held by a local given no key, or read as a
  value: `['id' => 0, ...array_merge(['z' => 1], $c ? ['by' => 's'] : [])]` publishes `id` alone, and a `by` before the
  spread keeps its own type. Return the call from a helper and spread that, `...$this->row()`, and its keys publish.
- A helper that returns a `+`, an `array_merge()` of literals alone, or one that takes a `parent::` call, where it is
  spread, returned whole, or held by a local that is then given a key: `['id' => 0, ...$this->row()]`, where `row()`
  returns `array_merge(['a' => 1], ['b' => 's'])`, publishes `id` alone. Return one literal, such as
  `['a' => 1, 'b' => 's']` or `[...parent::row(), 'b' => 's']`, and its keys publish. A `self::` or `static::` helper
  returned whole, or held by a local, publishes none of its keys, whatever it returns: spread it, `[...self::row()]`.
  Under a key of its own, `'row' => self::row()`, the keys of each of these publish.
- An `array_merge()` that takes a local given a key after its first write, and in a resource a `+` too:
  `$r = ['a' => 1]; $r['b'] = 's'; return array_merge($r, ['k' => 1]);` publishes no key. Return `[...$r, 'k' => 1]`,
  and every key publishes. An `array_merge()` of a local that holds a model resource's `parent::toArray($request)`
  publishes none either: write the key, `$data['k'] = 1;`, or pass the call itself.
- An Inertia page's props rewritten from themselves by an `array_merge()`, a `+`, a `+=` or a spread, or passed to an
  `array_merge()` or a `+` in the render call. The page may publish none of its props, or only the ones held before the
  rewrite, and a page rendered after an `if` that rewrites them may lose them too. No warning names it, so check the
  page's type. One spread in the render call, `[...$props, 'k' => 1]`, reads most props, but not those that `compact()`
  set; in place of a `+`, whose left side wins, spread the right side first. A literal there that names each key,
  `['user' => $user, 'k' => 1]`, publishes every key.
- A closure that returns `$d` once given a key, such as a lazy prop: `'n' => fn () => $d` publishes `n: unknown`. Give
  the key `$d` itself.
- A ternary from a helper with no return type that can end without a value, which counts one ending in an `if`/`else`.
  Declare it `: array`.
- A helper read as a value: `'row' => $this->card()`, where `card()` returns `['id' => 1, ...$d]` with `$d` given a
  key, publishes `row: { id: number }`. Spread it, `'row' => [...$this->card()]`, and `$d` joins.

A ternary read as a value, as `'row' => $this->h()`, keeps the union of its arms, `{ a: number } | { b: string }`, on
purpose: that says more than one object of optional keys.

Instead, return each literal from its own branch of an `if`, in a helper of its own, spread under the key:
`'n' => [...$this->row()]`. That joins beside every case above.

A page's props join `$d`, once given a key, only where the action returns the render call itself, at its top or in an
`if` or a loop. Chained, as `Inertia::render(…)->withViewData(…)`, held in a variable, in an arm of a ternary or a
`match`, or inside a `try` or a `switch`, it reads `$d` as one not joined: spread it with the key,
`[...$d, 'sort' => 'x']`, and it joins.

Only an API resource and an Inertia page's props join. An event's `broadcastWith()` and the middleware's `share()` read
each such array as one not joined. A render call joins a ternary of literals it is given. Where an arm is a helper's
call, as in `$c ? $this->member() : ['guest' => true]`, it publishes the literal's keys alone, as if always sent: spread
the ternary in the props literal, `[...($c ? $this->member() : ['guest' => true]), 'id' => 1]`, and it joins. Given a
`match`, an `array_merge()` that takes the ternary, or a call of the controller's own helper, even one that returns a
single literal, a render call publishes no prop: spread the helper, `[...$this->props(), 'id' => 1]`, or hold a
`$this->` call in a local first, and it reads as this section says. A prop given to a render's `with()` publishes
nowhere, whatever its form: write it in the props literal.

### A key an array writes twice follows PHP and `filter()`, except where the write is out of the literal's sight

A literal's keys publish what PHP and Laravel send when the literal writes one key twice: a later write wins, one that
may not land joins the earlier value, a `when()` value replaces it, and a `merge()` beats the keys after it. These
writes stay outside that reading:

- A `merge()` or `mergeWhen()` inside a helper's or a local's array lifts within that array, while Laravel lifts it
  where the array is spread. `['k' => 1, ...$this->withMerge()]` publishes the helper's merged `k`, though only `1` is
  sent; `[...$this->withMerge(), 'k' => 1]` publishes `k: number`, though Laravel sends the merged value wherever the
  merge runs.
- Where a `??=` fills the merged array of such a spread and the literal already holds one of its keys, the spread
  publishes none of the merged keys, and a key a `??=` fills beside it publishes open:
  `['r' => ['a' => true, ...$this->row()], 'f' => $this->filled()]`, where `row()` returns
  `['n' => 1, $this->merge($this->extras())]` and `extras()` holds `a` and fills `y`, publishes `r` without `y`, and `f`
  with `[key: string]: unknown` in place of the key it fills. With a `return [];` guard in `extras()`, only `r` loses.
- A `merge()` that a spread helper's array appends (`$d[] = $this->merge(…);`) or holds at a numeric key publishes none
  of its keys. The numeric key can publish, though it is never sent.
- An empty or list `merge()` renames the string keys after it to numbers, which publish under their names, and lets a
  later merge's keys replace the keys before it: `['v' => 'k', $this->merge([]), $this->merge(['v' => 1])]` sends
  `v: 1` but publishes `v: string`.
- An int key beside named ones, spelled or held by a public class constant, publishes under its number where a spread or
  a `merge()` lays it, though PHP or Laravel renumbers it: `['by' => 's', $this->merge([5 => 1])]` publishes `5: number`
  and sends `0`. In the returned array, a spread of a literal or a local that holds an int key, itself or in its
  `merge()`, publishes none of its keys: `['z' => 1, ...['n' => 1, 5 => 1]]` publishes `z: number` alone. A spread of a
  helper's array, `...$this->row()`, keeps them. A spread of an `array_merge()` that holds one publishes none of its
  keys. A private or protected constant that holds an int or a numeric string gives no key. A key constant that takes
  its value from a free one, `const KEY = FREE;`, keeps its cached key when `FREE` changes.
- An `=` of a key past a `merge()` or `mergeWhen()` a local holds publishes the type it writes, though Laravel sends the
  merged value: `$r = ['b' => 's', $this->merge(['a' => 1])]; $r['a'] = true;` publishes `a: boolean`. A `??=` there
  drops a merged `null` Laravel still sends: with `$this->merge(['a' => $c ? null : 1])`, `$r['a'] ??= 'n';` publishes
  `a: number | string`.
- An `unset()` of a key the literal spells and its `merge()` lays too publishes the spelled type, though Laravel sends
  the merged value: `$r = ['a' => 's', $this->merge(['a' => 5])]; if ($c) { unset($r['a']); }` publishes `a?: string`.
  Where the merged array is a ternary, a spread of the local does too.
- Where a local's merged array is a ternary, a `match` or a helper's that a `??=` gave a key, a statement that writes or
  removes a merged key of the local loses the merged keys, and so does one on any key where the merged array has no key
  it always sends, as past a `[]` arm, arms that share no key or a `return [];` guard. The local read as a value is
  `unknown`, its spread adds no key, save past that `unset()`, and returned whole it publishes only its other keys,
  without one a `??=` adds, where `+=` too publishes the type it writes: `$r += ['a' => true];` publishes `a: boolean`,
  as does `$r['in'] += ['a' => true];` where `$r['in']` holds the merge. A spread of the local after a key it holds too,
  or one no name spells, drops the merged keys whatever is written, and every key of it past a statement that writes or
  removes one. With no `merge()`, `$extras = $this->extras(); $row = ['b' => 's', ...$extras]; $row['q'] = 2;` loses the
  keys of an `extras()` that has a `return [];` guard and a `??=`.
- A `??=` of a missing key past a `merge()` that may be empty, such as one of a helper's array an `if` fills, fills
  nothing where the local's array, or a value it holds under a key, also has a `return [];` guard or a key a private or
  protected constant spells, as in `[self::ID => 1]`, so the local read as a value is `unknown`. A spread of a local
  with such a `??=` adds no key past either, nor, with neither, in a literal under a key: `'v' => ['id' => 1, ...$r]`
  publishes `v: { id: number }`. With neither, `['id' => 1, ...$r]` returned keeps every key. A `merge()` of `when()`
  values alone is never empty, so past it a `??=` fills in each of these.
- A `merge()` of a local given a key after its first write, as in an `if`, publishes none of its keys. A `??=` past it
  fills nothing, so the local that holds the `merge()` reads as `unknown` and its spread adds no key. Build that array
  in a helper instead.
- Past a `merge()` that may be empty, `...$this->row()`, or `+ $this->row()`, adds no key where `row()` returns a
  ternary or a `match`, and none a `??=` in it fills where it or the merged array has a `return [];` guard or such a
  constant's key, nor after the `+` with neither, as Laravel numbers those keys where the merge is empty. A local spread
  there adds no key where it takes a ternary and then a write. Where a `??=` filled it, it adds none in a literal under
  a key, or as an argument the method spreads. Under a key of its own, as `'row' => $this->row()`, each publishes.
- A `merge()` on the right of a `+` publishes its keys though a spread on the left holds a `merge()` under the same
  number, whose item PHP keeps: `['id' => 1, ...$this->row()] + [$this->merge(['z' => 1])]` publishes `z: number`.
- A write to an inner array past its `mergeWhen()`, by `=`, `??=` or `+=`, keeps the merged type alone:
  `$r = ['in' => ['b' => 's', $this->mergeWhen($c, ['a' => 1])]]; $r['in']['a'] = true;` publishes `a?: number`, though
  `true` is sent where the merge does not run.
- A value spread the walk cannot read leaves the key before it as it was: a map local given a named key, a local whose
  first write is a key, or a local that appends an item. `['k' => 1, ...$map]` after `$map['k'] = 'x'` publishes
  `k: number`.
- The keys an open value holds besides its named ones never replace an earlier key of their name.

Write the key once, or type it with `#[TsCasts]`.

### A discriminated union can pair a value with the wrong arm, past a write the package cannot see

A group declines where code in its window may change the discriminant
([Variants § What may change a discriminant](./components/variants.md#what-may-change-a-discriminant)). The package
misses these writes, so a variant can pair a value with the arm PHP sends for another value:

- a closure a property or an array element holds, such as `$this->when($c, $this->callback)`, or a closure in a local
  handed to a callee other than a resource helper, such as `array_map($reset, $ids)`;
- the model passed on through a local or a method's return value, such as `Pins::reset($post)` after
  `$post = $this->resource`, or `Pins::reset($this->model())`;
- an object built with the model and held in a property or a local, such as `$this->pins->clear()` after
  `$this->pins = new Pins($resource)` in the constructor;
- the discriminant bound by reference to a local, such as `$r = &$this->pinned; $r = false;`, in the window or in a
  method it calls, or a local discriminant bound before the window, as `$x = &$$n;`, `extract($o, EXTR_REFS)` or
  `$refs = [&$flag];` do, then written through that reference in the window;
- an accessor, a `getXAttribute()` method or an `Attribute` getter, or a relation method, that writes the discriminant
  when the window reads its attribute or relation, directly or through an Eloquent reader such as `getKey()`, which
  runs it by a name it computes;
- a model's own `__call()` that writes the discriminant, where an Eloquent reader calls a method the model lacks. On
  Laravel 12 and 13 only `getModel()` is called that way, on the path that throws `InvalidCastException`;
- a model method a resource helper calls on the model it holds, such as the `getAttributes()` that `whenHas()` reads,
  or one Eloquent's `setAttribute()` calls on a write that reaches `__set()`, such as `hasSetMutator()`,
  `setMutatedAttributeValue()`, `isDateAttribute()` or `hasCast()`, where the model overrides it with one that writes
  the discriminant;
- a `get` hook a resource adds to its own `$resource` that writes the discriminant, which runs on every read of the
  model, a resource helper's included;
- a model's own `__get()` that writes the discriminant, run by a read of a property that code outside the model's own
  methods unsets, such as `unset($post->keyField)` in a resource or a controller, and the `__set()` and set mutator a
  later write of such a property runs, unless the resource's own methods unset it;
- a class cast's `set()` that writes the discriminant, or the resource's own `__set()` that does, run by a write
  through a local or an untyped property that holds the resource, such as `$self->note = 'x'` after `$self = $this`,
  or `$this->self->note = 'x'`;
- on PHP 8.4, a `get` hook that writes the discriminant on a property the window reads, such as
  `$this->settings->count`, where the object's class adds the hook and an interface or a parent class types `settings`;
- contrived spellings, held to the [plausible-input bar](../.claude/rules/plausible-inputs.md): a namespace constant
  redefining PHP's own, such as `const EXTR_SKIP = \EXTR_OVERWRITE;` before `extract($o, EXTR_SKIP)`; a reference
  taken through a quoted variable variable, `$alias = &${'flag'}`, and written in the window; and a property hook that
  unsets a property a later read reaches through the model's own `__get()`;
- a gate or policy a `Gate` check runs, or a model's route key `route()` or `url()` reads, which the package trusts to
  only read the model it is handed, as
  [`instanceof` narrowing](#instanceof-narrowing-depends-on-the-spelling-in-four-different-ways) does.

Move that code above the first key that reads the discriminant, or below the last: the discriminant's own key and each
key whose condition tests it. Where it cannot move, `#[TsResource(discriminated: false)]` keeps a resource's top level
flat.

The other way round, a group stays flat where its window calls an Eloquent reader, such as `getKey()` or
`getRouteKey()`, on a model that overrides a method the reader runs, such as `getKeyName()`, `getRouteKeyName()`,
`getCasts()`, `getConnectionName()` or `getTable()`, with a body that does more than return a literal, a constant, a
property with no hook that the model's own code never unsets, or an array of those. That holds even for an override
that only reads, and for one a package's trait adds, such as a translatable or multi-tenancy trait's. To keep the
split, make the override return one of those, or move the reader's call above or below those keys, as above.

### A helper that returns an empty `[]` on one path publishes an object shape, though `[]` encodes as an array

A method typed from its body, such as `if ($flag) { return []; } return ['a' => 1];`, publishes
`{ a?: number } | null` under a `?array` signature and `{ a?: number }` under `array`, but `json_encode([])` writes a
JSON array, not an object. `MethodReturnTypeResolver::shapeReadsEveryReturn()` reads the empty `[]` as a branch that
omits the keys. Under `?array`, return `null` on that path instead, which publishes `{ a: number } | null`. A declared
shape whose keys can all be absent, such as `array{a?: int}` or `array<'a'|'b', int>`, publishes the same object and
has the same gap: an empty array is sent as `[]`. So does `array_filter()` of a shape, such as
`array_filter(['a' => $title])`, which publishes `{ a?: string }` though a filter that keeps no member sends `[]`. A
`| never[]` arm would make `x.a` a TypeScript error, so the shape is published alone.

### `#[TsCasts]` and the top-level spread flatten disagree by scope, in three separate ways

A top-level spread of a resource, a `$model->toArray()` or a `$collection->toArray()` flattens into the host resource
(`ResourceAstAnalyzer::analyzeSpreadArm()`). The model and collection arms honor the spread model's `#[TsCasts]`,
but three scopes do not line up:

- **The spread resource's own `#[TsCasts]`, and its backing model's, are skipped**, because
  `analyzeResourceSpreadArm()` never reaches `ResourceTransformer`, which reads both.
- **The host's `#[TsCasts]`, on the resource or its model, applies by property name**: an analyzed property records
  no origin, so `ResourceTransformer::applyOverrides()` lets a host override for `created_at` also retype a
  `created_at` flattened from another model.

Every case publishes a plausible type, so no gate moves, and each fix changes a working code path. To apply a spread
resource's override, repeat it on the host resource.

### `$request->validated('key')` declines a wildcard key, and ignores a dotted `#[TsCasts]` key

A literal or dotted key types from the bound request's `rules()`, as the request's own interface does, with three
exceptions ([`KnownMethodRuleHandler::validatedKeyRule()`](../src/Ast/Handlers/Calls/KnownMethodRuleHandler.php)):

- **A key with a `*` segment publishes `unknown`**, because `data_get()` returns a list of every match, while the rule
  under `*` types one element. A direct `data_get($target, 'a.*.b')` declines for the same reason.
- **A dotted `#[TsCasts]` key is ignored**, as it is on the request, whose
  `FormRequestTransformer::applyTsCastsOverrides()` matches only top-level fields.
- **A dotted key under an overridden parent types from the rules**: under `#[TsCasts(['options' => 'MyOptions'])]`,
  `validated('options.default')` still publishes the `string` the override replaced. The handler cannot index into a
  hand-written TypeScript type, and declining would trade the disagreement for `unknown`.

### With two user models, the signed-in user publishes `unknown` past `auth()`, `Auth` and `request()`

`auth()->user()?->name`, `Auth::user()?->email`, `request()->user()?->name`, a bare `request()->user()`, and `user()` or
`id()` on `Auth::guard()` or `auth()->guard()` take the default guard's model only while every configured guard's
provider names that one Eloquent model. A route's `auth:admin` middleware makes the admin guard the default for that
request, so where another guard names another model either user may be sent, and these stay `unknown` until a
guard-aware reader lands. `$request->user()`, the bare `auth()->user()` and `Auth::user()`, `auth()->id()` and
`Auth::id()` keep the default guard's model, so behind such a route they publish that model's type. A guard whose
provider names no Eloquent model is not counted, though it can sign in another kind of user: Sanctum's token guard (its
tokenable is any `HasApiTokens` model), a `viaRequest()` or `Auth::extend()` guard with no provider, or a `database`
provider over another table. A named guard, `auth('admin')` or `Auth::guard('admin')`, publishes `unknown`. Type the
key with `#[TsCasts]`.

### An `EnumResource` resolved to an array inside another API resource loses its numeric keys

`'priority' => EnumResource::make($this->priority)->resolve()` publishes `AsEnum<typeof Priority>`, but the outer
resource's filter walks into the array `resolve()` returns and re-indexes every value whose keys are all numeric, so a
method value the published enum holds as `{ "1": 1, "2": 2 }` arrives as `[1, 2]`. The filter never walks into a
resource object, so return `EnumResource::make(…)` itself and the keys arrive as the type says.

### A kept `collect()` of `EnumResource` wraps, or a map building one in a helper, publishes `| null` for the `[]` sent

`collect([EnumResource::make($this->role)])` kept as a `Collection`, and a kept map whose callback builds the wrap in a
helper, such as `->map(fn (User $u) => $this->roleWrap($u))`, publish `(AsEnum<typeof Role> | null)[]`, but Laravel
serializes a kept collection item by item, so a null enum's wrap arrives as `[]`. So does a wrap an event's static
helper builds, and `R::make($user)->toArray(request())` read for its value. End the chain with `->all()`, which sends
the `null` the type admits, or build the wrap inline in the callback, which publishes `| never[]`.

### In `laravel-ts-global.ts`, an `EnumResource` wrap publishes its enum's value type

The globals file has no `AsEnum` import, so `TsTypeString::rewriteAsEnumToType()` folds every `AsEnum<typeof X>` a
resource, an event or a model accessor spells into `X`'s qualified value type: a resource's own file prints
`status: AsEnum<typeof Status>`, and `laravel-ts-global.ts` prints `status: app.enums.StatusType`, though Laravel sends
the enum object (#109). Where the fold leaves two arms alike, as `AsEnum<typeof Status>[] | StatusType[]` does, the
union keeps one; `AsEnum<typeof X> | XType[]` and `AsEnum<typeof X>[] | XType` stay two arms. Import the resource's own
module where code reads a wrapped key.

### A case value beside two enums that print one alias name stays in the union

The alias of an enum a key reads absorbs that enum's case values beside it, but where the key holds two enums that print
one alias name, such as `App\Enums\Status` and `Crm\Enums\Status`, a literal stays unless both enums hold it:
`$c ? Status::Draft->value : ($d ? $this->status->value : $this->crmStatus->value)` publishes
`0 | WorkbenchStatusType | CrmStatusType`. The type admits what PHP sends, and the cost is an arm that adds nothing.

### A key holding two classes of one name can publish one union arm twice

Leaving out a redundant arm can make two arms alike, and the package keeps one copy only where each name on the key
spells one class. With the workbench's two `User` models on one key, a return writing
`'row' => ['u' => $this->author, 'v' => $this->crmAuthor, 's' => $d ? Status::Draft->value : $this->status->value]`
beside one writing `'s' => $this->status->value` publishes `{ u: WorkbenchUser; v: CrmUser; s: StatusType }` twice.
Until the imports alias the two models apart, the text cannot tell which arm names which, so both copies stay. A
resource key named after a model attribute whose type names a class or two enums keeps both copies too. `X | X` means
`X`, so `tsc` passes, and the cost is a line that looks like a bug. No workbench fixture has the shape, so the
redundant-arm gate, which fails on two arms spelled alike, does not see it.

### A hand-written `StatusType` in a cast or an extends clause fails `tsc` beside two enums of that name

A `#[TsCasts]` value or a `#[TsExtends]` clause that spells an enum's type by hand, such as
`'k' => 'StatusType | null'`, keeps its text as written. Where the file also reads two enums that print that name, such
as `App\Enums\Status` and `Crm\Enums\Status`, both imports take aliases (`WorkbenchStatusType`, `CrmStatusType`) and
nothing records which enum the hand-written token means, so the bare `StatusType` is `TS2304` in a consumer's build.
With one such enum in the file it compiles. Give one enum a distinct name with `#[TsEnum]`, or type the key with an
import-aware `#[TsCasts]` entry that names a type your own module exports.

### A pure enum's `->value` read through an API resource wrapping it publishes `string | number`

`$this->resource->value` in a resource wrapping a pure enum, such as `UnitEnumResource.value`, publishes
`string | number`. A pure enum has no `value`: PHP reads the undefined property as `null` with a warning, which
Laravel's error handler turns into an exception. Read `->name`, which publishes the enum's `…Type`.

### Two classes that publish one name in one namespace collide

A namespace's barrel re-exports every name its modules publish, so two classes there that publish one name cannot both
be exported. Where one phase writes both modules to the barrel, as for two enums or for a composed class beside any
other module, it fails with TS2308; where two other phases share the directory, the later one's barrel drops the earlier
one's modules whatever their names ([§ A class beside another phase's classes loses its barrel
export](#a-class-beside-another-phases-classes-loses-its-barrel-export)). `laravel-ts-global.ts` declares both in one
namespace: a type alias beside another declaration of the name fails with TS2300, but two interfaces merge with no error
into one type holding both classes' members, failing with TS2717 only where they type one member differently. No alias
can settle it, because both names are the published ones. Two examples:

- An enum `Role` publishes the const `Role` and the type `RoleType`, so a second enum named `RoleType` beside it
  publishes a const with the same identifier. A backed enum's `…Kind` name collides the same way.
- A composed class `Chart` publishes `ChartType`, so an enum named `ChartType` beside it collides on its const. In the
  globals file both are interfaces, so they merge silently.

An enum's own name is both its const and, since #149, a type in its module. `Runner::warnOfCollidingPublishedNames()`
names each pair in a warning after the run, over every publisher but route controllers. The token gate counts neither
TS2308 nor TS2717, and a silent merge raises nothing. Across two namespaces the barrels and globals namespaces are
separate, and a file that imports both aliases an enum's const ([Import name registry §
Consumers](./components/import-name-registry.md#consumers)). Give one class a distinct name, such as
`#[TsEnum('AccessLevel')]` on `RoleType`, which renames both its const and its type, or move it to a namespace of its
own.

### An enum named like a global type the app spells without an import hides that type

Since #149 an enum's module exports a type under its const's name, so a file importing the const also binds that name as
a type. Const imports step aside for the global types the package writes bare (`Record`, `Pick`, `Omit`, `Partial`,
`NonNullable`, `Date`, `File`), but not for one the app spells without an import in a `custom_ts_mappings` entry, `#[TsCasts]`, a docblock shape,
`#[TsType]` or `#[TsExtends]`, such as `Blob`: an enum of that name types the property as the enum's values with no error, and neither gate sees it.
Give the enum another name with `#[TsEnum]`, or import the type where it is spelled.

### An overridden enum's case can publish the enum's own type

A case of an enum with an override keeps the enum's import channel beside the override's import, and two reads still
take the channel's name:

- An override spelled like the enum's own type, such as `#[TsType(['type' => 'HueType', 'import' => '@acme/dto'])]` on
  enum `Hue`, publishes a case read directly in an API resource as the enum's own `HueType`, imported from the enum's
  module under an alias, and drops the override's import. Through an untyped helper's array it publishes the override,
  so one file can spell both. Name the override something else, such as `HueDto`.
- An array, a constant's or a literal, holding an overridden enum's case before a case of a same-named plain enum, such
  as `[Tone::Bright, Other\Tone::A]` or `['a' => Tone::Bright, 'b' => Other\Tone::A]`, publishes the plain element as
  the overridden enum's own `ToneType`, imported from that enum's module. The type compiles but names the wrong enum.
  List the plain enum's cases first, or give it a distinct `#[TsEnum]` name.

### Two reads of a column cast to an overridden enum miss its `AsEnum<typeof X>`

An `EnumResource` keeps an overridden enum's own names, but two reads of a column cast to such an enum, here `Tone` with
the override `ToneDto`, do not:

- `EnumResource::collection($this->tones)` over an `AsEnumCollection::of(Tone::class)` cast publishes `unknown`, where
  a plain enum's publishes `AsEnum<typeof Status>[]`. Type the key with an import-aware `#[TsCasts]` of
  `ToneResource[]`, where your own module exports `type ToneResource = AsEnum<typeof Tone>`.
- A model's `{Model}Resource` interface types the column as the override, `ToneDto` or `ToneDto[]`, where it types a
  plain enum's as `AsEnum<typeof Status>`. Read the column through an API resource's `EnumResource::make($this->tone)`,
  which publishes `AsEnum<typeof Tone>`.

### An empty `[]` under an imported type alias still ships as `[]`

Model metadata writes an empty array as `{}` where the property's type is object-like, but `TsTypeShape::isObjectLike()`
knows only `{...}` and `Record<`, so a `#[TsCasts]` type naming an imported alias keeps `[]`, and an alias of a map
fails `tsc` with TS2322. The tests that render `EmptyValuesModelMetadataProvider`'s `opaque` key set `output_to_files`
to false, so the token gate never compiles it. Resolving the alias would put module resolution inside a transformer
that reads strings, and guessing that an unknown name is object-like would spell `{}` for an alias of `string[]`.
Return `(object) []` from the provider instead.

### A body-inferred metadata enum that enum publishing excludes imports a file that is never written

`ModelMetadataAnalyzer::composeTypes()` imports an enum a provider body returns, under an import-less cast or not, from
the path its namespace implies, without checking `enums.excluded`, `#[TsExclude]` or `enums.additional_directories`.
When enum publishing leaves the enum out, the companion fails `tsc` with TS2305 or TS2307 instead of `ts:publish`
failing. Resources have `PublishedResourceRegistry` for this check. Enums have `PublishedEnums`, but only an enum's
`->value` and `->name` reads consult it, and a raw enum read such as this one does not. Publish the enum, or cast the
property with an import-aware `#[TsCasts]`.

### A model published on demand gets no metadata companion and is not watched

A model outside every configured directory is published, with its interfaces only, when a published model relates to it.
The metadata phase reads its own collector, so the model has no `_meta` companion, and `WatcherJsonWriter` lists
collected classes only, so editing the model's file does not republish it. A relation to a model with no table or view,
a `#[TsExclude]`d model, or one in `models.excluded` or outside `models.included` is left out instead, with no warning.
A custom `models.collector_class` that narrows `collect()` must narrow `accepts()` too, or the models its list relates
to are published on demand. Add the model's class or directory to `models.additional_directories` to publish it like
any other model.

### A composed class only a value reaches is not watched

`WatcherJsonWriter` lists each scanned composed class with the files its overrides come from. A composed class outside
`class_types.additional_directories` gets its module when a published value reaches it, but neither it nor its
ancestors are listed, as for a model published on demand. Editing one triggers no publish on its own; the next publish
rebuilds the module, which is cached against those files. Add the class or its directory to
`class_types.additional_directories` to watch it.

### `--source` on a watched contributor file can republish nothing

The watcher lists the file of each class, trait or interface a scanned composed class reads a `#[TsType]` from, and
`--source` on that file republishes the class's module. It cannot follow two edits:

- A contributor whose `#[TsType]` was just removed, or that no longer feeds a scanned class, is no contributor any
  more, so `--source` on it fails as not publishable and the module keeps its old `extends` list.
- A contributor that is itself a routed controller publishes its route file, so the module is not republished.

Run a full `ts:publish` after either edit.

### A class beside another phase's classes loses its barrel export

The enum, model, API resource, form request and broadcast event phases each rebuild their namespaces' `index.ts` from
their own files, so where two of them write into one directory, such as an enum `App\Models\Status` beside the models,
the later phase's barrel drops the earlier one's `export *` lines and importing `Status` from that barrel fails `tsc`
with TS2305. A form request or broadcast event shares a directory only when its `output_directory` is the main one.
Model metadata companions and composed classes keep the other phases' exports. Keep each kind of class in a namespace of
its own.

### A composed class beside another publisher's files can lose its barrel export

A composed class's module shares its namespace's `index.ts` with any model, enum, API resource, form request or
broadcast event there. Those phases rebuild the barrel from their own files and the class-type phase, which runs after
them, adds its modules back, so a run that skips class types (`--only-enums`, say) leaves the module's export out, and
a file importing `{Basename}Type` from that barrel fails `tsc` until the next full publish. Each full run also writes
such a barrel twice, once without the module's export and once with it, so its mtime moves when nothing changed. A
composed class in a controller's namespace replaces the route barrel's `export { default … }` lines with its own, and
`ts:publish` warns. It also warns when such a class publishes another export's name, which fails the barrel with
TS2308 ([§ Two classes that publish one name](#two-classes-that-publish-one-name-in-one-namespace-collide)). Keep
composed classes in a namespace of their own.

### A composed module that spells its own name, or imports one name twice, fails `tsc`

A contributor whose `#[TsType]` spells the composed name, `{Basename}Type`, with no import makes the interface extend
itself (TS2310); with an import, the name is aliased instead. Two contributors importing one name from two modules
make the module import it twice (TS2300). `ts:publish` warns of both. Give the override an import or another name.

### A model, form request or broadcast event extending a type of its own name fails `tsc`

`#[TsExtends('User', '@/contracts/user')]` on model `User`, or a `ts_extends` config entry naming the same, imports
`User` beside the file's own `export interface User` and fails with TS2440. An API resource aliases such an import by
its path and respells the clause, `#[TsIntersect]` included, but the other three publishers settle their clauses
without the name they declare ([`ParsesTsExtends`](../src/Transformers/Concerns/ParsesTsExtends.php)). Give the
imported type another name.

### A composed type fails `tsc` when a contributor is not an object type, or two contributors disagree on a member

The package reads only an override's spelling, so it cannot tell what the type it names holds. An override naming an
alias of a primitive or a union, such as `type Money = number`, fails the composed interface with TS2312; two
contributors declaring one member at different types fail it with TS2320; and an index-signature type beside a named
member of another type fails it with TS2411. A `Record<…>` override is never composed for that reason, but an alias of
one is. Give the class a `#[TsType]` of its own with `inherit: false`, so it publishes that override alone.

### A run that skips class types can import a composed module no run has written

A run whose `--only-*` flag skips class types, or a `--source` run on a file whose value is a composed class, writes
that file's import of `{Basename}Type` but not the module. When the class has just started to compose, as a new class
or one whose ancestor gained a `#[TsType]`, neither the module nor its barrel export exists yet, and the file fails
`tsc` with TS2305 or TS2307 until the next full publish. A route file importing a form request behaves the same way.
Run a full `ts:publish` after adding a composed class.

### Two composed classes with one basename, read in one file, publish one name

Two composed classes named alike, such as `App\Ui\Chart` and `Vendor\Charts\Chart`, both publish `ChartType`. A
composed name rides the custom imports, which no file aliases, so a file reading both imports `ChartType` twice
(TS2300), a metadata companion throws, and the globals file reads both values as the first class's type. `ts:publish`
warns, naming the file and both classes, except under `--source`, which runs no such check and republishes the file
silently. Give one of them a `#[TsType]` of its own with `inherit: false`, so it publishes that override alone, or read
the two in different files.

### A model class name containing an underscore can collide with a metadata companion

A companion is named `Str::kebab(ModelName).'_meta'`, and `Str::kebab()` never adds an underscore, so no other
model's file can take that name. A class named `User_meta` can. It shares `user_meta.ts` with `User`'s companion, the
last phase to write wins, and `ModelMetadataTransformer::isMetadataFilename()` hands the one barrel export to the
metadata phase. PSR-1 class names carry no underscores, so this is accepted rather than guarded.

### A `transformer_class` that overrides only one of the two filename methods orphans its companions

`ModelMetadataTransformer::filenameFor()` names a companion and `isMetadataFilename()` recognizes one in the barrel,
and barrel ownership holds only while the two agree. `Runner::validateModelMetadataTransformer()` checks `is_a()`
alone, which cannot see that. Redefining `FILENAME_SUFFIX` keeps them in step, but overriding only `filenameFor()`
orphans the file when a run skips the metadata phase, and overriding only `isMetadataFilename()` claims exports the
phase never wrote. Override both, as the test fixture
[`PrefixedModelMetadataTransformer`](../tests/Fixtures/TsPublish/Transformers/PrefixedModelMetadataTransformer.php) does.

### Overriding a moved helper on a `LaravelTsPublish` subclass does not change what the package emits

A bound `LaravelTsPublish` subclass still changes what the class owns, such as `toTsType()`, the docblock resolvers
and `relationStrategy()`. The helpers that moved to `Support\JsEmitter`, `Support\TsTypeString` and `Support\TsNaming`
keep their `LaravelTsPublish::` signatures, as `tests/Unit/LaravelTsPublishDelegationTest.php` pins, but the package
calls them through their own facades. Overriding one on the subclass changes only the consumer's direct calls, with no
error. Bind a replacement helper class instead, from an application provider, whose binding wins because Laravel
registers package providers first:

```php
use AbeTwoThree\LaravelTsPublish\Support\TsNaming;

$this->app->singleton(TsNaming::class, MyTsNaming::class);
```

A subclass that overrode `importSortGroup()` or `$resourceTypeNames` extends `TsNaming` instead, where both are
protected. [Support helpers](./components/support-helpers.md) sets which class owns a helper.

Overriding `flattenTraits()` or `propertyDeclaringFileClass()` no longer changes what the package emits either, since
it finds the file declaring a member through [`DeclaringFile`](../src/Ast/Docblocks/DeclaringFile.php). An override
of `methodDeclaringFileClass()` still applies, for methods only; the file declaring a property has no replacement point.
An override of `resolveAccessorType()` or `resolveAccessorBodyType()` is not consulted where a helper read as a value
reads an accessor whole, whose getter's plain enum cases keep their literals there.

Overriding `resolvePhpstanTypeAlias()`, `balanceTypeDefinition()` or `braceAngleDepth()` no longer changes what the
package emits either, since every docblock reader looks an alias up through
[`TypeAliases`](../src/Ast/Docblocks/TypeAliases.php), which has no replacement point. `$phpstanTypeAliasCache` and
`$phpstanTypeAliasPaths` read its answers and take no write: a subclass that writes either throws.

Overriding `shapeTypeInfo()` no longer changes a value object's shape, since `shapeMemberTypes()` reads each member
through `docblockTypeInfo()`, which carries the class behind each token. Override `shapeMemberTypes()` instead, and
return `tokenFqcns` for each member naming an enum or a model, or that member publishes `unknown`.

### A bound `InertiaPageAnalyzer` subclass's `buildPageData()` override is trusted with the page

A page whose props read makes a claim `develop` never made publishes that reading only where the claim reaches the
page; otherwise that page is read again without it. An override that builds the page without calling the parent
cannot hand the claim over, so it runs again and any state its first call changed stays changed. An override that calls
the parent and then replaces the page is published as it returns, even where its own join of the branches drops the
claim. It is given every page of the action at once, so a claim one page loses may cost the others theirs. No public
subclass of the analyzer was found, so keep an override safe to repeat and build on the parent's page.

### A `#[TsCasts]` value that spells an imported name inside a string, template or comment keeps the import

`TsTypeString::typeNameOccursIn()` decides which imports a type still needs, and it counts a name wherever its token
stands, inside a string, template literal or comment too. So `#[TsCasts(['app' => "'User' | 'Admin'"])]` keeps an
unused `import type { User }`, which only `noUnusedLocals` reports, as TS6196, or as one TS6192 when the line holds two
or more names and none is used. This is deliberate. Lexing the type as TypeScript does would hide names TypeScript
reads as references, such as one after a `//` comment that U+2028 ends, and each import dropped that way is TS2304 for
every consumer. A name right after a numeric literal (`1User`) is missed, in syntax that fails to compile anyway. Spell
the literal without the name, or cast to a type that uses the import.

### `instanceof` narrowing depends on the spelling, in four different ways

Check which spelling you wrote before you assume a value is `unknown`:

- **An `if` binds `$x` where its test is proven**: inside `if ($x instanceof Post) { … }`, in an `elseif` or `else`
  the earlier tests rule `$x` into, and after a guard such as `if (! $x instanceof Post) { return null; }` up to the
  end of its block, which a guard nested in a loop or `switch` may also leave by `break` or `continue`, as
  `BlockScopedBindingsResource` shows. A write to `$x` between the test and the end of what it narrows means no binding
  at all, even for reads before that write, unless it is an assignment through a member or key of `$x` that
  stores a constant its column holds, such as `$x->title = 'Draft'`, or names no column or relation, such as
  `$x->seen = true`. A chain of property reads on `$this`, such as `$this->imageable`, binds the same way, each
  spelling apart: a test on `$this->resource->imageable` narrows no `$this->imageable` read. Anything between the test
  and a read that may change the chain ends the proof, so the chain reads unnarrowed: a write to it or a chain it reads
  through, a write through a local or to one bound by reference (`$ref = &$this->post`, a by-reference destructuring,
  or any local once `extract()` or a variable variable runs), a write through another `$this` chain that sets a member
  the tested chain reads through, since two chains can hold one object, code no scan sees, and any call outside the
  known-safe list [`ThisPathWrites`](../src/Ast/Effects/ThisPathWrites.php) keeps, which leaves out a call naming the
  subject's own or an ancestor's class, as PHP runs one on `$this`. One such call, such as `$this->reload()`,
  `PostResource::make($this->resource)` or a call on a local, publishes every read of the chain unnarrowed. Trusted,
  though each may change the chain: a gate or policy callback a `Gate` or ability check runs, even one that writes the
  model; a callable another `$this` property or another class's static property holds, handed to a call that takes a
  callback, such as `array_map($this->mapper, …)`; a call on global state, such as `auth()->user()->…`,
  `Auth::user()->…` or `request()->route('post')->…`; a generator made before the test and resumed after it; a
  `__destruct()` that rebinding or unsetting a local fires; and an implicit magic call, such as `__toString()`,
  `__get()` or `getIterator()`.
- **Other conditions bind nothing**: an `||` of tests on two variables, an `&&` that fails, a `while` or `match`
  condition, and a read inside the `if` condition itself leave `$x` unnarrowed.
- **A ternary binds for the arm its test proves**: `$x instanceof C ? A : B` narrows `$x`, or a chain of property reads
  on `$this` such as `$this->imageable`, in `A`, and the negated test narrows it in `B`
  ([`TernaryHandler`](../src/Ast/Handlers/Operators/TernaryHandler.php)). A subject method `A` calls reads
  `$this->resource` as the one model a test on it leaves.
- **A ternary whose true arm is the tested expression narrows only reads through it**: after
  `$v = $this->imageable instanceof Post ? $this->imageable : null;`, `$v?->getKey()` reads `Post`, but `$v` itself
  publishes the whole `morphTo` union, as `NarrowedImageableResource` shows.

On an API resource, an `if` narrows `$this->resource` as it does `$x`, for each value inside a block its test proves,
so a resource collection's items read as the paginator a block tests. The class of the first `if` that tests
`$this->resource` alone, in either polarity, also holds for the whole method
(`ResourceAstAnalyzer::resolveInstanceOfType()`): it is what `$this->resource` holds on a resource with no backing
model, and a call `JsonResource` forwards, such as `$this->m()`, tries it ahead of the backing model on a model-backed
resource too. So a resource that guards on it needs no `#[TsCasts]` for what the guard proves. A ternary that tests a
resource with no backing model for two or more models still publishes `null` for an attribute its arm reads, such as
`$this->title` (#127).

### A shape whose values name a class can lose some of them

A value object's own `toArray()` or `jsonSerialize()` docblock shape carries an override's import, but no model's or
enum's. It keeps a member naming a class or an enum with an override, such as `chart: Chart`, or a value object whose
shape keeps one, with its imports, and degrades one leaf naming any other class, such as a model: a `toArray()`
documented `@return array{owner: User}` publishes `{ owner: unknown }`, or a tuple member, `list{User, int}` →
`[unknown, number]`, while `Record<string, User>` has nothing to recurse into and degrades whole. Cast the property with
an import-aware `#[TsCasts]`, or give the method a native return type that names the class. A member whose union spells
a model or enum beside an override, such as `Person|User`, is `unknown` too.

A value object's public properties keep a published model or an enum with its import, but read as that docblock shape
does where a member names an API resource or spells an override like the model or enum beside it, or where two enums
sharing a name alternate: `public Status $first; public CrmStatus $crm; public ?Status $last` publishes each `unknown`,
since not every reader of a value object's type follows the enum behind each token yet. A member spelling two
same-named models, one of them unpublished, is `unknown` too.

A helper read as a value publishes what the same literal publishes in place, but for a member whose class publishes
under a name another member's override imports, such as an enum typed `ChartType` beside a composed `Chart`: the key
holding the helper would spell both alike, so that member is `unknown`
([Receiver types](./components/receiver-types.md#the-body-fallback-carries-channels-as-an-inline-literal-does)).
Written in place, the literal spells both with the enum's alias, which types the composed class's value as the enum's.
Put the two under different keys.

A docblock shape keeps a model or an enum at any depth, with its import. Read by an API resource's helper, a property's
`@var` or a model's accessor, though, a shape that also names any other class, such as an API resource, or spells an
override like the model or enum beside it, such as `either: Person|User`, is read with no class, each leaf naming a
class `unknown`. So is one where a literal or a key spells the class's name:
`array{kind: 'User', r: User}` publishes `{ kind: 'User'; r: unknown }`, and `array{User: int, owner: User}` publishes
`{ User: number; owner: unknown }`. `share()`'s `@return` keeps them all, as does an API resource's `toArray()` or
spread helper where its `@return` fills a key the body left vague, and a metadata provider's fails the publish on any
class but an enum.

A member whose override names a type with no import, such as `#[TsType('UiLocal')]`, is `unknown` in a docblock shape
and a value object's shape, though it publishes as written elsewhere. Give the override an `import`.

### A docblock union of an override and a model spelled alike binds both to the model, outside `share()`

An API resource's helper read as a value, documented `@return Person|User`, where `Person`'s override is `User` from
another module, publishes `WorkbenchUser | WorkbenchUser`, and `@return list<Person|User>` a list of it, importing only
the model. The override arm then reads as the model and `tsc` passes, though Laravel sends a `Person` as its own JSON,
which the model's type does not describe. `share()`'s `@return` keeps each arm with its own import, and so does the
`@return array{…}` of a resource's `toArray()`, a spread helper or an Inertia page's props helper filling a vague key,
`array{a: Person, p: Post}|User` too, joined with any return or render branch whose type spells the names of the fill's
classes, `User` and `Post` there, nowhere but inside a literal, such as `'User'`. Beside a branch that spells one
elsewhere, such as `'k' => $this->user` or `'k' => $this->post`, no join can bind each token: `toArray()`'s and an
Inertia page's branches publish the key `unknown`, and a spread helper's or merge call's drop the fill
([above](#a-union-arm-the-engine-cannot-type-is-left-out-so-the-union-publishes-the-other-arm)). Spread into a nested
literal, the fill reads with no class ([below](#a-docblock-fill-spread-inside-a-nested-literal-keeps-no-class)). Type
the key with an import-aware `#[TsCasts]`.

### A docblock fill spread inside a nested literal keeps no class

A key a spread helper's or props helper's `@return array{…}` fills whole, as one its body left vague, keeps the class
behind each token only where the helper is spread at the top level of `toArray()` or of an Inertia page's props; a key
its body typed merges with the member onto its channels, and keeps its classes anywhere. Spread inside a nested literal,
a local or a helper read as a value, such as `'meta' => [...$this->fill()]`, the fill reads with no class: each leaf
naming a model, an enum or an API resource publishes `unknown`, at any depth, and an override's or a literal's text
stays. `array{n: Person, m: User}` folds to `{ n: User; m: unknown }`, and `array{k: User}` to `{ k: unknown }`, as
before fills carried classes. An enum-only or API-resource-only fill folds the same way, `array{s: Status}` to `{ s:
unknown }`, as does each arm of a ternary of spreads, `$c ? [...$this->a()] : [...$this->b()]`. A JSON:API resource's
attributes are one value too, so a fill there reads this way, `toAttributes()`'s own `@return` included. A value has no
channel for the class behind each token, so a model beside an override spelled like it, in the same object or a nested
one, would publish as that model; the fix is such a channel. Spread the helper at the top level, or type the key with an
import-aware `#[TsCasts]`.

### An untyped `map()` or `array_map()` parameter takes its element's class only from a property's `@var`

`array_map(fn ($r) => ['name' => $r->name], $this->recipients())`, where `recipients()` declares
`@return list<Recipient>`, publishes `{ name: unknown }[]`, and so does a local an inline `@var list<Recipient>`
declares, or `->map()` on a `@var Collection<int, Recipient>` property. A parameter declaring no type binds a list
element's class only where `array_map()` or `collect()` reads a property whose own `@var`, or promoted constructor
parameter's, lists it as an array (`ReceiverClassResolver::elementClasses()`). Type the parameter, `fn (Recipient $r)`,
or the key's `@return` docblock, which fills the member.

### An open shape publishes only its named keys

An open shape, `array{a: int, ...}`, publishes only its named keys, and an open list shape publishes `unknown[]`.
An open positional shape, `array{int, ...}`, publishes `unknown[]` too, though it may carry string keys and encode as an
object.

### A key named only at runtime is left out, even under `@return array<string, V>`

`(string) $request->input('k') => $value` publishes no key, though Laravel sends it and `@return array<string, V>`
types every key. A key with literal text around the variable, such as `"{$name}_label"`, publishes as an index
signature, which that docblock types ([Interpolated keys](./components/resource-ast-analyzer.md#interpolated-keys)).

### A spread of a local or a ternary leaves its array's index signature out

With `$row = ['x_a' => 5, "x_{$k}" => 's'];`, `['n' => 1, ...$row]` publishes `n` and `x_a` alone, without a warning, and
so does a ternary's arm. A local spread in a nested array keeps the signature in one case: where the signature holds a
class no named key does, and a named key holds another class of that name. Spread a helper that returns the array,
`...$this->row()`, or give the array a key of its own, `'row' => $row`, and the signature publishes.

### An index signature its body types can fail to compile beside a key it cannot take in

`IndexSignatureReconciler` gives a signature its body's value back where a key or a signature it covers cannot join it:
one nothing types, one a `#[TsCasts]` types with a class its own value does not hold, or one in a nested array that only
the method's `@return` types, as that array settles before the docblock is read. A signature whose own type a method's
cast imports takes in no key either. Under any extends clause, including one from `ts_extends.resources` or
`ts_extends.broadcast_events`, it drops a docblock's fill, since it cannot see inherited keys. The body value can still
fail `tsc`: TS2411 when a covered key does not fit it, such as `main_tag: unknown` beside
``[key: `${string}_tag`]: string | undefined``, and TS2413 when a covered signature does not, such as an untyped
``[key: `${string}_a_tag`]`` there. A signature a class-level, model, action or middleware `#[TsCasts]` retypes keeps
the cast's text beside any key but a dotted prop's, whose nested object joins it. Where the union is declined, by this
reconcile or a later one, or a fill is dropped, and the entries' body values cannot join, only the last entry's value
counts.

Where one return may send two entries of a pattern and a method's cast types one with an imported name, that name is
the import's in the other too: the CRM's `User`, written beside a `User` cast from `@/types/user`, publishes as the
imported one, without a warning. So does the very class the cast replaced, in another return. Give the imported type
another name, or each entry a pattern of its own.

A publisher warns about each covered key that keeps the union out or, where none does, each one whose type is sure not
to fit the signature's. Type the untyped key, give the signature a wide enough type with `#[TsCasts]`, or rename the key
out of the pattern. A key that kept no union out and that the types leave in doubt gets no warning, though it may fail
`tsc`. The common kinds:

- a name no class of its own value stands for, such as an imported `Money`, or an intersection, on either side
- a model in a nested array that holds two models of one name
- anything under a resource, which may publish as an alias, or under a tuple; and either one under a list or an object
- under a `Partial<>`, `Pick<>`, `Omit<>` or `AsEnum<>`, or an object type mixing keys and a signature, a key that
  cannot be `null` or `undefined`
- a key that lacks only a member whose own type is an object, as a number does under `{ data: { id: number } }`
- a model, `Pick<>`, `Omit<>` or `AsEnum<>` under an object type; the last three, a `Partial<>` or a model with an
  extends clause under a `Record`; and the last three or an object literal under a model
- a model under another whose column names it has, an appended attribute of that other aside, though a type differs; one
  with an extends clause under any other; and any pair where one has no table
- anything under a union of object types, under a `Record` keyed by numbers or by literals, or under an object with
  an `unknown` member
- a string under a template literal

A model transformer or template of your own that leaves columns out can draw a false warning between two models.

The rules are under
[Index signatures](./components/resource-ast-analyzer.md#index-signatures-are-reconciled-with-the-keys-beside-them).

### `Model::toArray()` on a receiver publishes `Record<string, unknown>`, deliberately

`$model->toArray()` in value position publishes `Record<string, unknown>`, as `except($keys)` does, and a relation's
`$this->comments->toArray()` a list of it, because the relations a model serializes are whatever is loaded at runtime.
A model with no attributes encodes `[]`, which TypeScript does not assign to that `Record`. An override of `toArray()`,
or an abstract model's, publishes `unknown` on a receiver, even when it declares a shape. `$this->resource->toArray()`,
and a model-less subject's `$this->prop->toArray()`, publish what the override declares, and an abstract model's
`$this->resource->toArray()` publishes `unknown[]`. The spread form is typed:
`[...$user->toArray(), 'flag' => true]` publishes `Omit<User, 'flag'> & { flag: boolean }`.
[Receiver types](./components/receiver-types.md#receiver-rules) gives the rule.

### The relations `load()` adds ride only the call's own value

`$post->load('author')` publishes `Post & { author: User }` as its own value only. A model read after a `load()`
statement (`$post->load('author'); return ['post' => $post]`), a step past the call (`->load('author')->first()`) and
`$this->comments->load('user')` in an API resource publish the model or list alone; under the default split model
template `post.author` then does not compile. A relation no type here admits is left out too: one a closure may narrow
(a call other than a filter, an order or a nested load, or a scope), and a `morphTo` under columns or a child. Only a
chain of steps known to leave relations alone is read: filters, orders and fetches on the model, its query or its
collection, a bare `fresh()` and the signed-in user, besides the eager loads, `makeHidden()` and `setVisible()` it
reads; after any other step, such as a callback, `fresh('author:id')`, `setRelation()` or the application's own method,
the model keeps its own type. What happens on another line, through a variable, in a global scope, in the relation's own
definition (`hasMany(Comment::class)->with('user:id')`) or in a route-binding override is not seen: `loadMissing()` then
keeps a relation already loaded with fewer columns, or a hidden relation is never written, so the member is typed while
its keys may be missing, or it may be `null` or absent, at runtime. `load()` changes the model it runs on, so where two
props load one relation of the same model differently, both send the last load, and the other prop's typed member can be
missing keys or `null` the same way. A loaded member meets a key the model's interface already declares: under the full
template `Post & { author: User | null }` reads as the interface's `author: User`, and a relation named like a column
reads as `string & Category`.
[Receiver types](./components/receiver-types.md#receiver-rules) gives the rule.

### A variable the package cannot name, holding a non-collection with its own `map()`, publishes a list

`$bag->map(fn (Post $p) => ['id' => $p->id])` publishes `{ id: number }[]` when nothing names the class `$bag` holds,
such as a container binding or a helper with no declared return: the model hint is read as the element of a collection.
A hand-written bag whose own `map()` keeps string keys sends an object. Name the class, by a return type or an inline
`@var`, and the bag's own `map()` answers. A local whose one write is an array literal publishes `unknown`, since PHP
throws there.

### An index-signature model with a shared key loses its attribute types in `{Model}All` and `{Model}AllResource`

A model that extends an index-signature type, such as `#[TsExtends('Record<string, unknown>')]`, gets
`{Model}All extends Omit<{Model}, 'key'>, {Model}Relations {}` from the `model-split` template when a relation shares
`key` with an attribute. `Omit` over an index signature keeps only the signature, so every attribute of `{Model}` reads
as `unknown` in `{Model}All`, and in `{Model}AllResource`, whose `Omit<{Model}Resource, 'key'>` loses the same keys.
Read the attributes from `{Model}` and the relations from `{Model}Relations`, which keep their types, or give the
relation a name no attribute takes.

### An API resource wrapping a relation the engine cannot type publishes it without `| null`

With `nullable_relations` on, `CategoryResource::make($this->parent)` publishes `CategoryResource` where `parent` types
`unknown` (an undeclared relation, a related model the run does not publish, or a `morphTo` with no resolvable target),
though Laravel sends `null` for a relation loaded as `null`.
`whenLoaded('parent', fn ($p) => CategoryResource::make($p))` does carry the `| null`. A `whenLoaded()` value that
collects such a relation, such as `whenLoaded('branches', CategoryResource::collection(...))`, adds none, since only a
to-many relation, which loads as a collection, fits there.
Declare the relation method, naming a `morphTo`'s targets in `@return MorphTo<A|B, $this>`, or publish the related
model, and the `| null` comes back.

### A map of resources ending in `toArray()` or `jsonSerialize()` publishes `unknown` where an item could be either

`$this->members->map(fn ($m) => new ProfileResource($m->profile))->toArray()` publishes `(ProfileResource | null)[]`,
as `->all()` does. With `->jsonSerialize()`, a resource the callback returns bare is resolved at once, so it publishes
what that resource sends, `never[]` for an `EnumResource` around `null`, while one inside an array the callback returns
takes `| null` from `filter()`. The map publishes `unknown` where, under `->jsonSerialize()`, the callback returns a
resource on one path and an array on another, or, under either call, a list or a Record, such as a nested map: each may
be an array or a `Collection`, which these calls send apart. End the chain with `->all()`.

### A relation method that declares no relation class and builds it through a helper is left out

A method with neither a relation return type nor a `@return`, `@phpstan-return` or `@psalm-return` naming a relation
class, whose body builds the relation through the model's own helper rather than `$this->hasMany(...)` or another of
Laravel's builders, is never read as a relation, as in Laravel's `model:show`. Its model interface leaves it out, and
`whenLoaded()` over it publishes `unknown`. Declare the class, such as `@return Ancestors<static, static>`, and it is
read.

### A method call on a `MorphTo<Model, $this>` relation publishes `unknown`

`$this->assignable->label()` publishes `unknown` in every spelling when the relation names no target, even if the
resource's own model declares `label()`, since the related model could be any. Name the targets in
`@return MorphTo<A|B, $this>`, or declare the inverse `morphMany`/`morphOne` on each target, which types it too.

### A `whenLoaded()` callback whose parameter declares a scalar type publishes the relation, not the string it gets

`$this->whenLoaded('comments', fn (string $c) => $c)` publishes `Comment[]`, but Laravel calls the callback in coercive
mode, which converts the loaded collection, or a loaded model, to its JSON string. Leave the parameter untyped, or type
it as the relation's class, and convert inside the callback where a string is what you want sent.

### A `whenHas()` or `whenAppended()` value the engine cannot type publishes `unknown`

[`ConditionalMethodHandler`](../src/Ast/Handlers/Resources/ConditionalMethodHandler.php) publishes `unknown` for
`$this->whenHas('title', fn ($t) => json_decode($t))`, not the `title` column's `string`, because Laravel returns what
the value returns and a plain title decodes to `null`, as `WhenHasValueResource` pins. Give the closure a return type,
such as `fn ($t): ?string => json_decode($t)`, or a `@return` docblock written before the closure, and the key types
from it; a docblock before the whole call or above the array item is not read. Inside a ternary or another union
the `unknown` arm is left out instead
([above](#a-union-arm-the-engine-cannot-type-is-left-out-so-the-union-publishes-the-other-arm)), so
`$c ? $this->whenHas('title', fn ($t) => json_decode($t)) : null` publishes `null`. `whenExistsLoaded()`,
`whenCounted()` and `whenAggregated()` still publish their flag or aggregate type for an untypable closure, so such a
key can claim a type the closure does not return.

### A global constant types from its value where `ts:publish` runs

`PHP_EOL`, `E_ALL` or a user-defined constant, in place or as a parameter default, types by the value's PHP type on the
machine that ran the publish. A user constant built from `env()` or config can change type between machines, and one
defined only at runtime, or only on another OS or extension, leaves the value `unknown`. Built-in constants are stable.

### An aggregate's type follows the database of the machine that publishes

[`AggregateValueType`](../src/Ast/Values/AggregateValueType.php) types a `whenAggregated()` aggregate by the driver of the
model's connection on the machine that publishes, as column types follow that machine's schema. A `SUM()` of a decimal
column publishes `number | null` from SQLite and `string | null` from MySQL, and a DECIMAL column with no cast follows
the same rule, so publishing against SQLite for an app that runs MySQL keeps a `number` the response does not hold.
Publish against the driver production runs, or cast a plain DECIMAL column `decimal:N`, which publishes `string` on
every driver; the generation cache rebuilds when `database.default` or a connection's driver changes, even through its
`url`. Or give the alias `{relation}_{function}_{column}`, such as `order_items_sum_total_price`, a built-in cast on the
parent model whose published type is the value Laravel returns, such as `integer`, `float` or `decimal:2`, or declare it
with an accessor or `@property`, and that type publishes on every driver. A query-time `withCasts()` cannot be seen by a
publish.

### On SQL Server a numeric aggregate and every count publish `number`, though pdo_sqlsrv returns numbers as strings by default

Laravel's `sqlsrv` driver runs on pdo_sqlsrv, which returns a number as a string, or on pdo_dblib, which returns a
number, and `getDriverName()` is `sqlsrv` for both. So a numeric `whenAggregated()` aggregate publishes
`number | null` there, and `whenCounted()` and a `'count'` aggregate publish `number`; a date or text `MIN()` or
`MAX()` publishes `string | null`. `PDO::SQLSRV_ATTR_FETCHES_NUMERIC_TYPE` makes pdo_sqlsrv return an integer or float
as a number, but never a `decimal`, `numeric` or `money` value, so a decimal `SUM()` is a string either way. Give the
alias `{relation}_{function}_{column}` a built-in cast on the parent model whose published type is the value Laravel
returns, such as `integer`, `float` or `decimal:2`, or declare it with an accessor or `@property`, and that type
publishes on every driver; a count publishes `number` whatever its declaration, so an `integer` cast on its alias makes
the response hold one.

### A wrap set only for HTTP requests, or forced by `$forceWrapping`, is invisible

The package reads the live `$wrap` the app's service providers leave by the time `ts:publish` runs, so a provider's
`JsonResource::withoutWrapping()` or `wrap('items')` reaches every collection and every Inertia prop that wraps by
it. `ts:publish` is a console command, so a wrap set only for HTTP requests, in middleware, a controller or behind
`! $this->app->runningInConsole()`, is not seen, and the published types keep the key the booted app had. Set it in a
provider's `boot()` for the console too.

`JsonResource::$forceWrapping` (Laravel 12.45 and later) is not read. With it on, Laravel wraps a body that already
holds its wrap key again, so a collection whose `toArray()` returns `['data' => …, 'count' => 1]` is sent as a page
prop as `{"data":{"data":[…],"count":1}}`, while the package publishes the body. Type such a prop with `#[TsCasts]`.

### A clause on a collection that publishes a flat alias is dropped, and its import stays

A body-less resource collection whose live wrap key is `null` or empty publishes a flat alias, such as
`export type PostCollection = PostResource[];`, which prints no clause. So a `#[TsExtends]`, `#[TsIntersect]` or
`ts_extends.resources` type never reaches it. The clause still counts as spelling its names
(`ResourceTransformer::clauses()`), so the file keeps their import, which `noUnusedLocals` reports as TS6196.
Intersect the alias in your own code instead, as in `type Paged = PostCollection & Extra`.

### In a resource collection, `map()`, `pluck()` and `values()` on `$this->resource` publish `unknown`

Inside a collection, `$this->resource` holds the items in a `Support\Collection` or the paginator the collection was
given. The package types its value, `first()`, `last()`, `count()`, `only()`, `except()`, the paginator's own methods
and a member of the item `first()` or `last()` returns, such as `$this->resource->first()?->title`, not a collection
pipeline on it. `$this->first()?->title` and `static::first()` on the collection itself still publish `unknown`. Type
such a key with `#[TsCasts]`.

### A resource collection that sends raw models reads an item's member through the resource its name picks

Where a resource collection's `collects()` names no resource Laravel can use, it sends the raw models, but a member read
off an item, such as `$this->resource->first()?->title`, reads through the API resource the collection's name picks,
which forwards to the model. The two differ only where that resource declares a public property or method of the same
name, whose type is published in place of the model's. Set `$collects` to the resource you mean, or rename the member.

### A `string`-keyed collection declaration publishes a record, though numeric-string keys arrive as a list

A method's declared `Collection<string, X>`, and a local's inline `@var` one, publish `Record<string, X>` from `all()`
and the steps that keep the keys, as the declaration says. PHP turns a numeric string key such as `'1'` into an int,
so a collection whose keys are all such strings is sent as a list. Declare `array-key` or `int|string` keys where they
can occur, which publish `X[] | Record<string, X>`.

### A query chain past a step that provably leaves the query publishes no root-model guess

A query chain rooted at a model types from what each step hands on, in an Inertia prop or shared value, an API
resource, a broadcast event or a model accessor alike. A scope, macro or custom builder method whose body the package
cannot read, a local macro a global scope adds, a step whose branches hand on different things, or a collection step
the package does not follow, still reads as the root model's query before a terminal every such chain was once typed
by. A few shapes publish `unknown`:

- a step after `find($id)` of a key no literal spells, such as `Post::find($id)->comments()->get()`, since the call
  returns a model or a list by the value Laravel is given;
- `pluck()`, `value()`, `cursor()` or `findMany()` past a step the package cannot read, or one whose branches hand on
  different things, since the step may hand on another model's query, whose columns differ;
- a terminal past a collection step that replaces the models, such as a `map()` to each post's title before
  `first()`, since the items sent are no longer the models;
- a query a branched scope or macro hands on sent with no terminal, such as `Post::query()->latestOrTally(false)`,
  since its other branch sends a count;
- a property read through a step whose hand-back the package cannot prove, such as
  `Post::query()->withArchived()->first()?->title` for a local macro, as before.

Type the key with `#[TsCasts]`.

### A paginator the engine cannot name publishes no pagination, and a bare paginator publishes its items only from a model's query

A resource collection prop or shared value reads its paginator's kind from the class its payload holds: a query chain,
a builder variable's `paginate()`, or a helper's or service's declared return type or readable body. Over a payload
none of these names, such as an untyped method whose body the engine cannot read, or one declared as the `Paginator`
contract, which either kind implements, `PostResource::collection(…)` publishes
`AnonymousResourceCollection<PostResource>`, though Laravel sends `links` and `meta` too. A page prop or shared value
holding a paginator bare publishes its items only from a query chain rooted at a model or a body that returns one: from
a query builder variable, `$query->paginate()` publishes `unknown`, and past a setter such as `->withQueryString()`
`{ onEachSide: number }`, as `Post::query()->paginate()->setCollection(…)` does, since the collection it is given may
hold anything. Declare the method's return type, build the paginator in the props, or type the prop with `#[TsCasts]`.
An API resource's own `toArray()` holding a paginator from a builder variable publishes the same: `unknown`, or
`{ onEachSide: number }` past a setter. Type the paginator through a helper's return type or with `#[TsCasts]`.

### Over a paginator, a resource collection whose `toArray()` returns `$this->resource` sends the paginator's own array

A collection whose `toArray()` returns `$this->resource`, `$this->resource->toArray()` or
`$this->resource->jsonSerialize()` publishes `{ data: R[] }`, as a body-less one does. Given a paginator,
`$this->resource` is the paginator, so Laravel sends its own array, `current_page`, `data`, `first_page_url` and the
rest, beside `meta` and a `links` merged with the paginator's numbered links. A page prop over it still publishes its
paginator's pagination type, such as `& ResourcePagination`, or `JsonResourcePaginator<R>` under `$wrap = null`.
Return `$this->collection`, which Laravel sends as `{ data, links, meta }`, or named keys such as
`['data' => $this->collection]`.

### A paginated resource collection's own `meta` or `links` key is merged into Laravel's pagination block

Over a paginator, Laravel merges the `meta` and `links` a collection's `toArray()` returns beside its wrap key, such as
`data`, and those its `with()` and `additional()` add, into its pagination block with `array_merge_recursive()`. A
`toArray()` key the block does not send, such as `meta.kind` or `links.self`, is typed from the collection's own body; a
key both name is sent as a list, so a `total` you add to `meta` is sent as `[3, 3]` while the package publishes
`number`. Without the wrap key, Laravel nests the whole body under `data` and nothing of it merges. Name the key
differently, or drop the duplicated key from `$default` in `paginationInformation()`, such as
`unset($default['meta']['total'])`. Do not build a block with other keys there: the package does not read
`paginationInformation()`, so the published pagination type would no longer match.

### A resource prop's `with()` or `additional()` key that its body holds too is sent as a list

A resource or collection whose own type holds its wrap key, such as a `toArray()` returning `['data' => …, 'count' =>
1]`, is sent as it stands, and Laravel merges a key `with()` or `additional()` adds into it with
`array_merge_recursive()`. The package intersects the two, which matches two objects, but values that are not both
arrays are sent as a list: `->additional(['count' => 2])` sends `count` as `[1, 2]`, while the package publishes
`number`. Name the key differently.

### A `->resolve()`d resource collection with its own `toArray()` publishes its items bare

`SomeCollection::make($items)->resolve()` as an Inertia prop publishes the collection's own type where it declares its
own `toArray()`, such as `['items' => $this->collection]`. Inertia then sends each item as its response, so an item
arrives as `{ data: … }` where that type gives the resource's keys. Pass the collection itself, or type the prop with
`#[TsCasts]`.

### Adding a resource collection that a `toResourceCollection()` guess picks needs a `--fresh` publish

The generation cache rebuilds a file when a file it read changes, but an argument-less `toResourceCollection()` can pick
a collection class that did not exist when the file was cached. After adding a key-preserving `CategoryCollection`, a
cached run keeps `siblings: CategoryResource[] | null`, where `--fresh` publishes
`Record<string, CategoryResource> | null`; a page prop that calls the guess keeps its old type the same way. Run
`ts:publish --fresh` after adding such a class.

### A JSON:API resource's sparse fieldsets, dynamic `toType()` and runtime type literal are not typed

A JSON:API resource publishes the resource object Laravel sends with no `?fields[…]` in the request, so every
attribute it always sends is required, though a sparse fieldset sends only the ones it names; read such a response
through `JsonApiSparse<R>` from `@tolki/types`. A `toType()` that returns anything but one string literal publishes
`type: string`. The literal is computed when `ts:publish` runs, so a morph map or `Pluralizer::useLanguage()` set only
later is not in it, and the generation cache cannot see either. Keys `additional()` adds beside `data`, and the outer
key a subclass that redeclares `$wrap` adds, are not published.

After `JsonResource::withoutWrapping()`, a JSON:API collection prop publishes the bare list Laravel then sends, though
a request with `?include=`, or after `JsonApiResource::configure()`, still sends it under `data` beside `included`. A
relationship whose resource is a plain API resource publishes `type: string` and adds nothing to `included`, since
Laravel throws building it on an include. A `toRelationships()` resolver written `SomeResource::CONSTANT` or
`self::class` is read as no resolver, so the related model's own resource names the relationship. On Laravel 12 a
`toRelationships()` closure that returns a resource throws on an include, while the package publishes Laravel 13's
shape.

### On Laravel 12.45 and later, a plain API resource's `$attributes` and `parent::toAttributes()` are not read

From 12.45, `JsonResource::toAttributes()` returns an `$attributes` property in `toArray()`'s place, so a plain
resource with one sends that array as it is, a list staying a list, while the package publishes `toArray()`'s keys. A
`...parent::toAttributes()` spread in a plain resource's own `toAttributes()` publishes no key. Rename the property, or
return every key from `toAttributes()` itself.

### An overridden `resolve()` or `jsonSerialize()` changes what Laravel sends, and the package reads neither

An API resource publishes the keys its `toArray()` returns. Laravel sends its `resolve()` as the response's `data` and
as each item of a resource collection, and its `jsonSerialize()` where another API resource nests it as a single value,
so a key either override adds, such as `[...parent::resolve($request), 'resolved' => true]`, is sent there and missing
from the published type. Put the keys in `toArray()`.

### A `__toString()` class with no public property publishes `Record<string, never>`; three others publish `unknown`

`json_encode()` writes such a class as `{}`, though an instance of a subclass can carry public properties, and an
abstract class publishes its own properties the same way. In another `__toString()` class, an untyped public property
with no `@var` publishes `unknown`, a class that allows dynamic properties or extends `ArrayObject` publishes
`Record<string, unknown>`, and a `jsonSerialize(): array` publishes `unknown[] | Record<string, unknown>` until a
`@return array{...}` shapes it. A `jsonSerialize()` that declares `mixed` or nothing and has no `@return`, a
`SimpleXMLElement` and a plain `DateInterval` publish `unknown`, because only a method body or the runtime value says
what they write. Declaring `jsonSerialize(): string`, or `@return string` on it, publishes `string`, and
`@return \DateTime` publishes PHP's date object.

### A `new` of an `Arrayable` or `Responsable` class, a model or a class with no public property publishes `unknown`

What `'summary' => new Summary` sends depends on who serializes it when `Summary` is `Arrayable`: its `toArray()` in
some places and its public properties in others (#117, and
[below](#an-override-publishes-in-every-context-though-some-send-the-classs-public-properties)). The same holds for a
`Responsable`, which an Inertia prop sends as its `toResponse()` data, and for an Inertia `ProvidesInertiaProperty`,
sent as its `toInertiaProperty()` value. `new Collection($items)` is the exception, typed as `collect($items)` is. A
model, whose JSON depends on its runtime attributes, and a class `json_encode()` writes as `{}` with no `__toString()`
publish `unknown` too; `stdClass` publishes `Record<string, unknown>`. Type such a key with `#[TsCasts]`, or give the
class a `#[TsType]`: a `new` of a class with an override, its own or an inherited one, publishes the override whoever
serializes it, as every other read of the class does. A model's override does not apply to a `new` of the model.

The object a `Conditionable` `when()` or `unless()` hands back reads the same way. Where it can be sent, because a
callable returns `null` or no default is passed, the key publishes `unknown` unless the package knows the class's
JSON. That includes a class with an untyped public property, such as an event `make:event` generates, whose
`InteractsWithSockets` declares `public $socket`. Pass a default that returns a value, or type the key with
`#[TsCasts]`.

### An override publishes in every context, though some send the class's public properties

An override is the type you declare, and every read of the class publishes it. For an `Arrayable` class that is not
`JsonSerializable`, what is sent takes one of two shapes, depending on where the value sits:

- **Its `toArray()`**: an Inertia prop, and each value inside an array prop; a broadcast event's top-level public
  property; a model attribute, cast or accessor, and each item of a collection attribute; and a `Collection` of the
  class, wherever it sits, which is sent as each item's `toArray()`.
- **Its public properties, `{}` when it has none**, as `json_encode()` writes them: a value in an API resource's
  `toArray()` array or in an event's `broadcastWith()` array; a value inside an array or value object an event's
  property holds, such as `UiBoardUpdated`'s `charts` and `board`; and a value inside any value object.

An override written for the `toArray()` shape therefore matches only the first list. Implement `JsonSerializable`
returning `toArray()`, or wrap the value in an API resource, and every context sends one shape.

### A class's override skips an interface it repeats from its parent or beside an interface that extends it

PHP's reflection lists an interface once, so an interface a class repeats contributes its `#[TsType]` only in the place
of the parent that also implements it, or of the interface that extends it. Where that one declares `inherit: false`,
the override is dropped: `class Badge implements Muted, HasIcon`, with `Muted extends HasIcon` declaring
`inherit: false`, publishes `Muted`'s override alone, and so does a class implementing `HasIcon` under an
`inherit: false` parent that implements it too. Elsewhere the interface moves down the order, which reorders a composed
type's `extends` list and, where a contributor cannot be extended, can change which one wins as nearest:
`class Child extends Base implements HasIcon`, where `Base` also implements `HasIcon` and declares
`#[TsType('string')]`, publishes `string` with a warning, though `Child` lists `HasIcon` before its parent. Declare the
interface's type in the class's own `#[TsType]`, or drop the `inherit: false`.

### A Carbon date publishes `string` or `Date`, whatever `serializeUsing()` or `serializeDate()` writes

A Carbon date, and a date a class cast or new-style accessor returns, publishes the `Carbon\Carbon` date-map entry:
`string`, or `Date` under `timestamps_as_date`. `Carbon::serializeUsing()`, a factory's `toJsonFormat` and a model's
`serializeDate()` override can write something else, such as a number, but they are application code the package
does not run. Type such a property with `#[TsCasts]`.

### A `DateTime` entry in `custom_ts_mappings` retypes the `datetime` column, never the class

The map's keys are lowercased, so `DateTime` and the `datetime` column type share one key. The entry applies to the
column type, and the `DateTime` class keeps the date object `json_encode()` writes. A `DateTime` that a class cast or
new-style accessor returns takes the entry, since `Model::toArray()` writes it as a date column. An entry for
`DateTimeImmutable` or a `DateTime` subclass does retype that class.

### A plain date from a new-style accessor or class cast publishes what `Model::toArray()` writes, in every context

A new-style accessor or class cast that declares a plain `DateTime` or `DateTimeImmutable` publishes the date type,
because `Model::toArray()` runs `serializeDate()` on it. An API resource that reads the attribute directly sends PHP's
date object instead, yet publishes the same type. The reverse holds for a new-style getter with no declared type whose
body returns a plain date: it publishes the object, though `toArray()` writes a string. A Carbon date writes a string
in both places, so declare one, or type the key with `#[TsCasts]`.

### A serializing class cast whose `get()` proves nothing publishes `serialize()`'s type wherever it is read

A class cast whose caster has a `serialize()` method publishes, on the model, the type `Model::toArray()` writes:
what `serialize()` declares, or, where it declares nothing or only `mixed`, what its returns prove. An API resource
that reads the attribute off the model, directly or through `only()` or `except()`, sends the `get()` value instead,
and publishes `get()`'s type. Where `get()` declares nothing or only `mixed`, as Laravel's `make:cast` stub does, it
publishes what `get()`'s returns prove; where they prove nothing, as `return $value;` does, a caster implementing
`SerializesCastableAttributes` still publishes `serialize()`'s type there, as it always has. Declare `get()`'s return
type, or type the key with `#[TsCasts]`.

Laravel sends a null `get()` value without calling `serialize()`, but a declared `serialize()` type gains `| null` only
where `get()` declares one or returns a literal `null` itself. A null that `get()` passes on from another member or
model is left out, since the type published for that member may hold a null the path `get()` takes never meets. So is
a null held in a local, as in `$out = null; … return $out;`, and one returned from a body the engine cannot read or
that reads its cast back through itself.

On a NOT NULL column, a class or `Castable` cast publishes `serialize()`'s type with no `| null` from `get()`, since
the column never holds a NULL. A `get()` that maps a stored value to null, as one turning `''` into `null` does, still
sends that null, which the type leaves out; a `null` that `serialize()` itself declares or returns stays. An API
resource reading the attribute off the model keeps its `| null`.

### An `array`, `collection` or `AsCollection` cast publishes a list, though an object payload is sent as an object

`'settings' => 'array'` publishes `unknown[]`, as do `collection`, `AsCollection` and their encrypted forms, but a
column holding `{"theme":"dark"}` is sent as that object. A `json` cast, which Laravel reads the same way, publishes
`object`. State the shape with a `@property` tag, such as `@property array{theme: string} $settings`, or with
`#[TsCasts]`.

### A closure nothing calls, and a first-class callable Inertia calls through a property, publish the wrong type

`'k' => fn () => 1` publishes `number`, in an arm of a joined ternary too, though Laravel sends the `Closure` as `{}`:
only a first-class callable such as `strlen(...)` is read by where it sits. A property's type is the same for every
reader, so a first-class callable a constructor writes, as in `$this->stamp = now(...)`, publishes
`Record<string, never>`, and `ts:publish` warns, even in a page prop `'stamp' => $this->stamp`, though Inertia calls it.
A closure held in a local and passed to a helper, read as a value or spread, publishes what it returns, as in
`$f = fn () => 1; $this->hold($f)` where `hold($v)` returns `['v' => $v]`: `{ v: number }`, though Laravel sends
`{ v: {} }`. Inertia calls a page prop's closure once, so a closure that closure returns is sent as `{}` too:
`'a' => fn () => $f` publishes what `$f` returns, and `fn () => $f ?? 5` that less its `null`, beside `5`'s type. Type
that key with `#[TsCasts]`.

### A `transform()` callable no literal names publishes the callable's own type

`transform()` calls its callback, so `$this->transform($v, 'strlen')` publishes `number`, as does a callable whose value
reads as callable strings or pairs through a constant, a method's literal return, a ternary, a local or a `$this`
property. A callable string or pair a parameter, a `config()` value or another call holds names no call the engine can
read, so it publishes the type of that value, as `$this->transform($v, $callback)` publishes `string` for a
`string $callback` though the call's value is sent. Type that key with `#[TsCasts]`.

### A callable in a docblock publishes `unknown`

`callable(int): string`, alone or as a shape member, publishes `unknown`, because what it sends depends on who
serializes it: an API resource writes a `Closure` as `{}`, Inertia calls it, and a callable string or array is sent as
itself. Type the key with `#[TsCasts]`.

### A `Collection` beside an array an API resource lists or under numeric keys, and the arrays one holds, publish as lists

An API resource re-indexes only the arrays it reaches, so a `collect()` value keeps its numeric keys, alone or under a
named key, but `['inner' => collect(['6' => $this->title]), 'ids' => [1 => 2]]` publishes
`{ inner: string[]; ids: number[] }`, and `[6 => collect(['6' => $this->title])]` publishes `string[][]`. The arrays a
`Collection` holds list the same way: `->map(fn () => ['1' => …])` publishes `string[][]`, though Laravel sends
`{ "1": string }[]`. Type the key with `#[TsCasts]`.

### An object's own JSON beside an array an API resource lists, under numeric keys or in a spread, publishes as lists

Where `schedule()` returns a `JsonSerializable` keyed only by numbers,
`['week' => $this->schedule(), 'days' => [1 => 'mon']]` publishes `{ week: string[]; days: string[] }`,
`[1 => $this->schedule()]` publishes `string[][]`, `$c ? $this->schedule() : [1 => 'a']` publishes `string[]` and
`['o' => [...collect([$this->schedule()])]]` publishes `{ o: string[][] }`, though Laravel sends the object with its
keys. Alone, under a named key, or beside `null` or a scalar, it keeps them. An `(object) [...]` cast is such an
object: `['week' => (object) [1 => 'mon'], 'days' => [1 => 'mon']]` publishes `{ week: string[]; days: string[] }`.
Type the key with `#[TsCasts]`.

### A model's `toArray()` keeps the numeric keys of an `Arrayable` value whose class the package cannot name

`Model::toArray()` writes an `Arrayable` cast or accessor value as its `toArray()` array, which an API resource lists.
A resource that sends its model's `toArray()`, or spreads a related model's, lists it only where the value's class can
be named: a `get(): mixed` cast documented `@return Rota`, a native union of such classes or
`AsCollection::using(Collection::class, Rota::class)` keeps the numeric keys, as earlier releases did. Declare the
cast's native return type, or type the key with `#[TsCasts]`.

### A resource collection's items publish as a list or a record by `#[PreserveKeys]`, not by the keys they arrive with

A resource collection publishes `R[]`, or `Record<string, R>` when it preserves keys through `#[PreserveKeys]` or
`$preserveKeys`. Laravel sends the items as an array or an object by the keys the caller passed in, which the package
never sees. Given items keyed by `keyBy()`, a collection that does not preserve keys sends an object while publishing
`R[]`. Given a list, one that preserves keys sends an array while publishing `Record<string, R>`. In a custom
`toArray()`, `$this->collection` and `$this->resource` keep their input's keys whatever the class preserves, so items a
`filter()` left sparse are sent as an object too. Give `#[PreserveKeys]` (or `$preserveKeys`) to a collection that
receives keyed items, call `values()` on filtered items before passing them in, or type the key with `#[TsCasts]`.

### A collection that does not preserve keys lists the arrays of an element that does

A named `ResourceCollection` without `$preserveKeys` runs its own filter over the elements it resolves, so it
re-indexes the numeric-keyed arrays of an element resource that preserves keys. The element's interface still shows
them keyed. Give the collection `$preserveKeys` too, or collect through the element's own `collection()`.

### A list a key-keeping sort reorders publishes as a list inside a `Collection` in an API resource

`asort()`, `uasort()` and the other sorts that keep keys leave a list keyed out of order. An API resource re-indexes
such an array back into a list, so it publishes `string[]`. Inside a `Collection`, as in `collect($tags)`,
`collect(['x' => $tags])` or a `->map()` over it, the resource never re-indexes the array, so Laravel sends it keyed, as
an object, while the type stays `string[]`. Use `sort()`, or `array_values()` before the collection wraps it.

### An API resource whose top-level keys are all numeric publishes an interface of quoted keys

`toArray()` returning `[42 => …]` publishes `{ "42": … }`, though Laravel sends the resource as a list.

### An unwrapped API resource keeps its top-level int keys, which Laravel renumbers only when it is the response

`toArray()` returning `['id' => 1, 42 => 'a']` on a resource sent without a wrap key, one with
`public static $wrap = null` or, after a runtime `JsonResource::withoutWrapping()`, every one that does not redeclare
`$wrap`, publishes `{ id: number; "42": string }`. Returned unwrapped as the response (a resource with no `with()` or
`additional` data; otherwise `ResourceResponse::wrap()` nests it under `data`, where keys keep theirs), it is
`array_merge_recursive()`d and sends `{"id":1,"0":"a"}`; nested in another resource it keeps `"42"`. Which of the two
a resource is cannot be known statically. Use a string key.

### A `broadcastWith()` payload whose top-level keys are all int publishes an object

Where the broadcaster pulls `socket` out (Pusher/Reverb, Mercure) the payload is sent as a JSON list, and as an object
on Redis and Ably, yet publishes `{ "0": … }`. An Inertia page is never all int while the app's middleware merges
`parent::share()`, which always adds `errors`. Use a string key.

### A page prop that names a shared-data key publishes both types intersected

A route file publishes each page as `Inertia.SharedData & { … }`, so a page key named like a shared-data key keeps both
types, though Inertia merges the page's props over shared data: a page's `'auth' => 'x'` publishes `auth` as shared
data's type and `string` at once. A dotted page key under a shared-data key, `'auth.name'`, is right only while the
shared value is an array Inertia writes into. The other way round, shared data's own dotted key unpacks after the merge
and writes into, or over, the page's value: shared `'auth.name'` beside a page's `'auth' => 'x'` sends
`{ auth: { name: … } }`. A shared-data index signature that covers a page key's head intersects the same way. Name
page keys apart from shared-data keys.

### A dotted key under an object an array holds publishes the object's keys beside its own

`['post' => ['card' => new PostResource($post)], 'post.card.extra' => 1]` publishes `card` as its response with
`extra: number` beside it, though Inertia replaces a value it does not find as an array, an API resource or an Inertia
prop object such as `Inertia::always([…])` included, and sends `{ card: { extra: 1 } }`. A top-level key publishes as
replaced where it holds an API resource, an Inertia prop object, a `JsonSerializable` object, any other object a `new`
builds there, or a callable returning one; another object only its declared class types is written into as published.
Write the dotted key under a key of its own.

### A props local whose branches write its int keys in different orders numbers them in the first branch's order

Laravel renumbers a page's int keys from 0 in the order the array holds them, but a props local's branches are joined
into one key order: after `if ($c) { $p[1] = 'a'; $p[2] = 5; } else { $p[2] = 5; $p[1] = 'a'; }`, `{ "0": string,
"1": number }` publishes, though Laravel sends `5` on `"0"` from the second branch. Write int keys in one order, or
use string keys.

### A resolved resource that preserves keys, inside one that does not, shows keys the outer filter lists

`'tiers' => KeyedR::make($x)->resolve($request)` publishes `KeyedR`, whose interface keeps its numeric keys, but the
outer resource's `filter()` enters the array `resolve()` returns and re-indexes it.

### A key beside a spread of a map can publish a type PHP does not send

`$request->all() + ['id' => 'x']` publishes `Omit<Record<string, unknown>, 'id'> & { id: string }`, though PHP's `+`
keeps the request's own `id`. An array union reads as a spread with its operands swapped, and a map whose values the
package cannot type leaves each key before it as it is; one it can type widens each with its value. A string map
spread before a key its value does not fit reads that key as `never`, since TypeScript cannot drop a key from a
signature: `[...$this->options, 'a' => 1]`. Write the key on the left of `+`, or type it with `#[TsCasts]`.

### A `parent::` spread that cycles back into itself types a parameter by the first call alone

`[...parent::m(1)]`, where an untyped `m($v)` returns `['v' => $v, ...static::m2()]` and the class's own `m2()` spreads
`parent::m('x')` once, under a guard, publishes `v: number`, though PHP's second call overwrites `v` with `"x"`. The
package reads the cycle once, with the first call's bindings. Type the key with `#[TsCasts]`.

### An operand of `+` not typed as one object adds no keys beside a keyed literal

`$this->published_at->toArray() + ['x' => 1]` publishes `{ x: number }`, though the response also carries every key the
left side sets. Only an operand typed as one object, such as a `Record` cast or a relation's `only()`, joins the union
as an arm of its own type. A list such as `explode()`'s, an enum list, a union of a shape and `[]`, or a `when()` value
adds nothing. A local whose read sees one write reads as the array it holds, in a method's whole `return` as in a
value, a merge closure's own included. Type the operand with a docblock, or the key with `#[TsCasts]`.

### A named key a `when*()` call or a branch can drop beside numeric keys publishes the keyed shape

`['label' => $this->when($c, 'x'), 42 => 'y']` publishes `{ label?: string; "42": string }`. When `$c` is false the API
resource drops `label`, finds only numeric keys left, and sends `["y"]`. So does `$row = $c ? ['label' => 'x'] : [];` then
`$row[42] = 'y';`. Keep numeric keys apart from a conditional named key.

### A list holding a `when*()` value publishes a list, where a resource that preserves keys or a `collect()` keeps the gap

In an API resource that preserves keys, `[$this->when($c, 'x'), 'y']` publishes `string[]`, though a false `$c` sends
`{"1":"y"}`. `collect([[$this->when($c, 'x')]])` publishes `string[][]` in any resource, though the filter never enters
a `Collection`, so the missing value encodes as `{}`. Keep conditional values out of lists there.

### A `when*()` key in a ternary of literals a `collect()` holds publishes optional, though Laravel sends `{}` for it

`collect($c ? ['a' => $this->when($d, 1)] : ['b' => 2])` publishes `{ a?: number } | { b: number }`, and with `null`
for the second literal, `{ a?: number } | never[]`. The filter never enters a `Collection`, so a false `$d` leaves the
`MissingValue` in place, which `json_encode()` writes as `{}`: Laravel sends `{"a":{}}`. With `[]` for the second
literal the key publishes `unknown`. Keep conditional values out of a literal you collect.

### A `collect()` beside `[]` publishes `unknown` for a member of any object but the resource's own subject

The filter never enters a `Collection`, so a missing value in `collect($x ?? [])` or `collect($c ? $x : [])` reaches
the client as `{}`. Only locals, literals, parameters, PHP's own functions and the resource's own members, `$this->x`
and `$this->resource->x`, or an event's in its payload, are read there, along with constants and what is always a
scalar: a string, a scalar cast, a comparison or arithmetic, and a native scalar return of any function, or of a method
called on any object but `$this`. `??`, `?:` and an array's `+` are read as their operands are. These publish `unknown`:

- a member of any other object, such as `$this->author->options`, `$post->options` or `$this->status->value`; one a
  model's method or accessor, or a class's helper, collects is another object's too;
- a method called on `$this` or statically, whatever it returns;
- a method of the subject with no body, one that yields, and one returning a local other than a parameter, a `when*()`
  value or a call to another of its own methods; also, unless the subject is a model, one a subclass may override and
  any of an `Arrayable`; its `@return` alone does not count;
- a property with no type or `@var`, one that is not public, and one the resource itself declares, even for a model;
- a property holding a date, an enum or another object that is no model or collection, and an object made with `new`,
  even a model or a `Collection`;
- a parameter whose native type is a model or a collection; one typed by its `@param` alone is read;
- a literal with a spread, a numeric key, a key computed or read from a constant, or keys on some items only;
- a closure, also one passed to a function, and a function other than PHP's own and `collect()`;
- a local built key by key, and a value read through a chain of more than 8 locals.

### A `collect()` beside `[]` trusts the resource's own subject to hold no missing value

`$this->resource->options = ['a' => $this->when($c, 1)]` followed by `collect($this->options ?? [])` publishes the type
`options` declares, though a false `$c` sends `{"a":[]}`. The same holds for a `when*()` value put into a `Collection`
the subject holds, one another resource put there first, and one the subject's own class or accessor makes. Keep missing
values out of the subject.

### An untyped property's default ignores writes the scan cannot see

An untyped property publishes its default's type joined with each value its class, an ancestor, a trait or the published
subclass writes it, whole, by a compound operator or by element, typed in the writing method's scope. Its limits:

- After a whole `unset()` it publishes `unknown`, since PHP then reads it through `__get()`, which a resource forwards
  to its model.
- A value the engine cannot type publishes `unknown`: an untyped method or closure parameter, a variable a closure
  imports by reference, an import a closure holding the write reassigns, or a `mixed` call. A `@param` on the statement
  above `$f = function ($n)` is not read, so such a parameter counts as untyped.
- Any other write publishes `unknown` as well: a by-reference argument, as in `array_push($this->queue, 1)` or
  `sort($this->tags)`, a `&` reference, a destructuring assignment, and `foreach (… as $this->p)`.
- An element write publishes `unknown` where the array may be `null` or a scalar, where it compounds, as
  `$this->tags['n']++` does, where a nested key follows a computed one or names a member the array may lack, and where
  a by-reference `foreach` passes its element on by reference.
- A write that nests the property's own value, as `$this->x = ['v' => $this->x]` does, publishes one level, though each
  call nests one more. Where it nests what a helper returns, as `['v' => $this->measure()]` does, that helper's own key
  publishes the nested value `unknown`.
- A helper read first publishes `unknown` where the write reaches it through another untyped property's write, as
  `$this->p = $this->mq()` beside `$this->q = $this->mp()` does.
- A by-reference parameter on a receiver the scan cannot resolve, such as `$other->fill($this->tags)`, a write from
  outside the class, and a write by a subclass of a receiver's declared class, such as the object behind
  `$this->holder()->views`, change the value Laravel sends while the published type stays the default's.
- `foreach ($this->p as [&$a])`, which destructures by reference, is not seen as a write either, so the default's type
  publishes though PHP changes the elements.
- An array a plain class holds is typed as that class sends it, so where the holder's `$tags = [5 => 's']` may gain a
  `k` key, a resource reading `$this->holder()->tags` publishes `{ "5": string; k?: number }` though it re-indexes the
  array and may send `["s"]`.

Declare the property's type, or give it a `@var` docblock.

### A receiver's body reads `static` as its declared class

`'start' => $this->counter()->startConst()`, where `counter(): Holder` returns a subclass and `startConst()` returns
`static::START`, publishes `Holder::START`'s type, though Laravel sends the subclass's. A write naming `static` in such
a body publishes `unknown` instead. Declare the method's return type.

### A column a body writes publishes its declared type, not the value written

A read of a column the body wrote through the model, such as `$this->resource->title = null;` then
`'title' => $this->title`, publishes the column's declared type, `string`, though Laravel sends `null`: the package
reads a column from the model's declaration, never from a write to it. On a local holding a new model, a write the
package cannot show the column holds leaves the local unread instead, so `$p = new Post; $p->title = null; $p->title`
publishes `unknown`.

### A guarded read past a write a mutator stores into its column publishes the column's type

After `if (! $x instanceof Post) { return []; } $x->rating = 5;`, `$x->title` publishes `title`'s declared `string`,
though a write-only `Attribute::make(set: …)` or a `__set()` that stores `rating` into `title` makes Laravel send `5`. A
write to a member no column or relation of the proven class types keeps the proof, and the package never reads what a
mutator stores. State the key's type in `#[TsCasts]`.

### A parameter reassigned to a value the package cannot name keeps its old binding

A parameter keeps its binding past a write whose value names no class: after
`function (User $a) { $a = $this->untyped($a); return $a->name; }` the read still takes `User`'s `name`, whatever the
helper returns. Annotate the assignment, `/** @var Comment $a */`, and the read follows it. A parameter passed a value
takes what its own `$t = …;` writes, so `$t = json_decode($t)` publishes `unknown`. A value read of a model parameter
does too where the write is a typed value naming no class, so `$a = $a->name; return $a;` publishes `string`, while
`$a = $this->untyped($a); return $a;` keeps `User`. Past such a write nested in a block, a value read takes the earlier
value or the one written, and only the earlier one where the package cannot type the written one:
`$t = trim($t); if ($c) { $t = json_decode($t); }` publishes `string`. Where it cannot type the earlier one, only the one
written is read.
`$a->comments->find(1)?->content` reads the comment's `content`, but the call alone publishes `unknown`, as `first()`
does on a parameter's relation.

### An abstract model's key type misses a subclass the run does not publish

`getKey()`, `modelKeys()` and `Auth::id()` on an abstract model publish the key type the class declares, joined with
each concrete subclass the run publishes. A subclass the run leaves out, which the collector skips or a package
holds, adds nothing when it keys differently. So does a key a constructor sets through another method. A
`uniqueIds()` override whose list is not a literal publishes `unknown`. A concrete receiver class never looks at its
subclasses.

### A model saved after `new` or `replicate()` still publishes `getKey()` with `| null`

The package does not follow `save()`, so the key stays `number | null` although the runtime holds a number.

## Deliberate non-goals

These are absent on purpose. Raise one before you "fix" it:

- **Non-Inertia and JSON responses are never typed**: only the page props that `InertiaRenderLocator` finds in
  `Inertia::render()`, `inertia()` and `inertia()->render()` calls, and the shared-data middleware, are analyzed.
- **The AST engine has no extension point**: there is no `ts-publish.analyzer.handlers` key, and the public surface is
  `AstEngine::analyze()` and its `AnalysisResult`. Every other `src/Ast/` class and `AstEngine` method is tagged
  `@internal`, because it changes as inference grows, so PHPStan's bleedingEdge `internalTag` check or an IDE warns a
  consumer who reaches for one. `tests/Architecture/InternalBoundaryTest.php` checks the tags.
- **Form requests stay runtime**: `FormRequestRulesAnalyzer` instantiates the request and calls `rules()`.
- **Collector class maps are not invalidated mid-process**: `CoreCollector::classMap()` scans each directory once per
  process, and `Runner::run()` and `RunnerForSource::run()` flush it first. Host code that calls `collect()` or
  `allows()` before and after writing a `.php` file gets the first answer twice, so call
  `CoreCollector::flushClassMapCache()` between the two. Stat-based invalidation would charge every run for a case no
  package run reaches, since nothing in `src/` writes a `.php` file.

## Green signals that are narrower than they look

The type-inference gates list their own blind spots in
[What the gates do not cover](./testing/type-inference-gates.md#what-the-gates-do-not-cover).

### Handler ordering is pinned pairwise, corpus-bounded

Several handlers in [`ResourceExpressionHandlers`](../src/Ast/Dispatch/ResourceExpressionHandlers.php) claim `MethodCall`, so
registration order decides which one answers `$this->foo()`. `tests/Unit/Ast/MethodCallOrderingMatrixTest.php` runs
every pair in both orders over a corpus of expressions. A pair that disagrees is pinned in `METHOD_CALL_PINNED`, and
every other pair is proven inert against that corpus only. A pair can still disagree on a shape the corpus lacks, so
read the pins as the divergences found so far, not all there are. Its Inertia half runs only the pairs with a handler
the resource profile lacks, so every other pair is proven on the resource corpus alone, never on a page's scope, and
with the plain `FirstClassCallableHandler`, where the Inertia profile runs the `invoked: true` one.
[The ordering inventory](./components/ast-engine.md#the-honest-ordering-inventory) lists them.

### The publish-speed gate is one-sided

`publish-bench.sh` fails only when a push's median time is more than `MAX_RATIO` times that of its merge-base with
`origin/main`, and never checks a speedup. Until a speedup reaches `main`, later branches still measure against the
slower base, so they can give it back without failing. Updating `main` is the owner's step, since agents never merge
into it ([AGENTS.md § Git](../AGENTS.md#git)). [Performance gate](./testing/performance-gate.md) describes the job.
