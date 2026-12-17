<?php

declare(strict_types=1);

namespace AbeTwoThree\LaravelTsPublish\Ast\Calls;

use AbeTwoThree\LaravelTsPublish\Support\TsTypeShape;
use AbeTwoThree\LaravelTsPublish\Support\TypeStrings\ArrayArms;
use AbeTwoThree\LaravelTsPublish\Support\TypeStrings\PrintedKey;
use AbeTwoThree\LaravelTsPublish\Support\TypeStrings\VisibleGaps;
use Closure;

/**
 * What a call leaves in a variable it passes to a by-reference parameter: the value it held, while that value has
 * the form the call keeps, or a value the scan does not follow.
 *
 * @phpstan-type Written Closure(string, string): list<string>
 * @phpstan-type KeyedElement array{string, string, string|null}
 * @phpstan-type ElementMap Closure(string, string, string|null): ?string
 *
 * @internal
 */
enum ByReferenceEffect
{
    /** ksort() moves keys into ascending order, which keeps any array. */
    case KeepsAny;

    /** sort(), rsort(), usort(), shuffle(), array_pop() and array_shift() keep a list; an object loses its keys. */
    case KeepsList;

    /** asort(), uksort() and the other sorts that keep each key keep an object, and key a list out of order. */
    case KeepsObject;

    /** A count out-parameter writes an int. */
    case KeepsNumber;

    /** array_push(), array_unshift() and array_splice() add values to a list. */
    case Appends;

    /** array_walk() and a by-reference `foreach` write each element in place. */
    case WritesElements;

    /** array_walk_recursive() writes each value below the arrays it descends, at any depth. */
    case WritesLeaves;

    /** preg_match() and preg_match_all() write the matches their pattern and flags give, whatever the value held. */
    case WritesMatches;

    /** Anything else: the callee writes a value the scan does not follow. */
    case Replaces;

    /**
     * Whether every arm of a type is spelled as an arm of another, or the other is `unknown`, which holds anything.
     */
    public static function within(string $type, string $of): bool
    {
        $held = TsTypeShape::splitTopLevel($of, ['|']);

        return in_array('unknown', $held, true)
            || array_all(TsTypeShape::splitTopLevel($type, ['|']), static fn (string $arm): bool => in_array($arm, $held, true));
    }

    /**
     * The type a value of a type holds once the call returns, or null when the scan cannot tell: the type itself while
     * the call keeps its form, and a list a key-keeping sort reorders as `Record<number, T>`, json_encode()'s object,
     * unless the response re-indexes it into the list it was. A key path names the member the call takes.
     *
     * A `null` arm stays as it is: the call takes only an array, so a null never gets past it. The gaps of a value the
     * call writes stand in the element it writes, where a declared type can fill them.
     *
     * @param  Written  $written  the types the call adds, or writes into an element of the first type under a key of
     *                            the second
     * @param  list<string>  $path
     * @param  string|null  $matches  the type of the matches the call writes, for WritesMatches
     */
    public function left(
        string $type,
        Closure $written,
        array $path = [],
        bool $reindexed = false,
        ?string $matches = null,
    ): ?string {
        if ($path === []) {
            // A gap arm is a value no rule typed, which the call leaves as it leaves the arms beside it.
            return VisibleGaps::carried($type, fn (string $type): ?string => $this->leftWhole($type, $written, $reindexed, $matches));
        }

        $key = array_shift($path);

        $member = self::memberAt($type, $key);

        // Whatever the call leaves in a member typed `unknown`, the type published for it still holds.
        if ($member === null || $member === 'unknown') {
            return $member === null || $this === self::Replaces ? null : $type;
        }

        $left = $this->left($member, $written, $path, $reindexed, $matches);

        return match (true) {
            $left === null => null,
            $left === $member => $type,
            VisibleGaps::stripped($left)[0] === VisibleGaps::stripped($member)[0] => self::holdsAnother($type, $key, $member)
                ? null
                : self::withMemberGaps($type, $key, $member, $left),
            default => self::withMember($type, $key, $left),
        };
    }

