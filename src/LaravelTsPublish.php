<?php

declare(strict_types=1);

namespace AbeTwoThree\LaravelTsPublish;

use AbeTwoThree\LaravelTsPublish\Ast\Analysis\AnalysisMemo;
use AbeTwoThree\LaravelTsPublish\Ast\Analysis\DroppedUnionArms;
use AbeTwoThree\LaravelTsPublish\Ast\AstEngine;
use AbeTwoThree\LaravelTsPublish\Ast\Composition\TokenSlots;
use AbeTwoThree\LaravelTsPublish\Ast\Docblocks\DeclaringFile;
use AbeTwoThree\LaravelTsPublish\Ast\Docblocks\DocblockNames;
use AbeTwoThree\LaravelTsPublish\Ast\Docblocks\DocblockTags;
use AbeTwoThree\LaravelTsPublish\Ast\Docblocks\PropertyDocblockTypeReader;
use AbeTwoThree\LaravelTsPublish\Ast\Docblocks\TypeAliases;
use AbeTwoThree\LaravelTsPublish\Ast\Enums\EnumNames;
use AbeTwoThree\LaravelTsPublish\Ast\Members\CastCasters;
use AbeTwoThree\LaravelTsPublish\Ast\Members\DependencyFiles;
use AbeTwoThree\LaravelTsPublish\Ast\Parsing\AstParser;
use AbeTwoThree\LaravelTsPublish\Ast\Parsing\ReturnLiteralReader;
use AbeTwoThree\LaravelTsPublish\Ast\Receivers\DeclaredClasses;
use AbeTwoThree\LaravelTsPublish\Ast\Values\ResultTypeInfoBridge;
use AbeTwoThree\LaravelTsPublish\Cache\DependencyRecorder;
use AbeTwoThree\LaravelTsPublish\Cache\PublishedClasses;
use AbeTwoThree\LaravelTsPublish\Collectors\PublishedEnums;
use AbeTwoThree\LaravelTsPublish\Facades\JsEmitter;
use AbeTwoThree\LaravelTsPublish\Facades\TsNaming;
use AbeTwoThree\LaravelTsPublish\Facades\TsTypeString;
use AbeTwoThree\LaravelTsPublish\Support\ClassTokenQueue;
use AbeTwoThree\LaravelTsPublish\Support\ClassTypeOverride;
use AbeTwoThree\LaravelTsPublish\Support\ComposedClassTypes;
use AbeTwoThree\LaravelTsPublish\Support\ImportMaps;
use AbeTwoThree\LaravelTsPublish\Support\ImportNameRegistry;
use AbeTwoThree\LaravelTsPublish\Support\PhpArrayKey;
use AbeTwoThree\LaravelTsPublish\Support\StringSerialization;
use AbeTwoThree\LaravelTsPublish\Support\TsTypeShape;
use AbeTwoThree\LaravelTsPublish\Support\TsTypeString as TsTypeStringService;
use AbeTwoThree\LaravelTsPublish\Support\TypeStrings\ArrayArms;
use AbeTwoThree\LaravelTsPublish\Support\TypeStrings\ScanDialect;
use AbeTwoThree\LaravelTsPublish\Support\TypeStrings\TypeScanner;
use AllowDynamicProperties;
use ArrayObject;
use Carbon\Carbon;
use Carbon\CarbonInterval;
use Carbon\CarbonPeriod;
use Closure;
use DateTimeInterface;
use Illuminate\Contracts\Database\Eloquent\Castable;
use Illuminate\Contracts\Database\Eloquent\CastsAttributes;
use Illuminate\Contracts\Database\Eloquent\SerializesCastableAttributes;
use Illuminate\Contracts\Support\Arrayable;
use Illuminate\Database\Eloquent\Casts\AsCollection;
use Illuminate\Database\Eloquent\Casts\AsEnumCollection;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;
use JsonSerializable;
use PhpParser\Error;
use PhpParser\Node;
use PhpParser\Node\Name;
use PhpParser\Node\Scalar\String_;
use PhpParser\Node\Stmt\Class_;
use PhpParser\Node\Stmt\GroupUse;
use PhpParser\Node\Stmt\Namespace_;
use PhpParser\Node\Stmt\TraitUse;
use PhpParser\Node\Stmt\Use_;
use PhpParser\NodeFinder;
use ReflectionClass;
use ReflectionException;
use ReflectionFunction;
use ReflectionFunctionAbstract;
use ReflectionIntersectionType;
use ReflectionMethod;
use ReflectionNamedType;
use ReflectionProperty;
use ReflectionType;
use ReflectionUnionType;
use SplFileInfo;
use Throwable;
use UnitEnum;

/**
 * @phpstan-type TypeScriptTypeInfo = array{
 *    type: string,
 *    enums: list<string>,
 *    enumTypes: list<string>,
 *    classes: list<string>,
 *    customImports: array<string, list<string>>,
 *    enumFqcns: list<class-string>,
 *    classFqcns: list<class-string>,
 *    classTokenFqcns?: list<class-string|null>,
 *    enumTokenFqcns?: list<class-string>,
 *    omit?: bool,
 *    keepsKeys?: bool,
 *    closedToDottedKeys?: bool,
 *    listKeys?: bool,
 *    sendsEnumScalar?: true,
 *    wrappedEnumFqcns?: list<class-string>,
 *    wrapConstFqcns?: list<class-string>,
 *    typedByClass?: true,
 * }
 * @phpstan-type DateArm = array{class: string, nullable: bool}
 * @phpstan-type ShapeTypeInfo = array{
 *    type: string,
 *    customImports: array<string, list<string>>,
 *    tokenFqcns?: Slots,
 *    phpDoc?: string,
 * }
 * @phpstan-type ShapeEntry = array{key: string, implicit: bool, optional: bool, type: string}
 * @phpstan-type PhpDocShape = array{kind: 'array'|'list'|'object', entries: list<ShapeEntry>, sealed: bool}
 *
 * @phpstan-import-type SiblingImportNames from ImportNameRegistry
 * @phpstan-import-type Slots from TokenSlots
 *
 * `enums` holds PHP enum const names (display only); `enumTypes` holds the TS alias names emitted in imports.
 * `classTokenFqcns` is the queue aliasing walks against the class tokens of `type`, left to right, set only where
 * `classFqcns`, each class once, cannot say which token is whose: one name spelled for two classes, the queue not
 * outrunning its tokens, or an override spelling a class's name, whose token is null, which fqcnsOf() leaves out.
 * `enumTokenFqcns` is that queue for the enum tokens, set only where two enums of `enumFqcns` share a name.
 * `omit`, when true, signals a property that resolved to nothing useful and should be dropped from
 * generated output entirely rather than emitted as `unknown` (see omittedTypeScriptInfo()).
 *
 * `keepsKeys`, when true, says `type` is the JSON a class declares for its object, which an API resource's filter
 * never enters, so its numeric keys are never re-indexed. `closedToDottedKeys`, when true, says that object is a
 * `JsonSerializable` Inertia does not open, so a dotted key under it replaces it.
 *
 * `listKeys`, when true, says each list arm of `type` is keyed by ints, as `list<T>` and `array<int, T>` are; PHPDoc's
 * `T[]` and `array<T>` take any key.
 *
 * `sendsEnumScalar` says the enum alias in `type` stands for a scalar the value sends, a `->value` or `->name` read or
 * a case literal the alias took in, so a model's Resource interface keeps the alias rather than `AsEnum<typeof X>`.
 * `wrappedEnumFqcns` lists each enum the value wraps in an `EnumResource`, whose alias takes in no case literal there.
 * `wrapConstFqcns` is the enum behind each `typeof` const `type` spells, one per token in print order, for aliasing.
 *
 * `typedByClass` says `type` is what a class's `#[TsType]` or a custom cast declares the value writes, while PHP holds
 * the object or whatever the cast's get() returns, so no guard on the value can be decided by `type`.
 *
 * A docblock's `tokenFqcns` holds, for each token of a name a class in `type` is spelled with, the class a generated
 * file exports behind it, or null where an override spells that name, in a nested shape or a container too: a reader
 * that carries no class ignores it.
 *
 * The delegations below keep every `LaravelTsPublish::` helper answering for callers outside this
 * package; inside it, call the helper's own facade.
 */
class LaravelTsPublish
{
    /**
     * {@see TsTypeStringService::TS_PRIMITIVES}
     *
     * @var list<string>
     */
    public const array TS_PRIMITIVES = TsTypeStringService::TS_PRIMITIVES;

    /** The object json_encode() writes for a DateTime or DateTimeImmutable that keeps PHP's own serialization. */
    public const string DATE_TIME_OBJECT_TYPE = '{ date: string; timezone_type: number; timezone: string }';

    /** The object json_encode() writes for a CarbonInterval: DateInterval's fields, never built from a date string. */
    public const string CARBON_INTERVAL_OBJECT_TYPE = '{ y: number; m: number; d: number; h: number; i: number; s: number; '
        .'f: number; invert: number; days: number | false; from_string: false }';

    /** The PHPDoc integer subtypes PHPStan names, each holding an int as an `int<min, max>` range does. */
    protected const array INTEGER_SUBTYPES = ['positive-int', 'negative-int', 'non-negative-int', 'non-positive-int', 'non-zero-int'];

    /** What stands in for a nullable type's `?`, as in `?string`, while a conditional is split at its test's `?`. */
    private const string NULLABLE_MARK = "\x01";

    /** The guard key prefix of a caster method's body read, whose cut is the only one that shapes a get() reading. */
    private const string CASTER_BODY_GUARD = 'caster-body:';

    protected static ?Closure $callCommandWith = null;

    /**
     * "{FQCN}::{method}" keys currently being expanded by arrayableShapeType(), as a recursion guard.
     *
     * @var array<string, true>
     */
    protected array $shapeExpansionStack = [];

    /**
     * The classes whose `@phpstan-type` aliases a bare docblock name resolves against, innermost last: each docblock
     * read pushes the class whose file wrote it, so a class it names never reads the namer's aliases.
     *
     * @var list<ReflectionClass<object>>
     */
    protected array $aliasContextStack = [];

    /**
     * "{FQCN}::{alias}" keys currently being expanded by docblockAliasType(), as a recursion guard.
     *
     * @var array<string, true>
     */
    protected array $aliasExpansionStack = [];

    /**
     * Per-class cache of resolved phpstan/psalm type aliases: FQCN => alias name => resolved
     * definition, or null when the class carries no such alias. TypeAliases holds it; this reads it.
     *
     * @var array<string, array<string, array{definition: string, class: ReflectionClass<object>}|null>>
     */
    protected array $phpstanTypeAliasCache {
        get => array_map(
            fn (array $answers): array => array_map(
                fn (?array $alias): ?array => $alias === null ? null : [...$alias, 'class' => new ReflectionClass($alias['class'])],
                $answers,
            ),
            TypeAliases::answers(),
        );
    }

    /**
     * The files each cached alias answer read, FQCN => alias name => paths, replayed on a reuse; null when the answer
     * was cached while nothing recorded. TypeAliases holds it; this reads it.
     *
     * @var array<string, array<string, list<string>|null>>
     */
    protected array $phpstanTypeAliasPaths {
        get => TypeAliases::answerPaths();
    }

    /**
     * Per-file cache of resolved `use`-statement short-name → FQCN maps, keyed by file path.
     *
     * @var array<string, array<string, class-string>>
     */
    protected array $useStatementsCache = [];

    /**
     * Whether a shape, a docblock's or a value object's, keeps a member its own custom imports bring in. Off under a
     * reader that returns a type string alone, whose caller has nowhere to put an import; see withoutShapeImports().
     */
    private bool $shapesCarryImports = true;

    /**
     * Whether a shape keeps a member naming a class, by the class behind each of its tokens. Off where the result has
     * no class channel to carry it, as a value object's own docblock shape has none; see withoutShapeClasses().
     */
    private bool $shapesCarryClasses = true;

    /**
     * Whether a cast is read as the value get() returns, which a read off the model sends, rather than as what
     * Model::toArray() writes; see castValueToTsType().
     */
    private bool $readsCastValue = false;

    /**
     * Whether a serialize() type takes no null from get(), as on a NOT NULL column; see columnCastToTsType().
     */
    private bool $omitsGetNull = false;

    /**
     * Set something to do when the publish command runs, using a callback Closure
     */
    public static function callCommandUsing(Closure $resolver): void
    {
        self::$callCommandWith = $resolver;
    }

    /**
     * {@see TsNaming::resolveRelativePath()}
     */
    public static function resolveRelativePath(string $absolutePath): string
    {
        return TsNaming::resolveRelativePath($absolutePath);
    }

    /**
     * Invoke the callback set by callCommandUsing() before running the publish command.
     */
    public function callCommandWith(): void
    {
        if (self::$callCommandWith instanceof Closure) {
            (self::$callCommandWith)();
        }
    }

    /**
     * @return array<string, string|(callable(): string)>
     */
    public function typesMap(): array
    {
        return (new TypeScriptMap)->gather();
    }

    /**
     * @return array<class-string, string>
     */
    public function relationsMap(): array
    {
        return (new RelationMap)->gather();
    }

    /**
     * Resolve the nullability strategy for a relation type, given a short class name or a FQCN, and its relation class.
     */
    public function relationStrategy(string $type, ?string $relationClass = null): string
    {
        return (new RelationMap)->strategyFor($type, $relationClass);
    }

    /**
     * {@see TsNaming::keyCase()}
     */
    public function keyCase(string $key, string $case): string
    {
        return TsNaming::keyCase($key, $case);
    }

