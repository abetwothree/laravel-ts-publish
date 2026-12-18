<?php

declare(strict_types=1);

namespace AbeTwoThree\LaravelTsPublish\Support;

use AbeTwoThree\LaravelTsPublish\Attributes\TsType;
use AbeTwoThree\LaravelTsPublish\Cache\DependencyRecorder;
use AbeTwoThree\LaravelTsPublish\Facades\TsTypeString;
use Illuminate\Contracts\Broadcasting\ShouldBroadcast;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Http\Resources\Json\JsonResource;
use ReflectionClass;

/**
 * Resolves a class's override: the `#[TsType]` it declares, joined by those of its traits, interfaces and parents.
 *
 * One contributor publishes as written; two or more publish the composed `{Basename}Type` that extends them all.
 *
 * @phpstan-type Contributor = array{type: string, import: ?string, declaredBy: class-string}
 * @phpstan-type ClassOverride = array{class: class-string, type: string, customImports: array<string, list<string>>,
 *     composed: bool, contributors: list<Contributor>, leftOut: list<Contributor>}
 *
 * @internal
 */
final class ClassTypeOverride
{
    /** The classes another publisher writes a file for, so a composed module would take that file's name. */
    private const array OWNED = [Model::class, JsonResource::class, ShouldBroadcast::class, FormRequest::class];

    /**
     * The classes whose `new` publishes the class itself, not its override: a model's JSON depends on its runtime
     * attributes, casts and hidden fields, and an API resource publishes its own type. OWNED's others keep theirs.
     */
    private const array PUBLISHED_AS_ITSELF = [Model::class, JsonResource::class];

    /** @var array<string, list<Contributor>> */
    private static array $contributors = [];

    /** @var array<string, ClassOverride|null> */
    private static array $resolved = [];

    /**
     * Each override a class publishes from: its own, then each trait's in `use` order, each declared interface's,
     * then its parent's by the same rule. A contributor reached twice keeps its first place, and one declaring
     * `inherit: false` brings only its own override.
     *
     * @return list<Contributor>
     */
    public static function contributors(string $class): array
    {
        $class = ltrim($class, '\\');

        if (isset(self::$contributors[$class])) {
            return self::$contributors[$class];
        }

        if (! class_exists($class) && ! interface_exists($class) && ! trait_exists($class)) {
            return [];
        }

        $reflection = new ReflectionClass($class);
        $tsType = ($reflection->getAttributes(TsType::class)[0] ?? null)?->newInstance();
        $own = $tsType === null ? [] : [self::contributor($tsType, $reflection->getName())];

        if ($tsType !== null && ! $tsType->inherit) {
            return self::$contributors[$class] = $own;
        }

        $parent = $reflection->getParentClass();
        $reached = [
            $own,
            ...array_map(self::contributors(...), $reflection->getTraitNames()),
            ...array_map(self::contributors(...), self::declaredInterfaces($reflection)),
            $parent === false ? [] : self::contributors($parent->getName()),
        ];

        $unique = [];

        foreach (array_merge(...$reached) as $contributor) {
            $unique[$contributor['declaredBy']] ??= $contributor;
        }

        return self::$contributors[$class] = array_values($unique);
    }

    /**
     * What a value of a class publishes: null when no contributor has an override. Two or more compose only when each
     * can be extended, no other publisher owns the class and ComposedClassTypes::composes() admits it; otherwise the
     * nearest wins. `class` is the class's declared name, however the caller spelled it.
     *
     * @return ClassOverride|null
     */
    public static function resolve(string $class): ?array
    {
        // On a memo hit too: each consumer's dependency recording needs the files this answer read.
        DependencyRecorder::recordClass($class);

        if (array_key_exists($class, self::$resolved)) {
            return self::$resolved[$class];
        }

        if (! class_exists($class) && ! interface_exists($class)) {
            return self::$resolved[$class] = null;
        }

        $declared = new ReflectionClass($class)->getName();

        // G2: a hit raises no warning again, so one a read unit's fallback rolls back must stand (durable()).
        if (! array_key_exists($declared, self::$resolved)) {
            self::$resolved[$declared] = AnalysisWarnings::durable(static fn (): ?array => self::resolveDeclared($declared));
        }

        return self::$resolved[$class] = self::$resolved[$declared];
    }

    /**
     * Whether a `new` of a class publishes the class's override: it has one and is none of PUBLISHED_AS_ITSELF.
     */
    public static function appliesToNew(string $class): bool
    {
        return ! array_any(self::PUBLISHED_AS_ITSELF, static fn (string $itself): bool => is_a($class, $itself, true))
            && self::resolve($class) !== null;
    }

    /**
     * The custom imports one contributor's override brings: its import path with the names its type spells.
     *
     * @param  Contributor  $contributor
     * @return array<string, list<string>>
     */
    public static function importsOf(array $contributor): array
    {
        $names = $contributor['import'] === null ? [] : TsTypeString::extractImportableTypes($contributor['type']);

        return $contributor['import'] === null || $names === [] ? [] : [$contributor['import'] => $names];
    }

    /**
     * Forget every memoized answer, at the start of a run.
     */
    public static function flush(): void
    {
        self::$contributors = [];
        self::$resolved = [];
    }