    /**
     * Whether left() reads a key path in one arm of a type alone where the call leaves another arm otherwise: that arm
     * holds another member there, and the call does not leave both members as they are. Where it leaves both, each arm
     * keeps its own; where it changes the one read, left() writes that one into every arm.
     *
     * @param  list<string>  $path
     * @param  list<string>  $written  the types the call writes
     */
    public function missesAnArm(string $type, array $path, array $written): bool
    {
        if ($path === []) {
            return false;
        }

        $key = array_shift($path);
        $member = self::memberAt($type, $key);

        if ($member === null) {
            return false;
        }

        $others = self::othersAt($type, $key, $member);

        return ($others !== [] && ! array_all(
            [$member, ...$others],
            fn (?string $held): bool => $held !== null && $this->keeps($held, $path, $written),
        )) || $this->missesAnArm($member, $path, $written);
    }

    /**
     * Whether an arm of a type holds, under a key, a member other than the one read there, gaps aside, or may hold one
     * no reader lists, as an intersection may.
     */
    private static function holdsAnother(string $type, string $key, string $member): bool
    {
        return self::othersAt($type, $key, $member) !== [];
    }

    /**
     * Each member the arms of a type hold under a key other than the one read there, gaps aside; null for an arm that
     * may hold one no reader lists.
     *
     * @return list<string|null>
     */
    private static function othersAt(string $type, string $key, string $member): array
    {
        $read = VisibleGaps::stripped($member)[0];
        $others = [];

        foreach (TsTypeShape::splitTopLevel($type, ['|']) as $arm) {
            $own = self::armMember($arm, $key);

            if ($own === null ? self::holdsUnlisted($arm) : VisibleGaps::stripped($own)[0] !== $read) {
                $others[] = $own;
            }
        }

        return $others;
    }

    /**
     * Whether an arm that holds no member under a key may still hold one no reader lists, as an intersection or a class
     * may.
     */
    private static function holdsUnlisted(string $arm): bool
    {
        return self::elements($arm) === null && $arm !== 'null' && ! TsTypeShape::isScalar($arm) && ! VisibleGaps::isGap($arm);
    }

    /**
     * The member of a type under a key, an int key of a nullable list's element included, which
     * ArrayArms::listElement() declines.
     */
    private static function memberAt(string $type, string $key): ?string
    {
        return TsTypeShape::memberType($type, $key) ?? (is_numeric($key) ? TsTypeShape::elementType($type) : null);
    }

    /**
     * The member one arm holds under a key; null for the `never` of an empty list, as a call into it throws.
     */
    private static function armMember(string $arm, string $key): ?string
    {
        $member = self::memberAt($arm, $key);

        return $member === 'never' ? null : $member;
    }

    /**
     * A list's one element under an int key, or null for any other type.
     *
     * @return list<KeyedElement>|null
     */
    private static function listedElements(string $arm): ?array
    {
        $element = ArrayArms::listElement($arm);

        return $element === null ? null : [[$element, 'number', null]];
    }

    /**
     * What a list or a tuple becomes once its keys are out of order: an object of its elements under int keys. An
     * empty tuple has no key to move. Null for any other type.
     */
    private static function keyedOutOfOrder(string $arm): ?string
    {
        if ($arm === '[]') {
            return $arm;
        }

        $elements = self::listedElements($arm) ?? (TsTypeShape::isWrapped($arm, '[', ']') ? self::elements($arm) : null);

        return $elements === null
            ? null
            : 'Record<number, '.implode(' | ', array_values(array_unique(array_column($elements, 0)))).'>';
    }

