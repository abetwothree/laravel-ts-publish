<?php

declare(strict_types=1);

namespace AbeTwoThree\LaravelTsPublish\Tests\Fixtures\Http\Controllers;

use Inertia\Inertia;
use Inertia\Response;

/** An Inertia action rendering props whose string keys it steps up and down, as PHP may turn each into a number. */
class SteppedStringPropsController
{
    /** Renders a string key stepped up and one stepped down. */
    public function show(): Response
    {
        $props = ['a' => 1];
        $props['k'] = 'a';
        $props['k']++;
        $props['m'] = 'b';
        $props['m']--;

        return Inertia::render('Stepped/Show', $props);
    }
}
