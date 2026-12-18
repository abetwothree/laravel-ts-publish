<?php

declare(strict_types=1);

namespace AbeTwoThree\LaravelTsPublish\Tests\Fixtures\Http\Controllers;

use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/** Inertia actions whose props local fills with `??=` a key it lacks, then renders it, returned or not. */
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
}