    /**
     * Each element a list, a tuple, an object or a Record holds, with the type of the key it sits under, an int for a
     * list, a tuple or a numeric key, else a string, and that key as printed, null where one element stands for every
     * key. Null when the arm holds none the scan can name.
     *
     * @return list<KeyedElement>|null
     */
    private static function elements(string $arm): ?array
    {
        $listed = self::listedElements($arm);

        if ($listed !== null) {
            return $listed;
        }

        if (TsTypeShape::isWrapped($arm, '[', ']')) {
            $members = TsTypeShape::tupleMembers($arm);

            return array_map(
                static fn (string $member, int $at): array => [$member, 'number', (string) $at],
                $members,
                array_keys($members),
            );
        }

        $record = TsTypeShape::recordArguments($arm);

        if ($record !== null) {
            return [[$record[1], match ($record[0]) {
                'number' => 'number',
                'string' => 'string',
                default => 'string | number',
            }, null]];
        }

        $members = VisibleGaps::members($arm)[0] ?? null;

        return $members === null ? null : array_map(
            static fn (array $member): array => [
                $member[1],
                TsTypeShape::isNumericKey($member[0]) ? 'number' : 'string',
                $member[0],
            ],
            $members,
        );
    }

    /**
     * An arm with each element elements() names as $map leaves it, the arm as it is where none changes; null where
     * $map declines one, or elements() names none.
     *
     * @param  ElementMap  $map
     */
    private static function withElements(string $arm, Closure $map): ?string
    {
        $elements = self::elements($arm);
        $left = [];

        foreach ($elements ?? [] as $element) {
            $mapped = $map(...$element);

            if ($mapped === null) {
                return null;
            }

            $left[] = $mapped;
        }

        $record = TsTypeShape::recordArguments($arm);

        return match (true) {
            $elements === null => null,
            $left === array_column($elements, 0) => $arm,
            self::listedElements($arm) !== null => TsTypeShape::listType($left),
            $record !== null => 'Record<'.$record[0].', '.$left[0].'>',
            TsTypeShape::isWrapped($arm, '[', ']') => '['.implode(', ', array_map(
                static fn (string $member, array $read): string => $read[1] ? TsTypeShape::postfixOperand($member).'?' : $member,
                $left,
                TsTypeShape::tupleElements($arm),
            )).']',
            default => VisibleGaps::opened('{ '.implode(TsTypeShape::memberSeparator($arm), array_map(
                static fn (array $element, string $member): string => $element[2].': '.$member,
                $elements,
                $left,
            )).' }', VisibleGaps::members($arm)[1] ?? false),
        };
    }

    /**
     * An array arm with what the call writes into each element; null when an element does not hold a value written into
     * it, or the arm holds none the scan can name.
     *
     * @param  Written  $written
     */
    private static function elementsWritten(string $arm, Closure $written): ?string
    {
        return self::withElements(
            $arm,
            static fn (string $element, string $key): ?string => self::holding($element, $written($element, $key)),
        );
    }

    /**
     * An array arm with what a recursive walk writes into each leaf it visits: at each element, the union of its arms
     * that hold no array, after the same below each that does. Null when a leaf does not hold a value written into it,
     * or the arm holds no array.
     *
     * @param  Written  $written
     */
    private static function leavesWritten(string $arm, Closure $written): ?string
    {
        return self::withElements($arm, static function (string $element, string $key) use ($written): ?string {
            $arms = TsTypeShape::splitTopLevel($element, ['|']);
            $leaves = array_filter($arms, static fn (string $part): bool => self::elements($part) === null);
            $left = [];

            foreach ($arms as $at => $part) {
                $below = isset($leaves[$at]) ? $part : self::leavesWritten($part, $written);

                if ($below === null) {
                    return null;
                }

                $left[] = $below;
            }

            $element = $left === $arms ? $element : implode(' | ', array_unique($left));
            $leaf = implode(' | ', $leaves);

            return $leaves === [] ? $element : self::holding($element, $written($leaf, $key), $leaf);
        });
    }