    /**
     * Resolve the TypeScript type for a given PHP type.
     *
     * The numbered steps below are ordered deliberately: every class-shaped resolution runs before the
     * partial map match, which would otherwise match a substring like "int" inside a class name.
     *
     * @return TypeScriptTypeInfo
     */
    public function toTsType(string $phpType): array
    {
        $typesMap = $this->typesMap(); // keys are already lowercased
        $lower = strtolower($phpType);
        $result = $this->emptyTypeScriptInfo();

        // 0. Nullable shorthand ?T
        if (str_starts_with($phpType, '?')) {
            $inner = $this->toTsType(substr($phpType, 1));

            return [...$inner, 'type' => $this->withNullArm($inner['type'])];
        }

        // 1. Exact map match. The DateTime class lowercases to the `datetime` column type, which it is not.
        $mapping = $typesMap[$lower] ?? null;

        if ($mapping !== null && ! ($lower === 'datetime' && $this->isPlainDateClass($phpType))) {
            $result['type'] = is_string($mapping) ? $mapping : $mapping();

            return $result;
        }

        // 1a. Bare-name fallback: a sized native DB type ("varchar(255)", "decimal(10,2)",
        //     "tinyint(4)") has no exact entry, but the name before '(' usually does. A literal
        //     parameterized key like "tinyint(1)" is still caught by step 1 above, so it can't be shadowed.
        $parenPos = strpos($lower, '(');

        if ($parenPos !== false && $parenPos > 0) {
            $bareMapping = $typesMap[substr($lower, 0, $parenPos)] ?? null;

            if ($bareMapping !== null) {
                $result['type'] = is_string($bareMapping) ? $bareMapping : $bareMapping();

                return $result;
            }
        }

        // 1b. Castable-with-arguments cast strings: "CastClass:arg1,arg2". The head must be
        //     an existing class so DB strings like "decimal:2" never enter this branch.
        $colonPos = strpos($phpType, ':');

        if ($colonPos !== false) {
            $head = substr($phpType, 0, $colonPos);
            $args = array_map(trim(...), explode(',', substr($phpType, $colonPos + 1)));

            if (class_exists($head)) {
                return $this->resolveCastWithArguments($head, $args, $result);
            }
        }

        // 2. #[TsType] explicit override, ahead of every automatic resolution: the class's own, its traits', its
        //    interfaces' and its parents'. resolve() records the class's files, which this and every later step read.
        if (class_exists($phpType) || interface_exists($phpType)) {
            $override = ClassTypeOverride::resolve($phpType);

            if ($override !== null) {
                if ($override['composed']) {
                    ComposedClassTypes::register($override['class']);
                }

                return [
                    ...$result,
                    'type' => $override['type'],
                    'customImports' => $override['customImports'],
                    'typedByClass' => true,
                ];
            }
        }

        // 3. PHP enum, before the partial match so "App\Enums\Status" can't hit the "enum" => "string" entry
        if (class_exists($phpType) && (new ReflectionClass($phpType))->isEnum()) {
            $name = TsNaming::enumName($phpType);

            $result['type'] = $name.'Type';
            $result['enums'] = [$name];
            $result['enumTypes'] = [$name.'Type'];
            $result['enumFqcns'] = [$phpType];

            return $result;
        }

        // 4. Custom CastsAttributes class — infer from get()'s return type or `@return`, otherwise unknown.
        //    Model::toArray() writes a serializing caster's serialize() value instead, and runs serializeDate() on a
        //    date a class cast returns, so a declared date is the date type.
        if (class_exists($phpType) && is_a($phpType, CastsAttributes::class, true)) {
            $castReturnType = ($this->readsCastValue ? null : $this->serializedCastTypes($phpType))
                ?? $this->serializedDateReturnTypes(new ReflectionMethod($phpType, 'get'))
                ?? $this->castGetReturnTypes(new ReflectionClass($phpType));

            // A read of the value sends what get() returns, so where it declares only `mixed` its returns may prove it.
            if ($this->readsCastValue && TsTypeString::isUnknownOnly($castReturnType['type'])) {
                $castReturnType = $this->getBodyTypes($phpType) ?? $castReturnType;
            }

            if ($castReturnType['type'] !== 'unknown') {
                return [...$castReturnType, 'typedByClass' => true];
            }

            $result['type'] = 'unknown';

            return $result;
        }

        // 4b. A DateTime or DateTimeImmutable with no jsonSerialize() reaches JSON as PHP's own object, not a string,
        //     and a DateTimeInterface holds either that object or a Carbon date's string.
        if ($this->isPlainDateClass($phpType)) {
            $result['type'] = self::DATE_TIME_OBJECT_TYPE;

            return $result;
        }

        if (ltrim($phpType, '\\') === DateTimeInterface::class) {
            $result['type'] = $this->carbonDateType().' | '.self::DATE_TIME_OBJECT_TYPE;

            return $result;
        }

        // 4c. A CarbonInterval reaches JSON as DateInterval's fields.
        if (is_a($phpType, CarbonInterval::class, true) && ! is_a($phpType, JsonSerializable::class, true)) {
            $result['type'] = self::CARBON_INTERVAL_OBJECT_TYPE;

            return $result;
        }

        // 4d. A CarbonPeriod's own jsonSerialize() lists its dates, each written as Carbon writes it.
        if (is_a($phpType, CarbonPeriod::class, true)
            && new ReflectionMethod($phpType, 'jsonSerialize')->getDeclaringClass()->getName() === CarbonPeriod::class) {
            return $this->wrapAsArray([...$result, 'type' => $this->carbonDateType()]);
        }

        // 5a. Arrayable (non-Model) → object shape from toArray(). Model implements Arrayable
        //     transitively, so Model subclasses are excluded and left for step 5.
        if (class_exists($phpType)
            && ! is_a($phpType, Model::class, true)
            && is_a($phpType, Arrayable::class, true)
        ) {
            $shape = $this->shapeChannels(fn (): ?array => $this->arrayableShapeType($phpType, 'toArray'), enumsInTurn: true);

            return [...$result, ...($shape ?? ['type' => 'unknown[]']), 'keepsKeys' => true];
        }

        // 5a-bis. JsonSerializable (non-Model, non-Arrayable) → object shape from jsonSerialize().
        //     No shape falls through rather than forcing unknown[]: unlike Arrayable, a bare
        //     JsonSerializable isn't guaranteed to be array-shaped. Property inference is withheld
        //     for the same reason — jsonSerialize() carries no contract tying its return value to
        //     the object's own properties, unlike toArray()'s (array) $this convention.
        if (class_exists($phpType)
            && ! is_a($phpType, Model::class, true)
            && is_a($phpType, JsonSerializable::class, true)
        ) {
            $shape = $this->arrayableShapeType($phpType, 'jsonSerialize', fallbackToProperties: false);
            $shapeType = $shape['type'] ?? $this->stringableArrayJsonType($phpType);

            if ($shapeType !== null) {
                return [
                    ...$result,
                    'type' => $shapeType,
                    'customImports' => $shape['customImports'] ?? [],
                    'keepsKeys' => true,
                    'closedToDottedKeys' => true,
                ];
            }
        }

        // 5b. A class json_encode() writes as a string, `string` or `string | null`, as jsonSerialize() declares it or
        //     a `mixed` one's `@return` says, which may name PHP's date object instead; never by __toString(). A date
        //     writing a string, such as CarbonInterface or a Carbon subclass, follows Carbon's own date-map entry.
        $jsonString = StringSerialization::jsonStringType($phpType) ?? $this->docblockJsonSerializeType($phpType);

        if ($jsonString !== null) {
            $result['type'] = is_a($phpType, DateTimeInterface::class, true) && ! str_contains($jsonString, self::DATE_TIME_OBJECT_TYPE)
                ? $this->carbonDateType().(TsTypeString::hasNullArm($jsonString) ? ' | null' : '')
                : $jsonString;

            return $result;
        }

        // 5c. Plain class with typed public properties → inline them; the motivating case lacks a published file,
        //     though publication is a real axis 5c never tests. Approximates json_encode(), which drops uninitialized
        //     ones. JsonSerializable overrides that default; Model is subsumed by it, kept for 5a/5a-bis/5b symmetry.
        if (class_exists($phpType)
            && ! is_a($phpType, Model::class, true)
            && ! is_a($phpType, JsonSerializable::class, true)
            && $this->hasFullyTypedPublicProperties($phpType)
        ) {
            $shape = $this->shapeChannels(fn (): ?array => $this->publicPropertyShapeType($phpType), enumsInTurn: true);

            if ($shape !== null) {
                return [...$result, ...$shape, 'keepsKeys' => true];
            }
        }

        // 5d. A __toString() class json_encode() writes as its public properties, `{}` for none, or any keys where an
        //     instance can gain some. Any other class keeps its token, since the same rule would type a sentinel such
        //     as MissingValue, which a resource strips before it encodes.
        $stringableObject = class_exists($phpType)
            ? $this->shapeChannels(fn (): ?array => $this->stringableObjectType($phpType), enumsInTurn: true)
            : null;

        if ($stringableObject !== null) {
            return [...$result, ...$stringableObject, 'keepsKeys' => true];
        }

        // 5. Any other existing class
        if (class_exists($phpType)) {
            $name = class_basename($phpType);
            $result['type'] = $name;
            $result['classes'] = [$name];
            $result['classFqcns'] = [$phpType];

            return $result;
        }

        // 6. encrypted:* compound casts (before partial match so "encrypted:array" doesn't resolve to string)
        if (str_starts_with($lower, 'encrypted:')) {
            $inner = substr($lower, strlen('encrypted:'));

            return $this->toTsType($inner);
        }

        // 7. Partial map match (e.g. "tinyint(1)" contains "tinyint"). Class-like names are excluded —
        //    "Point" contains "int", "Update" contains "date" — which would emit a plausible wrong scalar.
        if (! $this->looksLikeClassName($phpType)) {
            foreach ($typesMap as $key => $value) {
                if (str_contains($lower, $key)) {
                    $result['type'] = is_string($value) ? $value : $value();

                    return $result;
                }
            }
        }

        $result['type'] = 'unknown';

        return $result;
    }

    /**
     * The type toTsType() publishes an enum as where it names no enum, as an override or a `custom_ts_mappings` entry
     * answers it; null for any other enum, or a class that is no enum.
     *
     * A value of such an enum spells that type, not the enum's names, though its channels may still carry the enum.
     *
     * @internal
     */
    public function retypedEnumType(string $class): ?string
    {
        if (! enum_exists($class)) {
            return null;
        }

        $info = $this->toTsType($class);

        return $info['enumFqcns'] === [] ? $info['type'] : null;
    }

    /**
     * Resolve the TypeScript type of an Eloquent cast's value: a cast name is not the column type it spells.
     *
     * Reads the cast as `HasAttributes::getCastType()` does: `decimal:N` by its case-sensitive prefix as `decimal`, a
     * built-in name trimmed and lowercased. A `custom_ts_mappings` entry for the cast, or for the type getCastType()
     * reads it as, goes through toTsType() under that name, and any other cast as it is spelled.
     *
     * @return TypeScriptTypeInfo
     */
    public function castToTsType(string $cast): array
    {
        $typesMap = new TypeScriptMap;
        $castType = str_starts_with($cast, 'decimal:') ? 'decimal' : trim($cast);

        // A user's entry for the cast, or for the type getCastType() reads it as, outranks each rule below.
        foreach ([$cast, $castType] as $mappedType) {
            if ($typesMap->isCustomMapped($mappedType)) {
                return $this->toTsType($mappedType);
            }
        }

        $type = match (true) {
            // asDecimal() returns a string on every driver.
            str_starts_with($cast, 'decimal:') => 'string',
            // asTimestamp() returns the Unix integer, and toArray() serializes no `timestamp` cast as a date.
            strtolower(trim($cast)) === 'timestamp' => 'number',
            default => null,
        };

        return $type === null
            ? $this->castableSerializedTypes($cast) ?? $this->castableValueTypes($cast) ?? $this->toTsType($cast)
            : [...$this->emptyTypeScriptInfo(), 'type' => $type];
    }

    /**
     * Resolve the type a read of an Eloquent cast's value off its model sends: castToTsType()'s, but a caster with a
     * serialize() method publishes the value its get() returns, which json_encode() writes as it is.
     *
     * @return TypeScriptTypeInfo
     */
    public function castValueToTsType(string $cast): array
    {
        return $this->readingCast(true, null, fn (): array => $this->castToTsType($cast));
    }

    /**
     * Resolve castToTsType() for a column: on a NOT NULL one ($nullable false), whose get() Laravel never hands a NULL,
     * a serialize() type takes no null from get(); a nullable column, or none, reads as castToTsType() does.
     *
     * @return TypeScriptTypeInfo
     */
    public function columnCastToTsType(string $cast, ?bool $nullable): array
    {
        return $nullable === false
            ? $this->readingCast(null, true, fn (): array => $this->castToTsType($cast))
            : $this->castToTsType($cast);
    }

    /**
     * {@see TsTypeString::shapeValueHasUnimportableToken()}
     *
     * @param  list<string>  $importableNames  Local names an import already brings into the file.
     */
    public function shapeValueHasUnimportableToken(string $type, array $importableNames = []): bool
    {
        return TsTypeString::shapeValueHasUnimportableToken($type, $importableNames);
    }

    /**
     * Resolve a phpstan/psalm type alias visible from a class: a local `@phpstan-type` definition
     * first, then a `@phpstan-import-type Name from Class [as Alias]`, as {@see TypeAliases::find()} reads it.
     *
     * @param  ReflectionClass<object>  $context
     * @param  array<string, true>  $seen  "{FQCN}::{alias}" lookups already under way, which answer null
     * @return array{definition: string, class: ReflectionClass<object>}|null
     */
    public function resolvePhpstanTypeAlias(string $name, ReflectionClass $context, array $seen = []): ?array
    {
        $alias = TypeAliases::lookup($name, $context, $seen);

        return $alias === null ? null : [...$alias, 'class' => new ReflectionClass($alias['class'])];
    }

    /**
     * @template T of object
     *
     * @param  ReflectionClass<T>  $class
     * @return TypeScriptTypeInfo
     */
    public function propertyTypes(ReflectionClass $class, string $property): array
    {
        DependencyRecorder::recordClass($class->getName());

        if (! $class->hasProperty($property)) {
            return $this->emptyTypeScriptInfo(); // @codeCoverageIgnore
        }

        $reflection = $class->getProperty($property);

        return $this->resolveReflectionType($reflection->getType(), $reflection->getDeclaringClass());
    }

    /**
     * @template T of object
     *
     * @param  ReflectionClass<T>  $class
     * @return TypeScriptTypeInfo
     */
    public function methodReturnedTypes(ReflectionClass $class, string $method): array
    {
        DependencyRecorder::recordClass($class->getName());

        if (! $class->hasMethod($method)) {
            return $this->emptyTypeScriptInfo();
        }

        return $this->reflectedReturnTypes($class->getMethod($method));
    }

    /**
     * Like `methodReturnedTypes`, but falls back to the `@return` docblock
     * when the method has no signature return type, or a vague one the docblock spells more closely.
     *
     * @template T of object
     *
     * @param  ReflectionClass<T>  $class
     * @return TypeScriptTypeInfo
     */
    public function methodOrDocblockReturnTypes(ReflectionClass $class, string $method): array
    {
        DependencyRecorder::recordClass($class->getName());

        if (! $class->hasMethod($method)) {
            return $this->emptyTypeScriptInfo();
        }

        $reflectionMethod = $class->getMethod($method);

        return $this->declaredOrDocblockTypes(
            $this->reflectedReturnTypes($reflectionMethod),
            fn (): array => $this->docblockReturnTypes($reflectionMethod),
        );
    }

    /**
     * {@see TsTypeString::isVagueTsType()}
     */
    public function isVagueTsType(string $type): bool
    {
        return TsTypeString::isVagueTsType($type);
    }

    /**
     * A closure's native return type, `self` and `parent` read against the closure's scope class.
     *
     * @return TypeScriptTypeInfo
     */
    public function closureReturnedTypes(Closure $closure): array
    {
        $function = new ReflectionFunction($closure);

        return $this->resolveReflectionType($function->getReturnType(), $function->getClosureScopeClass());
    }

    /**
     * The type a native return naming a date publishes where Model::toArray() runs a date through serializeDate(), as
     * for a class cast's get() or a new-style accessor's getter: each date arm is the date type. Null when none is.
     *
     * @return TypeScriptTypeInfo|null
     */
    public function serializedDateReturnTypes(ReflectionFunctionAbstract $function): ?array
    {
        $type = $function->getReturnType();

        return $this->serializedDateArms(
            $type instanceof ReflectionUnionType ? $type->getTypes() : [$type],
            fn (?ReflectionType $arm): ?array => $arm instanceof ReflectionNamedType
                && ! $arm->isBuiltin()
                && is_a($arm->getName(), DateTimeInterface::class, true)
                    ? ['class' => $arm->getName(), 'nullable' => $arm->allowsNull()]
                    : null,
            $this->resolveReflectionType(...),
        );
    }

    /**
     * Resolve a PHP function name (built-in or userland global) to its TypeScript return type.
     *
     * Only all-builtin scalar return types are mapped: a class return such as `Carbon\CarbonInterface` has no import
     * channel to attach to here, so the handlers that know such a helper (`now()`, `collect()`) type it themselves.
     *
     * @return TypeScriptTypeInfo
     */
    public function nativePhpFunctionReturnedTypes(string $name): array
    {
        /** @var array<string, TypeScriptTypeInfo> $cache */
        static $cache = [];

        /** @var array<string, string> $files */
        static $files = [];

        // Recorded on every read, as the cache below would otherwise hide a userland helper's file from later classes.
        DependencyRecorder::record($files[$name] ?? '');

        if (array_key_exists($name, $cache)) {
            return $cache[$name];
        }

        $result = $this->emptyTypeScriptInfo();

        try {
            $rf = new ReflectionFunction($name);
        } catch (ReflectionException) {
            return $cache[$name] = $result;
        }

        $files[$name] = (string) $rf->getFileName();
        DependencyRecorder::record($files[$name]);

        $returnType = $rf->getReturnType();

        if ($returnType === null) {
            return $cache[$name] = $result;
        }

        if ($returnType instanceof ReflectionNamedType && ! $returnType->isBuiltin()) {
            return $cache[$name] = $result;
        }

        if ($returnType instanceof ReflectionUnionType) {
            foreach ($returnType->getTypes() as $type) {
                if ($type instanceof ReflectionNamedType && ! $type->isBuiltin()) {
                    return $cache[$name] = $result;
                }
            }
        }

        return $cache[$name] = $this->resolveReflectionType($returnType);
    }

    /**
     * Resolve a reflected native type to TypeScript, reading `self` and `parent` against the declaring class.
     *
     * @param  ReflectionClass<object>|null  $declaringClass  the class `self` names where the type is written: a
     *                                                        member's declaring class, a closure's scope class
     * @return TypeScriptTypeInfo
     */
    public function resolveReflectionType(?ReflectionType $returnType, ?ReflectionClass $declaringClass = null): array
    {
        $result = $this->emptyTypeScriptInfo();

        if ($returnType instanceof ReflectionNamedType) {
            $result = $this->toTsType($this->reflectedTypeName($returnType, $declaringClass));

            if ($returnType->allowsNull() && $returnType->getName() !== 'null') {
                $result['type'] = $this->withNullArm($result['type']);
            }

            return $result;
        }

        // Intersection types (Countable&Iterator) have no meaningful TS equivalent
        if ($returnType instanceof ReflectionIntersectionType) {
            return $result;
        }

        if ($returnType instanceof ReflectionUnionType) {
            $infos = [];

            foreach ($returnType->getTypes() as $type) {
                $infos[] = $type instanceof ReflectionNamedType
                    ? $this->toTsType($this->reflectedTypeName($type, $declaringClass))
                    : $this->emptyTypeScriptInfo(); // ReflectionIntersectionType inside a DNF union → unknown
            }

            return $this->mergeTypeScriptInfos($infos);
        }

        return $result;
    }

    /**
     * The ReflectionClass whose file declares a method's body, a trait's for a method the class takes from one.
     *
     * @return ReflectionClass<object>
     */
    public function methodDeclaringFileClass(ReflectionMethod $method): ReflectionClass
    {
        return DeclaringFile::ofMethod($method);
    }

    /**
     * Replace a trait's @template names with the classes its consumer binds through `@use Trait<X>`.
     */
    public function bindTraitTemplates(string $typeString, ReflectionMethod $method): string
    {
        $trait = $this->methodDeclaringFileClass($method);

        if (! $trait->isTrait()) {
            return $typeString;
        }

        $templates = $this->traitTemplateNames($trait);
        $arguments = $templates === [] ? [] : $this->traitUseArguments($method->getDeclaringClass(), $trait);

        foreach ($templates as $index => $name) {
            if (! isset($arguments[$index])) {
                continue;
            }

            $typeString = (string) preg_replace('/(?<![\w\\\\$])'.preg_quote($name, '/').'(?![\w\\\\])/', '\\'.$arguments[$index], $typeString);
        }

        return $typeString;
    }

    /**
     * Parse a method's `@return` docblock — including multiline `array{...}` shapes — into type info,
     * resolving short class names through the declaring file's use statements.
     *
     * @return TypeScriptTypeInfo
     */
    public function docblockReturnTypes(ReflectionMethod $method): array
    {
        $docComment = $method->getDocComment();

        if ($docComment === false) {
            return $this->emptyTypeScriptInfo();
        }

        $returnTypeString = $this->extractReturnTypeFromDocblock($docComment);

        if ($returnTypeString === null) {
            return $this->emptyTypeScriptInfo();
        }

        return $this->resolveDocblockTypeStringAgainst(
            $this->bindTraitTemplates($returnTypeString, $method),
            $this->methodDeclaringFileClass($method),
        );
    }

    /**
     * Parse a closure's `@return` docblock into type info, resolving short class names through the file of the class
     * it was declared in; empty for a function declared outside a class.
     *
     * @return TypeScriptTypeInfo
     */
    public function functionDocblockReturnTypes(ReflectionFunction $function): array
    {
        $docComment = $function->getDocComment();
        $context = $function->getClosureScopeClass();
        $returnTypeString = $docComment === false ? null : $this->extractReturnTypeFromDocblock($docComment);

        return $returnTypeString === null || $context === null
            ? $this->emptyTypeScriptInfo()
            : $this->resolveDocblockTypeStringAgainst($returnTypeString, $context);
    }