    /**
     * One override as a contributor, named by the class, trait or interface that declares it.
     *
     * @param  class-string  $declaredBy
     * @return Contributor
     */
    private static function contributor(TsType $tsType, string $declaredBy): array
    {
        return is_array($tsType->type)
            ? ['type' => $tsType->type['type'], 'import' => $tsType->type['import'] ?? null, 'declaredBy' => $declaredBy]
            : ['type' => $tsType->type, 'import' => null, 'declaredBy' => $declaredBy];
    }

    /**
     * What a value of a class publishes, for the class's declared name.
     *
     * @param  class-string  $class
     * @return ClassOverride|null
     */
    private static function resolveDeclared(string $class): ?array
    {
        $contributors = self::contributors($class);

        return match (true) {
            $contributors === [] => null,
            self::isOwned($class) => self::ownedOverride($class, $contributors),
            default => self::composedOrNearest($class, $contributors),
        };
    }

    /**
     * The interfaces a class or interface adds itself: not its parent's, and not one another listed one extends.
     *
     * Reflection lists a declared interface once even when its parent implements it too, so such a repeat contributes
     * in the parent's place.
     *
     * @param  ReflectionClass<object>  $reflection
     * @return list<string>
     */
    private static function declaredInterfaces(ReflectionClass $reflection): array
    {
        $parent = $reflection->getParentClass();
        $own = array_values(array_diff($reflection->getInterfaceNames(), $parent === false ? [] : $parent->getInterfaceNames()));

        return array_values(array_filter($own, static fn (string $interface): bool => ! array_any(
            $own,
            static fn (string $other): bool => is_subclass_of($other, $interface),
        )));
    }

    /**
     * Whether another publisher writes this class's file, so its own override stands alone. A routed controller's file
     * is the routes publisher's, at the path its module would take, whatever the routes filters say.
     */
    private static function isOwned(string $class): bool
    {
        return enum_exists($class)
            || array_any(self::OWNED, static fn (string $owned): bool => is_a($class, $owned, true))
            || RoutedControllers::has($class);
    }

    /**
     * An owned class's own override, else its nearest parent class's, never composed. A trait's or interface's is left
     * out with a warning; a parent class's that a nearer one shadows is left out silently, as inheritance does.
     *
     * @param  class-string  $class
     * @param  non-empty-list<Contributor>  $contributors
     * @return ClassOverride|null
     */
    private static function ownedOverride(string $class, array $contributors): ?array
    {
        $classes = [$class, ...array_values(class_parents($class) ?: [])];
        $fromClasses = static fn (array $contributor): bool => in_array($contributor['declaredBy'], $classes, true);
        $published = array_find($contributors, $fromClasses);
        $leftOut = array_values(array_filter($contributors, static fn (array $contributor): bool => ! $fromClasses($contributor)));

        self::warnLeftOut(
            $class,
            $published,
            $leftOut,
            "a model, API resource, broadcast event, form request, route controller or enum publishes only its own or a parent class's",
        );

        return $published === null ? null : self::asWritten($class, $published, $leftOut);
    }

    /**
     * The composed type when every contributor can be extended and the class may compose, else the nearest contributor,
     * with a warning naming those left out when one cannot be extended.
     *
     * @param  class-string  $class
     * @param  non-empty-list<Contributor>  $contributors
     * @return ClassOverride
     */
    private static function composedOrNearest(string $class, array $contributors): array
    {
        if (count($contributors) === 1) {
            return self::asWritten($class, $contributors[0], []);
        }

        $unextendable = array_find($contributors, static fn (array $contributor): bool => ! TsTypeString::isExtendable($contributor['type']));

        if ($unextendable === null && ComposedClassTypes::composes($class)) {
            $typeName = ComposedClassTypes::typeName($class);

            return [
                'class' => $class,
                'type' => $typeName,
                'customImports' => [ComposedClassTypes::marker($class) => [$typeName]],
                'contributors' => $contributors,
                'composed' => true,
                'leftOut' => [],
            ];
        }

        $leftOut = array_slice($contributors, 1);

        // Class types off, their filters or #[TsExclude] are the project's choice, so only an unextendable type warns.
        if ($unextendable !== null) {
            self::warnLeftOut($class, $contributors[0], $leftOut, "a composed type cannot extend [{$unextendable['type']}]");
        }

        return self::asWritten($class, $contributors[0], $leftOut);
    }

    /**
     * One contributor published as written, with the import its override names.
     *
     * @param  class-string  $class
     * @param  Contributor  $contributor
     * @param  list<Contributor>  $leftOut
     * @return ClassOverride
     */
    private static function asWritten(string $class, array $contributor, array $leftOut): array
    {
        return [
            'class' => $class,
            'type' => $contributor['type'],
            'customImports' => self::importsOf($contributor),
            'contributors' => [$contributor],
            'composed' => false,
            'leftOut' => $leftOut,
        ];
    }

    /**
     * Tell the run which overrides a class leaves out, and why.
     *
     * @param  Contributor|null  $published
     * @param  list<Contributor>  $leftOut
     */
    private static function warnLeftOut(string $class, ?array $published, array $leftOut, string $reason): void
    {
        if ($leftOut === []) {
            return;
        }

        AnalysisWarnings::addOnce($class, sprintf(
            '%s and leaves out %s: %s.',
            $published === null ? 'Publishes no #[TsType]' : "Publishes the #[TsType] [{$published['type']}] alone",
            implode(', ', array_map(
                static fn (array $contributor): string => "[{$contributor['type']}] from [{$contributor['declaredBy']}]",
                $leftOut,
            )),
            $reason,
        ));
    }
}