    /**
     * A type with the member under a key replaced in each object literal arm, and joined to the value of each Record
     * arm, whose other keys keep theirs; null when no such arm holds the key.
     */
    private static function withMember(string $type, string $key, string $member): ?string
    {
        $found = false;
        $arms = [];

        foreach (TsTypeShape::splitTopLevel($type, ['|']) as $arm) {
            $record = TsTypeShape::recordArguments($arm);

            if ($record !== null) {
                $found = true;
                $arms[] = 'Record<'.$record[0].', '.implode(' | ', array_values(array_unique([
                    ...TsTypeShape::splitTopLevel($record[1], ['|']),
                    $member,
                ]))).'>';

                continue;
            }

            $members = TsTypeShape::members($arm);

            if ($members === null) {
                $arms[] = $arm;

                continue;
            }

            $printed = [];

            foreach ($members as [$name, $value]) {
                if (PrintedKey::names($name, $key)) {
                    $found = true;
                    $value = $member;
                }

                $printed[] = $name.': '.$value;
            }

            $arms[] = '{ '.implode('; ', $printed).' }';
        }

        return $found ? implode(' | ', $arms) : null;
    }

    /**
     * A type with the member under a key as a call leaves it where the call added only gaps, in each arm that holds it:
     * holdsAnother() has left no arm holding a member that differs by more than its own gaps. Null where such an arm is
     * of a form withElements() cannot rebuild.
     */
    private static function withMemberGaps(string $type, string $key, string $member, string $left): ?string
    {
        $map = static fn (string $value, string $of, ?string $name): string => match (true) {
            $name !== null && ! str_starts_with($name, '[') && ! PrintedKey::names($name, $key) => $value,
            $value === $member => $left,
            default => self::withGapsOf($value, $left),
        };

        $arms = array_map(
            static fn (string $arm): ?string => self::armMember($arm, $key) === null ? $arm : self::withElements($arm, $map),
            TsTypeShape::splitTopLevel($type, ['|']),
        );

        return in_array(null, $arms, true) ? null : implode(' | ', $arms);
    }

    /**
     * An element with the gaps of each value the call writes into it; null when one falls outside it, or outside $leaf,
     * the arms of it a recursive walk writes. Each is compared with its gaps set aside, as out of the gap mode.
     *
     * @param  list<string>  $values
     */
    private static function holding(string $element, array $values, ?string $leaf = null): ?string
    {
        $of = VisibleGaps::stripped($leaf ?? $element)[0];

        return array_all($values, static fn (string $value): bool => self::within(VisibleGaps::stripped($value)[0], $of))
            ? array_reduce($values, self::withGapsOf(...), $element)
            : null;
    }

    /**
     * A type with each gap, open marker and proven `null` of a value within it, each where the value holds it, or
     * beside an arm nothing can open. An arm the two spell alike but for those stays one arm, so a strip leaves the
     * type, and the classes it names, as it was.
     */
    private static function withGapsOf(string $type, string $value): string
    {
        if ($type === $value || (! VisibleGaps::holds($type) && ! VisibleGaps::holds($value))) {
            return $type;
        }

        $arms = TsTypeShape::splitTopLevel($type, ['|']);
        $written = TsTypeShape::splitTopLevel($value, ['|']);
        $gaps = array_filter($written, static fn (string $arm): bool => VisibleGaps::isGap($arm) && ! VisibleGaps::isMark($arm));

        // A `null` the value proves is proven, though the type holds it as a declared one's mark.
        if (in_array('null', $written, true) && ! in_array('null', $arms, true)) {
            $arms = array_map(static fn (string $arm): string => $arm === VisibleGaps::DECLARED_NULL ? 'null' : $arm, $arms);
        }

        foreach (array_diff($written, $arms, $gaps, ['null', VisibleGaps::DECLARED_NULL]) as $arm) {
            $bare = VisibleGaps::stripped($arm)[0];
            $at = array_find_key($arms, static fn (string $own): bool => VisibleGaps::stripped($own)[0] === $bare);

            if ($at !== null) {
                $arms[$at] = self::armWithGapsOf($arms[$at], $arm);
            }
        }

        $joined = implode(' | ', $arms);
        $unplaced = array_diff(VisibleGaps::ids($value), VisibleGaps::ids($joined));

        return VisibleGaps::restored($joined, [...$gaps, ...array_map(VisibleGaps::arm(...), $unplaced)]);
    }