    /**
     * Parse `Attribute<Getter, Setter>` from a method's return docblock and resolve the getter type.
     *
     * Both the short and fully-qualified class forms are matched. A bare `Attribute` with no generic
     * args degrades to empty so the caller falls back to the closure's own signature type.
     *
     * @return TypeScriptTypeInfo
     */
    public function attributeDocblockReturnTypes(ReflectionMethod $method): array
    {
        $docComment = $method->getDocComment();

        if ($docComment === false) {
            return $this->emptyTypeScriptInfo();
        }

        $returnTypeString = $this->extractReturnTypeFromDocblock($docComment);

        if ($returnTypeString !== null
            && preg_match('/^\\\\?(?:Illuminate\\\\Database\\\\Eloquent\\\\Casts\\\\)?Attribute\s*<(.+)>$/s', trim($returnTypeString), $m)
        ) {
            $genericArgs = $this->splitAtTopLevelCommas(trim($m[1]));
            $getterType = trim($genericArgs[0] ?? '');

            if ($getterType !== '') {
                return $this->serializedDateDocblockTypes($method, $getterType)
                    ?? $this->resolveDocblockTypeString($method, $getterType);
            }
        }

        $result = $this->docblockReturnTypes($method);

        if ($result['classFqcns'] === [Attribute::class]) {
            return $this->emptyTypeScriptInfo();
        }

        return $result;
    }

    /**
     * Resolve one union member of a docblock type written in a class's file, each bare name in it, whole or inside a
     * container or shape, trying the class's @phpstan-type/@phpstan-import-type aliases first.
     *
     * @param  array<string, string>  $useMap
     * @param  ReflectionClass<object>  $contextClass
     * @return TypeScriptTypeInfo
     */
    public function resolveDocblockTypePartOrAlias(string $part, array $useMap, string $namespace, ReflectionClass $contextClass): array
    {
        return $this->withAliasContext(
            $contextClass,
            fn (): array => $this->resolveDocblockTypePart($part, $useMap, $namespace),
        );
    }

    /**
     * Resolve one member of a PHPDoc type union: generic containers first, then `?T`, then shapes, then an alias, then
     * plain names.
     *
     * A part still holding '<', '{' or '(' is a form this reader does not know, such as a callable: it degrades to
     * 'unknown' rather than let toTsType()'s partial string matching resolve the 'int' inside it to 'number'.
     *
     * @param  array<string, string>  $useMap
     * @return TypeScriptTypeInfo
     */
    public function resolveDocblockTypePart(string $part, array $useMap, string $namespace): array
    {
        $part = trim($part);

        if ($this->isParenthesizedGroup($part)) {
            return $this->resolveDocblockPartToInfo(substr($part, 1, -1), $useMap, $namespace);
        }

        $generic = $this->resolveGenericContainerType($part, $useMap, $namespace);

        if ($generic !== null) {
            return $generic;
        }

        if (str_starts_with($part, '?')) {
            $inner = $this->resolveDocblockTypePart(substr($part, 1), $useMap, $namespace);

            return [...$inner, 'type' => $this->withNullArm($inner['type'])];
        }

        if ($this->isPhpDocShape($part)) {
            $shape = $this->shapeChannels(fn (): ?array => $this->resolveArrayShapeString($part, $useMap, $namespace)
                ?? $this->intersectedShape($part, $useMap, $namespace));

            if ($shape !== null) {
                return $shape;
            }
        }

        $alias = $this->docblockAliasType($part);

        if ($alias !== null) {
            return $alias;
        }

        $resolved = $this->isIntegerSubtype($part) ? 'int' : $this->resolveDocblockTypeName($part, $useMap, $namespace);

        return $this->isUnreadForm($resolved, '<{(')
            ? $this->emptyTypeScriptInfo()
            : $this->toTsType($resolved);
    }

    /**
     * Resolve a PHPDoc generic container type (Collection<int, X>, array<string, X>,
     * list<X>, X[]) to a TypeScriptTypeInfo. Returns null when $type is not a
     * recognized container so callers can fall through to toTsType().
     *
     * @param  array<string, string>  $useMap
     * @return TypeScriptTypeInfo|null
     */
    public function resolveGenericContainerType(string $type, array $useMap, string $namespace): ?array
    {
        $type = trim($type);

        // Nullable-prefixed generic (?array<int, X>, ?Collection<int, X>) — strip, resolve, reattach.
        // Mirrors toTsType()'s step 0 for the non-generic case.
        if (str_starts_with($type, '?')) {
            $inner = $this->resolveGenericContainerType(substr($type, 1), $useMap, $namespace);

            return $inner === null ? null : [...$inner, 'type' => $this->withNullArm($inner['type'])];
        }

        // X[] shorthand (but not TS-style unions — split upstream)
        if (str_ends_with($type, '[]')) {
            $inner = $this->resolveDocblockContainerValue(substr($type, 0, -2), $useMap, $namespace);
            unset($inner['listKeys']);

            return $this->wrapAsArray($inner);
        }

        if (! preg_match('/^([\w\\\\]+)\s*<(.+)>$/s', $type, $m)) {
            return null;
        }

        $container = $this->resolveDocblockTypeName($m[1], $useMap, $namespace);
        $isList = strtolower($m[1]) === 'list';
        $isArray = strtolower($m[1]) === 'array' || strtolower($m[1]) === 'iterable';
        $isCollection = is_a($container, Collection::class, true);

        if (! $isList && ! $isArray && ! $isCollection) {
            return null;
        }

        $args = array_map('trim', $this->splitAtTopLevelCommas($m[2]));
        $keyType = count($args) === 2 ? $this->containerKeyKind(strtolower($args[0])) : 'int';
        $valueTypeString = count($args) === 2 ? $args[1] : $args[0];

        $inner = $this->resolveDocblockContainerValue($valueTypeString, $useMap, $namespace);
        $literalKeys = $isList || count($args) !== 2 ? null : $this->stringLiteralKeys($args[0]);
        unset($inner['listKeys']);

        // Any of the keys may be absent, and json_encode() writes string keys as an object.
        if ($literalKeys !== null) {
            $inner['type'] = '{ '.implode('; ', array_map(
                fn (string $key): string => $this->shapeKey($key).'?: '.$inner['type'],
                $literalKeys,
            )).' }';

            return $inner;
        }

        if ($keyType === 'string' || preg_match('/^[a-z-]+-string(?:<.+>)?$/', $keyType) === 1) {
            $inner['type'] = 'Record<string, '.$inner['type'].'>';

            return $inner;
        }

        // The list arm holds the int keys, which the Record arm beside it leaves out.
        if ($keyType === 'array-key' || $keyType === 'mixed') {
            return [...$this->wrapAsMaybeKeyedArray($inner), 'listKeys' => true];
        }

        // `array<T>` takes any key, as `T[]` does, though both publish as a list.
        $intKeyed = $isList || (count($args) === 2 && ($keyType === 'int' || $this->isIntegerSubtype($keyType)));

        return [...$this->wrapAsArray($inner), ...($intKeyed ? ['listKeys' => true] : [])];
    }

    /**
     * Resolve a docblock type name to a FQCN using the file's use statements and namespace.
     *
     * @param  array<string, string>  $useMap
     */
    public function resolveDocblockTypeName(string $type, array $useMap, string $namespace): string
    {
        if (str_starts_with($type, '?')) {
            return '?'.$this->resolveDocblockTypeName(substr($type, 1), $useMap, $namespace);
        }

        if (str_starts_with($type, '\\')) {
            return substr($type, 1);
        }

        $root = Str::before($type, '\\');

        if (isset($useMap[$root])) {
            $rest = Str::after($type, '\\');

            return $rest !== $type ? $useMap[$root].'\\'.$rest : $useMap[$root];
        }

        $qualified = $namespace.'\\'.$type;

        return $namespace !== '' && DeclaredClasses::isClassLike($qualified) ? $qualified : $type;
    }

    /**
     * Extract the whole return type a docblock's `@phpstan-return`, `@psalm-return` or `@return` tag spells, in
     * PHPStan's order, whatever its spacing, including multiline `array{...}` shapes. Null when it has none of them.
     */
    public function extractReturnTypeFromDocblock(string $docComment): ?string
    {
        $type = resolve(PropertyDocblockTypeReader::class)->extractReturnType($docComment);

        if ($type === null) {
            return null;
        }

        // A conditional an arm of which reads no type, as a template's, keeps its first token: whole, toTsType()'s
        // partial match would guess from its arms.
        if (preg_match('/^\(\s*(\S+)\s+is\s/', $type, $condition) === 1) {
            return $this->isStringConditional($type)
                ? 'string'
                : $this->conditionalArmsUnion($this->conditionalArms($type) ?? []) ?? '('.$condition[1];
        }

        return $this->normalizeDocblockWhitespace($type);
    }

    /**
     * Split a PHPDoc type at each `|` outside its brackets and quoted literals, as the type scanner reads PHPDoc.
     *
     * @return list<string> Trimmed, non-empty arms.
     */
    public function splitPhpDocUnionType(string $type): array
    {
        return TypeScanner::split($type, ['|'], ScanDialect::PhpDoc);
    }

    /**
     * Parse a method's `@return array{...}` docblock into a map of property name → TypeScript type.
     *
     * Only top-level shapes are handled; anything else yields an empty array.
     *
     * @return array<string, string>
     */
    public function parseDocblockReturnArrayShape(ReflectionMethod $method): array
    {
        return $this->withoutShapeImports(fn (): array => array_map(
            fn (array $info): string => $info['type'],
            $this->docblockReturnShapeInfos($method),
        ));
    }

    /**
     * parseDocblockReturnArrayShape()'s map, each value with the custom imports of the overrides it spells.
     *
     * @return array<string, ShapeTypeInfo>
     */
    public function docblockReturnShapeInfos(ReflectionMethod $method): array
    {
        $docComment = $method->getDocComment();

        if ($docComment === false) {
            return [];
        }

        $returnType = $this->extractReturnTypeFromDocblock($docComment);

        if ($returnType === null || ! $this->isPhpDocShape($returnType)) {
            return [];
        }

        $declaringClass = $this->methodDeclaringFileClass($method);
        $useMap = $this->parseFileUseStatements($declaringClass);
        $namespace = $declaringClass->getNamespaceName();

        return $this->withAliasContext(
            $declaringClass,
            fn (): array => $this->parseArrayShapeToInfos($returnType, $useMap, $namespace),
        );
    }

    /**
     * docblockReturnTypes() as a docblock shape's member carries it, with the class behind each token of a class name.
     *
     * @internal
     *
     * @return ShapeTypeInfo
     */
    public function docblockReturnTypeInfo(ReflectionMethod $method): array
    {
        return $this->docblockTypeInfo($this->docblockReturnTypes($method));
    }

    /**
     * A docblock shape's member as a key it types publishes it, each union arm once beside the class behind each of its
     * tokens; null where its own custom imports leave a name it spells unbrought, as keptShapeMember() reads it.
     *
     * @internal
     *
     * @param  ShapeTypeInfo  $info
     * @return ShapeTypeInfo|null
     */
    public function shapeMemberForKey(array $info): ?array
    {
        if (! $this->shapeKeeps($info)) {
            return null;
        }

        [$type, $tokens] = TokenSlots::uniqueArms($info['type'], $info['tokenFqcns'] ?? []);

        return [
            'type' => $type,
            'customImports' => $info['customImports'],
            ...($tokens === [] ? [] : ['tokenFqcns' => $tokens]),
        ];
    }

    /**
     * Parse a PHPDoc shape into a map of key → TypeScript type, recursing through nested shapes and unions.
     *
     * Keys come unquoted, an optional one with a `?` suffix so callers formatting "$key: $type" emit the marker. A list
     * shape, which json_encode() writes as an array, has no keys to map.
     *
     * @param  array<string, string>  $useMap
     * @return array<string, string>
     */
    public function parseArrayShapeToTsTypes(string $shape, array $useMap, string $namespace): array
    {
        return $this->withoutShapeImports(fn (): array => array_map(
            fn (array $info): string => $info['type'],
            $this->parseArrayShapeToInfos($shape, $useMap, $namespace),
        ));
    }

    /**
     * Split a PHPDoc `array{…}`, `list{…}`, `object{…}` or `non-empty-` shape into its entries, or null when the string
     * is not one whole shape.
     *
     * A positional entry takes the next int key, as in PHPStan: one past the largest int key before it, from 0.
     *
     * @return PhpDocShape|null
     */
    public function arrayShapeEntries(string $shape): ?array
    {
        if (preg_match('/^(non-empty-array|non-empty-list|array|list|object)\{/', $shape, $opener) !== 1
            || ! $this->closesAtEnd(substr($shape, strlen($opener[1])))) {
            return null;
        }

        $kind = match ($opener[1]) {
            'object' => 'object',
            'list', 'non-empty-list' => 'list',
            default => 'array',
        };
        $entries = [];
        $sealed = true;
        $nextIndex = 0;
        $key = '[a-zA-Z_\x80-\xff][\w\x80-\xff-]*|-?\d+|\'(?:[^\'\\\\]|\\\\.)*\'|"(?:[^"\\\\]|\\\\.)*"';

        foreach ($this->splitAtTopLevelCommas(substr($shape, strlen($opener[1]) + 1, -1)) as $entry) {
            if (str_starts_with($entry, '...')) {
                $sealed = false;

                continue;
            }

            if (preg_match('/^('.$key.')\s*(\?)?\s*:(?!:)\s*(.+)$/s', $entry, $m) !== 1) {
                // A `key: type` whose key is no PHPDoc key is left out: read as a value, it would shift every later
                // position. A `:` inside a quoted literal marks no key.
                $unquoted = (string) preg_replace('/\'(?:[^\'\\\\]|\\\\.)*\'|"(?:[^"\\\\]|\\\\.)*"/', "''", $entry);
                $keyed = preg_match('/^[^(){}<>:]*[^\s(){}<>:]\s*\??\s*:(?!:)/', $unquoted) === 1;

                if ($entry !== '' && $kind !== 'object' && ! $keyed) {
                    $entries[] = ['key' => (string) $nextIndex++, 'implicit' => true, 'optional' => false, 'type' => $entry];
                }

                continue;
            }

            $name = str_contains('\'"', $m[1][0]) ? $this->phpDocStringLiteral($m[1]) : $m[1];

            if ($name === null) {
                continue;
            }

            // PHP casts a decimal int string key, quoted or not, to an int.
            $stored = PhpArrayKey::storedInt($name);

            if ($stored !== null) {
                $nextIndex = max($nextIndex, $stored + 1);
            }

            $entries[] = ['key' => $name, 'implicit' => false, 'optional' => $m[2] === '?', 'type' => trim($m[3])];
        }

        return ['kind' => $kind, 'entries' => $entries, 'sealed' => $sealed];
    }

    /**
     * Resolve a PHPDoc type string (including nested array shapes) to a TypeScript type string.
     *
     * @param  array<string, string>  $useMap
     */
    public function resolvePhpDocTypeToTs(string $phpType, array $useMap, string $namespace): string
    {
        return $this->withoutShapeImports(
            fn (): string => $this->resolvePhpDocTypeToInfo($phpType, $useMap, $namespace)['type'],
        );
    }

    /**
     * Split a PHPDoc string at each comma outside its brackets and quoted literals, such as a quoted shape key, as the
     * type scanner reads PHPDoc.
     *
     * @return list<string> Trimmed, non-empty parts.
     */
    public function splitAtTopLevelCommas(string $input): array
    {
        return TypeScanner::split($input, [','], ScanDialect::PhpDoc);
    }

    /**
     * Parse use statements from a class's source file into a short-name → FQCN map.
     *
     * Class imports only: `use function` and `use const` (plain or inside a group use)
     * are excluded so they can never leak into docblock type resolution.
     *
     * @template T of object
     *
     * @param  ReflectionClass<T>  $class
     * @return array<string, class-string>
     */
    public function parseFileUseStatements(ReflectionClass $class): array
    {
        $fileName = $class->getFileName();

        if ($fileName === false) {
            return []; // @codeCoverageIgnore
        }

        DependencyRecorder::record($fileName);

        if (isset($this->useStatementsCache[$fileName])) {
            return $this->useStatementsCache[$fileName];
        }

        $map = [];

        // PHP takes an import only at the top level or directly in a namespace, so no deeper node is walked for one.
        foreach (resolve(AstParser::class)->parseFile($fileName) as $stmt) {
            foreach ($stmt instanceof Namespace_ ? $stmt->stmts : [$stmt] as $node) {
                if ($node instanceof GroupUse) {
                    $this->addGroupUseClassImports($node, $map);
                } elseif ($node instanceof Use_) {
                    $this->addUseClassImports($node, $map);
                }
            }
        }

        return $this->useStatementsCache[$fileName] = $map;
    }

    /**
     * {@see JsEmitter::validJsObjectKey()}
     */
    public function validJsObjectKey(string $key, bool $allowIndexSignature = false): string
    {
        return JsEmitter::validJsObjectKey($key, $allowIndexSignature);
    }

    /**
     * {@see JsEmitter::safeJsIdentifier()}
     */
    public function safeJsIdentifier(string $name, string $suffix): string
    {
        return JsEmitter::safeJsIdentifier($name, $suffix);
    }

    /**
     * {@see JsEmitter::toJsLiteral()}
     */
    public function toJsLiteral(mixed $value): string
    {
        return JsEmitter::toJsLiteral($value);
    }

    /**
     * {@see JsEmitter::enumScalar()}
     */
    public function enumScalar(UnitEnum $enum): int|string
    {
        return JsEmitter::enumScalar($enum);
    }

    /**
     * {@see TsTypeString::extractImportableTypes()}
     *
     * @return list<string>
     */
    public function extractImportableTypes(string $typeString): array
    {
        return TsTypeString::extractImportableTypes($typeString);
    }

    /** @return TypeScriptTypeInfo */
    public function emptyTypeScriptInfo(): array
    {
        return ['type' => 'unknown', 'enums' => [], 'enumTypes' => [], 'classes' => [], 'customImports' => [], 'enumFqcns' => [], 'classFqcns' => []];
    }

    /**
     * A TypeScriptTypeInfo signaling that a property resolved to nothing useful and should be
     * dropped from generated output entirely, rather than emitted as `unknown`.
     *
     * @return TypeScriptTypeInfo
     */
    public function omittedTypeScriptInfo(): array
    {
        return [...$this->emptyTypeScriptInfo(), 'omit' => true];
    }

