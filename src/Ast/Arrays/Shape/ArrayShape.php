<?php

declare(strict_types=1);

namespace AbeTwoThree\LaravelTsPublish\Ast\Arrays\Shape;

use AbeTwoThree\LaravelTsPublish\Support\PhpArrayKey;

/**
 * One array as the engine reads it, after PHPStan's constant array: named keys and index signatures in first-write
 * order, the typed string keys beside them (`extras`), the parts that bring keys no name names, a proof that it is
 * never empty where its keys give none, what it holds beside its keys, the keys it sends wherever it is not `[]`, the
 * spreads a literal prints as arms, and the positional elements past its named keys (a list part).
 *
 * @internal
 */
final readonly class ArrayShape
{
    /**
     * Hold an array's entries, extras, opaque parts, never-empty proof, wide data, keys sent unless it is `[]`, arms
     * and list part.
     *
     * @param  list<ShapeKey|ShapeSignature>  $entries  in first-write order
     * @param  list<OpaquePart>  $opaque
     * @param  bool  $nonEmptyProof  whether a guard or a join proves a key is held where no entry is sure
     * @param  list<string>  $presentUnlessEmpty  the keys a join beside `[]` sends on every other path, each optional
     *                                            in its entry, as no row can hold the `[]` path apart
     * @param  list<ShapeArm>  $arms  the spreads a literal's print keeps as arms, in item order
     */
    public function __construct(
        public array $entries = [],
        public ?KeyValue $extras = null,
        public array $opaque = [],
        public bool $nonEmptyProof = false,
        public ShapeWide $wide = new ShapeWide,
        public array $presentUnlessEmpty = [],
        public array $arms = [],
        public ?ListPart $list = null,
    ) {}

    /**
     * The same array, sending the given keys wherever it is not `[]`.
     *
     * @param  list<string>  $keys
     */
    public function withPresentUnlessEmpty(array $keys): self
    {
        return new self(
            $this->entries, $this->extras, $this->opaque, $this->nonEmptyProof, $this->wide, $keys, $this->arms, $this->list,
        );
    }

    /**
     * The same array, printed beside other arms.
     *
     * @param  list<ShapeArm>  $arms
     */
    public function withArms(array $arms): self
    {
        return new self(
            $this->entries, $this->extras, $this->opaque, $this->nonEmptyProof, $this->wide, $this->presentUnlessEmpty, $arms,
            $this->list,
        );
    }

    /**
     * Whether the array holds a key: yes where the last entry of its name, the one MethodAnalysis::sliceOf() reads,
     * sends it on every path; no only where a sealed shape lacks it.
     */
    public function certainty(string $key): Certainty
    {
        for ($index = count($this->entries) - 1; $index >= 0; $index--) {
            $entry = $this->entries[$index];

            if ($entry instanceof ShapeKey && $entry->name === $key) {
                return $entry->presence->isSure() ? Certainty::Yes : Certainty::Maybe;
            }
        }

        return $this->isSealed() ? Certainty::No : Certainty::Maybe;
    }

    /**
     * Whether every key the array may hold is an entry it names: no extras, opaque part, list part or signature, and no
     * unread or unnamed key, the two flags a lifted analysis keeps where a builder would record an opaque part.
     */
    public function isSealed(): bool
    {
        $signature = static fn (ShapeKey|ShapeSignature $entry): bool => $entry instanceof ShapeSignature;

        return $this->list === null && $this->bringsNoUnnamedKey() && ! array_any($this->entries, $signature);
    }

    /**
     * Whether the array holds a key: yes where an entry is sure or a proof holds, no where it can hold none.
     */
    public function nonEmpty(): Certainty
    {
        $sureKey = static fn (ShapeKey|ShapeSignature $entry): bool => $entry instanceof ShapeKey
            && $entry->presence->isSure();

        if ($this->nonEmptyProof || array_any($this->entries, $sureKey)) {
            return Certainty::Yes;
        }

        return $this->entries === [] && $this->isSealed() ? Certainty::No : Certainty::Maybe;
    }

    /**
     * Whether PHP sends the array as a JSON list: no where a key PHP stores as a string is sent on every path, yes
     * where only a list part from index 0 holds its keys.
     */
    public function isList(): Certainty
    {
        $stringKey = static fn (ShapeKey|ShapeSignature $entry): bool => $entry instanceof ShapeKey
            && $entry->presence->isSure() && PhpArrayKey::storedInt($entry->name) === null;

        if (array_any($this->entries, $stringKey)) {
            return Certainty::No;
        }

        return $this->list !== null && $this->entries === [] && $this->bringsNoUnnamedKey() ? Certainty::Yes : Certainty::Maybe;
    }

    /**
     * Whether nothing beside the entries and list part brings a key no name names: no extras or opaque part, and no
     * unread or unnamed key flag.
     */
    private function bringsNoUnnamedKey(): bool
    {
        return $this->extras === null && $this->opaque === []
            && ! $this->wide->holdsUnreadKeys && ! $this->wide->holdsUnnamedKeys;
    }
}
