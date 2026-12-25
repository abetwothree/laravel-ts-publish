<?php

declare(strict_types=1);

namespace AbeTwoThree\LaravelTsPublish\Tests\Fixtures\Http\Controllers;

use AbeTwoThree\LaravelTsPublish\Tests\Fixtures\Http\Resources\UserCardResource;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\OptionalProp;
use Inertia\Response;
use RuntimeException;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Workbench\App\Models\Post;

/** Inertia actions whose props argument is a local the action writes before, and after, its render call. */
class PropsLocalController
{
    /** @var array{a: int} */
    private array $defaults = ['a' => 1, 'k' => 5];

    /** @var array<string, string> a string map no join reads whole */
    private array $presets = ['o' => 'v'];

    /** Renders a literal local grown by a key write. */
    public function grown(): Response
    {
        $props = ['heading' => 'x'];
        $props['total'] = 5;

        return Inertia::render('PropsLocal/Grown', $props);
    }

    /** Renders a local a block gives a key no reading types, beside a render that types the key. */
    public function untypedInBlock(Request $request): Response
    {
        if ($request->boolean('x')) {
            $props = ['heading' => 'x'];
            $props['n'] = $request->input('u');

            return Inertia::render('PropsLocal/UntypedInBlock', $props);
        }

        return Inertia::render('PropsLocal/UntypedInBlock', ['heading' => 'y', 'n' => 1]);
    }

    /** Renders a local a block gives a key no reading types, beside a render that sends that key as `null`. */
    public function untypedBesideNull(Request $request): Response
    {
        if ($request->boolean('x')) {
            $props = ['heading' => 'x'];
            $props['n'] = $request->input('u');

            return Inertia::render('PropsLocal/UntypedBesideNull', $props);
        }

        return Inertia::render('PropsLocal/UntypedBesideNull', ['heading' => 'y', 'n' => null]);
    }

    /** Renders a local holding a key no reading types from a block that writes more, and past it (GH-161 PR #192). */
    public function untypedInEachRender(Request $request): Response
    {
        $props = ['heading' => 'x', 'total' => 1];
        $props['filters'] = $request->input('u');

        if ($request->boolean('x')) {
            $props['late'] = 1;

            return Inertia::render('PropsLocal/UntypedInEachRender', $props);
        }

        return Inertia::render('PropsLocal/UntypedInEachRender', $props + ['k' => 1]);
    }

    /** Renders such a local, beside a render that sends the key as `null`. */
    public function untypedInTwoBesideNull(Request $request): Response
    {
        if ($request->boolean('y')) {
            return Inertia::render('PropsLocal/UntypedInTwoBesideNull', ['heading' => 'y', 'filters' => null]);
        }

        $props = ['heading' => 'x', 'total' => 1];
        $props['filters'] = $request->input('u');

        if ($request->boolean('x')) {
            $props['late'] = 1;

            return Inertia::render('PropsLocal/UntypedInTwoBesideNull', $props);
        }

        return Inertia::render('PropsLocal/UntypedInTwoBesideNull', $props + ['k' => 1]);
    }

    /** Renders a local a block gives an int key no reading types, beside another render's int key holding `null`. */
    public function intKeyBesideNull(Request $request): Response
    {
        if ($request->boolean('x')) {
            $props = ['heading' => 'x'];
            $props[42] = $request->input('u');

            return Inertia::render('PropsLocal/IntKeyBesideNull', $props);
        }

        return Inertia::render('PropsLocal/IntKeyBesideNull', ['heading' => 'y', 7 => null]);
    }

    /** Renders a local a block gives an int key no reading types, beside another render's typed int key. */
    public function intKeyBesideTyped(Request $request): Response
    {
        if ($request->boolean('x')) {
            $props = ['heading' => 'x'];
            $props[42] = $request->input('u');

            return Inertia::render('PropsLocal/IntKeyBesideTyped', $props);
        }

        return Inertia::render('PropsLocal/IntKeyBesideTyped', ['heading' => 'y', 7 => 1]);
    }

    /** Renders the search a block reads from the request, beside a render that sends no search. */
    public function searchInBlock(Request $request): Response
    {
        if ($request->filled('search')) {
            $props = ['heading' => 'Results'];
            $props['search'] = $request->input('search');

            return Inertia::render('PropsLocal/SearchInBlock', $props);
        }

        return Inertia::render('PropsLocal/SearchInBlock', ['heading' => 'All', 'search' => null]);
    }

    /** Renders the `+` of two locals a block gives keys no reading types, beside a render that sends one as `null`. */
    public function plusUntypedBesideNull(Request $request): Response
    {
        if ($request->boolean('x')) {
            $props = ['heading' => 'x'];
            $props['n'] = $request->input('u');
            $extra = ['m' => 1];
            $extra['m2'] = $request->input('v');

            return Inertia::render('PropsLocal/PlusUntypedBesideNull', $props + $extra);
        }

        return Inertia::render('PropsLocal/PlusUntypedBesideNull', ['heading' => 'y', 'n' => 1, 'm' => 2, 'm2' => null]);
    }

    /** Renders the `+` of a local holding a helper's value and one holding a key a render beside sends as `null`. */
    public function plusWarnedBesideNull(Request $request): Response
    {
        if ($request->boolean('x')) {
            $props = ['heading' => 'x'];
            $props['g'] = $this->countOrInput($request);
            $props['n'] = $request->input('u');
            $extra = ['m' => 1];
            $extra['m2'] = $request->input('v');

            return Inertia::render('PropsLocal/PlusWarnedBesideNull', $props + $extra);
        }

        return Inertia::render('PropsLocal/PlusWarnedBesideNull', ['heading' => 'y', 'n' => 1, 'g' => 1, 'm' => 2, 'm2' => null]);
    }

    /** Renders a dotted key a block reads from the request, beside a render that sends the filters it unpacks into. */
    public function dottedUntypedBesideNull(Request $request): Response
    {
        if ($request->boolean('x')) {
            $props = ['heading' => 'x'];
            $props['filters.search'] = $request->input('u');

            return Inertia::render('PropsLocal/DottedUntypedBesideNull', $props);
        }

        return Inertia::render('PropsLocal/DottedUntypedBesideNull', ['heading' => 'y', 'filters' => ['search' => null]]);
    }

    /** Renders a local spread through a ternary in a block that gives it a key no reading types. */
    public function conditionalSpreadInBlock(Request $request): Response
    {
        if ($request->boolean('x')) {
            $props = ['heading' => 'x'];
            $props['n'] = $request->input('u');

            return Inertia::render('PropsLocal/ConditionalSpreadInBlock', ['heading' => 'x', ...($request->boolean('y') ? $props : [])]);
        }

        return Inertia::render('PropsLocal/ConditionalSpreadInBlock', ['heading' => 'y', 'n' => 1]);
    }

    /** Renders a local whose filters a block builds from the request, beside a render that types them. */
    public function filtersInBlock(Request $request): Response
    {
        if ($request->boolean('x')) {
            $props = ['heading' => 'x'];
            $props['filters'] = ['search' => $request->input('search'), 'page' => 1];

            return Inertia::render('PropsLocal/FiltersInBlock', $props);
        }

        return Inertia::render('PropsLocal/FiltersInBlock', ['heading' => 'y', 'filters' => ['search' => 'a', 'page' => 2]]);
    }

    /** Renders a local assigned only in a block whose other branch throws. */
    public function inBlock(Request $request): Response
    {
        if ($request->boolean('x')) {
            $props = ['heading' => 'x', 'n' => 1];
        } else {
            throw new NotFoundHttpException;
        }

        return Inertia::render('PropsLocal/InBlock', $props);
    }

    /** Renders a local each arm of an `if` assigns its own keys. */
    public function joined(Request $request): Response
    {
        if ($request->boolean('full')) {
            $props = ['heading' => 'full', 'n' => 1];
        } else {
            $props = ['heading' => 'short'];
        }

        return Inertia::render('PropsLocal/Joined', $props);
    }

    /** Renders a block-assigned local joined with a literal by `+`. */
    public function plus(Request $request): Response
    {
        if ($request->boolean('x')) {
            $base = ['a' => 1];
        } else {
            $base = ['a' => 2];
        }

        return Inertia::render('PropsLocal/Plus', $base + ['k' => 1]);
    }