    /**
     * Merge a list of TypeScriptTypeInfo results into one, joining type strings with ' | '.
     *
     * Class-backed and bare-enum entries dedupe by FQCN, not short name, so two classes or enums sharing a name keep
     * separate tokens for rewriteTypeReferences() to alias independently. The enum channels stay index-aligned.
     *
     * A bare arm is left out only when an earlier arm spells its class or enum bare at its top level, so `User[]|User`
     * keeps both. A decorated arm stays unless an earlier one repeats its text and classes, and once two classes share
     * a name, or an override spells one's, the result's `classTokenFqcns` names the class behind each token.
     *
     * @param  list<TypeScriptTypeInfo>  $infos
     * @return TypeScriptTypeInfo
     */
    public function mergeTypeScriptInfos(array $infos): array
    {
        $types = [];
        $enums = [];
        $enumTypes = [];
        /** @var array<string, list<string>> $customImports */
        $customImports = [];
        $enumFqcns = [];

        /** @var array<string, class-string> $classFqcnToName */
        $classFqcnToName = [];

        /** @var list<class-string> $orderedClassFqcns */
        $orderedClassFqcns = [];

        /** @var list<string> $seenTypeTokens */
        $seenTypeTokens = [];

        /** @var array<string, list<list<class-string|null>>> $decoratedQueues decorated text => each kept queue */
        $decoratedQueues = [];

        /** @var list<class-string|null> $classTokenFqcns the class behind each class token kept, in order */
        $classTokenFqcns = [];

        /** @var list<ShapeTypeInfo> $kept each kept text, with the class behind each token of its own classes' names */
        $kept = [];

        /** @var list<class-string> $bareFqcns the classes and enums the kept arms spell bare at their top level */
        $bareFqcns = [];

        /** @var list<class-string> $enumTokenFqcns the enum behind each enum token kept, in order */
        $enumTokenFqcns = [];

        foreach ($infos as $info) {
            if ($info['classFqcns'] !== []) {
                $isPlainClassUnion = $info['type'] === implode(' | ', $info['classes']);

                // Register every FQCN so imports fire; a decorated arm keeps its string as one token
                foreach ($info['classFqcns'] as $i => $fqcn) {
                    if (! isset($classFqcnToName[$fqcn])) {
                        $classFqcnToName[$fqcn] = $info['classes'][$i];
                        $orderedClassFqcns[] = $fqcn;
                    }
                }

                if ($isPlainClassUnion) {
                    foreach ($info['classFqcns'] as $i => $fqcn) {
                        if (! in_array($fqcn, $bareFqcns, true)) {
                            $bareFqcns[] = $fqcn;
                            $types[] = $info['classes'][$i];
                            $classTokenFqcns[] = $fqcn;
                            $kept[] = ['type' => $info['classes'][$i], 'customImports' => [], 'tokenFqcns' => [$fqcn]];
                        }
                    }
                } else {
                    $queue = $this->unrepeatedArmQueue($info, $decoratedQueues, $seenTypeTokens);

                    if ($queue !== null) {
                        $decoratedQueues[$info['type']][] = $queue;
                        $seenTypeTokens[] = $info['type'];
                        $types[] = $info['type'];
                        array_push($classTokenFqcns, ...$queue);
                        array_push($enumTokenFqcns, ...$this->armEnumTokens($info));
                        array_push($bareFqcns, ...$this->topLevelBareFqcns($info));
                        $kept[] = [
                            'type' => $info['type'],
                            'customImports' => $info['customImports'],
                            'tokenFqcns' => $this->armTokenFqcns($info, $queue),
                        ];
                    }
                }
            } elseif (count($info['enumFqcns']) === 1 && $info['type'] === $info['enumTypes'][0]) {
                if (! in_array($info['enumFqcns'][0], $bareFqcns, true)) {
                    $bareFqcns[] = $info['enumFqcns'][0];
                    $seenTypeTokens[] = $info['type'];
                    $types[] = $info['type'];
                    $enumTokenFqcns[] = $info['enumFqcns'][0];
                    $kept[] = ['type' => $info['type'], 'customImports' => []];
                }
            } elseif (! in_array($info['type'], $seenTypeTokens, true)) {
                $seenTypeTokens[] = $info['type'];
                $types[] = $info['type'];
                array_push($bareFqcns, ...$this->topLevelBareFqcns($info));
                array_push($enumTokenFqcns, ...$this->armEnumTokens($info));
                $kept[] = ['type' => $info['type'], 'customImports' => $info['customImports']];
            }

            // Readers take enumTypes[$i] and enums[$i] for enumFqcns[$i], so the three dedupe together.
            foreach ($info['enumFqcns'] as $i => $fqcn) {
                if (! in_array($fqcn, $enumFqcns, true)) {
                    $enumFqcns[] = $fqcn;
                    $enumTypes[] = $info['enumTypes'][$i];
                    $enums[] = $info['enums'][$i];
                }
            }

            foreach ($info['customImports'] as $path => $importTypes) {
                $customImports[$path] = [...($customImports[$path] ?? []), ...$importTypes];
            }
        }

        $result = $this->emptyTypeScriptInfo();
        $result['type'] = count($types) === 1
            ? $types[0]
            : implode(' | ', array_map(TsTypeShape::unionArm(...), $types));
        $result['enums'] = $enums;
        $result['enumTypes'] = $enumTypes;
        $result['classes'] = array_values($classFqcnToName);
        $result['customImports'] = $customImports;
        $result['enumFqcns'] = $enumFqcns;
        $result['classFqcns'] = $orderedClassFqcns;

        // `classFqcns` lists each class once, so it cannot say which token is whose when two classes share a name, nor
        // that an override's token spelled like a class names none. An empty queue would stop fqcnsOf() falling back.
        if ($this->overridesClassName($kept, $classFqcnToName)) {
            $classTokenFqcns = $this->joinedTokenFqcns($kept);
        } elseif (count(array_unique($result['classes'])) === count($result['classes'])) {
            $classTokenFqcns = [];
        }

        if ($classTokenFqcns !== []) {
            $result['classTokenFqcns'] = $classTokenFqcns;
        }

        if (EnumNames::shareAName($enumFqcns)) {
            $result['enumTokenFqcns'] = $enumTokenFqcns;
        }

        // The re-index rewrites only an arm holding an object, so the union keeps its keys when each such arm does.
        $keyed = array_filter($infos, fn (array $info): bool => TsTypeShape::holdsKeyedObject($info['type']));

        if ($keyed !== [] && array_all($keyed, fn (array $info): bool => $info['keepsKeys'] ?? false)) {
            $result['keepsKeys'] = true;
        }

        // Every list arm keeps its int keys only where each arm spelling one says so.
        $lists = array_filter($infos, fn (array $info): bool => ArrayArms::holdsList($info['type']));

        if ($lists !== [] && array_all($lists, fn (array $info): bool => $info['listKeys'] ?? false)) {
            $result['listKeys'] = true;
        }

        if (array_any($infos, fn (array $info): bool => $info['typedByClass'] ?? false)) {
            $result['typedByClass'] = true;
        }

        $wrapped = array_values(array_unique(array_merge(...array_map(
            fn (array $info): array => $info['wrappedEnumFqcns'] ?? [],
            $infos,
        ))));

        if ($wrapped !== []) {
            $result['wrappedEnumFqcns'] = $wrapped;
        }

        $consts = array_merge(...array_map(fn (array $info): array => $info['wrapConstFqcns'] ?? [], $infos));

        if ($consts !== []) {
            $result['wrapConstFqcns'] = $consts;
        }

        return $result;
    }

    /**
     * {@see TsTypeString::aliasPropertyType()}
     *
     * @param  list<string>  $itemFqcns  FQCN per occurrence, in source order, never deduped — a caller may
     *                                   supply more entries than real occurrences (e.g. a merged superset);
     *                                   aliasPropertyType() consumes only the matching prefix, in order
     * @param  array<string, string>  $nameMap  FQCN => unaliased type name
     * @param  array<string, string>  $aliases  FQCN => alias, for the subset that was aliased
     * @param  SiblingImportNames  $siblings  each sibling name an FQCN is imported under, such as an enum's `…Kind`
     */
    public function aliasPropertyType(string $type, array $itemFqcns, array $nameMap, array $aliases, array $siblings = []): string
    {
        return TsTypeString::aliasPropertyType($type, $itemFqcns, $nameMap, $aliases, $siblings);
    }

    /**
     * {@see TsNaming::resourceTypeName()}
     */
    public function resourceTypeName(string $fqcn): string
    {
        return TsNaming::resourceTypeName($fqcn);
    }

    /**
     * {@see TsNaming::namespaceToPath()}
     */
    public function namespaceToPath(string $fqcn): string
    {
        return TsNaming::namespaceToPath($fqcn);
    }

    /**
     * {@see TsNaming::relativeImportPath()}
     */
    public function relativeImportPath(string $fromNamespacePath, string $toNamespacePath): string
    {
        return TsNaming::relativeImportPath($fromNamespacePath, $toNamespacePath);
    }

    /**
     * {@see TsNaming::sortImportPaths()}
     *
     * @param  array<string, list<string>>  $imports
     * @return array<string, list<string>>
     */
    public function sortImportPaths(array $imports): array
    {
        return TsNaming::sortImportPaths($imports);
    }

    /**
     * {@see TsTypeString::qualifyGlobalType()}
     *
     * @param  array<string, list<string>>  $namespacedTypes  Map of namespace prefix → type names it owns.
     * @param  array<string, string>  $aliasResolution  Per-file alias → 'namespace.OriginalName' map.
     */
    public function qualifyGlobalType(string $typeStr, array $namespacedTypes, string $skipNamespace = '', array $aliasResolution = []): string
    {
        return TsTypeString::qualifyGlobalType($typeStr, $namespacedTypes, $skipNamespace, $aliasResolution);
    }

    /**
     * {@see TsTypeString::splitTopLevelUnion()}
     *
     * @return list<string>
     */
    public function splitTopLevelUnion(string $typeStr): array
    {
        return TsTypeString::splitTopLevelUnion($typeStr);
    }

    /**
     * {@see TsTypeString::hoistNull()}
     *
     * @param  list<string>  $types
     */
    public function hoistNull(array $types): string
    {
        return TsTypeString::hoistNull($types);
    }

    /**
     * Whether a type name occurs as its own token in any of the given types, a string, template or comment included.
     *
     * {@see TsTypeString::typeNameOccursIn()}
     */
    public function typeNameOccursIn(string $typeName, string ...$types): bool
    {
        return TsTypeString::typeNameOccursIn($typeName, ...$types);
    }

    /**
     * {@see TsTypeString::substituteEnumType()}
     */
    public function substituteEnumType(string $typeStr, string $bareTypeName, string $asEnumType): string
    {
        return TsTypeString::substituteEnumType($typeStr, $bareTypeName, $asEnumType);
    }

    /**
     * {@see TsTypeString::rewriteAsEnumToType()}
     *
     * @param  array<string, string>  $constToTypeMap  constAlias => 'namespace.TypeName'
     * @param  array<string, string>  $references  name the file spells => 'namespace.TypeName' it names
     */
    public function rewriteAsEnumToType(string $typeStr, array $constToTypeMap, array $references = []): string
    {
        return TsTypeString::rewriteAsEnumToType($typeStr, $constToTypeMap, $references);
    }

    /**
     * {@see JsEmitter::sanitizeJsDoc()}
     */
    public function sanitizeJsDoc(string $text): string
    {
        return JsEmitter::sanitizeJsDoc($text);
    }

    /**
     * {@see JsEmitter::formatJsDoc()}
     */
    public function formatJsDoc(string $description, int $indent = 0): string
    {
        return JsEmitter::formatJsDoc($description, $indent);
    }

    /**
     * {@see JsEmitter::parseDocBlockDescription()}
     */
    public function parseDocBlockDescription(string|false $docComment): string
    {
        return JsEmitter::parseDocBlockDescription($docComment);
    }

    /**
     * {@see JsEmitter::routeArgsToJs()}
     *
     * @param  list<array{name: string, required: bool, _routeKey?: string, _enumValues?: list<string|int>, where?: string}>  $args
     */
    public function routeArgsToJs(array $args): string
    {
        return JsEmitter::routeArgsToJs($args);
    }

    /**
     * {@see TsNaming::resolveClassFromFile()}
     */
    public function resolveClassFromFile(string $filePath): ?string
    {
        return TsNaming::resolveClassFromFile($filePath);
    }

    /**
     * The type a `Castable` cast publishes when every caster its `castUsing()` names serializes, read without calling
     * it: Model::toArray() writes serialize()'s value in place of the value. Null leaves the cast to toTsType(), which
     * types the Castable as the value it also is wherever a resource sends one.
     *
     * @return TypeScriptTypeInfo|null
     */
    protected function castableSerializedTypes(string $cast): ?array
    {
        $castable = Str::before($cast, ':');

        if ($this->readsCastValue || ! is_a($castable, Castable::class, true)) {
            return null;
        }

        // Laravel builds the casters castUsing() returns, so where the class it declares answers nothing, they do.
        $infos = $this->serializedCastersTypes(CastCasters::declared($castable))
            ?? $this->serializedCastersTypes(CastCasters::returned($castable));

        return $infos === null ? null : $this->mergeTypeScriptInfos($infos);
    }

    /**
     * What serialize() declares for each caster, or null when there is none or one of them does not serialize.
     *
     * @param  list<class-string>|null  $casters
     * @return non-empty-list<TypeScriptTypeInfo>|null
     */
    protected function serializedCastersTypes(?array $casters): ?array
    {
        $infos = [];

        foreach ($casters ?? [] as $caster) {
            $info = is_a($caster, CastsAttributes::class, true) ? $this->serializedCastTypes($caster) : null;

            if ($info === null) {
                return null;
            }

            $infos[] = $info;
        }

        return $infos === [] ? null : $infos;
    }

    /**
     * What Model::toArray() writes for a caster with a serialize() method: the type it declares, or where it declares
     * nothing or `mixed` the type its returns prove, with `null` where get() may return it, which Laravel sends
     * unserialized. Null leaves get() to type the value.
     *
     * @param  class-string  $caster
     * @return TypeScriptTypeInfo|null
     */
    protected function serializedCastTypes(string $caster): ?array
    {
        if (! method_exists($caster, 'serialize')) {
            return null;
        }

        $serialized = $this->methodOrDocblockReturnTypes(new ReflectionClass($caster), 'serialize');
        $body = TsTypeString::isUnknownOnly($serialized['type']) ? $this->serializeBodyTypes($caster) : null;

        if ($body !== null) {
            return $body;
        }

        $declared = $this->declaredSerializeTypes($caster, $serialized);

        return $declared === null ? null : $this->withGetNull($caster, $declared, false);
    }

    /**
     * The type serialize()'s own returns prove, with `null` where get() may return it; null where they prove nothing
     * but a vague type, as `return $value;` does, or name a class a cast type cannot import.
     *
     * @param  class-string  $caster
     * @return TypeScriptTypeInfo|null
     */
    protected function serializeBodyTypes(string $caster): ?array
    {
        $body = $this->readCasterBody(
            $caster,
            'serialize',
            fn (): ?array => $this->provenCasterBody($caster, 'serialize'),
            fn (?array $info): bool => $info !== null,
        );

        // Laravel sends a null value without calling serialize(), so a null get() cannot rule out stays.
        return $body === null ? null : $this->withGetNull($caster, $body, true);
    }

    /**
     * The type a Carbon date publishes as: the `Carbon\Carbon` date-map entry, which follows `timestamps_as_date`.
     */
    protected function carbonDateType(): string
    {
        return $this->toTsType(Carbon::class)['type'];
    }

    /**
     * What json_encode() writes for a jsonSerialize() declaring `mixed` or nothing, as its `@return` says.
     *
     * Only `string`, a Carbon date or PHP's date object counts, with or without `null`; anything else, or no
     * `@return`, answers null.
     */
    protected function docblockJsonSerializeType(string $phpType): ?string
    {
        if (! is_a($phpType, JsonSerializable::class, true) || is_a($phpType, Model::class, true)) {
            return null;
        }

        $method = new ReflectionMethod($phpType, 'jsonSerialize');
        $native = $method->getReturnType();

        if ($native !== null && ! ($native instanceof ReflectionNamedType && $native->getName() === 'mixed')) {
            return null;
        }

        $arms = TsTypeString::splitTopLevelUnion($this->docblockReturnTypes($method)['type']);
        $written = array_values(array_diff($arms, ['null']));

        if ($written === [] || array_diff($written, ['string', $this->carbonDateType(), self::DATE_TIME_OBJECT_TYPE]) !== []) {
            return null;
        }

        return implode(' | ', $written).(in_array('null', $arms, true) ? ' | null' : '');
    }

    /**
     * Whether a type names a DateTime or DateTimeImmutable that keeps PHP's own JSON object, spelled as a class.
     *
     * The class spelling keeps the lowercase `datetime` column type out.
     */
    protected function isPlainDateClass(string $phpType): bool
    {
        return $phpType !== strtolower($phpType)
            && class_exists($phpType)
            && is_a($phpType, DateTimeInterface::class, true)
            && ! is_a($phpType, JsonSerializable::class, true);
    }

    /**
     * Whether a type string looks like a class name rather than a database or cast type string.
     *
     * Only the head — before the first '(', ':' or whitespace — is examined, because Laravel cast
     * parameters legitimately carry uppercase ("date:Y-m-d") while their type name never does.
     */
    protected function looksLikeClassName(string $phpType): bool
    {
        // PREG_SPLIT_NO_EMPTY: a leading ' ', '(' or ':' would otherwise make the head an empty
        // segment, letting ' Point' or '(Point)' through the gate into step 7's partial match.
        $head = preg_split('/[(:\s]/', $phpType, -1, PREG_SPLIT_NO_EMPTY)[0] ?? '';

        return $head !== ''
            && (preg_match('/[A-Z]/', $head) === 1 || str_contains($head, '\\'));
    }

    /**
     * The type a custom cast's get() publishes: its native return, or its `@return` where the native one is vague, a
     * date there being the date type serializeDate() writes. The native type stays when the docblock names a class
     * token, which no cast type can import.
     *
     * @template T of object
     *
     * @param  ReflectionClass<T>  $cast
     * @return TypeScriptTypeInfo
     */
    protected function castGetReturnTypes(ReflectionClass $cast): array
    {
        $get = $cast->getMethod('get');
        $native = $this->resolveReflectionType($get->getReturnType(), $get->getDeclaringClass());
        $docComment = $get->getDocComment();
        $docReturn = $docComment !== false && TsTypeString::isVagueTsType($native['type'])
            ? $this->extractReturnTypeFromDocblock($docComment)
            : null;

        $declared = ($docReturn === null ? null : $this->serializedDateDocblockTypes($get, $docReturn))
            ?? $this->methodOrDocblockReturnTypes($cast, 'get');

        return $declared['classFqcns'] === [] ? $declared : $native;
    }

