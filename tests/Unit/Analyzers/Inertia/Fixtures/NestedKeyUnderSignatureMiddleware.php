<?php

declare(strict_types=1);

namespace AbeTwoThree\LaravelTsPublish\Tests\Unit\Analyzers\Inertia\Fixtures;

use AbeTwoThree\LaravelTsPublish\Attributes\TsCasts;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Middleware;

/** Casts a signature over shared keys that publish otherwise: Inertia nests dotted ones and types `errors` itself. */
class NestedKeyUnderSignatureMiddleware extends Middleware
{
    /** @var array<string, bool> the flags by key */
    public array $flags = [];

    #[TsCasts(['[key: string]' => 'boolean | object[]'])]
    public function share(Request $request): array
    {
        return [
            ...parent::share($request),
            ...$this->flags,
            'app.name' => 'demo',
            'late.total' => Inertia::optional(fn (): int => 1),
        ];
    }
}