    /** Renders a prop joining a block-assigned local with a literal by `+`. */
    public function plusProp(Request $request): Response
    {
        if ($request->boolean('x')) {
            $base = ['a' => 1];
        } else {
            $base = ['a' => 2];
        }

        return Inertia::render('PropsLocal/PlusProp', ['merged' => $base + ['k' => 1]]);
    }

    /**
     * Renders a prop joining, by `+`, a parameter's write that reads the parameter with a literal.
     *
     * @param  array<string, mixed>  $opts
     */
    public function plusParamSelf(Request $request, array $opts = []): Response
    {
        $opts = ['a' => $opts['a'] ?? 1];

        return Inertia::render('PropsLocal/PlusParamSelf', ['m' => $opts + ['k' => 1]]);
    }

    /** Renders a local the action writes again after the render call. */
    public function late(): Response
    {
        $props = ['heading' => 'x'];
        $page = Inertia::render('PropsLocal/Late', $props);
        $props['late'] = 1;

        return $page;
    }

    /** Renders a local a loop writes keys into. */
    public function looped(): Response
    {
        $props = ['heading' => 'x'];

        foreach ([1, 2] as $id) {
            $props["k{$id}"] = $id;
        }

        return Inertia::render('PropsLocal/Looped', $props);
    }

    /** Renders a `+` whose left side holds its key only when the request asks; otherwise the right side's lands. */
    public function plusOptional(Request $request): Response
    {
        $base = [];

        if ($request->boolean('x')) {
            $base['a'] = 1;
        }

        return Inertia::render('PropsLocal/PlusOptional', $base + ['a' => 'x']);
    }

    /** Renders a local whose key a block may set, which `??=` fills otherwise. */
    public function coalesceAssigned(Request $request): Response
    {
        $props = ['heading' => 'x'];

        if ($request->boolean('x')) {
            $props['a'] = 1;
        }

        $props['a'] ??= 'none';

        return Inertia::render('PropsLocal/CoalesceAssigned', $props);
    }

    /** Renders a local whose key holds an optional prop, which `??=` keeps, since it is not null. */
    public function coalesceOptionalProp(): Response
    {
        $props = ['heading' => 'x', 'a' => Inertia::optional(fn (): int => 1)];
        $props['a'] ??= 'none';

        return Inertia::render('PropsLocal/CoalesceOptionalProp', $props);
    }

    /** Renders a local whose key holds a deferred prop, which `??=` keeps, since it is not null. */
    public function coalesceDeferProp(): Response
    {
        $props = ['heading' => 'x', 'a' => Inertia::defer(fn (): int => 1)];
        $props['a'] ??= 'none';

        return Inertia::render('PropsLocal/CoalesceDeferProp', $props);
    }

    /** Renders a local whose key holds a closure resolving to null, which `??=` keeps, as the closure is not null. */
    public function coalesceClosureNull(): Response
    {
        $props = ['heading' => 'x', 'a' => fn () => null];
        $props['a'] ??= 'none';

        return Inertia::render('PropsLocal/CoalesceClosureNull', $props);
    }

    /** Renders a local whose key holds a closure that may resolve to null, which `??=` keeps. */
    public function coalesceClosureNullable(Request $request): Response
    {
        $props = ['heading' => 'x', 'a' => fn (): ?int => $request->boolean('x') ? 1 : null];
        $props['a'] ??= 'none';

        return Inertia::render('PropsLocal/CoalesceClosureNullable', $props);
    }

    /** Renders a local whose key holds an optional prop that may resolve to null, which `??=` keeps. */
    public function coalesceOptionalNullable(Request $request): Response
    {
        $props = ['heading' => 'x', 'a' => Inertia::optional(fn (): ?int => $request->boolean('x') ? 1 : null)];
        $props['a'] ??= 'none';

        return Inertia::render('PropsLocal/CoalesceOptionalNullable', $props);
    }

    /** Renders a local whose key holds a deferred prop that may resolve to null, which `??=` keeps. */
    public function coalesceDeferNullable(Request $request): Response
    {
        $props = ['heading' => 'x', 'a' => Inertia::defer(fn (): ?int => $request->boolean('x') ? 1 : null)];
        $props['a'] ??= 'none';

        return Inertia::render('PropsLocal/CoalesceDeferNullable', $props);
    }

    /** Renders a local whose key holds an optional prop resolving to null, which `??=` keeps. */
    public function coalesceOptionalOnlyNull(): Response
    {
        $props = ['heading' => 'x', 'a' => Inertia::optional(fn () => null)];
        $props['a'] ??= 'none';

        return Inertia::render('PropsLocal/CoalesceOptionalOnlyNull', $props);
    }

    /** Renders a local whose key a block may set to a closure resolving to null, which `??=` fills otherwise. */
    public function coalesceClosureInBlock(Request $request): Response
    {
        $props = ['heading' => 'x'];

        if ($request->boolean('x')) {
            $props['a'] = fn (): ?int => null;
        }

        $props['a'] ??= 'none';

        return Inertia::render('PropsLocal/CoalesceClosureInBlock', $props);
    }

    /** Renders a local whose key holds a closure on one branch and null on the other, which `??=` fills. */
    public function coalesceClosureOrNull(Request $request): Response
    {
        $props = ['heading' => 'x'];

        if ($request->boolean('x')) {
            $props['a'] = fn (): int => 1;
        } else {
            $props['a'] = null;
        }

        $props['a'] ??= 'none';

        return Inertia::render('PropsLocal/CoalesceClosureOrNull', $props);
    }

    /** Renders a local whose key a block may set to a closure, which `??=` fills with null, a string, then a number. */
    public function coalesceClosureRepeated(Request $request): Response
    {
        $props = ['heading' => 'x'];

        if ($request->boolean('x')) {
            $props['a'] = fn (): ?int => null;
        }

        $props['a'] ??= null;
        $props['a'] ??= 'none';
        $props['a'] ??= 0;

        return Inertia::render('PropsLocal/CoalesceClosureRepeated', $props);
    }

    /** Renders a local whose key holds a local's closure that may resolve to null, which `??=` keeps. */
    public function coalesceClosureLocal(Request $request): Response
    {
        $f = fn (): ?int => $request->boolean('x') ? 1 : null;
        $props = ['heading' => 'x'];
        $props['a'] = $f;
        $props['a'] ??= 'none';

        return Inertia::render('PropsLocal/CoalesceClosureLocal', $props);
    }

    /** Renders a local whose key holds a `new` optional prop over a closure that may resolve to null, then `??=`. */
    public function newOptionalProp(Request $request): Response
    {
        $props = ['heading' => 'x'];
        $props['a'] = new OptionalProp(fn (): ?int => $request->boolean('x') ? 1 : null);
        $props['a'] ??= 'none';

        return Inertia::render('PropsLocal/NewOptionalProp', $props);
    }

    /** Renders a local whose key holds a `new` optional prop over a closure that may resolve to null. */
    public function newOptionalPropPlain(Request $request): Response
    {
        $props = ['heading' => 'x'];
        $props['a'] = new OptionalProp(fn (): ?int => $request->boolean('x') ? 1 : null);

        return Inertia::render('PropsLocal/NewOptionalPropPlain', $props);
    }

    /** Renders the literal the newOptionalPropPlain() local builds. */
    public function newOptionalLiteral(Request $request): Response
    {
        return Inertia::render('PropsLocal/NewOptionalLiteral', [
            'heading' => 'x',
            'a' => new OptionalProp(fn (): ?int => $request->boolean('x') ? 1 : null),
        ]);
    }

    /** Renders a local whose key holds `??` over a local closure that may resolve to null, which `??=` keeps. */
    public function coalesceObjectLeft(Request $request): Response
    {
        $f = fn (): ?int => $request->boolean('x') ? 1 : null;
        $props = ['heading' => 'x'];
        $props['a'] = $f ?? 5;
        $props['a'] ??= 'none';

        return Inertia::render('PropsLocal/CoalesceObjectLeft', $props);
    }

    /** Renders a local whose key holds `??` over a local closure that may resolve to null. */
    public function coalesceObjectLeftPlain(Request $request): Response
    {
        $f = fn (): ?int => $request->boolean('x') ? 1 : null;
        $props = ['heading' => 'x'];
        $props['a'] = $f ?? 5;

        return Inertia::render('PropsLocal/CoalesceObjectLeftPlain', $props);
    }

