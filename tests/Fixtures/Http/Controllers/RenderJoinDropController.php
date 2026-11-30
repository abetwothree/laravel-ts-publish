<?php

declare(strict_types=1);

namespace AbeTwoThree\LaravelTsPublish\Tests\Fixtures\Http\Controllers;

use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * A test-only controller whose renders hold a prop no rule types beside a typed one, whole or one level down where a
 * typed value covers it, which the render join leaves out and warns of; and a lone `null`, a typed leaf the other
 * render types otherwise and a list beside an empty one, which it leaves as they were.
 */
final class RenderJoinDropController
{
    /**
     * Renders a local whose `n` no rule types, or a typed literal.
     */
    public function walked(Request $request): Response
    {
        $props = ['heading' => 'x'];
        $props['n'] = $request->input('u');

        if ($request->boolean('x')) {
            return Inertia::render('RenderJoinDrop/Walked', $props);
        }

        return Inertia::render('RenderJoinDrop/Walked', ['heading' => 'y', 'n' => 1]);
    }

    /**
     * Renders a row whose `k` no rule types, or a typed one that names each of its keys, under `row`; under `kept`,
     * a typed one that does not name `a`.
     */
    public function nested(Request $request): Response
    {
        $row = ['a' => 1, 'k' => $request->input('k')];

        return Inertia::render('RenderJoinDrop/Nested', $request->boolean('x')
            ? ['row' => $row, 'kept' => $row]
            : ['row' => ['a' => 2, 'k' => 3], 'kept' => ['k' => 4]]);
    }

    /**
     * Renders `null`, or a value no rule types.
     */
    public function lone(Request $request): Response
    {
        if ($request->boolean('x')) {
            return Inertia::render('RenderJoinDrop/Lone', ['n' => null]);
        }

        return Inertia::render('RenderJoinDrop/Lone', ['n' => $request->input('u')]);
    }

    /**
     * Renders a row whose `a` may be `null` and whose `k` no rule types, or a row whose `a` is never `null`.
     */
    public function nullableLeaf(Request $request): Response
    {
        if ($request->boolean('x')) {
            return Inertia::render('RenderJoinDrop/NullableLeaf', ['row' => ['a' => $request->boolean('y') ? 1 : null, 'k' => $request->input('k')]]);
        }

        return Inertia::render('RenderJoinDrop/NullableLeaf', ['row' => ['a' => 1, 'k' => 2]]);
    }

    /**
     * Renders a list of a value no rule types, or an empty list.
     */
    public function emptyRows(Request $request): Response
    {
        if ($request->boolean('x')) {
            return Inertia::render('RenderJoinDrop/EmptyRows', ['rows' => [$request->input('u')]]);
        }

        return Inertia::render('RenderJoinDrop/EmptyRows', ['rows' => []]);
    }

    /**
     * Renders a local spread into itself beside a helper's row whose `k` no rule types, or a typed one.
     */
    public function selfSpread(Request $request): Response
    {
        $props = ['heading' => 'x'];
        $props = [...$props, 'row' => $this->coveredRow($request)];

        return Inertia::render('RenderJoinDrop/SelfSpread', $props);
    }

    /**
     * A row whose `k` no rule types, or a typed one.
     */
    private function coveredRow(Request $request): array
    {
        if ($request->boolean('x')) {
            $row = ['k' => $request->input('k')];

            return $row;
        }

        return ['k' => 1];
    }
}