    /**
     * Resolve a "CastClass:args" cast string. AsEnumCollection carries its enum;
     * AsCollection lists its mapped element by the element's override, inline shape or enum;
     * other cast classes resolve as the bare class (args stripped).
     *
     * @param  list<string>  $args
     * @param  TypeScriptTypeInfo  $result
     * @return TypeScriptTypeInfo
     */
    protected function resolveCastWithArguments(string $head, array $args, array $result): array
    {
        if (is_a($head, AsEnumCollection::class, true) && ($args[0] ?? '') !== '' && enum_exists($args[0])) {
            $enumInfo = $this->toTsType($args[0]);
            $enumInfo['type'] .= '[]';

            return $enumInfo;
        }

        if (is_a($head, AsCollection::class, true)) {
            // AsCollection::using($collection, $map) => "AsCollection:$collection,$map"
            $mapClass = $args[1] ?? '';

            if ($mapClass !== '' && class_exists($mapClass)) {
                $elementInfo = $this->toTsType($mapClass);

                // An override may be a union, which listType() parenthesizes.
                if (ClassTypeOverride::resolve($mapClass) !== null) {
                    return [...$elementInfo, 'type' => TsTypeShape::listType([$elementInfo['type']])];
                }

                if (str_starts_with($elementInfo['type'], '{')) {
                    $elementInfo['type'] .= '[]';

                    return $elementInfo;
                }

                if ($elementInfo['enumFqcns'] !== []) {
                    $elementInfo['type'] .= '[]';

                    return $elementInfo;
                }
            }

            $result['type'] = 'unknown[]';

            return $result;
        }

        // Any other cast class — strip the arguments and resolve the class itself.
        return $this->toTsType($head);
    }

    /**
     * Build an inline TS object type from a method's `@return array{...}` shape, or from the
     * class's typed public properties when $fallbackToProperties is true and no shape docblock
     * exists, or null when neither yields anything.
     *
     * @param  class-string  $fqcn
     * @return ShapeTypeInfo|null
     */
    protected function arrayableShapeType(string $fqcn, string $method, bool $fallbackToProperties = true): ?array
    {
        if (! method_exists($fqcn, $method)) {
            return null; // @codeCoverageIgnore
        }

        $key = $fqcn.'::'.$method;

        // A DTO documented `array{child: self}` — or a mutual pair — otherwise recurses until memory is
        // exhausted, aborting the whole publish run with no indication of which class caused it.
        if (isset($this->shapeExpansionStack[$key])) {
            return null;
        }

        $this->shapeExpansionStack[$key] = true;

        try {
            // A value object's own docblock shape has no class channel, so a member naming a class stays `unknown`.
            [$tuple, $shape] = $this->withoutShapeClasses(function () use ($fqcn, $method): array {
                $reflection = new ReflectionMethod($fqcn, $method);
                $tuple = $this->docblockReturnTupleType($reflection);

                return [$tuple, $tuple === null ? $this->docblockReturnShapeInfos($reflection) : []];
            });
        } finally {
            unset($this->shapeExpansionStack[$key]);
        }

        if ($tuple !== null) {
            return $tuple;
        }

        if ($shape === []) {
            return $fallbackToProperties ? $this->publicPropertyShapeType($fqcn) : null;
        }

        $parts = [];
        $imports = [];

        foreach ($shape as $key => $info) {
            $member = $this->keptShapeMember($info);
            $imports[] = $member['customImports'];
            $name = (string) $key;
            $optional = str_ends_with($name, '?');
            $parts[] = $this->shapeKey($optional ? substr($name, 0, -1) : $name).($optional ? '?' : '').': '.$member['type'];
        }

        return ['type' => '{ '.implode('; ', $parts).' }', 'customImports' => ImportMaps::merge(...$imports)];
    }

    /**
     * Build an inline TS object shape from a class's public, non-static properties — the fallback for
     * an Arrayable/JsonSerializable DTO with no `@return array{...}` shape — with the class behind each token its
     * members and keys spell, as a docblock shape carries them.
     *
     * Reuses $shapeExpansionStack under a `::__properties` key to guard against infinite recursion.
     *
     * @param  class-string  $fqcn
     * @return ShapeTypeInfo|null
     */
    protected function publicPropertyShapeType(string $fqcn): ?array
    {
        $guard = $fqcn.'::__properties';

        if (isset($this->shapeExpansionStack[$guard])) {
            return null;
        }

        $this->shapeExpansionStack[$guard] = true;

        try {
            $reflection = new ReflectionClass($fqcn);
            $parts = [];
            $pieces = [];

            foreach ($reflection->getProperties(ReflectionProperty::IS_PUBLIC) as $property) {
                if ($property->isStatic()) {
                    continue;
                }

                $member = $this->shapeMemberTypes($reflection, $property);

                // json_encode() omits a typed property that was never assigned; a promoted or defaulted
                // one is always present.
                $optional = ! $property->hasDefaultValue() && ! $property->isPromoted();
                $key = $property->getName().($optional ? '?' : '');
                $parts[] = $key.': '.$member['type'];

                // A key spelled like a class's name is a token too.
                array_push($pieces, ['type' => $key, 'customImports' => []], $member);
            }
        } finally {
            unset($this->shapeExpansionStack[$guard]);
        }

        return $parts === [] ? null : $this->shapeOfPieces('{ '.implode('; ', $parts).' }', $pieces);
    }

    /**
     * The type one public property of a value object publishes in its shape: its docblock's, as
     * PropertyDocblockTypeReader::tag() finds it, where that says more than its declaration, else the declaration, each
     * kept as keptShapeMember() keeps a docblock shape's member, with the class behind each token of a class's name.
     *
     * @param  ReflectionClass<object>  $class
     * @return ShapeTypeInfo
     */
    protected function shapeMemberTypes(ReflectionClass $class, ReflectionProperty $property): array
    {
        $declared = $this->propertyTypes($class, $property->getName());
        $tag = resolve(PropertyDocblockTypeReader::class)->tag($property, $class);
        $read = $tag === null ? $declared : $this->declaredOrDocblockTypes(
            $declared,
            fn (): array => $this->resolveDocblockTypeStringAgainst($tag['type'], $tag['context']),
        );

        // No generated file exports an enum the config leaves out, so a reading naming one imports nothing.
        $readings = array_values(array_filter(
            $read === $declared ? [$declared] : [$read, $declared],
            static fn (array $info): bool => array_all($info['enumFqcns'], PublishedEnums::includes(...)),
        ));

        if ($readings === []) {
            return ['type' => 'unknown', 'customImports' => []];
        }

        // A docblock type the shape cannot import yields to the declaration, as in PropertyDocblockTypeReader::read().
        $members = array_map($this->docblockTypeInfo(...), $readings);

        return $this->keptShapeMember(array_find($members, $this->shapeKeeps(...)) ?? $members[0]);
    }

    /**
     * Whether a class declares at least one public, non-static property and every one of them is typed.
     *
     * Guards step 5c, so a class with an untyped property keeps its token; only step 5d, for a `__toString()` class,
     * inlines one as `unknown`.
     *
     * @param  class-string  $fqcn
     */
    protected function hasFullyTypedPublicProperties(string $fqcn): bool
    {
        $found = false;

        foreach ((new ReflectionClass($fqcn))->getProperties(ReflectionProperty::IS_PUBLIC) as $property) {
            if ($property->isStatic()) {
                continue;
            }

            if (! $property->hasType()) {
                return false;
            }

            $found = true;
        }

        return $found;
    }

    /**
     * The object json_encode() writes for a `__toString()` class: its public instance properties, `unknown` for an
     * untyped one with no `@var`, `{}` for none, or any keys where an instance can gain some. Null for any other class.
     *
     * The class is neither JsonSerializable nor Arrayable. The first internal class in its chain, if any, is a
     * Throwable or an SplFileInfo, which write no properties of their own, or an ArrayObject, which writes its items,
     * unlike DateTime. An abstract class publishes its own properties, though a subclass instance can carry more.
     *
     * @param  class-string  $fqcn
     * @return ShapeTypeInfo|null
     */
    protected function stringableObjectType(string $fqcn): ?array
    {
        $reflection = new ReflectionClass($fqcn);

        if (! $reflection->hasMethod('__toString')
            || $reflection->implementsInterface(JsonSerializable::class)
            || $reflection->implementsInterface(Arrayable::class)) {
            return null;
        }

        for ($class = $reflection; $class !== false; $class = $class->getParentClass()) {
            if ($class->getAttributes(AllowDynamicProperties::class) !== [] || $class->getName() === ArrayObject::class) {
                return ['type' => 'Record<string, unknown>', 'customImports' => []];
            }

            if ($class->isInternal()) {
                if (! $class->implementsInterface(Throwable::class) && ! is_a($class->getName(), SplFileInfo::class, true)) {
                    return null;
                }

                break;
            }
        }

        $hasPublicProperty = array_any(
            $reflection->getProperties(ReflectionProperty::IS_PUBLIC),
            fn (ReflectionProperty $property): bool => ! $property->isStatic(),
        );

        return $hasPublicProperty
            ? $this->publicPropertyShapeType($fqcn)
            : ['type' => TsTypeStringService::EMPTY_OBJECT, 'customImports' => []];
    }

    /**
     * The array of unknown shape json_encode() writes for a `__toString()` class, such as a money value, whose
     * jsonSerialize() declares `array` and no `@return` shape says more. Null keeps any other class its token.
     *
     * @param  class-string  $fqcn
     */
    protected function stringableArrayJsonType(string $fqcn): ?string
    {
        $returnType = new ReflectionMethod($fqcn, 'jsonSerialize')->getReturnType();

        if (! method_exists($fqcn, '__toString')
            || ! $returnType instanceof ReflectionNamedType
            || $returnType->getName() !== 'array') {
            return null;
        }

        return 'unknown[] | Record<string, unknown>'.($returnType->allowsNull() ? ' | null' : '');
    }

    /**
     * Extend a single-line `@phpstan-type`/`@psalm-type` capture across further docblock lines while a bracket it
     * opens stays open — a multi-line `array{...}` shape — stripping each line's leading `*` comment marker.
     */
    protected function balanceTypeDefinition(string $firstLine, string $doc, int $offsetAfterFirstLine): string
    {
        return TypeAliases::balance($firstLine, $doc, $offsetAfterFirstLine);
    }

    /**
     * {@see TypeAliases::depth()}
     */
    protected function braceAngleDepth(string $s): int
    {
        return TypeAliases::depth($s);
    }

    /**
     * A reflected named type's name, `self` and `parent` resolved against the class whose member declares it.
     *
     * PHP 8.4 reflects each as written, where PHP 8.5 resolves them everywhere but in a trait's method or a closure.
     *
     * @param  ReflectionClass<object>|null  $declaringClass
     */
    protected function reflectedTypeName(ReflectionNamedType $type, ?ReflectionClass $declaringClass): string
    {
        $name = $type->getName();
        $parent = $declaringClass?->getParentClass();

        return match (strtolower($name)) {
            'self' => $declaringClass?->getName() ?? $name,
            'parent' => $parent instanceof ReflectionClass ? $parent->getName() : $name,
            default => $name,
        };
    }

    /**
     * Every trait used by a class, including traits used by those traits.
     *
     * @param  ReflectionClass<object>  $class
     * @return list<ReflectionClass<object>>
     */
    protected function flattenTraits(ReflectionClass $class): array
    {
        return DeclaringFile::traits($class);
    }

    /**
     * The ReflectionClass whose file declares a property, a trait's for a property the class takes from one.
     *
     * @return ReflectionClass<object>
     */
    protected function propertyDeclaringFileClass(ReflectionProperty $property): ReflectionClass
    {
        return DeclaringFile::ofProperty($property);
    }

    /**
     * A declared type, or a docblock's where the declaration is unknown or vague and the docblock says more, as
     * methodOrDocblockReturnTypes() reads `@return` and shapeMemberTypes() reads `@var`.
     *
     * @param  TypeScriptTypeInfo  $declared
     * @param  Closure(): TypeScriptTypeInfo  $docblock  read only where the declaration leaves it a say
     * @return TypeScriptTypeInfo
     */
    protected function declaredOrDocblockTypes(array $declared, Closure $docblock): array
    {
        if (! TsTypeString::isVagueTsType($declared['type'])) {
            return $declared;
        }

        // A vague native signature (: array, : iterable, ...) carries no element information, so a
        // docblock shape like `@return array{value: int, label: string}` can usually do better.
        $docblockInfo = $docblock();

        if (TsTypeString::documentedWins($declared['type'], $docblockInfo['type'])) {
            return $docblockInfo;
        }

        return $declared['type'] !== 'unknown' ? $declared : $docblockInfo;
    }

    /**
     * Resolve a full PHPDoc type string (splitting a top-level union) against an explicit class
     * context, trying a phpstan/psalm type alias for each union member first — the shared tail of
     * docblockReturnTypes() and resolveDocblockTypeString().
     *
     * @param  ReflectionClass<object>  $contextClass
     * @return TypeScriptTypeInfo
     */
    protected function resolveDocblockTypeStringAgainst(string $typeString, ReflectionClass $contextClass): array
    {
        $useMap = $this->parseFileUseStatements($contextClass);
        $namespace = $contextClass->getNamespaceName();

        $infos = [];

        foreach ($this->splitPhpDocUnionType($typeString) as $part) {
            $part = trim($part);

            if ($part === '') {
                continue; // @codeCoverageIgnore
            }

            $infos[] = $this->resolveDocblockTypePartOrAlias($part, $useMap, $namespace, $contextClass);
        }

        if ($infos === []) {
            return $this->emptyTypeScriptInfo(); // @codeCoverageIgnore
        }

        return count($infos) === 1 ? $infos[0] : $this->mergeTypeScriptInfos($infos);
    }

    /**
     * What serializedDateReturnTypes() answers for a native return, read off a getter's `Attribute<X, …>` docblock or
     * a cast get()'s `@return` instead: each arm of the type naming a date is the date type. Null when none is.
     *
     * @return TypeScriptTypeInfo|null
     */
    protected function serializedDateDocblockTypes(ReflectionMethod $method, string $typeString): ?array
    {
        $context = $this->methodDeclaringFileClass($method);
        $useMap = $this->parseFileUseStatements($context);
        $namespace = $context->getNamespaceName();

        $dateArm = function (string $arm) use ($context): ?array {
            $class = DocblockNames::resolve(ltrim($arm, '?'), $context);

            return is_a($class, DateTimeInterface::class, true)
                ? ['class' => $class, 'nullable' => str_starts_with($arm, '?')]
                : null;
        };

        return $this->serializedDateArms(
            $this->splitPhpDocUnionType($this->bindTraitTemplates($typeString, $method)),
            $dateArm,
            fn (string $arm): array => $this->resolveDocblockTypePartOrAlias($arm, $useMap, $namespace, $context),
        );
    }

    /**
     * Resolve a docblock type string (potentially a union like `string|null`)
     * through use-statement resolution and toTsType.
     *
     * @return TypeScriptTypeInfo
     */
    protected function resolveDocblockTypeString(ReflectionMethod $method, string $typeString): array
    {
        return $this->resolveDocblockTypeStringAgainst(
            $this->bindTraitTemplates($typeString, $method),
            $this->methodDeclaringFileClass($method),
        );
    }

    /**
     * The trait's @template names, in declaration order.
     *
     * @param  ReflectionClass<object>  $trait
     * @return list<string>
     */
    protected function traitTemplateNames(ReflectionClass $trait): array
    {
        return DocblockTags::templates((string) $trait->getDocComment());
    }

    /**
     * FQCNs a consumer (or an ancestor) binds to a trait's templates via `@use Trait<A, B>`.
     *
     * Scoped to the matching `TraitUse` statement's own doc comment — a prose mention of `@use Trait<X>`
     * anywhere else in the file (e.g. a class docblock) must never be mistaken for the real binding.
     *
     * @param  ReflectionClass<object>  $consumer
     * @param  ReflectionClass<object>  $trait
     * @return list<string>
     */
    protected function traitUseArguments(ReflectionClass $consumer, ReflectionClass $trait): array
    {
        $finder = new NodeFinder;

        for ($class = $consumer; $class !== false; $class = $class->getParentClass()) {
            $fileName = $class->getFileName();

            if ($fileName === false) {
                continue;
            }

            $stmts = resolve(AstParser::class)->parseFile($fileName);

            $classNode = $finder->findFirst($stmts, fn (Node $node): bool => $node instanceof Class_
                && $node->namespacedName?->toString() === $class->getName());

            if (! $classNode instanceof Class_) {
                continue;
            }

            foreach ($finder->findInstanceOf($classNode->stmts, TraitUse::class) as $traitUse) {
                $traitNames = array_map(fn (Name $name): string => ltrim($name->toString(), '\\'), $traitUse->traits);

                if (! in_array($trait->getName(), $traitNames, true)) {
                    continue;
                }

                foreach (DocblockTags::all((string) $traitUse->getDocComment()?->getText(), 'use') as $used) {
                    if (preg_match('/^([\w\\\\]+)\s*<(.+)>$/s', $used, $match) !== 1
                        || DocblockNames::resolve($match[1], $class) !== $trait->getName()
                    ) {
                        continue;
                    }

                    return array_map(
                        fn (string $arg): string => DocblockNames::resolve(trim($arg), $class),
                        $this->splitAtTopLevelCommas($match[2]),
                    );
                }
            }
        }

        return [];
    }

    /**
     * Run a docblock read whose bare names resolve against a class's @phpstan-type/@phpstan-import-type aliases.
     *
     * @template T
     *
     * @param  ReflectionClass<object>  $context
     * @param  Closure(): T  $read
     * @return T
     */
    protected function withAliasContext(ReflectionClass $context, Closure $read): mixed
    {
        $this->aliasContextStack[] = $context;

        try {
            return $read();
        } finally {
            array_pop($this->aliasContextStack);
        }
    }