    /** Renders a local whose key holds a first-class callable resolving to null, which `??=` keeps. */
    public function coalesceFirstClassNullable(): Response
    {
        $props = ['heading' => 'x'];
        $props['a'] = $this->maybe(...);
        $props['a'] ??= 'none';

        return Inertia::render('PropsLocal/CoalesceFirstClassNullable', $props);
    }

    /** Renders a local whose key holds an always prop over a value that may be null, which `??=` keeps. */
    public function coalesceAlwaysNullable(): Response
    {
        $props = ['heading' => 'x', 'a' => Inertia::always($this->maybe())];
        $props['a'] ??= 'none';

        return Inertia::render('PropsLocal/CoalesceAlwaysNullable', $props);
    }

    /** Renders a local whose key holds a closure on either arm of a ternary, which `??=` keeps. */
    public function coalesceTernaryClosures(Request $request): Response
    {
        $props = ['heading' => 'x'];
        $props['a'] = $request->boolean('x') ? fn (): ?int => null : fn (): int => 1;
        $props['a'] ??= 'none';

        return Inertia::render('PropsLocal/CoalesceTernaryClosures', $props);
    }

    /** Renders a local whose key holds a closure on one arm of a ternary and null on the other, which `??=` fills. */
    public function coalesceTernaryClosureOrNull(Request $request): Response
    {
        $props = ['heading' => 'x'];
        $props['a'] = $request->boolean('x') ? fn (): ?int => null : null;
        $props['a'] ??= 'none';

        return Inertia::render('PropsLocal/CoalesceTernaryClosureOrNull', $props);
    }

    /** Renders a local whose key holds a local holding a closure on one arm of a ternary and null on the other. */
    public function coalesceLocalTernary(Request $request): Response
    {
        $f = $request->boolean('x') ? fn (): ?int => null : null;
        $props = ['heading' => 'x'];
        $props['a'] = $f;
        $props['a'] ??= 'none';

        return Inertia::render('PropsLocal/CoalesceLocalTernary', $props);
    }

    /** Renders a local whose key holds a closure that never resolves to null on one arm and null on the other. */
    public function coalesceTernaryIntClosureOrNull(Request $request): Response
    {
        $props = ['heading' => 'x'];
        $props['a'] = $request->boolean('x') ? fn (): int => 1 : null;
        $props['a'] ??= 'none';

        return Inertia::render('PropsLocal/CoalesceTernaryIntClosureOrNull', $props);
    }

    /** Renders a local whose key holds a request field or, where it is missing, a closure, which `??=` may fill. */
    public function coalesceFieldOrClosure(Request $request): Response
    {
        $props = ['heading' => 'x'];
        $props['a'] = $request->input('q') ?? fn (): ?int => null;
        $props['a'] ??= 'none';

        return Inertia::render('PropsLocal/CoalesceFieldOrClosure', $props);
    }

    /** Renders a local whose key holds a closure on every arm of a `match`, which `??=` keeps. */
    public function coalesceMatchClosures(Request $request): Response
    {
        $props = ['heading' => 'x'];
        $props['a'] = match ($request->input('k')) {
            'a' => fn (): ?int => null,
            default => fn (): int => 1,
        };
        $props['a'] ??= 'none';

        return Inertia::render('PropsLocal/CoalesceMatchClosures', $props);
    }

    /** Renders a local whose key holds true or, past `?:`, a closure resolving to null, which `??=` may fill. */
    public function coalesceTrueOrClosure(Request $request): Response
    {
        $props = ['heading' => 'x'];
        $props['a'] = $request->boolean('x') ?: fn (): ?int => null;
        $props['a'] ??= 'none';

        return Inertia::render('PropsLocal/CoalesceTrueOrClosure', $props);
    }

    /** Renders a literal local's key it lacks, which `??=` fills. */
    public function coalesceUnheld(): Response
    {
        $props = ['heading' => 'x'];
        $props['a'] ??= 'none';

        return Inertia::render('PropsLocal/CoalesceUnheld', $props);
    }

    /** Renders a local spreading a declared array whose shape names fewer keys than it holds, then a `??=` of one. */
    public function coalesceDeclaredSpread(): Response
    {
        $props = ['heading' => 'x', ...$this->defaults];
        $props['k'] ??= 'none';

        return Inertia::render('PropsLocal/CoalesceDeclaredSpread', $props);
    }

    /** Renders a local's key `??=` fills with a number, which a later `.=` makes a string. */
    public function coalesceThenConcat(): Response
    {
        $props = ['heading' => 'x'];
        $props['a'] ??= 0;
        $props['a'] .= 'x';

        return Inertia::render('PropsLocal/CoalesceThenConcat', $props);
    }

    /** Renders a local whose `??=` fills one key while a later `.=` makes another key a string. */
    public function coalesceThenSiblingConcat(): Response
    {
        $props = ['heading' => 'x', 'count' => 1];
        $props['a'] ??= 0;
        $props['count'] .= 'x';

        return Inertia::render('PropsLocal/CoalesceThenSiblingConcat', $props);
    }

    /** Renders a local's key `??=` fills, which a reference an array item took before the local's literal rewrites. */
    public function coalesceThenRefItem(): Response
    {
        $refs = [&$props];
        $props = ['heading' => 'x'];
        $props['a'] ??= 0;
        $refs[0]['a'] = 'x';

        return Inertia::render('PropsLocal/CoalesceThenRefItem', $props);
    }

    /** Renders a local's key `??=` fills, which a callee `call_user_func_array()` passes it by reference rewrites. */
    public function coalesceThenCallUserFuncArray(): Response
    {
        $props = ['heading' => 'x'];
        $props['a'] ??= 0;
        call_user_func_array([$this, 'fillA'], [&$props]);

        return Inertia::render('PropsLocal/CoalesceThenCallUserFuncArray', $props);
    }

    /** Renders a local's key `??=` fills, which a chained write rewrites inside another key's value. */
    public function coalesceThenChainedWrite(): Response
    {
        $props = ['heading' => 'x'];
        $props['a'] ??= 0;
        $props['m'] = $props['a'] = 'x';

        return Inertia::render('PropsLocal/CoalesceThenChainedWrite', $props);
    }

    /** Renders a local's key `??=` fills, which extract() then overwrites. */
    public function coalesceThenExtract(): Response
    {
        $props = ['heading' => 'x'];
        $props['a'] ??= 0;
        extract(['props' => ['heading' => 'x', 'a' => 'x']]);

        return Inertia::render('PropsLocal/CoalesceThenExtract', $props);
    }

    /** Renders a copy of a local a by-reference method sets a key of, which `??=` then fills. */
    public function coalesceHandedLocal(): Response
    {
        $base = ['heading' => 'x'];
        $self = $this;
        $self->fillA($base);
        $props = $base;
        $props['a'] ??= 0;

        return Inertia::render('PropsLocal/CoalesceHandedLocal', $props);
    }

    /** Renders a local's key `??=` fills, which the response's `with()` then sets again. */
    public function coalesceThenWith(): Response
    {
        $props = ['heading' => 'x'];
        $props['a'] ??= 'none';

        return Inertia::render('PropsLocal/CoalesceThenWith', $props)->with('a', 5);
    }

    /** Renders a local's key `??=` fills into a response stored first, whose `with()` then sets the key again. */
    public function coalesceThenStoredWith(): Response
    {
        $props = ['heading' => 'x'];
        $props['a'] ??= 'none';
        $response = Inertia::render('PropsLocal/CoalesceThenStoredWith', $props);
        $response->with('a', 5);

        return $response;
    }

    /** Renders a declared property on a guard, else a local's key `??=` fills. */
    public function coalesceGuardDeclaredRender(Request $request): Response
    {
        if ($request->boolean('x')) {
            return Inertia::render('PropsLocal/CoalesceGuardDeclaredRender', $this->defaults);
        }

        $props = ['heading' => 'x'];
        $props['k'] ??= 'none';

        return Inertia::render('PropsLocal/CoalesceGuardDeclaredRender', $props);
    }

    /** Renders a literal on a guard, else a local's key `??=` fills, which the render join reads whole. */
    public function coalesceGuardLiteralRender(Request $request): Response
    {
        if ($request->boolean('x')) {
            return Inertia::render('PropsLocal/CoalesceGuardLiteralRender', ['heading' => 'y', 'k' => 5]);
        }

        $props = ['heading' => 'x'];
        $props['k'] ??= 'none';

        return Inertia::render('PropsLocal/CoalesceGuardLiteralRender', $props);
    }

