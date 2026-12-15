<?php

declare(strict_types=1);

namespace AbeTwoThree\LaravelTsPublish\Ast\Analysis;

use AbeTwoThree\LaravelTsPublish\Ast\Contracts\ExpressionHandler;
use AbeTwoThree\LaravelTsPublish\Ast\Effects\PlaceholderEscapes;
use AbeTwoThree\LaravelTsPublish\Ast\Values\ValueResult;
use Illuminate\Http\Resources\Json\JsonResource;
use ReflectionClass;

/**
 * How the values a body returns reach the client, which decides how they are read: as `json_encode()` sends them, with
 * or without a JsonResource's `filter()` over them, as Inertia sends a page's props and shared data, or as Inertia
 * sends them once `filter()` ran. A call's body takes its caller's reading by calledFrom(), and its leaky twin where a
 * resource letting a placeholder escape into an object sends it (AnalysisMemo::readSent()), so an object it reads may
 * hold one.
 *
 * @phpstan-import-type ValueExpressionResult from ExpressionHandler
 *
 * @internal
 */
enum Reading
{
    /** `json_encode()` sends them: what a class publishes for itself, and what reaches Inertia already JSON. */
    case Encoded;

    /** `json_encode()` sends them, no `filter()` over them: the keys a resource's response adds beside its body. */
    case EncodedUnfiltered;

    /** `json_encode()` sends them once `filter()` ran: a body an encoded API resource's body calls where it filters. */
    case EncodedFiltered;

    /** Inertia sends them, calling each callable among them: a page's props, shared data and every body they read. */
    case Inertia;

    /** Inertia sends them once `filter()` ran: an API resource's `toArray()` that `resolve()` returns, and below it. */
    case InertiaFiltered;

    /** Encoded, in a body a leaky resource sends. */
    case EncodedLeaky;

    /** EncodedUnfiltered, in a body a leaky resource sends. */
    case EncodedUnfilteredLeaky;

    /** EncodedFiltered, in a body a leaky resource sends. */
    case EncodedFilteredLeaky;

    /** Inertia, in a body a leaky resource sends. */
    case InertiaLeaky;

    /** InertiaFiltered, in a body a leaky resource sends. */
    case InertiaFilteredLeaky;

    /**
     * The memo key suffix of a body read this way; none for the encoded reading.
     */
    public function memoKey(): string
    {
        $key = match ($this->base()) {
            self::EncodedUnfiltered => '@unfiltered',
            self::EncodedFiltered => '@filtered',
            self::Inertia => '@inertia',
            self::InertiaFiltered => '@inertia@filtered',
            default => '',
        };

        return $this->isLeaky() ? $key.'@leaky' : $key;
    }

    /**
     * This reading, however its body is sent: the values reach the client alike whichever resource sends them.
     */
    public function base(): self
    {
        return match ($this) {
            self::EncodedLeaky => self::Encoded,
            self::EncodedUnfilteredLeaky => self::EncodedUnfiltered,
            self::EncodedFilteredLeaky => self::EncodedFiltered,
            self::InertiaLeaky => self::Inertia,
            self::InertiaFilteredLeaky => self::InertiaFiltered,
            default => $this,
        };
    }

    /**
     * Whether a resource letting a `when*()`, `merge*()` or `MissingValue` placeholder escape into an object sends the
     * body, whose reads of an object may then find one.
     */
    public function isLeaky(): bool
    {
        return $this !== $this->base();
    }

    /**
     * This reading, in a body a leaky resource sends.
     */
    public function leaky(): self
    {
        return match ($this->base()) {
            self::EncodedUnfiltered => self::EncodedUnfilteredLeaky,
            self::EncodedFiltered => self::EncodedFilteredLeaky,
            self::Inertia => self::InertiaLeaky,
            self::InertiaFiltered => self::InertiaFilteredLeaky,
            default => self::EncodedLeaky,
        };
    }

    /**
     * Another reading, leaky where this one is.
     */
    public function sending(self $reading): self
    {
        return $this->isLeaky() ? $reading->leaky() : $reading->base();
    }

    /**
     * The reading a body takes from this one: filtered where an unfiltered read enters a resource's whole `toArray()`.
     *
     * @param  ReflectionClass<object>  $runs  the class the body runs for
     */
    public function entering(ReflectionClass $runs, string $method, bool $readsCall): self
    {
        if ($readsCall || $method !== 'toArray' || ! is_a($runs->getName(), JsonResource::class, true)) {
            return $this;
        }

        return match ($this->base()) {
            self::Inertia => $this->sending(self::InertiaFiltered),
            self::EncodedUnfiltered => $this->sending(self::Encoded),
            default => $this,
        };
    }

    /**
     * The reading a body over the class takes: over an API resource the filtered encoded reading is the encoded one,
     * which reads that resource's own filter() already, so the two share their memo entries.
     *
     * @param  class-string  $class
     */
    public function over(string $class): self
    {
        return $this->base() === self::EncodedFiltered && is_subclass_of($class, JsonResource::class)
            ? $this->sending(self::Encoded)
            : $this;
    }

    /**
     * A value as an array read this way holds it, as a key's or an element's: in a response's extras, an object PHP
     * holds is the `[]` Inertia decodes `json_encode()`'s `{}` into.
     *
     * @param  ValueExpressionResult  $result
     * @return ValueExpressionResult
     */
    public function arrayValue(array $result): array
    {
        return $this->base() === self::EncodedUnfiltered ? ValueResult::heldObjectAsDecoded($result) : $result;
    }

    /**
     * Whether `json_encode()` sends the values, which sends a callable it holds as `{}` where Inertia would call it.
     */
    public function encodes(): bool
    {
        $base = $this->base();

        return $base === self::Encoded || $base === self::EncodedUnfiltered || $base === self::EncodedFiltered;
    }

    /**
     * The reading a call's body takes from a value read in the scope: filtered where the scope's filter() reaches the
     * value, which a body on another class cannot tell from its own subject, and unfiltered inside a kept Collection;
     * leaky where this body is.
     */
    public function calledFrom(AnalysisScope $scope): self
    {
        $called = match ($this->base()) {
            self::InertiaFiltered => $this->filterReaches($scope) ? self::InertiaFiltered : self::Inertia,
            self::Encoded, self::EncodedFiltered => $this->filterReaches($scope) ? self::EncodedFiltered : self::Encoded,
            default => $this->base(),
        };

        return $this->sending($called);
    }

    /**
     * Whether a leaky resource sends what the scope reads: the one sending this body, or the scope's own.
     */
    public function leaksFrom(AnalysisScope $scope): bool
    {
        return $this->isLeaky() || PlaceholderEscapes::letsEscape($scope->runtime->class->getName());
    }

    /**
     * Whether `JsonResource::filter()` reaches a value read in the scope, which sends a resource around null as null.
     */
    public function filterReaches(AnalysisScope $scope): bool
    {
        return $scope->filtersNestedResources && $this->filtersBodyOf($scope);
    }

    /**
     * Whether `filter()` runs over the scope's body: below a filtered read, or a resource's own when encoded.
     */
    public function filtersBodyOf(AnalysisScope $scope): bool
    {
        return match ($this->base()) {
            self::Encoded => $scope->subjectReflection->isSubclassOf(JsonResource::class),
            self::EncodedFiltered, self::InertiaFiltered => true,
            default => false,
        };
    }
}