    /**
     * The type a bare docblock name spells as an alias of the innermost alias context, or null when it is no alias.
     *
     * The definition resolves against the imports and aliases of the class that wrote it. An alias already being
     * expanded reads `unknown`, so one naming itself, such as `A = list<A>`, ends.
     *
     * @return TypeScriptTypeInfo|null
     */
    protected function docblockAliasType(string $name): ?array
    {
        $context = end($this->aliasContextStack);

        if ($context === false || ! TypeAliases::isName($name)) {
            return null;
        }

        $alias = TypeAliases::find($name, $context);

        if ($alias === null) {
            return null;
        }

        $key = $context->getName().'::'.$name;

        if (isset($this->aliasExpansionStack[$key])) {
            return $this->emptyTypeScriptInfo();
        }

        $this->aliasExpansionStack[$key] = true;
        $defining = new ReflectionClass($alias['class']);

        try {
            return $this->withAliasContext($defining, fn (): array => $this->resolveDocblockPartToInfo(
                $alias['definition'],
                $this->parseFileUseStatements($defining),
                $defining->getNamespaceName(),
            ));
        } finally {
            unset($this->aliasExpansionStack[$key]);
        }
    }

    /**
     * Resolve a docblock union, such as an alias's definition or a parenthesized group, member by member against a
     * use-map and namespace.
     *
     * @param  array<string, string>  $useMap
     * @return TypeScriptTypeInfo
     */
    protected function resolveDocblockPartToInfo(string $definition, array $useMap, string $namespace): array
    {
        $infos = [];

        foreach ($this->splitPhpDocUnionType($definition) as $part) {
            $part = trim($part);

            if ($part === '') {
                continue; // @codeCoverageIgnore
            }

            $infos[] = $this->resolveDocblockTypePart($part, $useMap, $namespace);
        }

        if ($infos === []) {
            return $this->emptyTypeScriptInfo(); // @codeCoverageIgnore
        }

        return count($infos) === 1 ? $infos[0] : $this->mergeTypeScriptInfos($infos);
    }

    /**
     * Resolve a container's value type — recurse for nested containers,
     * otherwise resolve through the normal docblock pipeline.
     *
     * @param  array<string, string>  $useMap
     * @return TypeScriptTypeInfo
     */
    protected function resolveDocblockContainerValue(string $valueType, array $useMap, string $namespace): array
    {
        $valueType = trim($valueType);

        if ($this->isParenthesizedGroup($valueType)) {
            return $this->resolveDocblockContainerValue(substr($valueType, 1, -1), $useMap, $namespace);
        }

        $unionParts = $this->splitPhpDocUnionType($valueType);

        // Split the union first, or `X|X[]` reads as one `(X|X)[]` list and loses its bare arm.
        if (count($unionParts) > 1) {
            return $this->mergeTypeScriptInfos(array_map(
                fn (string $part): array => $this->resolveDocblockContainerValue($part, $useMap, $namespace),
                $unionParts,
            ));
        }

        $nested = $this->resolveGenericContainerType($valueType, $useMap, $namespace);

        if ($nested !== null) {
            return $nested;
        }

        $intersectionParts = $this->splitPhpDocIntersectionType($valueType);

        if (count($intersectionParts) > 1) {
            $infos = [];

            foreach ($intersectionParts as $member) {
                $info = $this->resolveDocblockContainerValue($member, $useMap, $namespace);

                // A & B is assignable to A, so dropping a member we cannot type only widens the result.
                if ($info['type'] !== 'unknown') {
                    $infos[] = $info;
                }
            }

            if ($infos !== []) {
                return count($infos) === 1 ? $infos[0] : $this->intersectTypeScriptInfos($infos);
            }
        }

        if (str_starts_with($valueType, '?')) {
            $inner = $this->resolveDocblockContainerValue(substr($valueType, 1), $useMap, $namespace);

            return [...$inner, 'type' => $this->withNullArm($inner['type'])];
        }

        if ($this->isPhpDocShape($valueType)) {
            $shape = $this->shapeChannels(fn (): ?array => $this->resolveArrayShapeString($valueType, $useMap, $namespace));

            if ($shape !== null) {
                return $shape;
            }
        }

        $alias = $this->docblockAliasType($valueType);

        if ($alias !== null) {
            return $alias;
        }

        $resolved = $this->isIntegerSubtype($valueType) ? 'int' : $this->resolveDocblockTypeName($valueType, $useMap, $namespace);

        // '<' is left to toTsType(), whose partial match reads `class-string<X>` as the string it is.
        return $this->isUnreadForm($resolved, '{(')
            ? $this->emptyTypeScriptInfo()
            : $this->toTsType($resolved);
    }

    /**
     * Wrap a value type for a container whose key sequentiality is not guaranteed: `X[] | Record<string, X>`.
     *
     * @param  TypeScriptTypeInfo  $info
     * @return TypeScriptTypeInfo
     */
    protected function wrapAsMaybeKeyedArray(array $info): array
    {
        $record = 'Record<string, '.$info['type'].'>';
        $info = $this->wrapAsArray($info);
        $info['type'] .= ' | '.$record;

        return $info;
    }

    /** @param TypeScriptTypeInfo $info
     * @return TypeScriptTypeInfo */
    protected function wrapAsArray(array $info): array
    {
        $info['type'] = TsTypeShape::listType([$info['type']]);

        return $info;
    }

    /**
     * Split a PHPDoc type at each `&` outside its brackets and quoted literals, as the type scanner reads PHPDoc.
     *
     * @return list<string> Trimmed, non-empty members.
     */
    protected function splitPhpDocIntersectionType(string $type): array
    {
        return TypeScanner::split($type, ['&'], ScanDialect::PhpDoc);
    }

    /**
     * Join resolved members as a TypeScript intersection, keeping every member's import channels.
     *
     * @param  list<TypeScriptTypeInfo>  $infos
     * @return TypeScriptTypeInfo
     */
    protected function intersectTypeScriptInfos(array $infos): array
    {
        $merged = $this->mergeTypeScriptInfos($infos);
        $merged['type'] = implode(' & ', array_map(fn (array $info): string => $info['type'], $infos));

        return $merged;
    }

    /**
     * Collapse excessive whitespace in a docblock type string to single spaces.
     */
    protected function normalizeDocblockWhitespace(string $type): string
    {
        return (string) preg_replace('/\s+/', ' ', trim($type));
    }

    /**
     * The tuple a method's `@return` list shape publishes, or null when its `@return` is no list shape.
     *
     * A list shape has no keys for docblockReturnShapeInfos() to map, and json_encode() writes it as an array.
     *
     * @return ShapeTypeInfo|null
     */
    protected function docblockReturnTupleType(ReflectionMethod $method): ?array
    {
        $returnType = $this->extractReturnTypeFromDocblock((string) $method->getDocComment());
        $shape = $returnType === null ? null : $this->arrayShapeEntries($returnType);

        if ($returnType === null || $shape === null || ! $this->isTupleShape($shape)) {
            return null;
        }

        $declaringClass = $this->methodDeclaringFileClass($method);

        return $this->withAliasContext($declaringClass, fn (): ?array => $this->resolveArrayShapeString(
            $returnType,
            $this->parseFileUseStatements($declaringClass),
            $declaringClass->getNamespaceName(),
        ));
    }

    /**
     * Resolve a PHPDoc shape string to an inline TS object literal, a tuple for a list shape, or null when malformed,
     * with the custom imports of the members it keeps, as keptShapeMember() decides each one, and the class behind each
     * token they and the keys spell.
     *
     * @param  array<string, string>  $useMap
     * @return ShapeTypeInfo|null
     */
    protected function resolveArrayShapeString(string $phpType, array $useMap, string $namespace): ?array
    {
        $parsed = $this->arrayShapeEntries($phpType);

        if ($parsed === null) {
            return null;
        }

        $kept = fn (string $type): array => $this->keptShapeMember($this->resolvePhpDocTypeToInfo($type, $useMap, $namespace));

        if ($this->isTupleShape($parsed)) {
            // A list that may hold more members says nothing of the type at each position.
            if (! $parsed['sealed']) {
                return ['type' => 'unknown[]', 'customImports' => []];
            }

            $members = [];
            $pieces = [];
            $optional = false;

            foreach ($parsed['entries'] as $entry) {
                // A list holds no member past an absent one, so each one after an optional member may be absent too.
                $optional = $optional || $entry['optional'];
                $member = $kept($entry['type']);
                $pieces[] = $member;
                $type = $member['type'];

                if ($optional) {
                    $type = TsTypeShape::postfixOperand($type).'?';
                }

                $members[] = $type;
            }

            return $this->shapeOfPieces('['.implode(', ', $members).']', $pieces);
        }

        if ($parsed['entries'] === []) {
            return ['type' => 'Record<string, unknown>', 'customImports' => []];
        }

        $parts = [];
        $pieces = [];

        foreach ($parsed['entries'] as $entry) {
            $key = $this->shapeKey($entry['key']).($entry['optional'] ? '?' : '');
            $member = $kept($entry['type']);
            $parts[$entry['key']] = $key.': '.$member['type'];

            // A key spelled like a class's name is a token too. A repeated key replaces its member, as in `$parts`.
            $pieces[$entry['key']] = [['type' => $key, 'customImports' => []], $member];
        }

        return $this->shapeOfPieces('{ '.implode('; ', $parts).' }', array_merge(...array_values($pieces)));
    }

    /**
     * A docblock shape's member as the shape publishes it: its type where its own custom imports bring in every name it
     * spells but the tokens its `tokenFqcns` names a class behind, each one a generated file exports; else `unknown`.
     *
     * @param  ShapeTypeInfo  $info
     * @return ShapeTypeInfo
     */
    protected function keptShapeMember(array $info): array
    {
        if (! $this->shapeKeeps($info)) {
            return ['type' => 'unknown', 'customImports' => []];
        }

        return [
            'type' => $info['type'],
            'customImports' => $info['customImports'],
            ...(($info['tokenFqcns'] ?? []) === [] ? [] : ['tokenFqcns' => $info['tokenFqcns']]),
        ];
    }

    /**
     * A resolved type as a shape carries it: with its custom imports, unless one brings a name a model, enum or other
     * class in it publishes as, since a shape carries no FQCN channel and that class would bind to the import instead.
     *
     * The package no longer calls it; it stays for subclasses that do.
     *
     * @param  TypeScriptTypeInfo  $info
     * @return ShapeTypeInfo
     */
    protected function shapeTypeInfo(array $info): array
    {
        $collides = $this->importsSpellClass($info);

        return ['type' => $info['type'], 'customImports' => $collides ? [] : $info['customImports']];
    }

    /**
     * A resolved type as a docblock shape's member carries it: shapeTypeInfo()'s, beside the class behind each token of
     * a class's name, unless an import brings such a name and no token's null says which tokens are the import's.
     *
     * @param  TypeScriptTypeInfo  $info
     * @return ShapeTypeInfo
     */
    protected function docblockTypeInfo(array $info): array
    {
        // A reader that keeps only the type string, or a value object's own docblock shape, has no use for the classes.
        $tokens = $this->shapesCarryClasses ? $this->exportedTokenFqcns($info) : [];

        // Only an override's token, whose class is null, says that an import of a class's name binds that token alone.
        if ($this->importsSpellClass($info) && ! in_array(null, $tokens, true)) {
            return ['type' => $info['type'], 'customImports' => []];
        }

        return [
            'type' => $info['type'],
            'customImports' => $info['customImports'],
            ...($tokens === [] ? [] : ['tokenFqcns' => $tokens]),
        ];
    }

    /**
     * Whether a docblock union's arm its own imports do not cover spells a name only a sibling arm's imports bring, as
     * a model with no class behind its token does beside an override spelled like it, so the union must take none.
     *
     * @param  ShapeTypeInfo  $arm
     * @param  array<string, list<string>>  $merged  every arm's imports
     */
    protected function borrowsImport(array $arm, array $merged): bool
    {
        $unnamed = TokenSlots::typeLeftToImports($arm['type'], $arm['tokenFqcns'] ?? []);

        if (TsTypeString::importsCover($unnamed, $arm['customImports'])) {
            return false;
        }

        return array_any(
            array_diff(ImportMaps::localNames($merged), ImportMaps::localNames($arm['customImports'])),
            fn (string $name): bool => TsTypeString::typeNameOccursIn($name, $unnamed),
        );
    }

    /**
     * Resolve a PHPDoc type string, nested array shapes included, to its TypeScript type and the custom imports of each
     * override it spells.
     *
     * @param  array<string, string>  $useMap
     * @return ShapeTypeInfo
     */
    protected function resolvePhpDocTypeToInfo(string $phpType, array $useMap, string $namespace): array
    {
        $phpType = trim($phpType);

        // Unions first, so the depth-aware split separates "array{...}" from a trailing "|null"
        $unionParts = $this->splitPhpDocUnionType($phpType);

        if (count($unionParts) > 1) {
            $infos = array_map(
                fn (string $part): array => $this->resolvePhpDocTypeToInfo($part, $useMap, $namespace),
                $unionParts,
            );
            $merged = ImportMaps::merge(...array_column($infos, 'customImports'));
            $borrows = array_any($infos, fn (array $info): bool => $this->borrowsImport($info, $merged));
            $tokens = $this->joinedTokenFqcns($infos);

            return [
                'type' => implode(' | ', array_column($infos, 'type')),
                'customImports' => $borrows ? [] : $merged,
                ...($tokens === [] ? [] : ['tokenFqcns' => $tokens]),
            ];
        }

        if ($this->isParenthesizedGroup($phpType)) {
            return $this->resolvePhpDocTypeToInfo(substr($phpType, 1, -1), $useMap, $namespace);
        }

        $generic = $this->resolveGenericContainerType($phpType, $useMap, $namespace);

        if ($generic !== null) {
            return $this->docblockTypeInfo($generic);
        }

        if (str_starts_with($phpType, '?')) {
            $inner = $this->resolvePhpDocTypeToInfo(substr($phpType, 1), $useMap, $namespace);

            return [...$inner, 'type' => $this->withNullArm($inner['type'])];
        }

        // After the union split this is a pure shape
        if ($this->isPhpDocShape($phpType)) {
            $malformed = str_starts_with($phpType, 'array{') ? 'Record<string, unknown>' : 'unknown';

            return $this->resolveArrayShapeString($phpType, $useMap, $namespace) ?? ['type' => $malformed, 'customImports' => []];
        }

        $literal = $this->phpDocLiteralType($phpType);

        if ($literal !== null) {
            return ['type' => $literal, 'customImports' => []];
        }

        $info = $this->docblockAliasType($phpType);

        if ($info === null) {
            $resolved = $this->isIntegerSubtype($phpType) ? 'int' : $this->resolveDocblockTypeName($phpType, $useMap, $namespace);

            // A type still holding '<', '{' or '(' is a form this reader does not know, such as a callable: degrade it
            // rather than let toTsType()'s partial string matching resolve the 'int' inside it to 'number'.
            $info = $this->isUnreadForm($resolved, '<{(') ? $this->emptyTypeScriptInfo() : $this->toTsType($resolved);
        }

        return $this->docblockTypeInfo($info);
    }

    /**
     * parseArrayShapeToTsTypes()'s map, each value with the custom imports of the overrides it spells and the member's
     * PHPDoc type as written.
     *
     * @param  array<string, string>  $useMap
     * @return array<string, ShapeTypeInfo>
     */
    protected function parseArrayShapeToInfos(string $shape, array $useMap, string $namespace): array
    {
        $parsed = $this->arrayShapeEntries($shape);

        if ($parsed === null || $this->isTupleShape($parsed)) {
            return [];
        }

        $result = [];

        foreach ($parsed['entries'] as $entry) {
            $key = $entry['key'].($entry['optional'] ? '?' : '');
            $result[$key] = [...$this->resolvePhpDocTypeToInfo($entry['type'], $useMap, $namespace), 'phpDoc' => $entry['type']];
        }

        return $result;
    }

    /**
     * The TypeScript literal a PHPStan string, decimal int or float literal type spells, or null for any other type.
     *
     * A string is re-quoted the way the generator writes every string literal, so `"draft"` publishes as `'draft'`.
     */
    protected function phpDocLiteralType(string $phpType): ?string
    {
        $string = $this->phpDocStringLiteral($phpType);

        if ($string !== null) {
            return JsEmitter::toJsLiteral($string);
        }

        // PHP's int-key rule is the canonical-int test: a literal past PHP_INT_MAX would publish a different number.
        if (PhpArrayKey::storedInt($phpType) !== null) {
            return $phpType;
        }

        if (preg_match('/^-?\d+\.\d+$/', $phpType) !== 1) {
            return null;
        }

        $float = (float) $phpType;

        return is_finite($float) ? JsEmitter::toJsLiteral($float) : null;
    }

    /**
     * The text a PHPStan string literal spells, unescaped, or null for any other type or one no .ts file can hold.
     */
    protected function phpDocStringLiteral(string $phpType): ?string
    {
        if (preg_match('/^(?:\'(?:[^\'\\\\]|\\\\.)*\'|"(?:[^"\\\\]|\\\\.)*")$/s', $phpType) !== 1) {
            return null;
        }

        try {
            $value = String_::fromString($phpType)->value;
        } catch (Error) {
            return null;
        }

        // An escape past U+10FFFF, or a raw `\x..` byte, leaves no text a .ts file can hold.
        return preg_match('//u', $value) === 1 ? $value : null;
    }

    /**
     * Whether every branch a conditional return type `($x is T ? A : B)` takes, a nested conditional's too, is a string
     * type: a string literal, `string` or a `…-string` subtype, alone or in a union or an intersection of them.
     */
    protected function isStringConditional(string $type): bool
    {
        $arms = $this->conditionalArms($type);

        return $arms !== null && array_all($arms, fn (string $arm): bool => array_all(
            TypeScanner::split($arm, ['|', '&'], ScanDialect::PhpDoc),
            $this->isPhpDocStringType(...),
        ));
    }

    /**
     * The leaf arms of a conditional return type `($x is T ? A : B)`, each nested conditional's in its place, as
     * written; null when the type is no conditional, or one of its tests lacks a branch.
     *
     * @return list<string>|null
     */
    protected function conditionalArms(string $type): ?array
    {
        $body = $this->conditionalBody(trim($type));

        if ($body === null) {
            return null;
        }

        $test = TypeScanner::split($this->maskNullableMarks($body), ['?'], ScanDialect::PhpDoc);
        $branches = count($test) < 2 ? [] : TypeScanner::split(implode(' ? ', array_slice($test, 1)), [':'], ScanDialect::PhpDoc);

        if (count($branches) < 2) {
            return null;
        }

        $arms = [];

        // Only a conditional may follow a branch's `:` unparenthesized, so the first `:` ends the if branch.
        foreach ([$branches[0], implode(' : ', array_slice($branches, 1))] as $branch) {
            $leaf = $this->conditionalBody($branch) === null;

            if ($leaf && count(TypeScanner::split($branch, ['?', ':'], ScanDialect::PhpDoc)) !== 1) {
                return null;
            }

            $branch = str_replace(self::NULLABLE_MARK, '?', $branch);
            $nested = $leaf ? [$branch] : $this->conditionalArms($branch);

            if ($nested === null) {
                return null;
            }

            array_push($arms, ...$nested);
        }

        return $arms;
    }