    /** Renders a local whose key a block may set, which a write reading the local itself fills otherwise. */
    public function coalesceSelfRead(Request $request): Response
    {
        $props = ['heading' => 'x'];

        if ($request->boolean('x')) {
            $props['a'] = 1;
        }

        $props['a'] = $props['a'] ?? 'none';

        return Inertia::render('PropsLocal/CoalesceSelfRead', $props);
    }

    /** Renders a local whose key a loop may set to a value no reading types, which `??=` fills otherwise. */
    public function loopedCoalesce(Request $request): Response
    {
        $props = ['heading' => 'x'];

        foreach ($request->boolean('x') ? [1] : [] as $id) {
            $props['a'] = $id;
        }

        $props['a'] ??= 'none';

        return Inertia::render('PropsLocal/LoopedCoalesce', $props);
    }

    /** Renders a local whose key a write fills from a key a loop may set to a value no reading types. */
    public function loopedSelfRead(Request $request): Response
    {
        $props = ['heading' => 'x'];

        foreach ($request->boolean('x') ? [1] : [] as $id) {
            $props['a'] = $id;
        }

        $props['b'] = $props['a'] ?? 'none';

        return Inertia::render('PropsLocal/LoopedSelfRead', $props);
    }

    /** Renders a local replaced by a literal that reads a key a block may have set on the local before. */
    public function selfReplaced(Request $request): Response
    {
        $props = ['heading' => 'x'];

        if ($request->boolean('x')) {
            $props['a'] = 1;
        }

        $props = ['a' => $props['a'] ?? 'none'];

        return Inertia::render('PropsLocal/SelfReplaced', $props);
    }

    /** Renders a `+` whose left side holds keys a loop names, one of which the right side names too. */
    public function loopedPlus(): Response
    {
        $props = ['heading' => 'x'];

        foreach ([1, 2] as $id) {
            $props["k{$id}"] = $id;
        }

        return Inertia::render('PropsLocal/LoopedPlus', $props + ['k1' => 'x']);
    }

    /** Renders a local a `+=` adds a key to that a block may have set first. */
    public function plusAssigned(Request $request): Response
    {
        $props = ['heading' => 'x'];

        if ($request->boolean('x')) {
            $props['a'] = 1;
        }

        $props += ['a' => 'none'];

        return Inertia::render('PropsLocal/PlusAssigned', $props);
    }

    /** Renders a local a ternary with an empty arm sets, then a key every request sends (GH-161 B2r ip9). */
    public function ternaryThenKey(Request $request): Response
    {
        $props = $request->boolean('x') ? ['a' => 1] : [];
        $props['n'] = 1;

        return Inertia::render('PropsLocal/TernaryThenKey', $props);
    }

    /** Renders a `??=` fill beside a ternary one arm of which no join reads (GH-161 B2r §14 pgK1). */
    public function refusedJoinBesideFill(Request $request): Response
    {
        $m = ['a' => 1];
        $m['k'] ??= 'z';
        $x = $request->boolean('x') ? ['b' => 1] : $this->opaque();
        $x['n'] = 1;

        return Inertia::render('PropsLocal/RefusedJoinBesideFill', ['m' => $m, 'x' => $x]);
    }

    /** Renders a copy of a local each branch of an `if` writes, then a key (GH-161 B2r §15 jp3). */
    public function joinedThenKey(Request $request): Response
    {
        if ($request->boolean('x')) {
            $d = ['a' => 1];
        } else {
            $d = ['a' => 's'];
        }

        $e = $d;
        $e['c'] = 1;

        return Inertia::render('PropsLocal/JoinedThenKey', $e);
    }

    /** Renders a filter the session may hold, trimmed from itself, held by a props local (GH-161 PR #192 round 5). */
    public function savedFilters(Request $request): Response
    {
        $filters = $request->boolean('saved') ? $this->saved() : ['search' => ' a '];
        $filters['page'] = 1;
        $filters['search'] = trim($filters['search'] ?? '');
        $props = ['heading' => 'x', 'total' => 1];
        $props['filters'] = $filters;

        return Inertia::render('PropsLocal/SavedFilters', $props);
    }

    /** Renders such a filter merged over its defaults (GH-161 PR #192 round 5). */
    public function mergedDefaults(): Response
    {
        $filters = array_merge(['search' => ' a '], $this->saved());
        $filters['page'] = 1;
        $filters['search'] = trim($filters['search'] ?? '');
        $props = ['heading' => 'x', 'total' => 1];
        $props['filters'] = $filters;

        return Inertia::render('PropsLocal/MergedDefaults', $props);
    }

    /** Renders a `+` of props that hold a helper's unread spread (GH-161 PR #192 round 5). */
    public function plusUnread(Request $request): Response
    {
        $filters = $request->boolean('saved') ? $this->loose() : ['search' => 'a'];
        $filters['page'] = 1;
        $props = ['heading' => 'x', 'total' => 1];
        $props['filters'] = $filters;

        return Inertia::render('PropsLocal/PlusUnread', $props + ['k' => 1]);
    }

    /** Renders filters a helper returns one of two arrays of, one defaulted from itself (GH-161 PR #192 round 5). */
    public function rememberedFilters(Request $request): Response
    {
        $filters = $this->remembered($request);
        $filters['sort'] = $filters['sort'] ?? 'name';
        $props = ['heading' => 'x', 'total' => 1];
        $props['filters'] = $filters;

        return Inertia::render('PropsLocal/RememberedFilters', $props);
    }

    /** Renders such filters in a block, the session's own under one key (GH-161 PR #192 round 5). */
    public function filtersInExitingBlock(Request $request): Response
    {
        $filters = [...$this->remembered($request), 'page' => 1];
        $filters['saved'] = $this->saved();
        $props = ['heading' => 'x', 'total' => 1];
        $props['filters'] = $filters;

        if ($request->boolean('x')) {
            $props['late'] = 1;

            return Inertia::render('PropsLocal/FiltersInExitingBlock', $props);
        }

        return Inertia::render('PropsLocal/FiltersInExitingBlock', ['heading' => 'y', 'total' => 2]);
    }

    /** Renders filters defaulted from themselves, or another page's row a helper returns (GH-161 PR #192 round 5). */
    public function filtersBesideRow(Request $request): Response
    {
        $filters = $this->remembered($request);
        $filters['sort'] = $filters['sort'] ?? 'name';
        $props = ['heading' => 'x'];
        $props['filters'] = $filters;

        if ($request->boolean('x')) {
            $row = $this->remembered($request);
            $row['id'] = 1;

            return Inertia::render('PropsLocal/Row', ['row' => $row]);
        }

        return Inertia::render('PropsLocal/FiltersBesideRow', $props);
    }

    /** Renders filters past a default in a block, beside a page that adds a key to them (GH-161 PR #192 round 5). */
    public function previewedFilters(Request $request): Response
    {
        $filters = ['search' => 'a'];
        $filters['page'] ??= 1;
        $filters['sort'] = $request->input('sort');
        $props = ['heading' => 'x', 'total' => 1];
        $props['filters'] = $filters;

        if ($request->boolean('x')) {
            $props['late'] = 1;

            return Inertia::render('PropsLocal/Preview', $props);
        }

        return Inertia::render('PropsLocal/PreviewedFilters', $props + ['k' => 1]);
    }

    /** Adds a key to props holding filters written whole again past a ternary (GH-161 PR #192 round 5). */
    public function plusReplacedFilters(Request $request): Response
    {
        $filters = $request->boolean('saved') ? ['page' => 2] : ['search' => 'a'];

        $filters = ['page' => 1, 'sort' => null];
        $filters = [...$filters, 'per' => 10];
        $filters['sort'] ??= count($filters);
        $props = ['heading' => 'x', 'total' => 1];
        $props['filters'] = $filters;

        return Inertia::render('PropsLocal/PlusReplacedFilters', $props + ['k' => 1]);
    }

    /** Renders filters only a join reads, beside a `+` whose left spreads itself past a key and goes unread (#192). */
    public function plusSelfSpreadBesideRows(Request $request): Response
    {
        $filters = $request->boolean('saved') ? ['page' => 2] : ['search' => 'a'];
        $filters['n'] = count($filters);
        $props = ['heading' => 'x', 'total' => 1];
        $props = ['filters' => $filters, ...$props];

        if ($request->boolean('x')) {
            return Inertia::render('PropsLocal/Rows', ['heading' => 'y', 'row' => $filters]);
        }

        return Inertia::render('PropsLocal/PlusSelfSpread', $props + ['k' => 1]);
    }