    /**
     * One arm with the gaps of another spelled alike but for those, element by element; of two arms whose elements
     * nothing names, such as intersections, the one that shows a gap.
     */
    private static function armWithGapsOf(string $arm, string $other): string
    {
        $values = array_column(self::elements($other) ?? [], 0);
        $joined = self::withElements($arm, static function (string $element) use (&$values): string {
            return self::withGapsOf($element, array_shift($values) ?? $element);
        });

        return $joined === null
            ? (VisibleGaps::holds($arm) ? $arm : $other)
            : VisibleGaps::opened($joined, VisibleGaps::members($other)[1] ?? false);
    }

    /**
     * Whether the call leaves a member as it is, gaps aside: each element holds the values it writes, and an empty list
     * holds no element for any call but an append to write. A key path names the member below that the call takes, in
     * each arm that holds it.
     *
     * @param  list<string>  $path
     * @param  list<string>  $written
     */
    private function keeps(string $member, array $path, array $written): bool
    {
        $arms = TsTypeShape::splitTopLevel(VisibleGaps::stripped($member)[0], ['|']);

        if ($path !== []) {
            $key = array_shift($path);

            return array_all($arms, function (string $arm) use ($key, $path, $written): bool {
                $own = self::armMember($arm, $key);

                return $own === null ? ! self::holdsUnlisted($arm) : $this->keeps($own, $path, $written);
            });
        }

        $values = array_map(static fn (string $value): string => VisibleGaps::stripped($value)[0], $written);

        return array_all($arms, fn (string $arm): bool => $arm === 'null'
            || ($this !== self::Appends && in_array($arm, ['never[]', '[]'], true))
            || $this->left($arm, static fn (): array => $values) === $arm);
    }

    /**
     * What the call leaves in the whole value.
     *
     * @param  Written  $written
     */
    private function leftWhole(string $type, Closure $written, bool $reindexed, ?string $matches): ?string
    {
        if ($this === self::KeepsNumber) {
            return $type === 'number' ? $type : null;
        }

        $arms = TsTypeShape::splitTopLevel($type, ['|']);

        // A call that may not run leaves the value held, so the matches replace only an empty list or one they type.
        if ($this === self::WritesMatches) {
            return $matches !== null && array_diff($arms, ['never[]', '[]', ...TsTypeShape::splitTopLevel($matches, ['|'])]) === []
                ? $matches
                : null;
        }

        if (! array_any($arms, static fn (string $arm): bool => $arm !== 'null')) {
            return $this === self::KeepsAny ? $type : null;
        }

        $left = [];

        foreach ($arms as $arm) {
            $kept = $arm === 'null' ? $arm : $this->leftArm($arm, $written, $reindexed);

            if ($kept === null) {
                return null;
            }

            $left[] = $kept;
        }

        return $left === $arms ? $type : implode(' | ', array_values(array_unique($left)));
    }

    /**
     * What the call leaves in one arm that is not `null`.
     *
     * @param  Written  $written
     */
    private function leftArm(string $arm, Closure $written, bool $reindexed): ?string
    {
        return match ($this) {
            self::KeepsAny => $arm,
            self::KeepsList => ArrayArms::listElement($arm) === null ? null : $arm,
            self::KeepsObject => match (true) {
                TsTypeShape::isObjectLike($arm) => $arm,
                $reindexed && ArrayArms::listElement($arm) !== null => $arm,
                // A re-indexed tuple lists its members in sorted order, never in the declared one.
                $reindexed && $arm !== '[]' && TsTypeShape::isWrapped($arm, '[', ']') => TsTypeShape::listType(
                    array_column(self::elements($arm) ?? [], 0),
                ),
                default => self::keyedOutOfOrder($arm),
            },
            self::Appends => self::listedElements($arm) === null ? null : self::elementsWritten($arm, $written),
            self::WritesElements => self::elementsWritten($arm, $written),
            self::WritesLeaves => self::leavesWritten($arm, $written),
            self::KeepsNumber, self::WritesMatches, self::Replaces => null,
        };
    }
}
