<?php

declare(strict_types=1);

namespace AbeTwoThree\LaravelTsPublish\Tests\Fixtures\Http\Controllers;

use AbeTwoThree\LaravelTsPublish\Tests\Fixtures\Services\StoredOverrides;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;
use RuntimeException;

/**
 * Inertia actions whose props fill with `??=` a key their local lacks, then render it, returned or not, beside a spread
 * or a closure prop that may end with null.
 */
class PropsSealedController
{
    /** @var array{a: int} */
    private array $defaults = ['a' => 1, 'k' => 5];

    /** Renders a filled literal local. */
    public function filled(): Response
    {
        $props = ['a' => 1];
        $props['k'] ??= 'z';

        return Inertia::render('PropsSealed/Filled', $props);
    }

    /** Renders a local filled over a declared array whose shape names fewer keys than it holds. */
    public function declaredFilled(): Response
    {
        $props = ['a' => 1] + $this->defaults;
        $props['k'] ??= 'z';

        return Inertia::render('PropsSealed/DeclaredFilled', $props);
    }

    /** Renders a filled local on one path and a literal on the other, both returned, of one component. */
    public function twoRenders(Request $request): Response
    {
        if ($request->boolean('x')) {
            $props = ['a' => 1];
            $props['k'] ??= 'z';

            return Inertia::render('PropsSealed/TwoRenders', $props);
        }

        return Inertia::render('PropsSealed/TwoRenders', ['a' => 2]);
    }

    /** Renders a filled local into a response stored before it is returned. */
    public function stored(): Response
    {
        $props = ['a' => 1];
        $props['k'] ??= 'z';
        $page = Inertia::render('PropsSealed/Stored', $props);

        return $page;
    }

    /** Renders a filled local returned inside a `try`, a return the branch sweep does not read. */
    public function tried(): Response
    {
        $props = ['a' => 1];
        $props['k'] ??= 'z';

        try {
            return Inertia::render('PropsSealed/Tried', $props);
        } catch (RuntimeException) {
            abort(500);
        }
    }

    /** Renders a filled local, then sets its filled key again through with(). */
    public function withSameKey(): Response
    {
        $props = ['a' => 1];
        $props['k'] ??= 'z';

        return Inertia::render('PropsSealed/WithSameKey', $props)->with('k', 5);
    }

    /** Renders a filled local, then sets its filled key again through with() of an array. */
    public function withArray(): Response
    {
        $props = ['a' => 1];
        $props['k'] ??= 'z';

        return Inertia::render('PropsSealed/WithArray', $props)->with(['k' => 5]);
    }

    /** Renders a filled local, then adds another key through with(). */
    public function withOtherKey(): Response
    {
        $props = ['a' => 1];
        $props['k'] ??= 'z';

        return Inertia::render('PropsSealed/WithOtherKey', $props)->with('extra', 1);
    }

    /** Renders a filled prop, then spreads stored overrides that may set its key again. */
    public function spreadStored(): Response
    {
        return Inertia::render('PropsSealed/SpreadStored', ['x' => $this->filledRow(), ...new StoredOverrides()->all()]);
    }

    /** Renders stored overrides, then a filled prop after them, which nothing on a page lifts over. */
    public function storedThenFilled(): Response
    {
        return Inertia::render('PropsSealed/StoredThenFilled', [...new StoredOverrides()->all(), 'x' => $this->filledRow()]);
    }

    /** Renders a closure prop that returns a filled local only under a guard, so it may end with null. */
    public function guardedClosure(Request $request): Response
    {
        return Inertia::render('PropsSealed/GuardedClosure', [
            'f' => function () use ($request) {
                if ($request->boolean('x')) {
                    $m = ['a' => 1];
                    $m['k'] ??= 'z';

                    return $m;
                }
            },
        ]);
    }

    /**
     * A local filled with `??=`.
     *
     * @return array<string, mixed>
     */
    private function filledRow(): array
    {
        $m = ['a' => 1];
        $m['k'] ??= 'z';

        return $m;
    }
}