    /** Adds a key to props that spread the session's filters below a key, where they hide none (GH-161 PR #192). */
    public function plusSpreadBelowKey(): Response
    {
        $props = ['heading' => 'x', 'filters' => [...$this->saved(), 'page' => 1]];

        return Inertia::render('PropsLocal/PlusSpreadBelowKey', $props + ['k' => 1]);
    }

    /** Adds a key to such props, the spread in a literal an `array_merge()` lays. */
    public function plusMergedBelowKey(): Response
    {
        $props = array_merge(['heading' => 'x'], ['filters' => [...$this->saved(), 'page' => 1]]);

        return Inertia::render('PropsLocal/PlusMergedBelowKey', $props + ['k' => 1]);
    }

    /** Adds a key to the session's filters, which may hold it (GH-161 PR #192). */
    public function plusOpenLiteral(): Response
    {
        return Inertia::render('PropsLocal/PlusOpenLiteral', [...$this->saved()] + ['k' => 1]);
    }

    /** Adds a key to a merge of those filters. */
    public function plusOpenMerge(): Response
    {
        return Inertia::render('PropsLocal/PlusOpenMerge', array_merge($this->saved(), ['a' => 1]) + ['k' => 1]);
    }

    /** Adds a key to a spread of a helper that spreads them. */
    public function plusOpenHelper(): Response
    {
        return Inertia::render('PropsLocal/PlusOpenHelper', [...$this->loose(), 'a' => 1] + ['k' => 1]);
    }

    /** Adds a key to a local that spreads them. */
    public function plusOpenLocal(): Response
    {
        $props = ['a' => 1, ...$this->saved()];

        return Inertia::render('PropsLocal/PlusOpenLocal', $props + ['k' => 1]);
    }

    /** Adds a key to props that hold such a helper's array below a key first, then spread it. */
    public function plusOpenBelowAndBeside(): Response
    {
        $props = ['filters' => $this->loose()];
        $props = [...$props, ...$this->loose()];

        return Inertia::render('PropsLocal/PlusOpenBelowAndBeside', $props + ['k' => 1]);
    }

    /** Adds a key to a spread of the value of a key that holds them, whose type names none of theirs. */
    public function plusOpenKeyValue(): Response
    {
        $saved = ['filters' => [...$this->saved(), 'page' => 1]];
        $props = [...$saved['filters'], 'a' => 1];

        return Inertia::render('PropsLocal/PlusOpenKeyValue', $props + ['k' => 1]);
    }

    /** Adds a key to props an unpacked literal of those filters is spread into, past a key that holds them. */
    public function plusOpenSpreadLiteral(): Response
    {
        $props = ['filters' => [...$this->saved()], ...['a' => 1, ...$this->saved()]];

        return Inertia::render('PropsLocal/PlusOpenSpreadLiteral', $props + ['k' => 1]);
    }

    /** Adds a key to props that replace themselves with the value of a key holding those filters (GH-161 PR #192). */
    public function plusTakenKey(): Response
    {
        $props = ['heading' => 'x', 'filters' => [...$this->saved(), 'page' => 1]];
        $props = [...$props['filters'], 'a' => 1];

        return Inertia::render('PropsLocal/PlusTakenKey', $props + ['k' => 1]);
    }

    /** Adds a key to props a helper builds, adding such a value to them with `+=`. */
    public function plusTakenKeyAdded(): Response
    {
        return Inertia::render('PropsLocal/PlusTakenKeyAdded', [...$this->opened()] + ['k' => 1]);
    }

    /** Adds a key to props that take such a value through a second key of theirs. */
    public function plusTakenSecondKey(): Response
    {
        $props = ['heading' => 'x', 'filters' => [...$this->saved(), 'page' => 1]];
        $props['query'] = $props['filters'];
        $props = [...$props['query'], 'a' => 1];

        return Inertia::render('PropsLocal/PlusTakenSecondKey', $props + ['k' => 1]);
    }

    /** Adds a key to props that take such a value to another key, where it hides none. */
    public function plusTakenBelowKey(): Response
    {
        $props = ['heading' => 'x', 'filters' => [...$this->saved(), 'page' => 1]];
        $props = ['query' => $props['filters'], 'a' => 1];

        return Inertia::render('PropsLocal/PlusTakenBelowKey', $props + ['k' => 1]);
    }

    /** Adds a key to props that replace themselves with the value of a key whose every key is read. */
    public function plusTakenClosedKey(): Response
    {
        $props = ['heading' => 'x', 'filters' => ['page' => 1]];
        $props = [...$props['filters'], 'a' => 1];

        return Inertia::render('PropsLocal/PlusTakenClosedKey', $props + ['k' => 1]);
    }

    /** Adds a key to props that replace themselves in each turn of a loop with what the last one left below a key. */
    public function plusTakenByLoop(): Response
    {
        $props = ['heading' => 'x', 'filters' => ['page' => 0]];

        for ($turn = 0; $turn < 2; $turn++) {
            $props = [...$props['filters'], 'n' => $turn];
            $props['filters'] = [...$this->saved(), 'page' => 1];
        }

        return Inertia::render('PropsLocal/PlusTakenByLoop', $props + ['k' => 1]);
    }

    /** Adds a key to the filters a helper takes as a parameter and spreads into themselves (GH-161 PR #192 round 9). */
    public function plusOpenParameter(): Response
    {
        return Inertia::render('PropsLocal/PlusOpenParameter', [...$this->paged($this->saved())] + ['k' => 1]);
    }

    /** Adds a key to such filters, the helper's docblock naming none of the keys they hold. */
    public function plusOpenTypedParameter(): Response
    {
        $props = $this->pagedFrom($this->saved());
        $props = [...$props, 'a' => 1];

        return Inertia::render('PropsLocal/PlusOpenTypedParameter', $props + ['k' => 1]);
    }

    /** Adds a key to props that spread themselves and, beside, such filters. */
    public function plusOpenBesideOwnSpread(): Response
    {
        $props = ['heading' => 'x'];
        $props = [...$props, ...$this->pagedFrom($this->saved())];

        return Inertia::render('PropsLocal/PlusOpenBesideOwnSpread', $props + ['k' => 1]);
    }

    /** Adds a key to props that spread themselves, the session's filters below a key (GH-161 PR #192 round 9). */
    public function plusOwnSpreadBelowKey(): Response
    {
        $props = ['heading' => 'x', 'filters' => [...$this->saved(), 'page' => 1]];
        $props = [...$props, 'n' => 1];

        return Inertia::render('PropsLocal/PlusOwnSpreadBelowKey', $props + ['k' => 1]);
    }

    /** Adds a key to such props, spread past a key. */
    public function plusOwnSpreadPastKey(): Response
    {
        $props = ['heading' => 'x', 'filters' => [...$this->saved(), 'page' => 1]];
        $props = ['n' => 1, ...$props];

        return Inertia::render('PropsLocal/PlusOwnSpreadPastKey', $props + ['k' => 1]);
    }

    /** Adds a key to such props, spread through a call. */
    public function plusOwnSpreadFiltered(): Response
    {
        $props = ['heading' => 'x', 'filters' => [...$this->saved(), 'page' => 1]];
        $props = [...array_filter($props), 'n' => 1];

        return Inertia::render('PropsLocal/PlusOwnSpreadFiltered', $props + ['k' => 1]);
    }

    /** Adds a helper's props or a guest's to props that spread themselves (GH-161 PR #192 round 9). */
    public function plusHelperArmPastOwnSpread(Request $request): Response
    {
        $props = ['heading' => 'x'];
        $props = [...$props, 'n' => 1];

        return Inertia::render('PropsLocal/PlusHelperArmPastOwnSpread', $props + ($request->boolean('x') ? $this->memberProps() : ['guest' => true]));
    }

    /** Adds one of two literals to such props. */
    public function plusArmsPastOwnSpread(): Response
    {
        $props = ['heading' => 'x'];
        $props = [...$props, 'n' => 1];

        return Inertia::render('PropsLocal/PlusArmsPastOwnSpread', $props + (request()->boolean('x') ? ['m' => 1] : ['guest' => true]));
    }

    /** Adds a key to props that spread themselves twice, each time past keys that are all read. */
    public function plusSpreadTwice(): Response
    {
        $props = ['heading' => 'x'];
        $props = [...$props, 'n' => 1];
        $props = [...$props, 'm' => 1];

        return Inertia::render('PropsLocal/PlusSpreadTwice', $props + ['k' => 1]);
    }