    /**
     * Whether a PHPDoc type is a string literal, `string` or a `…-string` subtype such as `non-empty-string`.
     */
    protected function isPhpDocStringType(string $phpType): bool
    {
        return preg_match('/^(?:[a-z]+-)*string$/i', $phpType) === 1 || $this->phpDocStringLiteral($phpType) !== null;
    }

    /**
     * Whether a PHPDoc type opens as a shape: `array{`, `list{`, `object{`, or a `non-empty-` one.
     */
    protected function isPhpDocShape(string $phpType): bool
    {
        return preg_match('/^(?:non-empty-)?(?:array|list)\{|^object\{/', $phpType) === 1;
    }

    /**
     * Whether a resolved name still holds one of these brackets, a form the docblock reader does not know.
     *
     * A conditional return type kept as its first token, `($value`, is exempt: its partial match types the string
     * conditionals Laravel declares, which `unknown` would lose.
     */
    protected function isUnreadForm(string $resolved, string $brackets): bool
    {
        return strpbrk($resolved, $brackets) !== false && ! str_starts_with($resolved, '($');
    }

    /**
     * Whether a PHPDoc type is an integer range such as `int<0, max>` or a named subtype such as `positive-int`.
     */
    protected function isIntegerSubtype(string $phpType): bool
    {
        return preg_match('/^int\s*<[^<>]+>$/i', $phpType) === 1 || in_array(strtolower($phpType), self::INTEGER_SUBTYPES, true);
    }

    /**
     * Whether a PHPDoc type is one group in parentheses, such as `(int|string)`, other than a conditional's `($…)`.
     */
    protected function isParenthesizedGroup(string $phpType): bool
    {
        return $this->isParenthesized($phpType) && ! str_starts_with($phpType, '($');
    }

    /**
     * Whether the bracket a PHPDoc type opens with closes at its last character, skipping quoted keys and literals.
     */
    protected function closesAtEnd(string $type): bool
    {
        return $type !== '' && str_contains('{[(<', $type[0])
            && array_keys(TypeScanner::depths($type, ScanDialect::PhpDoc), 0, true) === [0, strlen($type) - 1];
    }

    /**
     * Whether a parsed shape is a list, which json_encode() writes as an array: a `list{…}`, or an `array{…}` keyed
     * exactly 0 to n-1 in order with no required member after an optional one.
     *
     * @param  PhpDocShape  $shape
     */
    protected function isTupleShape(array $shape): bool
    {
        if ($shape['kind'] !== 'array') {
            return $shape['kind'] === 'list';
        }

        $optional = false;

        foreach ($shape['entries'] as $index => $entry) {
            if ($entry['key'] !== (string) $index || ($optional && ! $entry['optional'])) {
                return false;
            }

            $optional = $optional || $entry['optional'];
        }

        return $shape['entries'] !== [];
    }

    /**
     * A shape key as an object literal spells it: bare when it is an identifier or an int, quoted otherwise.
     */
    protected function shapeKey(string $key): string
    {
        return PhpArrayKey::listIndex($key) !== null ? $key : JsEmitter::validJsObjectKey($key);
    }

    /**
     * The keys a union of PHPStan string literals names, such as `'a'|'b'`, or null for any other key type.
     *
     * @return list<string>|null
     */
    protected function stringLiteralKeys(string $keyType): ?array
    {
        $keys = [];

        foreach ($this->splitPhpDocUnionType($keyType) as $part) {
            $key = $this->phpDocStringLiteral($part);

            // PHP casts a decimal int string key to an int, so the array may be a list.
            if ($key === null || PhpArrayKey::storedInt($key) !== null) {
                return null;
            }

            $keys[] = $key;
        }

        return $keys === [] ? null : array_values(array_unique($keys));
    }

    /**
     * Append a top-level `| null` arm unless one is there, `unknown | null` included, as a nullable PHP type prints.
     */
    protected function withNullArm(string $type): string
    {
        return TsTypeString::orNull($type);
    }

    /**
     * Add a plain `use` statement's class-import members to the map; function/const imports are skipped.
     *
     * @param  array<string, class-string>  $map
     */
    protected function addUseClassImports(Use_ $use, array &$map): void
    {
        if ($use->type !== Use_::TYPE_NORMAL) {
            return;
        }

        foreach ($use->uses as $item) {
            $alias = $item->alias !== null ? $item->alias->toString() : $item->name->getLast();
            /** @var class-string $fqcn */
            $fqcn = $item->name->toString();
            $map[$alias] = $fqcn;
        }
    }

    /**
     * Add a group `use` statement's class-import members to the map, honoring each item's own type.
     *
     * @param  array<string, class-string>  $map
     */
    protected function addGroupUseClassImports(GroupUse $use, array &$map): void
    {
        $prefix = $use->prefix->toString();

        foreach ($use->uses as $item) {
            $type = $item->type !== Use_::TYPE_UNKNOWN ? $item->type : $use->type;

            if ($type !== Use_::TYPE_NORMAL) {
                continue;
            }

            $alias = $item->alias !== null ? $item->alias->toString() : $item->name->getLast();
            /** @var class-string $fqcn */
            $fqcn = $prefix.'\\'.$item->name->toString();
            $map[$alias] = $fqcn;
        }
    }

    /**
     * Whether a shape, a docblock's or a value object's, keeps a member: its own custom imports bring in every name it
     * spells but its tokens a class stands behind, and withoutShapeImports() has not turned them off.
     *
     * @param  ShapeTypeInfo  $info
     */
    private function shapeKeeps(array $info): bool
    {
        return TsTypeString::importsCover(
            TokenSlots::typeLeftToImports($info['type'], $info['tokenFqcns'] ?? []),
            $this->shapesCarryImports ? $info['customImports'] : [],
        );
    }

    /**
     * A shape's type with the custom imports of its pieces, each a member or a key in print order, and the class behind
     * each token they spell.
     *
     * @param  list<ShapeTypeInfo>  $pieces
     * @return ShapeTypeInfo
     */
    private function shapeOfPieces(string $type, array $pieces): array
    {
        $tokens = $this->joinedTokenFqcns($pieces);

        return [
            'type' => $type,
            'customImports' => ImportMaps::merge(...array_column($pieces, 'customImports')),
            ...($tokens === [] ? [] : ['tokenFqcns' => $tokens]),
        ];
    }

    /**
     * The one object json_encode() sends for a PHPDoc intersection of keyed shapes no two of which share a key, or null
     * for any other type.
     *
     * @param  array<string, string>  $useMap
     * @return ShapeTypeInfo|null
     */
    private function intersectedShape(string $phpType, array $useMap, string $namespace): ?array
    {
        $members = $this->splitPhpDocIntersectionType($phpType);

        if (count($members) < 2) {
            return null;
        }

        $keys = [];
        $shapes = [];

        foreach ($members as $member) {
            $parsed = $this->arrayShapeEntries($member);
            $shape = $parsed === null ? null : $this->resolveArrayShapeString($member, $useMap, $namespace);

            if ($parsed === null || $shape === null || ! $parsed['sealed'] || $parsed['entries'] === [] || $this->isTupleShape($parsed)) {
                return null;
            }

            array_push($keys, ...array_column($parsed['entries'], 'key'));
            $shapes[] = $shape;
        }

        if (count(array_unique($keys)) < count($keys)) {
            return null;
        }

        return $this->shapeOfPieces(
            '{ '.implode('; ', array_map(fn (array $shape): string => substr($shape['type'], 2, -2), $shapes)).' }',
            $shapes,
        );
    }

    /**
     * A docblock or value-object shape as a resolved type: each class and enum behind its tokens on its channel, with
     * the class behind each class token where two classes share a name. Null for no shape.
     *
     * A resolved type's readers carry a model's or an enum's class and no token's null, so a shape naming any other
     * class, such as an API resource, or an override spelled like a class beside it, is read with no class instead.
     *
     * With `$enumsInTurn`, so is one whose same-named enums alternate, since this lists each enum once.
     *
     * @param  Closure(): (ShapeTypeInfo|null)  $read
     * @return TypeScriptTypeInfo|null
     */
    private function shapeChannels(Closure $read, bool $enumsInTurn = false): ?array
    {
        $shape = $read();
        $carried = fn (?string $fqcn): bool => $fqcn !== null && (enum_exists($fqcn) || is_a($fqcn, Model::class, true));

        if ($shape !== null
            && (! array_all($shape['tokenFqcns'] ?? [], $carried)
                || ($enumsInTurn && ! TokenSlots::enumsTakeTurns($shape['type'], $shape['tokenFqcns'] ?? [])))) {
            $shape = $this->withoutShapeClasses($read);
        }

        if ($shape === null) {
            return null;
        }

        $tokens = array_values(array_filter($shape['tokenFqcns'] ?? []));
        $named = array_values(array_unique($tokens));
        $enums = array_values(array_filter($named, enum_exists(...)));
        $classes = array_values(array_diff($named, $enums));
        $names = array_map(class_basename(...), $classes);
        $enumTokens = array_values(array_filter($tokens, enum_exists(...)));

        return [
            ...$this->emptyTypeScriptInfo(),
            'type' => $shape['type'],
            'customImports' => $shape['customImports'],
            'classes' => $names,
            'classFqcns' => $classes,
            'enums' => array_map(fn (string $enum): string => TsNaming::enumName($enum), $enums),
            'enumTypes' => array_map(fn (string $enum): string => TsNaming::enumName($enum).'Type', $enums),
            'enumFqcns' => $enums,
            ...(count(array_unique($names)) < count($names)
                ? ['classTokenFqcns' => array_values(array_diff($tokens, $enums))]
                : []),
            ...(EnumNames::shareAName($enums) ? ['enumTokenFqcns' => $enumTokens] : []),
        ];
    }

    /**
     * Whether an import of a resolved type brings a name a model, enum or other class in it publishes as.
     *
     * @param  TypeScriptTypeInfo  $info
     */
    private function importsSpellClass(array $info): bool
    {
        return array_intersect(
            [...$info['classes'], ...$info['enumTypes']],
            ImportMaps::localNames($info['customImports']),
        ) !== [];
    }

    /**
     * The class behind each token of a resolved type that spells a name of a class a generated file exports, in order,
     * null for an override's token its class queue holds a null for. None where such a queue names a class no
     * generated file exports, since leaving that class out would shift every token after it.
     *
     * @param  TypeScriptTypeInfo  $info
     * @return Slots
     */
    private function exportedTokenFqcns(array $info): array
    {
        $exported = fn (string $fqcn): bool => class_exists($fqcn) && PublishedClasses::exports($fqcn);
        $classTokens = $info['classTokenFqcns'] ?? [];

        if (! in_array(null, $classTokens, true)) {
            $queued = [...ClassTokenQueue::fqcnsOf($info), ...($info['enumTokenFqcns'] ?? $info['enumFqcns'])];
            $fqcns = array_values(array_filter($queued, $exported));

            return $fqcns === [] || ($classTokens !== [] && count($fqcns) < count($queued))
                ? []
                : new ClassTokenQueue($fqcns, TokenSlots::typeName(...), EnumNames::siblingNames(...))->take($info['type']);
        }

        $classes = array_values(array_unique(array_filter($classTokens)));

        if ($classes === [] || ! array_all($classes, $exported)) {
            return [];
        }

        // ClassTokenQueue cannot hold a null, so the class tokens read their slots and the enums their own queue.
        $enums = new ClassTokenQueue($info['enumTokenFqcns'] ?? $info['enumFqcns'], TokenSlots::typeName(...), EnumNames::siblingNames(...));
        $tokens = TokenSlots::declaredTokens($info['type'], $classTokens, TokenSlots::namesOf('classes', $info['enumFqcns']));

        return array_map(
            static fn (array $token): ?string => $token['own'] ? $token['slot'] : $enums->take($token['token'])[0] ?? null,
            $tokens,
        );
    }

    /**
     * The class behind each token of pieces joined into one type, each piece's slots read as a generated file names
     * their classes (TokenSlots::joinedSlots()).
     *
     * @param  list<ShapeTypeInfo>  $pieces
     * @return Slots
     */
    private function joinedTokenFqcns(array $pieces): array
    {
        return TokenSlots::joinedSlots(array_map(
            static fn (array $piece): array => [$piece['type'], $piece['tokenFqcns'] ?? []],
            $pieces,
        ));
    }

    /**
     * Run a docblock read for a caller that keeps only the type string, so a shape keeps no member an import alone
     * makes valid, nor one naming a class, and the reader answers as it did before shapes carried custom imports.
     *
     * @template T
     *
     * @param  Closure(): T  $read
     * @return T
     */
    private function withoutShapeImports(Closure $read): mixed
    {
        $carried = $this->shapesCarryImports;
        $this->shapesCarryImports = false;

        try {
            return $this->withoutShapeClasses($read);
        } finally {
            $this->shapesCarryImports = $carried;
        }
    }

    /**
     * Run a docblock read whose result has no class channel, such as a value object's own docblock shape, so a shape
     * keeps no member naming a class and the reader answers as it did before shapes carried classes.
     *
     * @template T
     *
     * @param  Closure(): T  $read
     * @return T
     */
    private function withoutShapeClasses(Closure $read): mixed
    {
        $carried = $this->shapesCarryClasses;
        $this->shapesCarryClasses = false;

        try {
            return $read();
        } finally {
            $this->shapesCarryClasses = $carried;
        }
    }

    /**
     * Whether a union's kept arm spells a class's name its own classes do not answer to while its own import brings
     * that name, as an override spelled like a model does, or holds the null such a token leaves.
     *
     * @param  list<ShapeTypeInfo>  $kept
     * @param  array<string, string>  $classNames  class => the name its tokens spell
     */
    private function overridesClassName(array $kept, array $classNames): bool
    {
        foreach ($kept as $arm) {
            $slots = $arm['tokenFqcns'] ?? [];

            if (in_array(null, $slots, true)) {
                return true;
            }

            $own = array_map(fn (string $fqcn): string => $classNames[$fqcn], $slots);
            $brought = array_diff(array_intersect(ImportMaps::localNames($arm['customImports']), $classNames), $own);

            if (array_any($brought, fn (string $name): bool => TsTypeString::typeNameOccursIn($name, $arm['type']))) {
                return true;
            }
        }

        return false;
    }

    /**
     * The class behind each token of its own classes' names a decorated arm spells: its queue where that already holds
     * one per token, null included, else the queue read against its type.
     *
     * @param  TypeScriptTypeInfo  $info
     * @param  list<class-string|null>  $queue
     * @return Slots
     */
    private function armTokenFqcns(array $info, array $queue): array
    {
        if (in_array(null, $queue, true)) {
            return $queue;
        }

        $names = array_combine($info['classFqcns'], $info['classes']);

        return new ClassTokenQueue($queue, fn (string $fqcn): string => $names[$fqcn])->take($info['type']);
    }

    /**
     * The enum behind each enum token an arm spells, in order: its own queue, else its enums read off its type as
     * aliasing walks them.
     *
     * @param  TypeScriptTypeInfo  $info
     * @return list<class-string>
     */
    private function armEnumTokens(array $info): array
    {
        return $info['enumTokenFqcns']
            ?? new ClassTokenQueue($info['enumFqcns'], EnumNames::typeName(...), EnumNames::siblingNames(...))->take($info['type']);
    }

    /**
     * The class behind each token of a decorated arm, or null when an arm kept before repeats it.
     *
     * @param  TypeScriptTypeInfo  $info
     * @param  array<string, list<list<class-string|null>>>  $decoratedQueues  decorated text => each kept arm's queue
     * @param  list<string>  $seenTypeTokens  every text kept so far
     * @return list<class-string|null>|null
     */
    private function unrepeatedArmQueue(array $info, array $decoratedQueues, array $seenTypeTokens): ?array
    {
        // `classes[i]` is the name the tokens spell for `classFqcns[i]`. A queue holding an override's null is exact.
        $names = array_combine($info['classFqcns'], $info['classes']);
        $tokens = $info['classTokenFqcns'] ?? [];
        $queue = in_array(null, $tokens, true) ? $tokens : ClassTokenQueue::perToken(
            ClassTokenQueue::fqcnsOf($info),
            $info['type'],
            fn (string $fqcn): string => $names[$fqcn],
        );

        // Against a decorated arm kept under its text, an arm repeats only when the classes behind its tokens match
        // too, each queue read one entry per token: `User[] | Record<string, User>` spells a class twice. A text that
        // only a class-less arm kept is repeated outright.
        $repeats = isset($decoratedQueues[$info['type']])
            ? in_array($queue, $decoratedQueues[$info['type']], true)
            : in_array($info['type'], $seenTypeTokens, true);

        return $repeats ? null : $queue;
    }

    /**
     * The classes and enums any arm but a plain class union or a bare enum spells as a whole member of its top-level
     * union, such as `User` in `User | null` or `Status` in `Status[] | Status`, where no other class or enum of the
     * arm shares that name.
     *
     * @param  TypeScriptTypeInfo  $info
     * @return list<class-string>
     */
    private function topLevelBareFqcns(array $info): array
    {
        $names = [...$info['classes'], ...$info['enumTypes']];
        $fqcns = [...$info['classFqcns'], ...$info['enumFqcns']];

        if ($fqcns === []) {
            return [];
        }

        $counts = array_count_values($names);
        $members = TsTypeShape::splitTopLevel($info['type'], ['|']);

        return array_values(array_filter(
            $fqcns,
            fn (string $fqcn, int $i): bool => $counts[$names[$i]] === 1 && in_array($names[$i], $members, true),
            ARRAY_FILTER_USE_BOTH,
        ));
    }

