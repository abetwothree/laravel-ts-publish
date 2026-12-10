<?php

declare(strict_types=1);

namespace AbeTwoThree\LaravelTsPublish\Tests\Support;

use AbeTwoThree\LaravelTsPublish\Ast\Analysis\MethodAnalysis;
use AbeTwoThree\LaravelTsPublish\Ast\Arrays\Read\ArrayShapes;
use AbeTwoThree\LaravelTsPublish\Ast\Arrays\Shape\ArrayShape;
use AbeTwoThree\LaravelTsPublish\Ast\Arrays\Shape\KeyPresence;
use AbeTwoThree\LaravelTsPublish\Ast\Arrays\Shape\ShapeKey;
use AbeTwoThree\LaravelTsPublish\Ast\Arrays\Shape\ShapeObserver;
use AbeTwoThree\LaravelTsPublish\Ast\Arrays\Shape\ShapeSignature;
use AbeTwoThree\LaravelTsPublish\Ast\Contracts\ExpressionHandler;
use LogicException;

/**
 * Checks each shape a print carried, as it is read back, against a fresh read of the value's text, and hands every
 * analysis and read on to the observer it wraps. It throws where the two say other keys, types, presence or extras, and
 * counts a read the text alone cannot say as a miss. While CHANNEL_PARITY names a file, it appends each read's outcome.
 *
 * @phpstan-import-type ValueExpressionResult from ExpressionHandler
 *
 * @phpstan-type Said = array{keys: list<string>, extras: string|null}
 */
final class ChannelParityObserver implements ShapeObserver
{
    /** How many carried shapes this process compared with their text, and how many the text alone could not say. */
    public static int $compared = 0;

    public static int $missed = 0;

    /** The first failure, kept because a read that catches every throwable would swallow the exception. */
    private ?string $failure = null;

    /**
     * Check each carried shape, handing everything on to $inner.
     */
    public function __construct(
        public readonly ShapeObserver $inner,
    ) {}

    /**
     * What a carried shape says beside what its text says, its keys each once at its first position with its last
     * value, as the print spells them; a key whose text records no cause takes the text's facts, which admit any.
     *
     * @return array{Said, Said}
     */
    public static function said(ArrayShape $carried, ArrayShape $text): array
    {
        $read = self::keys($text);
        $held = [];

        foreach (self::keys($carried) as $name => $entry) {
            $said = $read[$name] ?? null;
            $unrecorded = $said instanceof ShapeKey && $said->presence->absent && $said->presence->removed;
            $held[$name] = $unrecorded && $entry instanceof ShapeKey && $entry->presence->optional
                ? new ShapeKey($entry->name, $entry->value, $said->presence, $entry->armOnly)
                : $entry;
        }

        return [self::spelled($held, $carried), self::spelled($read, $text)];
    }

    /**
     * Hand an analysis on.
     */
    public function observed(MethodAnalysis $analysis): void
    {
        $this->inner->observed($analysis);
    }

    /**
     * Compare a carried shape with a fresh read of the value's text, throwing where they part, then hand it on.
     *
     * @param  ValueExpressionResult  $value
     */
    public function channelRead(array $value, ArrayShape $carried): void
    {
        $text = ArrayShapes::textShape($value);
        $record = getenv('CHANNEL_PARITY');

        if (is_string($record) && $record !== '') {
            $line = ($text === null ? 'miss ' : 'read ').json_encode($value['type']);
            file_put_contents($record, $line."\n", FILE_APPEND);
        }

        if ($text === null) {
            self::$missed++;
        } else {
            self::$compared++;
            [$held, $read] = self::said($carried, $text);

            if ($held !== $read) {
                $this->failure ??= sprintf(
                    "The shape `%s` carried says\n%s\nwhere its text says\n%s",
                    $value['type'],
                    var_export($held, true),
                    var_export($read, true),
                );

                throw new LogicException($this->failure);
            }
        }

        $this->inner->channelRead($value, $carried);
    }

    /**
     * It checks every carried shape.
     */
    public function checksChannel(): bool
    {
        return true;
    }

    /**
     * Throw the first failure again where a read caught it, so the test that made the read still fails.
     */
    public function rethrowCaught(): void
    {
        if ($this->failure !== null) {
            throw new LogicException($this->failure);
        }
    }

    /**
     * A shape's entries by name, each at its first position with its last value, as the print writes them.
     *
     * @return array<string, ShapeKey|ShapeSignature>
     */
    private static function keys(ArrayShape $shape): array
    {
        $keys = [];

        foreach ($shape->entries as $entry) {
            $keys[$entry->writtenName()] = $entry;
        }

        return $keys;
    }

    /**
     * Each entry as `name?: type` with its presence facts, beside the extras' type.
     *
     * @param  array<string, ShapeKey|ShapeSignature>  $entries
     * @return Said
     */
    private static function spelled(array $entries, ArrayShape $shape): array
    {
        $keys = [];

        foreach ($entries as $name => $entry) {
            $presence = $entry instanceof ShapeKey ? $entry->presence : new KeyPresence;
            $keys[] = $name.($presence->optional ? '?' : '').': '.$entry->value->type()
                .($presence->absent ? ' absent' : '').($presence->removed ? ' removed' : '');
        }

        return ['keys' => $keys, 'extras' => $shape->extras?->type()];
    }
}