    /** Adds a key to props spread into themselves beside that key, which a local holds (GH-161 PR #192 round 9). */
    public function plusOwnSpreadLocalKey(): Response
    {
        $key = 'k';
        $props = ['heading' => 'x'];
        $props = [...$props, $key => 's'];

        return Inertia::render('PropsLocal/PlusOwnSpreadLocalKey', $props + ['k' => 1]);
    }

    /** Adds a local literal, or a literal in its place, to props spread into themselves. */
    public function plusLocalShortPastOwnSpread(Request $request): Response
    {
        $extra = $request->boolean('x') ? ['m' => 1] : [];
        $props = ['heading' => 'x'];
        $props = [...$props, 'n' => 1];

        return Inertia::render('PropsLocal/PlusLocalShortPastOwnSpread', $props + ($extra ?: ['guest' => true]));
    }

    /** Adds a key to props spread into themselves beside that key, which a call names. */
    public function plusOwnSpreadCallKey(): Response
    {
        $props = ['heading' => 'x'];
        $props = [...$props, $this->slot() => 's'];

        return Inertia::render('PropsLocal/PlusOwnSpreadCallKey', $props + ['k' => 1]);
    }

    /** Adds a key to props whose int key a spread into themselves renumbers. */
    public function plusOwnSpreadIntKey(): Response
    {
        $props = ['heading' => 'x', 7 => 1];
        $props = [...$props, 7 => 's'];

        return Inertia::render('PropsLocal/PlusOwnSpreadIntKey', $props + ['k' => 1]);
    }

    /** Adds a key to a local that holds a helper's props or a guest's (GH-161 PR #192 round 6). */
    public function plusHelperArm(Request $request): Response
    {
        $props = $request->boolean('x')
            ? $this->memberProps()
            : ['guest' => true, 'filters' => [...$request->all(), 'page' => 1]];

        return Inertia::render('PropsLocal/PlusHelperArm', $props + ['k' => 1]);
    }

    /** Adds a key to such a ternary in place. */
    public function plusHelperArmInline(Request $request): Response
    {
        return Inertia::render('PropsLocal/PlusHelperArmInline', ($request->boolean('x')
            ? $this->memberProps()
            : ['guest' => true, 'filters' => [...$request->all(), 'page' => 1]]) + ['k' => 1]);
    }

    /** Adds a key to such a local whose guest's filters the session holds. */
    public function plusHelperArmSession(Request $request): Response
    {
        $props = $request->boolean('x')
            ? $this->memberProps()
            : ['guest' => true, 'filters' => [...$this->saved(), 'page' => 1]];

        return Inertia::render('PropsLocal/PlusHelperArmSession', $props + ['k' => 1]);
    }

    /** Adds a key to a ternary that holds such a ternary, the helper's props in an `array_merge()`. */
    public function plusHelperArmNested(Request $request): Response
    {
        $props = $request->boolean('y') ? ['tour' => 1] : ($request->boolean('x')
            ? array_merge($this->memberProps(), ['z' => 1])
            : ['guest' => true, 'filters' => [...$this->saved(), 'page' => 1]]);

        return Inertia::render('PropsLocal/PlusHelperArmNested', $props + ['k' => 1]);
    }

    /** Adds a key to a helper's props, or a guest's where it gives none. */
    public function plusHelperArmShort(Request $request): Response
    {
        $props = $this->memberProps($request->boolean('x'))
            ?: ['guest' => true, 'filters' => [...$this->saved(), 'page' => 1]];

        return Inertia::render('PropsLocal/PlusHelperArmShort', $props + ['k' => 1]);
    }

    /** Adds a key to a `+` of a ternary that holds a helper's props, whose other side holds the session's filters. */
    public function plusHelperArmBesideFilters(Request $request): Response
    {
        $props = $request->boolean('x') ? $this->memberProps() : ['guest' => true];

        return Inertia::render('PropsLocal/PlusHelperArmBesideFilters', $props + ['filters' => [...$this->saved()]] + ['k' => 1]);
    }

    /** Adds a helper's props or a guest's to the request's filters (GH-161 PR #192 round 6, fix round 2). */
    public function plusHelperArmAdded(Request $request): Response
    {
        return Inertia::render('PropsLocal/PlusHelperArmAdded', ['filters' => [...$request->all(), 'page' => 1]]
            + ($request->boolean('x') ? $this->memberProps() : ['guest' => true]));
    }

    /** Adds a local that holds such a ternary to a local that holds the session's filters. */
    public function plusHelperArmAddedLocal(Request $request): Response
    {
        $props = ['heading' => 'x', 'filters' => [...$this->saved()]];
        $member = $request->boolean('x') ? $this->memberProps() : ['guest' => true];

        return Inertia::render('PropsLocal/PlusHelperArmAddedLocal', $props + $member);
    }

    /** Adds the session's filters and a key, as one operand, to such a ternary. */
    public function plusHelperArmBeforeSum(Request $request): Response
    {
        $props = $request->boolean('x') ? $this->memberProps() : ['guest' => true];

        return Inertia::render('PropsLocal/PlusHelperArmBeforeSum', $props + (['filters' => [...$this->saved()]] + ['k' => 1]));
    }

    /** Adds such a ternary, then a key, to the session's filters. */
    public function plusHelperArmMiddle(Request $request): Response
    {
        $props = $request->boolean('x') ? $this->memberProps() : ['guest' => true];

        return Inertia::render('PropsLocal/PlusHelperArmMiddle', ['filters' => [...$this->saved()]] + $props + ['k' => 1]);
    }

    /** Adds a key, then such a ternary, to the session's filters. */
    public function plusHelperArmLast(Request $request): Response
    {
        $props = $request->boolean('x') ? $this->memberProps() : ['guest' => true];

        return Inertia::render('PropsLocal/PlusHelperArmLast', ['filters' => [...$this->saved()]] + ['k' => 1] + $props);
    }

    /** Adds a key to a guest's props, where a member's request throws. */
    public function plusThrowingArm(): Response
    {
        $props = request()->boolean('x')
            ? throw new RuntimeException('No member here.')
            : ['guest' => true, 'filters' => [...$this->saved(), 'page' => 1]];

        return Inertia::render('PropsLocal/PlusThrowingArm', $props + ['k' => 1]);
    }

    /** Adds a local its block replaces whole, past a helper's props, to the filters (PR #192 round 6, fix round 3). */
    public function plusReplacedOnRight(Request $request): Response
    {
        $props = $request->boolean('y') ? $this->memberProps() : ['guest' => true];

        if ($request->boolean('x')) {
            $props = ['z' => 1];
            $props['n'] = 1;

            return Inertia::render('PropsLocal/PlusReplacedOnRight', ['filters' => [...$request->all(), 'page' => 1]] + $props);
        }

        return Inertia::render('PropsLocal/Plain', ['heading' => 'y']);
    }

    /** Adds the filters to such a local. */
    public function plusReplacedOnLeft(Request $request): Response
    {
        $props = $request->boolean('y') ? $this->memberProps() : ['guest' => true];

        if ($request->boolean('x')) {
            $props = ['z' => 1];
            $props['n'] = 1;

            return Inertia::render('PropsLocal/PlusReplacedOnLeft', $props + ['filters' => [...$request->all(), 'page' => 1]]);
        }

        return Inertia::render('PropsLocal/Plain', ['heading' => 'y']);
    }

    /** Adds the filters, then a key, to such a local. */
    public function plusReplacedFirst(Request $request): Response
    {
        $props = $request->boolean('y') ? $this->memberProps() : ['guest' => true];

        if ($request->boolean('x')) {
            $props = ['z' => 1];
            $props['n'] = 1;

            return Inertia::render('PropsLocal/PlusReplacedFirst', $props + ['filters' => [...$request->all(), 'page' => 1]] + ['k' => 1]);
        }

        return Inertia::render('PropsLocal/Plain', ['heading' => 'y']);
    }

    /** Adds a key to such a local that holds the session's filters. */
    public function plusReplacedHolding(Request $request): Response
    {
        $props = $request->boolean('y') ? $this->memberProps() : ['guest' => true];

        if ($request->boolean('x')) {
            $props = ['z' => 1, 'own' => [...$this->saved(), 'page' => 1]];
            $props['n'] = 1;

            return Inertia::render('PropsLocal/PlusReplacedHolding', $props + ['m' => 1]);
        }

        return Inertia::render('PropsLocal/Plain', ['heading' => 'y']);
    }