    /**
     * The arms of a date-declaring return as Model::toArray() writes them: a date arm is the type serializedDateType()
     * gives it, any other arm what `$resolve` types it as. Null, resolving nothing, when no arm names a date.
     *
     * @template TArm
     *
     * @param  array<TArm>  $arms
     * @param  Closure(TArm): ?DateArm  $dateArm  the date an arm names, or null for an arm naming no date
     * @param  Closure(TArm): TypeScriptTypeInfo  $resolve
     * @return TypeScriptTypeInfo|null
     */
    private function serializedDateArms(array $arms, Closure $dateArm, Closure $resolve): ?array
    {
        $dates = array_map($dateArm, $arms);

        if (array_all($dates, fn (?array $date): bool => $date === null)) {
            return null;
        }

        $infos = [];

        foreach ($arms as $i => $arm) {
            $infos[] = $dates[$i] === null ? $resolve($arm) : $this->serializedDateType($dates[$i]);
        }

        return $this->mergeTypeScriptInfos($infos);
    }

    /**
     * The type Model::toArray() writes a date arm as: a user's `custom_ts_mappings` entry for its class, read by the
     * lowercased name a date column's type shares, so a DateTime reads the `datetime` entry; else the date type.
     *
     * @param  DateArm  $date
     * @return TypeScriptTypeInfo
     */
    private function serializedDateType(array $date): array
    {
        $lower = strtolower(ltrim($date['class'], '\\'));
        $info = (new TypeScriptMap)->isCustomMapped($lower)
            ? $this->toTsType($lower)
            : [...$this->emptyTypeScriptInfo(), 'type' => $this->carbonDateType()];

        return [...$info, 'type' => $info['type'].($date['nullable'] ? ' | null' : '')];
    }

    /**
     * The type a read of a `Castable` cast's value off its model sends under castValueToTsType(): what the get() of
     * each caster its `castUsing()` names returns, declared first, then returned. Null outside such a read. Where a
     * caster's get() reads nothing, the column's serialized type, else null to leave the Castable to type the value.
     *
     * @return TypeScriptTypeInfo|null
     */
    private function castableValueTypes(string $cast): ?array
    {
        $castable = Str::before($cast, ':');

        if (! $this->readsCastValue || ! is_a($castable, Castable::class, true)) {
            return null;
        }

        $infos = $this->castersValueTypes(CastCasters::declared($castable))
            ?? $this->castersValueTypes(CastCasters::returned($castable));

        return $infos === null
            ? $this->readingCast(false, null, fn (): ?array => $this->castableSerializedTypes($cast))
            : $this->mergeTypeScriptInfos($infos);
    }

    /**
     * What each caster's get() returns, as toTsType() reads a caster under castValueToTsType(); null when there is
     * none, or one is no caster or reads nothing.
     *
     * @param  list<class-string>|null  $casters
     * @return non-empty-list<TypeScriptTypeInfo>|null
     */
    private function castersValueTypes(?array $casters): ?array
    {
        $infos = [];

        foreach ($casters ?? [] as $caster) {
            $info = is_a($caster, CastsAttributes::class, true) ? $this->toTsType($caster) : null;

            if ($info === null || TsTypeString::isUnknownOnly($info['type'])) {
                return null;
            }

            $infos[] = $info;
        }

        return $infos === [] ? null : $infos;
    }

    /**
     * The type a caster's serialize() declares, or null to leave get() to type it: where none is declared, and without
     * the interface where it declares only `mixed`, or `array` or `object` over a get() returning an object or array.
     * Over any other get(), a vague `array` reads as a list or a record.
     *
     * @param  class-string  $caster
     * @param  TypeScriptTypeInfo  $serialized
     * @return TypeScriptTypeInfo|null
     */
    private function declaredSerializeTypes(string $caster, array $serialized): ?array
    {
        if (is_a($caster, SerializesCastableAttributes::class, true)) {
            return $serialized['type'] === 'unknown' ? null : $serialized;
        }

        $arms = array_diff(TsTypeString::splitTopLevelUnion($serialized['type']), ['null']);
        $vague = $arms !== [] && array_all($arms, $this->isVagueArm(...));

        if ($vague && (TsTypeString::isUnknownOnly($serialized['type']) || $this->getReadsObject($caster))) {
            return null;
        }

        return $vague ? [...$serialized, 'type' => $this->listOrRecordArms($serialized['type'])] : $serialized;
    }

    /**
     * The type a caster's get() returns where it declares only `mixed`, as its own returns prove; null where they prove
     * nothing but a vague type, or name a class a cast type cannot import.
     *
     * @param  class-string  $caster
     * @return TypeScriptTypeInfo|null
     */
    private function getBodyTypes(string $caster): ?array
    {
        return $this->readCasterBody(
            $caster,
            'get',
            fn (): ?array => $this->provenCasterBody($caster, 'get'),
            fn (?array $info): bool => $info !== null,
            'value',
        );
    }

    /**
     * What a caster method's returns prove, read with no union arm left out; null where they prove nothing but a vague
     * type, or name a model, a resource or another class whose import a cast type cannot carry.
     *
     * @param  class-string  $caster
     * @return TypeScriptTypeInfo|null
     */
    private function provenCasterBody(string $caster, string $method): ?array
    {
        $dropped = DroppedUnionArms::dropped();
        $result = resolve(AstEngine::class)->analyzeMethodValue($caster, $method);

        if ($result === null || DroppedUnionArms::dropped() !== $dropped || ! $this->provesType($result['type'])) {
            return null;
        }

        $info = resolve(ResultTypeInfoBridge::class)->toTypeInfo($result);
        $importable = [...$info['enumTypes'], ...ImportMaps::localNames($info['customImports'])];

        return TsTypeString::shapeValueHasUnimportableToken($info['type'], $importable) ? null : $info;
    }

    /**
     * Whether a body's reading says what it sends: an arm besides `null`, none of them `object` or vague, and no
     * `unknown` inside one, as a word outside literals, which would read less than get()'s type.
     */
    private function provesType(string $type): bool
    {
        $arms = array_diff(TsTypeString::splitTopLevelUnion($type), ['null']);

        return $arms !== []
            && preg_match('/\bunknown\b/', TypeScanner::maskLiterals($type)) !== 1
            && ! array_any($arms, $this->isVagueArm(...));
    }

    /**
     * Whether a union arm says nothing of its value but its kind: `object`, or an arm TsTypeString reads as vague.
     */
    private function isVagueArm(string $arm): bool
    {
        return $arm === 'object' || TsTypeString::isVagueOnly($arm);
    }

    /**
     * A serialize() reading with a `null` arm where get() returns null, which Model::toArray() sends without calling
     * serialize(): where get() provably does, or, when its reading proves neither, as $unproven says. None for a NOT
     * NULL column, under columnCastToTsType().
     *
     * @param  class-string  $caster
     * @param  TypeScriptTypeInfo  $types
     * @return TypeScriptTypeInfo
     */
    private function withGetNull(string $caster, array $types, bool $unproven): array
    {
        if ($this->omitsGetNull) {
            return $types;
        }

        return ($this->getReturnsNull($caster) ?? $unproven)
            ? [...$types, 'type' => TsTypeString::withNullArm($types['type'])]
            : $types;
    }

    /**
     * Whether a caster's get() returns null, as its native type, else its `@return`, else its body's reading proves:
     * by a `null` arm the body returns literally, or by none; null where none proves either: a `mixed` type, a body
     * the engine cannot read or leaves an arm out of, one read through a caster cycle, or a null a read carries in.
     *
     * @param  class-string  $caster
     */
    private function getReturnsNull(string $caster): ?bool
    {
        $get = new ReflectionMethod($caster, 'get');
        $native = $get->getReturnType();

        if ($native !== null && ! ($native instanceof ReflectionNamedType && $native->getName() === 'mixed')) {
            return $native->allowsNull();
        }

        $docComment = $get->getDocComment();
        $documented = $docComment === false || $this->extractReturnTypeFromDocblock($docComment) === null
            ? null
            : $this->docblockReturnTypes($get)['type'];

        if ($documented !== null && ! TsTypeString::isUnknownOnly($documented)) {
            return TsTypeString::hasNullArm($documented);
        }

        // The body's reading only decides the null, so whatever it reads publishes nothing and leaves no trace.
        $read = $this->readCasterBody($caster, 'get', function () use ($caster): ?bool {
            $memo = resolve(AnalysisMemo::class);
            [$cuts, $dropped] = [$memo->cuts(self::CASTER_BODY_GUARD), DroppedUnionArms::droppedUncovered()];
            $result = resolve(AstEngine::class)->analyzeMethodValue($caster, 'get');

            if ($result === null || $memo->cuts(self::CASTER_BODY_GUARD) !== $cuts) {
                return null;
            }

            // A value left out may be null; a covered arm's drop leaves out only an `unknown` leaf, never the value.
            return TsTypeString::hasNullArm($result['type']) ?: (DroppedUnionArms::droppedUncovered() === $dropped ? false : null);
        }, static fn (): bool => false);

        // Another member's null may be one its column allows on a path get() never takes, so only a literal one proves.
        return ($read === true && ! resolve(ReturnLiteralReader::class)->returnsNull($caster, 'get')) ? null : $read;
    }

    /**
     * A caster method's body read once per run; null for a dependency's method, which no value read follows, or one
     * already under read. Its warnings, drop count and audit entries outlive it only where $kept says it stands.
     *
     * @template TRead
     *
     * @param  class-string  $caster
     * @param  Closure(): TRead  $read
     * @param  Closure(TRead): bool  $kept
     * @param  string  $reading  what the read answers, apart from another read of the same body
     * @return TRead|null
     */
    private function readCasterBody(string $caster, string $method, Closure $read, Closure $kept, string $reading = ''): mixed
    {
        $key = self::CASTER_BODY_GUARD.$caster.'@'.$method.($reading === '' ? '' : ':'.$reading);
        $memo = resolve(AnalysisMemo::class);

        // A body that drops an arm proves nothing here, so the gap mode would change no answer: one serves both.
        return $memo->rememberFact($key, function () use ($caster, $method, $key, $memo, $read, $kept): mixed {
            if (DependencyFiles::ofApplication()->contains(new ReflectionMethod($caster, $method)->getFileName())) {
                return null;
            }

            if (! $memo->enter($key)) {
                return null;
            }

            // A nested read answers for its own column and reading, so neither flag reaches it or the memo it fills.
            try {
                return $this->readingCast(false, false, fn (): mixed => DroppedUnionArms::provisional($read, $kept));
            } finally {
                $memo->leave($key);
            }
        });
    }

    /**
     * Runs a cast read under the cast-reading flags given, keeping one given as null as it is, then restores both.
     *
     * @template TRead
     *
     * @param  Closure(): TRead  $read
     * @return TRead
     */
    private function readingCast(?bool $readsValue, ?bool $omitsGetNull, Closure $read): mixed
    {
        [$reads, $omits] = [$this->readsCastValue, $this->omitsGetNull];
        $this->readsCastValue = $readsValue ?? $reads;
        $this->omitsGetNull = $omitsGetNull ?? $omits;

        try {
            return $read();
        } finally {
            [$this->readsCastValue, $this->omitsGetNull] = [$reads, $omits];
        }
    }

    /**
     * Whether every arm a caster's get() reads besides null is an object or an array, as a vague `array` or `object`
     * serialize() may leave it; an enum, a scalar or `unknown` arm says serialize() writes something else.
     *
     * @param  class-string  $caster
     */
    private function getReadsObject(string $caster): bool
    {
        $get = $this->serializedDateReturnTypes(new ReflectionMethod($caster, 'get'))
            ?? $this->castGetReturnTypes(new ReflectionClass($caster));
        $arms = array_diff(TsTypeString::splitTopLevelUnion($get['type']), ['null']);

        return $arms !== [] && array_all($arms, fn (string $arm): bool => $arm === 'object'
            || str_starts_with($arm, '{')
            || str_starts_with($arm, '[')
            || str_ends_with($arm, '[]')
            || str_starts_with($arm, 'Record<')
            || in_array($arm, $get['classes'], true));
    }

    /**
     * Whether a PHPDoc type is one pair of parentheses whole, as a group or a conditional's `($… ? … : …)` is.
     */
    private function isParenthesized(string $phpType): bool
    {
        return str_ends_with($phpType, ')') && str_starts_with($phpType, '(') && $this->closesAtEnd($phpType);
    }

    /**
     * The text inside a conditional type `($x is T ? A : B)`, or the whole of one an else branch spells without
     * parentheses; null when the type is no conditional.
     */
    private function conditionalBody(string $type): ?string
    {
        if ($this->isParenthesized($type)) {
            $inner = trim(substr($type, 1, -1));

            return preg_match('/^[^\s\'"]\S*\s+is\s/', $inner) === 1 ? $inner : null;
        }

        return preg_match('/^[^\s(\'"]\S*\s+is\s/', $type) === 1 ? $type : null;
    }

    /**
     * The type with each `?` written against a name, as `?string` makes it nullable, marked outside its literals, so a
     * split at `?` cuts only at a conditional's test.
     */
    private function maskNullableMarks(string $type): string
    {
        preg_match_all('/\?(?=[\\\\A-Za-z_])/', TypeScanner::maskLiterals($type, ScanDialect::PhpDoc), $marks, PREG_OFFSET_CAPTURE);

        foreach ($marks[0] as [, $offset]) {
            $type[$offset] = self::NULLABLE_MARK;
        }

        return $type;
    }

    /**
     * The union a conditional's arms read as, each arm folded as conditionalArmParts() folds it, and `array{}` beside a
     * list taken in by the list. Null when no arm is left, or one reads no type, as `mixed`, a template, `static` or
     * `$this` does.
     *
     * @param  list<string>  $arms
     */
    private function conditionalArmsUnion(array $arms): ?string
    {
        $parts = $this->conditionalArmParts($arms);
        $readings = array_map($this->readsWithoutContext(...), $parts);
        $empty = array_search('array{}', $parts, true);

        // json_encode() writes an empty array as `[]`, which a list arm beside it admits.
        if ($empty !== false && array_any($readings, fn (string $reading): bool => str_ends_with($reading, '[]'))) {
            unset($parts[$empty], $readings[$empty]);
        }

        if ($parts === [] || array_any($readings, fn (string $reading): bool => preg_match('/\bunknown\b/', TypeScanner::maskLiterals($reading)) === 1)) {
            return null;
        }

        // Lists follow the other members, then booleans and null, as `string|string[]|null` and `int|false` read.
        $ordered = [[], [], [], []];

        foreach ($parts as $index => $part) {
            $ordered[match (true) {
                $part === 'null' => 3,
                in_array($part, ['bool', 'true', 'false'], true) => 2,
                str_ends_with($readings[$index], '[]') => 1,
                default => 0,
            }][] = $part;
        }

        return implode('|', array_merge(...$ordered));
    }

    /**
     * A conditional's arms split into one list of distinct union members, folded as PHPStan prints them: `?T` is `T`
     * and `null`, `true` beside `false` is `bool`, a string subtype is `string`, which takes in the string literals,
     * and a `never` arm, which returns nothing, is left out.
     *
     * @param  list<string>  $arms
     * @return list<string>
     */
    private function conditionalArmParts(array $arms): array
    {
        $parts = [];

        foreach ($arms as $arm) {
            foreach ($this->splitPhpDocUnionType($this->normalizeDocblockWhitespace($arm)) as $part) {
                array_push($parts, ...(str_starts_with($part, '?') ? [ltrim(substr($part, 1)), 'null'] : [$part]));
            }
        }

        $parts = array_values(array_unique(array_map(fn (string $part): string => match (true) {
            in_array(strtolower($part), ['true', 'false', 'null', 'bool', 'never'], true) => strtolower($part),
            strtolower($part) === 'boolean' => 'bool',
            preg_match('/^array\s*\{\s*\}$/i', $part) === 1 => 'array{}',
            in_array($this->phpDocStringLiteral($part), [null, ''], true)
                && array_all(TypeScanner::split($part, ['&'], ScanDialect::PhpDoc), $this->isPhpDocStringType(...)) => 'string',
            default => $part,
        }, $parts)));

        $bool = in_array('bool', $parts, true) || array_diff(['true', 'false'], $parts) === [];
        $string = in_array('string', $parts, true);
        $parts = array_values(array_filter($parts, fn (string $part): bool => $part !== 'never'
            && ! ($bool && in_array($part, ['true', 'false'], true))
            && ! ($string && $this->phpDocStringLiteral($part) !== null)));

        return $bool && ! in_array('bool', $parts, true) ? [...$parts, 'bool'] : $parts;
    }

    /**
     * What one union member of a PHPDoc type reads as, as docblockReturnTypes() reads it, outside every class: a bare
     * name a class would import or alias reads no type there, as a template's does.
     */
    private function readsWithoutContext(string $phpType): string
    {
        $stack = $this->aliasContextStack;
        $this->aliasContextStack = [];

        try {
            return $this->resolveDocblockTypePart($phpType, [], '')['type'];
        } finally {
            $this->aliasContextStack = $stack;
        }
    }

    /**
     * A container's key as the converter reads it: `int|string`, however spelled, is `array-key`; any other as written.
     */
    private function containerKeyKind(string $key): string
    {
        $arms = array_map(trim(...), explode('|', $key));
        sort($arms);

        return $arms === ['int', 'string'] ? 'array-key' : $key;
    }

    /**
     * A method's reflected return type, native or PHP's tentative one, whose tentative `array` is a list or a record.
     *
     * @return TypeScriptTypeInfo
     */
    private function reflectedReturnTypes(ReflectionMethod $method): array
    {
        $type = DeclaredClasses::reflectedReturnType($method);
        $types = $this->resolveReflectionType($type, $method->getDeclaringClass());
        $arms = $type instanceof ReflectionUnionType ? $type->getTypes() : [$type];

        $array = fn (?ReflectionType $arm): bool => $arm instanceof ReflectionNamedType && $arm->getName() === 'array';

        if ($method->hasReturnType() || ! array_any($arms, $array)) {
            return $types;
        }

        // Nothing says which keys an internal method's array holds, and json_encode() writes string keys as an object.
        $types['type'] = $this->listOrRecordArms($types['type']);

        return $types;
    }

    /**
     * A type with each `unknown[]` arm read as a list or a record, since json_encode() writes an array by its keys.
     */
    private function listOrRecordArms(string $type): string
    {
        return implode(' | ', array_map(
            fn (string $arm): string => $arm === 'unknown[]' ? 'unknown[] | Record<string, unknown>' : $arm,
            TsTypeString::splitTopLevelUnion($type),
        ));
    }
}