    /** Adds such a local to a key. */
    public function plusReplacedHoldingOnRight(Request $request): Response
    {
        $props = $request->boolean('y') ? $this->memberProps() : ['guest' => true];

        if ($request->boolean('x')) {
            $props = ['z' => 1, 'own' => [...$this->saved(), 'page' => 1]];
            $props['n'] = 1;

            return Inertia::render('PropsLocal/PlusReplacedHoldingOnRight', ['m' => 1] + $props);
        }

        return Inertia::render('PropsLocal/Plain', ['heading' => 'y']);
    }

    /** Adds a helper's props, or a spread of the remembered page, to the filters; another page spreads it too. */
    public function plusDeclinedLate(Request $request): Response
    {
        if ($request->boolean('x')) {
            return Inertia::render('PropsLocal/PlusDeclinedLate', ['filters' => [...$request->all(), 'page' => 1]] + (
                $request->boolean('y')
                    ? $this->memberProps()
                    : [...$this->remembered($request), 'size' => $request->boolean('z') ? $request->input('w') : 1]
            ));
        }

        return Inertia::render('PropsLocal/Remembered', [...$this->remembered($request), 'heading' => 'x']);
    }

    /** Adds a sorting with a default to props holding the request's query; another page holds it too (#192 round 7). */
    public function plusFillPastSpread(Request $request): Response
    {
        $props = ['heading' => 'x', 'query' => [...$request->all(), 'page' => 1]];

        if ($request->boolean('x')) {
            return Inertia::render('PropsLocal/PlusFillPastSpread', $props + ['sorting' => $this->sorting()]);
        }

        return Inertia::render('PropsLocal/Sorted', ['heading' => 'y', 'sorting' => $this->sorting()]);
    }

    /** Adds the same, beside a page that spreads it. */
    public function plusFillBesideSpread(Request $request): Response
    {
        $props = ['heading' => 'x', 'query' => [...$request->all(), 'page' => 1]];

        if ($request->boolean('x')) {
            return Inertia::render('PropsLocal/PlusFillBesideSpread', $props + ['sorting' => $this->sorting()]);
        }

        return Inertia::render('PropsLocal/SortedWhole', ['heading' => 'y', ...$this->sorting()]);
    }

    /** Adds the same, then a helper's props, which publish nothing here. */
    public function plusFillThenHelper(Request $request): Response
    {
        $props = ['heading' => 'x', 'query' => [...$request->all(), 'page' => 1]];

        if ($request->boolean('x')) {
            return Inertia::render('PropsLocal/PlusFillThenHelper', $props + ['row' => $this->sorting()] + $this->memberProps());
        }

        return Inertia::render('PropsLocal/Sorted', ['heading' => 'y', 'sorting' => $this->sorting()]);
    }

    /** Adds the same to props that hold no spread. */
    public function plusFill(Request $request): Response
    {
        if ($request->boolean('x')) {
            return Inertia::render('PropsLocal/PlusFill', ['heading' => 'x'] + ['sorting' => $this->sorting()]);
        }

        return Inertia::render('PropsLocal/Sorted', ['heading' => 'y', 'sorting' => $this->sorting()]);
    }

    /** Adds a local of three tables, searched in the block, beside a page that sorts one (#192 round 7, fix 1). */
    public function plusTables(Request $request): Response
    {
        $props = ['orders' => $this->table('o'), 'items' => $this->table('i'), 'users' => $this->table('u')];

        if ($request->boolean('x')) {
            $props['search'] = $request->input('search');

            return Inertia::render('PropsLocal/PlusTables', ['heading' => 'x', 'query' => [...$request->all(), 'page' => 1]] + $props);
        }

        return Inertia::render('PropsLocal/Sorted', ['heading' => 'y', 'sorting' => $this->table('z')]);
    }

    /** Adds eight columns to props holding the request's query, beside the same page. */
    public function plusColumns(Request $request): Response
    {
        if ($request->boolean('x')) {
            return Inertia::render('PropsLocal/PlusColumns', ['heading' => 'x', 'query' => [...$request->all(), 'page' => 1]] + [
                'columns' => [
                    $this->table('a'), $this->table('b'), $this->table('c'), $this->table('d'),
                    $this->table('e'), $this->table('f'), $this->table('g'), $this->table('h'),
                ],
            ]);
        }

        return Inertia::render('PropsLocal/Sorted', ['heading' => 'y', 'sorting' => $this->table('z')]);
    }

    /** Spreads, with no `+`, a local that holds three tables and a search, both written in the block. */
    public function spreadTables(Request $request): Response
    {
        $tables = ['orders' => $this->table('o'), 'items' => $this->table('i'), 'users' => $this->table('u')];
        $tables['filters'] = ['search' => $request->input('search')];

        if ($request->boolean('x')) {
            $tables['open'] = true;
            $props = ['tables' => $tables];
            $props['heading'] = 'x';

            return Inertia::render('PropsLocal/SpreadTables', [...$props, 'page' => 1]);
        }

        return Inertia::render('PropsLocal/Sorted', ['heading' => 'y', 'sorting' => $this->table('z')]);
    }

    /** Adds a key to the same beside the request's keys, any of which may be that key. */
    public function plusFillDeclinedOnLeft(Request $request): Response
    {
        if ($request->boolean('x')) {
            return Inertia::render('PropsLocal/PlusFillDeclinedOnLeft', [...$request->all(), 'sorting' => $this->sorting()] + ['k' => 1]);
        }

        return Inertia::render('PropsLocal/Sorted', ['heading' => 'y', 'sorting' => $this->sorting()]);
    }

    /** Adds a key to props only a join reads, which publishes nothing here; another page sends them as they are. */
    public function plusJoinedProps(Request $request): Response
    {
        $props = $request->boolean('member') ? ['member' => 1] : ['guest' => true];
        $props['id'] = 1;

        if ($request->boolean('x')) {
            return Inertia::render('PropsLocal/PlusJoinedProps', $props + ['edit' => true]);
        }

        return Inertia::render('PropsLocal/Joined', $props);
    }

    /** Adds a helper's props, which publish nothing here, to filters only a join reads; another page holds them too. */
    public function plusJoinedThenHelper(Request $request): Response
    {
        $filters = $request->has('q') ? ['q' => $request->string('q')->toString()] : ['page' => 1];
        $filters['sort'] = 'name';

        if ($request->boolean('x')) {
            return Inertia::render('PropsLocal/PlusJoinedThenHelper', ['filters' => $filters] + $this->memberProps());
        }

        return Inertia::render('PropsLocal/Orders', ['filters' => $filters, 'title' => 'Orders']);
    }

    /** Adds a helper's props, or a guest's, to filters that hold a spread only a join reads. */
    public function plusJoinHoldingSpread(Request $request): Response
    {
        $filters = $request->boolean('x') ? ['saved' => [...$this->saved(), 'page' => 1]] : ['search' => 'a'];
        $filters['sort'] = 'name';

        return Inertia::render('PropsLocal/PlusJoinHoldingSpread', ['filters' => $filters] + (
            $request->boolean('member') ? $this->memberProps() : ['guest' => true]
        ));
    }

    /** Adds the same to filters written whole again past a ternary, whose walk only a join admits. */
    public function plusReplacedJoinBesideArm(Request $request): Response
    {
        $filters = $request->boolean('saved') ? ['page' => 2] : ['search' => 'a'];

        $filters = ['page' => 1, 'sort' => null];
        $filters = ['per' => 10, ...$filters];
        $filters['sort'] ??= count($filters);

        return Inertia::render('PropsLocal/PlusReplacedJoinBesideArm', ['filters' => $filters] + (
            $request->boolean('member') ? $this->memberProps() : ['guest' => true]
        ));
    }

    /** Adds a helper's props, which publish nothing here, to a size the request may give. */
    public function plusHelperPastDrop(Request $request): Response
    {
        return Inertia::render(
            'PropsLocal/PlusHelperPastDrop',
            ['size' => $request->boolean('x') ? $request->input('w') : 1] + $this->memberProps(),
        );
    }

    /** Renders, in a block, props holding filters with a default and a request's value; another page holds neither. */
    public function previewedAlone(Request $request): Response
    {
        $filters = ['search' => 'a'];
        $filters['page'] ??= 1;
        $filters['sort'] = $request->input('sort');
        $props = ['heading' => 'x'];
        $props['filters'] = $filters;

        if ($request->boolean('x')) {
            $props['late'] = 1;

            return Inertia::render('PropsLocal/PreviewedAlone', $props);
        }

        return Inertia::render('PropsLocal/Plain', ['heading' => 'y']);
    }

    /** Adds a key to a ternary of two literals, one of which holds the session's filters below a key. */
    public function plusLiteralArms(Request $request): Response
    {
        $props = $request->boolean('x')
            ? ['member' => 1]
            : ['guest' => true, 'filters' => [...$this->saved(), 'page' => 1]];

        return Inertia::render('PropsLocal/PlusLiteralArms', $props + ['k' => 1]);
    }

    /** Writes a prop in the block that renders it, off filters a request value is in (GH-161 PR #192 round 5). */
    public function filtersWrittenInBlock(Request $request): Response
    {
        $filters = $this->remembered($request);
        $filters['sort'] = $request->input('sort');
        $props = ['heading' => 'x', 'total' => 1];

        if ($request->boolean('x')) {
            $props['filters'] = [...$filters, 'per' => 10];

            return Inertia::render('PropsLocal/FiltersWrittenInBlock', [...$props, 'k' => 1]);
        }

        return Inertia::render('PropsLocal/Plain', ['heading' => 'y']);
    }

    /** Renders a local a loop writes twice, the first write kept by a `continue`. */
    public function continued(Request $request): Response
    {
        $props = [];

        foreach ([1] as $ignored) {
            if ($request->boolean('x')) {
                $props['a'] = 1;

                continue;
            }

            $props['a'] = 'x';
        }

        return Inertia::render('PropsLocal/Continued', $props);
    }

    /** Renders a local a `try` writes twice, the second write skipped where the request does not ask. */
    public function tried(Request $request): Response
    {
        $props = [];

        try {
            $props['a'] = 'x';
            $request->boolean('x') ?: throw new RuntimeException('skipped');
            $props['a'] = 1;
        } catch (RuntimeException) {
        }

        return Inertia::render('PropsLocal/Tried', $props);
    }

    /** Renders a local each case of a `switch` writes. */
    public function switched(Request $request): Response
    {
        $props = ['heading' => 'x'];

        switch ($request->boolean('x')) {
            case true:
                $props['n'] = 1;

                break;
            default:
                $props['n'] = 'two';
        }

        return Inertia::render('PropsLocal/Switched', $props);
    }

    /** Renders a callback's own `$props`, which the action's local of that name does not reach. */
    public function shadowed(): Response
    {
        $props = ['heading' => 'x'];
        $props['n'] = 1;

        return collect([['own' => 1]])->map(fn (array $props): Response => Inertia::render('PropsLocal/Shadowed', $props))
            ->firstOrFail();
    }

    /** Renders a `+` whose left side spreads keys the request decides, which may hold the right side's key. */
    public function opaquePlus(Request $request): Response
    {
        return Inertia::render('PropsLocal/OpaquePlus', [...$request->all(), 'a' => 1] + ['k' => 1]);
    }

    /** Renders a local holding a callable and a resource, which Inertia calls and resolves. */
    public function stamped(Post $post): Response
    {
        $props = ['stamp' => now(...)];
        $props['card'] = new UserCardResource($post->author);
        $props['extra'] = UserCardResource::make($post->author)->additional(['meta' => 1]);

        return Inertia::render('PropsLocal/Stamped', $props);
    }

    /** Renders the literal the stamped() local builds, for its type to match. */
    public function stampedLiteral(Post $post): Response
    {
        return Inertia::render('PropsLocal/StampedLiteral', [
            'stamp' => now(...),
            'card' => new UserCardResource($post->author),
            'extra' => UserCardResource::make($post->author)->additional(['meta' => 1]),
        ]);
    }

    /** Renders a value prop a loop gives two keys on one pass and takes one of them from on a later pass. */
    public function loopElseUnset(Request $request): Response
    {
        if ($request->boolean('x')) {
            $d = [];

            foreach ([true, $request->boolean('y')] as $on) {
                if ($on) {
                    $d['k'] = 1;
                    $d['j'] = 2;
                } else {
                    unset($d['k']);
                }
            }

            return Inertia::render('PropsLocal/LoopElseUnset', ['heading' => 'x', 'row' => $d]);
        }

        return Inertia::render('PropsLocal/LoopElseUnset', ['heading' => 'y']);
    }

    /** Renders a copy a block that exits builds past a key the walk cannot name. */
    public function exitingCopyRender(Request $request): Response
    {
        $props = ['heading' => 'x'];

        if ($request->boolean('x')) {
            $props[$request->string('k')->toString()] = 1;
            $copy = $props;
            $copy['n'] = 1;

            return Inertia::render('PropsLocal/ExitingCopyRender', $copy);
        }

        return Inertia::render('PropsLocal/ExitingCopyRender', $props);
    }

    /** Renders a local a loop's block gives a key and exits with, a path the walk does not read. */
    public function exitingLoopRender(Request $request): Response
    {
        $props = ['heading' => 'x'];

        foreach ([1, 2] as $id) {
            if ($request->boolean('x')) {
                $props['n'] = $id;

                return Inertia::render('PropsLocal/ExitingLoopRender', $props);
            }
        }

        return Inertia::render('PropsLocal/ExitingLoopRender', $props);
    }

    /**
     * Sets a key on the props it takes by reference.
     *
     * @param  array<string, mixed>  $props
     */
    private function fillA(array &$props): void
    {
        $props['a'] = 'x';
    }

    /**
     * The string map no join reads whole.
     *
     * @return array<string, string>
     */
    private function opaque(): array
    {
        return $this->presets;
    }

    /**
     * The filters the session holds, whose keys nothing names.
     *
     * @return array<string, mixed>
     */
    private function saved(): array
    {
        return session('filters', []);
    }

    /**
     * A member's own props, or none for a guest.
     *
     * @return array<string, mixed>
     */
    private function memberProps(bool $member = true): array
    {
        return $member ? ['member' => 1, 'k' => 'member'] : [];
    }

    /**
     * Those filters spread past a key.
     *
     * @return array<string, mixed>
     */
    private function loose(): array
    {
        return ['b' => 2, ...$this->saved()];
    }

    /**
     * The given filters with a page's counts beside their keys.
     *
     * @param  array<string, mixed>  $filters
     * @return array<string, mixed>
     */
    private function paged(array $filters): array
    {
        $filters['total'] = 1;
        $filters = [...$filters, 'per' => 10];

        return $filters;
    }

    /**
     * The given filters with the page they start from.
     *
     * @param  array{page?: int}  $filters
     * @return array<string, mixed>
     */
    private function pagedFrom(array $filters): array
    {
        $filters['from'] = 1;

        return $filters;
    }

    /**
     * A heading and the session's filters below a key, their keys added beside it.
     *
     * @return array<string, mixed>
     */
    private function opened(): array
    {
        $data = ['heading' => 'x', 'filters' => [...$this->saved(), 'page' => 1]];
        $data += [...$data['filters'], 'a' => 1];

        return $data;
    }

    /**
     * A page's sorting, its direction a default no page wrote.
     *
     * @return array<string, mixed>
     */
    private function sorting(): array
    {
        $sorting = ['by' => 'name', 'size' => 20];
        $sorting['dir'] ??= 'asc';

        return $sorting;
    }

    /**
     * A table's name and size, its direction a default no page wrote.
     *
     * @return array<string, mixed>
     */
    private function table(string $name): array
    {
        $table = ['name' => $name, 'size' => 20];
        $table['dir'] ??= 'asc';

        return $table;
    }

    /**
     * The page the request remembers, else a search.
     *
     * @return array<string, mixed>
     */
    private function remembered(Request $request): array
    {
        return $request->boolean('saved') ? ['page' => 2] : ['search' => 'a'];
    }

    /** A label that may be missing, which one action passes as a callable and another wraps in an always prop. */
    private function maybe(): ?string
    {
        return null;
    }

    /**
     * The request's `w` where it asks for it, else 1; declared without a return type, so its body types it.
     */
    private function countOrInput(Request $request)
    {
        if ($request->boolean('z')) {
            return $request->input('w');
        }

        return 1;
    }

    /** Names the key a write adds. */
    private function slot(): string
    {
        return 'k';
    }
}
