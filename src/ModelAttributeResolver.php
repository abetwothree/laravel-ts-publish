<?php

declare(strict_types=1);

namespace AbeTwoThree\LaravelTsPublish;

use AbeTwoThree\LaravelTsPublish\Ast\Analysis\AnalysisMemo;
use AbeTwoThree\LaravelTsPublish\Ast\Docblocks\DocblockNames;
use AbeTwoThree\LaravelTsPublish\Ast\Docblocks\DocblockTags;
use AbeTwoThree\LaravelTsPublish\Ast\Members\CastCasters;
use AbeTwoThree\LaravelTsPublish\Ast\Parsing\ReturnLiteralReader;
use AbeTwoThree\LaravelTsPublish\Ast\Receivers\DeclaredClasses;
use AbeTwoThree\LaravelTsPublish\Ast\Values\AggregateValueType;
use AbeTwoThree\LaravelTsPublish\Cache\DependencyRecorder;
use AbeTwoThree\LaravelTsPublish\Cache\PublishedModelRegistry;
use AbeTwoThree\LaravelTsPublish\Concerns\ResolvesAccessorType;
use AbeTwoThree\LaravelTsPublish\Dtos\ModelInfo;
use AbeTwoThree\LaravelTsPublish\Facades\LaravelTsPublish;
use AbeTwoThree\LaravelTsPublish\Facades\TsTypeString;
use AbeTwoThree\LaravelTsPublish\Support\AnalysisWarnings;
use AbeTwoThree\LaravelTsPublish\Support\TypeStrings\VisibleGaps;
use Carbon\CarbonImmutable;
use Closure;
use Exception;
use Illuminate\Auth\Authenticatable;
use Illuminate\Contracts\Database\Eloquent\Castable;
use Illuminate\Contracts\Database\Eloquent\CastsAttributes;
use Illuminate\Contracts\Database\Eloquent\SerializesCastableAttributes;
use Illuminate\Contracts\Support\Arrayable;
use Illuminate\Database\Eloquent\Casts\AsCollection;
use Illuminate\Database\Eloquent\Casts\AsEnumCollection;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Concerns\HasUniqueStringIds;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\MorphMany;
use Illuminate\Database\Eloquent\Relations\MorphOne;
use Illuminate\Database\Eloquent\Relations\MorphOneOrMany;
use Illuminate\Database\Eloquent\Relations\MorphPivot;
use Illuminate\Database\Eloquent\Relations\MorphTo;
use Illuminate\Database\Eloquent\Relations\MorphToMany;
use Illuminate\Database\Eloquent\Relations\Pivot;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Str;
use ReflectionClass;
use ReflectionFunction;
use ReflectionMethod;
use ReflectionNamedType;
use ReflectionType;
use SplFileObject;
use Throwable;

/**
 * Resolves model attributes and relations to TypeScript types via the accessor → cast → DB type waterfall.
 *
 * Registered as a singleton so inspected model contexts are cached per FQCN for the whole publish run.
 *
 * @phpstan-import-type TypeScriptTypeInfo from \AbeTwoThree\LaravelTsPublish\LaravelTsPublish
 * @phpstan-import-type AttributeInfo from ModelInfo
 * @phpstan-import-type RelationInfo from ModelInfo
 *
 * @phpstan-type RelationContext = array{instance: Model, relations: Collection<int, RelationInfo>}
 * @phpstan-type RelationTypeInfo = array{type: string, modelFqcn: class-string<Model>|null, morphFqcns: list<class-string>}
 */
class ModelAttributeResolver
{
    use ResolvesAccessorType;

    /**
     * Per-FQCN cache of inspected model context.
     *
     * @var array<class-string, array{
     *     instance: Model,
     *     reflection: ReflectionClass<Model>,
     *     attributes: Collection<int, AttributeInfo>,
     *     relations: Collection<int, RelationInfo>,
     *     relationNullable: RelationNullable,
     * }>
     */
    protected array $contexts = [];

    /**
     * Per-FQCN cache of a model's instance and relations read without its table, for a run that generates no model.
     *
     * @var array<class-string, RelationContext>
     */
    protected array $relationContexts = [];

    /**
     * Per-FQCN Eloquent inspection, read once a run though the morph map and the model publisher each need it.
     *
     * @var array<class-string, ModelInfo<Model>>
     */
    protected array $inspections = [];

    /**
     * Per-FQCN message of the exception a context read caught: the reason a related model is left out.
     *
     * @var array<class-string, string>
     */
    protected array $contextFailures = [];

    /**
     * Reverse morph-target map: parent FQCNs declaring a MorphOne/MorphMany pointing at a child.
     *
     * Keyed twice per relation — `childFqcn|morphName` so two differently-named morphTos on one child
     * don't share a union, and a plain `childFqcn` legacy bucket for when the morph name is unknown.
     *
     * @var array<string, list<class-string>>
     */
    protected array $morphTargetMap = [];

    /**
     * Per-FQCN cache of real database column names, keyed the same way as $contexts.
     *
     * @var array<class-string, list<string>>
     */
    protected array $dbColumnNamesCache = [];

    /**
     * Per model-and-attribute cache of resolveAttributeClass(), since receiver resolution asks once per expression.
     *
     * @var array<string, class-string|null>
     */
    protected array $attributeClassCache = [];

    /**
     * The paths each resolveAttributeClass() answer recorded, replayed on reuse; null when computed unrecorded.
     *
     * @var array<string, list<string>|null>
     */
    protected array $attributeClassPaths = [];

    /** Whether the morph target map being built reads each model's relations without its table. */
    private bool $buildsWithoutTables = false;

    /**
     * Per model-and-attribute cache of getterNativeReturn(), which calls the accessor method.
     *
     * @var array<string, ReflectionType|null>
     */
    private array $getterReturns = [];

    /**
     * Whether a `NULL` column reaches the published type as `null`: a database type, a primitive, an enum cast,
     * `AsCollection` or `AsEnumCollection`. An enum cast passes null through, since getEnumCastableAttributeValue()
     * returns null for null, and both collection casts return null before they map an element, which may hold one.
     *
     * Kept for outside callers; typeHoldsNull() decides the column's null.
     *
     * @deprecated No package code reads it, and it no longer states the rule. Use typeHoldsNull() instead.
     */
    public static function sendsNullAsIs(?string $cast): bool
    {
        if ($cast === null || $cast === '') {
            return true;
        }

        if ($cast === 'attribute' || $cast === 'accessor') {
            return false;
        }

        $class = Str::before($cast, ':');

        return enum_exists($class)
            || is_a($class, AsCollection::class, true)
            || is_a($class, AsEnumCollection::class, true)
            || ! (class_exists($class) || interface_exists($class));
    }

    /**
     * Whether a type holds the column's `null`. A class cast whose every caster declares a native non-null `get()`,
     * and its `serialize()` where it has one, and is not inbound, never sends it, since Laravel calls both for NULL.
     * Otherwise a top-level arm holds it, whatever null its members hold; an untyped getter counts any.
     */
    public static function typeHoldsNull(string $type, ?string $cast): bool
    {
        if ($cast === 'attribute' || $cast === 'accessor') {
            return str_contains($type, 'null');
        }

        return CastCasters::getDeclaresNonNull((string) $cast) || TsTypeString::hasNullArm($type);
    }

    /**
     * A column's type with a `null` arm when the column is nullable and the type does not hold its null yet, as
     * typeHoldsNull() decides.
     *
     * @internal
     */
    public static function withColumnNull(string $type, ?bool $nullable, ?string $cast): string
    {
        return $nullable && ! self::typeHoldsNull($type, $cast) ? TsTypeString::orNull($type) : $type;
    }

    /**
     * Forget every cached model read, so the next run inspects the models and their tables afresh.
     */
    public function reset(): void
    {
        $this->contexts = [];
        $this->inspections = [];
        $this->relationContexts = [];
        $this->contextFailures = [];
        $this->morphTargetMap = [];
        $this->dbColumnNamesCache = [];
        $this->attributeClassCache = [];
        $this->attributeClassPaths = [];
        $this->getterReturns = [];
    }

    /**
     * A model's Eloquent inspection: its columns, relations and the classes it names, read once a run.
     *
     * @internal
     *
     * @param  class-string  $modelFqcn
     * @return ModelInfo<Model>
     */
    public function inspect(string $modelFqcn): ModelInfo
    {
        // G2: a hit raises no warning again, so one a read unit's fallback rolls back must stand (durable()).
        return $this->inspections[$modelFqcn] ??= AnalysisWarnings::durable(
            static fn (): ModelInfo => resolve(ModelInspector::class)->inspect($modelFqcn),
        );
    }

    /**
     * Resolve a model attribute's TypeScript type through the accessor → cast → DB type waterfall.
     *
     * @param  class-string  $modelFqcn
     * @param  bool  $carriesImports  false when the reader carries no import, so a getter body is analyzed without them
     * @param  bool  $casesAsLiterals  true when the reader types a plain enum case as its literal, as the body fallback
     *                                 does, so a getter body is analyzed that way too
     * @return TypeScriptTypeInfo
     */
    public function resolveAttribute(
        string $modelFqcn,
        string $attributeName,
        bool $carriesImports = true,
        bool $casesAsLiterals = false,
    ): array {
        $empty = LaravelTsPublish::emptyTypeScriptInfo();
        $ctx = $this->resolveContext($modelFqcn);

        if ($ctx === null) {
            return $empty;
        }

        $attr = $ctx['attributes']->firstWhere('name', $attributeName);

        if ($attr === null) {
            return $this->resolveAttributeFallbacks($modelFqcn, $ctx, $attributeName, $carriesImports, $casesAsLiterals);
        }

        $cast = $attr['cast'];

        if (($cast === 'attribute' || $cast === 'accessor')) {
            try {
                $accessorInfo = $this->accessorType($ctx, $attributeName, $carriesImports, $casesAsLiterals);

                if ($accessorInfo['type'] !== 'unknown') {
                    $accessorInfo = $this->refineAccessorType($ctx, $attributeName, $accessorInfo, $carriesImports);

                    return $this->withAccessorNull($ctx, $attributeName, $accessorInfo, $attr['nullable']);
                }
            } catch (Throwable) { // @codeCoverageIgnore
                // Fall through to cast/DB type
            }
        }

        if ($cast !== null && $cast !== '' && $cast !== 'attribute' && $cast !== 'accessor') {
            $tsInfo = LaravelTsPublish::columnCastToTsType($cast, $attr['nullable']);

            return $this->castAttributeType($ctx['reflection'], $attr, $tsInfo);
        }

        if ($attr['type'] === null || $attr['type'] === '') {
            return $empty;
        }

        $tsInfo = $this->columnTsType($modelFqcn, $attr['type']);

        if ($tsInfo['type'] === 'unknown') {
            return $empty; // @codeCoverageIgnore
        }

        $tsInfo = $this->refineWithPropertyDocblock($ctx['reflection'], $attributeName, $tsInfo);

        return $this->appendNullable($tsInfo, $attr['nullable'], null);
    }

    /**
     * Resolve the type a read of a model attribute off the model sends: resolveAttribute()'s, except that a cast with
     * a serialize() method publishes the value its get() returns, which json_encode() writes, where Model::toArray()
     * writes serialize()'s.
     *
     * @param  class-string  $modelFqcn
     * @return TypeScriptTypeInfo
     */
    public function resolveAttributeValue(
        string $modelFqcn,
        string $attributeName,
        bool $carriesImports = true,
        bool $casesAsLiterals = false,
    ): array {
        $ctx = $this->resolveContext($modelFqcn);
        $attr = $ctx === null ? null : $ctx['attributes']->firstWhere('name', $attributeName);
        $casters = $attr === null ? null : CastCasters::casters((string) $attr['cast']);

        if ($ctx === null || $attr === null || ! array_any($casters ?? [], self::serializes(...))) {
            return $this->resolveAttribute($modelFqcn, $attributeName, $carriesImports, $casesAsLiterals);
        }

        $tsInfo = LaravelTsPublish::castValueToTsType((string) $attr['cast']);

        // A get() that says nothing leaves the reading as it was: an interface caster's serialize() type, read with no
        // column, so a NOT NULL one keeps get()'s null here.
        if (TsTypeString::isUnknownOnly($tsInfo['type'])
            && array_all($casters ?? [], static fn (string $caster): bool => is_a($caster, SerializesCastableAttributes::class, true))
        ) {
            $tsInfo = LaravelTsPublish::castToTsType((string) $attr['cast']);
        }

        return $this->castAttributeType($ctx['reflection'], $attr, $tsInfo);
    }

    /**
     * Refine a vague resolved type using class-level @property/@property-read docblock tags
     * (Larastan/ide-helper convention).
     *
     * Searches the class/parent chain (child wins), then each class's traits, recursively.
     *
     * @param  ReflectionClass<Model>  $reflection
     * @param  TypeScriptTypeInfo  $tsInfo
     * @return TypeScriptTypeInfo
     */
    public function refineWithPropertyDocblock(ReflectionClass $reflection, string $attributeName, array $tsInfo): array
    {
        if (! TsTypeString::isVagueTsType($tsInfo['type'])) {
            return $tsInfo;
        }

        foreach ($this->propertyDocblockClasses($reflection) as $class) {
            $refined = $this->refineFromClassDocblock($class, $attributeName, $tsInfo);

            if ($refined !== null) {
                return $refined;
            }
        }

        return $tsInfo;
    }

    /**
     * Whether a non-column attribute is a write-only mutator that ModelTransformer::transformMutators()
     * itself omits: no getter closure and no docblock Get generic to type it from.
     *
     * @param  class-string  $modelFqcn
     */
    public function isOmittedMutator(string $modelFqcn, string $attributeName): bool
    {
        $ctx = $this->resolveContext($modelFqcn);

        if ($ctx === null) {
            return false;
        }

        $accessorInfo = $this->accessorType($ctx, $attributeName);
        $resolved = $this->refineWithPropertyDocblock($ctx['reflection'], $attributeName, $accessorInfo);

        return $resolved['omit'] ?? false;
    }

    /**
     * The PHP class an attribute's value is an instance of: its enum, date or class cast, or its accessor's return.
     *
     * Only an attribute the model inspector lists answers; a name typed by an `@property` tag alone has no class.
     *
     * @param  class-string  $modelFqcn
     * @return class-string|null
     */
    public function resolveAttributeClass(string $modelFqcn, string $attributeName): ?string
    {
        $key = $modelFqcn.'::'.$attributeName;

        // A reuse replays the cast and model files the answer read, so a later class's cache entry still names them.
        if (! array_key_exists($key, $this->attributeClassCache)
            || (($this->attributeClassPaths[$key] ?? null) === null && DependencyRecorder::isRecording())) {
            $mark = DependencyRecorder::mark();
            $this->attributeClassCache[$key] = $this->findAttributeClass($modelFqcn, $attributeName);
            $this->attributeClassPaths[$key] = DependencyRecorder::isRecording()
                ? DependencyRecorder::since($mark)
                : null;

            return $this->attributeClassCache[$key];
        }

        foreach ($this->attributeClassPaths[$key] ?? [] as $path) {
            DependencyRecorder::record($path);
        }

        return $this->attributeClassCache[$key];
    }

    /**
     * Whether Model::toArray() writes the attribute's value as that Arrayable's toArray() array, not as the object.
     *
     * @param  class-string  $modelFqcn
     */
    public function serializesAsArray(string $modelFqcn, string $attributeName): bool
    {
        $class = $this->resolveAttributeClass($modelFqcn, $attributeName);

        return $class !== null && is_a($class, Arrayable::class, true);
    }

    /**
     * Determine whether a resolved model cast holds a Carbon date, including immutable_* variants and the `:format`
     * suffix on custom_datetime casts. A `timestamp` cast holds the Unix integer, so it is no date cast.
     */
    public function isDateFamilyCast(string $cast): bool
    {
        return in_array(explode(':', $cast)[0], [
            'date', 'datetime', 'custom_datetime',
            'immutable_date', 'immutable_datetime', 'immutable_custom_datetime',
        ], true);
    }

    /**
     * Resolve a relation name to its TypeScript type and related model FQCN.
     *
     * `morphFqcns` carries every parent a MorphTo may resolve to, because `modelFqcn` can only name one
     * and every token in the emitted union still needs an import.
     *
     * @param  class-string  $modelFqcn
     * @return RelationTypeInfo
     */
    public function resolveRelation(string $modelFqcn, string $relationName): array
    {
        $ctx = $this->resolveContext($modelFqcn);

        if ($ctx === null) {
            return ['type' => 'unknown', 'modelFqcn' => null, 'morphFqcns' => []];
        }

        $relation = $ctx['relations']->firstWhere('name', $relationName);

        if ($relation === null) {
            return ['type' => 'unknown', 'modelFqcn' => null, 'morphFqcns' => []];
        }

        if (self::isMorphToRelation($relation)) {
            $targets = $this->resolveMorphToTargets($modelFqcn, $relationName);

            return $this->buildMorphUnionInfo($targets, $relation, $ctx);
        }

        // A model this run does not publish has no file to import, so the relation names nothing.
        if (! PublishedModelRegistry::isPublished($relation['related'])) {
            return ['type' => 'unknown', 'modelFqcn' => null, 'morphFqcns' => []];
        }

        DependencyRecorder::recordClass($relation['related']);

        $relatedModel = class_basename($relation['related']);

        if (self::isToManyRelation($relation)) {
            return ['type' => $relatedModel.'[]', 'modelFqcn' => $relation['related'], 'morphFqcns' => []];
        }

        $type = $relatedModel;

        if ($this->typesRelationNullable($relation, $ctx['relationNullable'])) {
            $type .= ' | null';
        }

        return ['type' => $type, 'modelFqcn' => $relation['related'], 'morphFqcns' => []];
    }

    /**
     * Whether a relation can be loaded as null, by the rule its type takes `| null` with; null when the model declares
     * no such relation or its context cannot be read.
     *
     * @param  class-string  $modelFqcn
     */
    public function relationLoadsNull(string $modelFqcn, string $relationName): ?bool
    {
        // With `nullable_relations` off no relation publishes `| null`, declared or not.
        if (! Config::boolean('ts-publish.models.nullable_relations')) {
            return false;
        }

        $ctx = $this->resolveContext($modelFqcn);
        $relation = $ctx === null ? null : $ctx['relations']->firstWhere('name', $relationName);

        if ($ctx === null || $relation === null) {
            return null;
        }

        // A loaded to-many relation is a collection, never null, whatever its strategy says.
        if (self::isToManyRelation($relation)) {
            return false;
        }

        return $this->typesRelationNullable($relation, $ctx['relationNullable']);
    }

    /**
     * Resolve the return type of a method (instance or static) on a model.
     *
     * @param  class-string  $modelFqcn
     * @return TypeScriptTypeInfo
     */
    public function resolveMethodReturnType(string $modelFqcn, string $methodName): array
    {
        try {
            /** @var ReflectionClass<Model> $reflection */
            $reflection = new ReflectionClass($modelFqcn);

            return LaravelTsPublish::methodOrDocblockReturnTypes($reflection, $methodName);
        } catch (Throwable) {
            return LaravelTsPublish::emptyTypeScriptInfo();
        }
    }

    /**
     * The single Eloquent Model FQCN an accessor's getter returns, or null when it is not exactly one.
     *
     * @param  class-string  $modelFqcn
     * @return class-string<Model>|null
     */
    public function resolveAccessorModelFqcn(string $modelFqcn, string $attributeName): ?string
    {
        $fqcns = $this->resolveAccessorModelFqcns($modelFqcn, $attributeName);

        return count($fqcns) === 1 ? $fqcns[0] : null;
    }

    /**
     * Return every Eloquent Model FQCN that an accessor's getter may return.
     *
     * @param  class-string  $modelFqcn
     * @return list<class-string<Model>>
     */
    public function resolveAccessorModelFqcns(string $modelFqcn, string $attributeName): array
    {
        $ctx = $this->resolveContext($modelFqcn);

        if ($ctx === null) {
            return [];
        }

        $attr = $ctx['attributes']->firstWhere('name', $attributeName);

        if ($attr === null || ($attr['cast'] !== 'attribute' && $attr['cast'] !== 'accessor')) {
            return []; // @codeCoverageIgnore
        }

        try {
            $accessorInfo = $this->accessorType($ctx, $attributeName);

            /** @var list<class-string<Model>> $fqcns */
            $fqcns = array_values(array_filter(
                $accessorInfo['classFqcns'],
                fn (string $fqcn) => is_a($fqcn, Model::class, true),
            ));

            // These models get inlined into a resource by ->only()/->except(), so their files are real
            // cache dependencies.
            foreach ($fqcns as $fqcn) {
                DependencyRecorder::recordClass($fqcn);
            }

            return $fqcns;
        } catch (Throwable) { // @codeCoverageIgnore
            return []; // @codeCoverageIgnore
        }
    }

    /**
     * @param  class-string  $modelFqcn
     * @return Collection<int, AttributeInfo>|null
     */
    public function getAttributes(string $modelFqcn): ?Collection
    {
        return $this->resolveContext($modelFqcn)['attributes'] ?? null;
    }

    /**
     * @param  class-string  $modelFqcn
     * @return Collection<int, RelationInfo>|null
     */
    public function getRelations(string $modelFqcn): ?Collection
    {
        return $this->resolveContext($modelFqcn)['relations'] ?? null;
    }

    /**
     * Names of the model's real database columns, read straight from the schema.
     *
     * Mirrors ModelTransformer::transformColumns()'s $dbColumns exactly (same schema listing call).
     * Raw listing — includes $hidden columns; callers want publishedColumnNames() for the emitted interface.
     *
     * @param  class-string  $modelFqcn
     * @return list<string>
     */
    public function databaseColumnNames(string $modelFqcn): array
    {
        if (isset($this->dbColumnNamesCache[$modelFqcn])) {
            return $this->dbColumnNamesCache[$modelFqcn];
        }

        $ctx = $this->resolveContext($modelFqcn);

        if ($ctx === null) {
            return [];
        }

        /** @var list<string> $columns */
        $columns = $ctx['instance']->getConnection()->getSchemaBuilder()->getColumnListing($ctx['instance']->getTable());

        return $this->dbColumnNamesCache[$modelFqcn] = $columns;
    }

    /**
     * Names of the database columns that actually reach the emitted model interface.
     *
     * Callers naming keys against that interface need this, not the raw schema listing:
     * `Pick<Model, K>` constrains K to keyof Model, so a stale key will not compile.
     *
     * @param  class-string  $modelFqcn
     * @return list<string>
     */
    public function publishedColumnNames(string $modelFqcn): array
    {
        $columns = $this->databaseColumnNames($modelFqcn);
        $attributes = $this->getAttributes($modelFqcn);

        if ($attributes === null) {
            return $columns; // @codeCoverageIgnore
        }

        $excludeHidden = $this->excludeHiddenAttributes();

        $published = $attributes
            ->reject(fn (array $attr): bool => $excludeHidden && $attr['hidden'])
            ->pluck('name')
            ->all();

        return array_values(array_filter(
            $columns,
            fn (string $column): bool => in_array($column, $published, true),
        ));
    }

    /**
     * Names of the attributes a model instance writes when it serializes: its published columns, then its appended
     * attributes (`$appends` or `#[Appends]`). toArray() keeps only the names `$visible` lists, when it lists any, and
     * drops those `$hidden` lists, for columns and appends alike, whatever `exclude_hidden` says.
     *
     * @param  class-string  $modelFqcn
     * @return list<string>
     */
    public function serializedAttributeNames(string $modelFqcn): array
    {
        $instance = $this->getInstance($modelFqcn);

        if ($instance === null) {
            return []; // @codeCoverageIgnore
        }

        /** @var list<string> $appends */
        $appends = $instance->getAppends();

        return array_values(array_unique(array_filter(
            [...$this->publishedColumnNames($modelFqcn), ...$appends],
            fn (string $name): bool => self::isArrayable($instance, $name),
        )));
    }

    /**
     * Names of the attributes whole-model delegation publishes: serializedAttributeNames() while `exclude_hidden` is
     * on, else every published column, then the appended attributes, each name once.
     *
     * @param  class-string  $modelFqcn
     * @return list<string>
     */
    public function delegatedAttributeNames(string $modelFqcn): array
    {
        if ($this->excludeHiddenAttributes()) {
            return $this->serializedAttributeNames($modelFqcn);
        }

        /** @var list<string> $appends */
        $appends = $this->getInstance($modelFqcn)?->getAppends() ?? [];

        return array_values(array_unique([...$this->publishedColumnNames($modelFqcn), ...$appends]));
    }

    /**
     * The key toArray() writes each relation under once loaded, keyed by relation name: snake-cased while the model's
     * `$snakeAttributes` is on. While `exclude_hidden` is on, a relation `$visible` leaves out or `$hidden` lists by
     * its method name is skipped, as relationsToArray() skips it.
     *
     * @param  class-string  $modelFqcn
     * @return array<string, string>
     */
    public function delegatedRelationKeys(string $modelFqcn): array
    {
        $instance = $this->getInstance($modelFqcn);
        $relations = $this->getRelations($modelFqcn);

        if ($instance === null || $relations === null) {
            return []; // @codeCoverageIgnore
        }

        $excludeHidden = $this->excludeHiddenAttributes();
        $keys = [];

        foreach ($relations as $relation) {
            $name = $relation['name'];

            if (! $excludeHidden || self::isArrayable($instance, $name)) {
                $keys[$name] = self::relationKey($instance, $name);
            }
        }

        return $keys;
    }

    /**
     * The key toArray() writes a loaded relation under, or null where it writes none.
     *
     * The key follows delegatedRelationKeys()'s rule; `$visible` and `$hidden` decide whether it is written, whatever
     * `exclude_hidden` publishes.
     */
    public function sentRelationKey(Model $instance, string $relationName): ?string
    {
        return $this->writesName($instance, $relationName) ? self::relationKey($instance, $relationName) : null;
    }

    /**
     * Whether toArray() writes an attribute or relation of this name past `$visible` and `$hidden`.
     */
    public function writesName(Model $instance, string $name): bool
    {
        return self::isArrayable($instance, $name);
    }

    /**
     * Whether Eloquent $hidden attributes are excluded from published output.
     *
     * Deliberately uncached: every site that filters $hidden must observe the same value.
     */
    public function excludeHiddenAttributes(): bool
    {
        return Config::boolean('ts-publish.models.exclude_hidden', false);
    }

    /**
     * @param  class-string  $modelFqcn
     */
    public function getRelationNullable(string $modelFqcn): ?RelationNullable
    {
        return $this->resolveContext($modelFqcn)['relationNullable'] ?? null;
    }

    /**
     * @param  class-string  $modelFqcn
     */
    public function getInstance(string $modelFqcn): ?Model
    {
        return $this->resolveContext($modelFqcn)['instance'] ?? null;
    }

    /**
     * The TypeScript spelling of a model's primary key type, read from its instance, else from what its class declares
     * (an abstract model, or one that cannot be built) with an abstract one's published subclasses; null when none of
     * these answers.
     *
     * @param  class-string  $modelFqcn
     */
    public function keyTsType(string $modelFqcn): ?string
    {
        // A model whose table cannot be read is still built without it, so its constructor and initializers count.
        $instance = $this->getInstance($modelFqcn) ?? $this->resolveRelationContext($modelFqcn)['instance'] ?? null;

        if ($instance !== null) {
            return self::keyTsTypeOf($instance->getKeyName(), $instance->getKeyType());
        }

        $declared = $this->declaredKeyTsType($modelFqcn);

        return $declared === null ? null : $this->subclassKeyTsType($modelFqcn, $declared);
    }

    /**
     * The TypeScript type of what Authenticatable::getAuthIdentifier() returns: the key's, or that of the column a
     * literal getAuthIdentifierName() override names; null where code computes the identifier or its column.
     *
     * @param  class-string  $modelFqcn
     */
    public function authIdentifierTsType(string $modelFqcn): ?string
    {
        $runsFramework = fn (string $method): bool => trait_exists(Authenticatable::class)
            && self::runsFrameworkMethod(new ReflectionMethod($modelFqcn, $method), Authenticatable::class);

        if (method_exists($modelFqcn, 'getAuthIdentifier') && ! $runsFramework('getAuthIdentifier')) {
            return null;
        }

        if (! method_exists($modelFqcn, 'getAuthIdentifierName') || $runsFramework('getAuthIdentifierName')) {
            return $this->keyTsType($modelFqcn);
        }

        $column = resolve(ReturnLiteralReader::class)->stringLiteral($modelFqcn, 'getAuthIdentifierName');

        if ($column === null) {
            return null;
        }

        $type = $this->resolveAttribute($modelFqcn, $column)['type'];

        // Its callers carry no import, so a column typed by an enum or a class declines.
        return array_diff(TsTypeString::splitTopLevelUnion(VisibleGaps::aside($type)[0]), ['string', 'number', 'boolean', 'null']) === []
            ? $type
            : null;
    }

    /**
     * The driver of the connection a model queries through, such as `mysql`, read from its config once the run has the
     * model's context, which a cold call builds by inspecting its schema; null when the model cannot be instantiated or
     * its connection is not configured.
     *
     * @param  class-string  $modelFqcn
     */
    public function connectionDriver(string $modelFqcn): ?string
    {
        try {
            return $this->getInstance($modelFqcn)?->getConnection()->getDriverName();
        } catch (Throwable) { // @codeCoverageIgnore
            return null; // @codeCoverageIgnore
        }
    }

    /**
     * @param  class-string  $modelFqcn
     * @return ReflectionClass<Model>|null
     */
    public function getReflection(string $modelFqcn): ?ReflectionClass
    {
        return $this->resolveContext($modelFqcn)['reflection'] ?? null;
    }

    /**
     * The given models, then every model their relations reach, transitively, that the filter accepts, sorted by name.
     * With `$withoutTables`, relations are read by reflection alone, so no model's table is read. A reached model whose
     * context that read cannot resolve stays out, with a warning.
     *
     * @param  list<class-string>  $modelFqcns
     * @param  Closure(class-string): bool  $accepts
     * @return list<class-string>
     */
    public function withRelatedModels(array $modelFqcns, Closure $accepts, bool $withoutTables = false): array
    {
        $seen = array_fill_keys($modelFqcns, true);
        $pending = $modelFqcns;
        $related = [];

        while ($pending !== []) {
            $model = array_shift($pending);

            foreach ($this->contextFor($model, $withoutTables)['relations'] ?? [] as $relation) {
                // A morphTo names its own model as the related one; only a docblock generic names models to add,
                // because the reverse map's parents are in the set already.
                $targets = str_ends_with($relation['type'], 'MorphTo')
                    ? $this->morphToDocblockTargets($model, $relation['name'])
                    : [$relation['related']];

                foreach ($targets as $target) {
                    if (isset($seen[$target])) {
                        continue;
                    }

                    $seen[$target] = true;

                    if (! $accepts($target)) {
                        continue;
                    }

                    // Generating a model its reader cannot inspect would stop the run, so it stays out and says why.
                    if ($this->contextFor($target, $withoutTables) === null) {
                        AnalysisWarnings::add($target, sprintf(
                            'Is reached through a relation, but inspecting it threw [%s], so it is not published and no generated file names it.',
                            $this->contextFailures[$target] ?? '',
                        ));

                        continue;
                    }

                    $related[] = $target;
                    $pending[] = $target;
                }
            }
        }

        sort($related);

        return [...$modelFqcns, ...$related];
    }

    /**
     * Scan every model's MorphOne/MorphMany relations to build the child → parents morph target map.
     *
     * @param  list<class-string>  $modelFqcns  All model FQCNs that will be processed.
     */
    public function buildMorphTargetMap(array $modelFqcns): void
    {
        $this->buildMorphTargetMapFrom($modelFqcns, $this->buildsWithoutTables);
    }

    /**
     * Build the same map with relations read by reflection alone, so no model's table is read.
     *
     * Goes through buildMorphTargetMap(), so a project's override of it runs in a run that reads no table too.
     *
     * @param  list<class-string>  $modelFqcns  All model FQCNs that will be processed.
     */
    public function buildMorphTargetMapWithoutTables(array $modelFqcns): void
    {
        $this->buildsWithoutTables = true;

        try {
            $this->buildMorphTargetMap($modelFqcns);
        } finally {
            $this->buildsWithoutTables = false;
        }
    }

    /**
     * The parent model FQCNs that morphTo the given child under the given morph name: that name's bucket, else the
     * legacy childFqcn-only one, plus any parent targeting a subclass of the child under that name, since those rows
     * still satisfy the base child's morphTo.
     *
     * @param  class-string  $childModelFqcn
     * @return list<class-string>
     */
    public function getMorphToTargets(string $childModelFqcn, string $morphName): array
    {
        $targets = $this->morphTargetMap[$childModelFqcn.'|'.$morphName]
            ?? $this->morphTargetMap[$childModelFqcn]
            ?? [];

        foreach ($this->morphTargetMap as $key => $parents) {
            if (! str_contains($key, '|')) {
                continue;
            }

            [$mappedChild, $mappedName] = explode('|', $key, 2);

            if ($mappedName === $morphName && $mappedChild !== $childModelFqcn && is_subclass_of($mappedChild, $childModelFqcn)) {
                $targets = [...$targets, ...$parents];
            }
        }

        $targets = array_values(array_unique($targets));
        sort($targets);

        return $targets;
    }

    /**
     * Resolve a MorphTo relation's target model FQCNs — a docblock generic first, then the reverse-relation map.
     *
     * Single source of truth for MorphTo targets: both resolveRelation() and ModelTransformer's pipeline call this.
     *
     * @param  class-string  $modelFqcn
     * @return list<class-string>
     */
    public function resolveMorphToTargets(string $modelFqcn, string $relationName): array
    {
        $docblockTargets = $this->morphToDocblockTargets($modelFqcn, $relationName);

        if ($docblockTargets !== []) {
            return array_values(array_filter($docblockTargets, PublishedModelRegistry::isPublished(...)));
        }

        $ctx = $this->resolveContext($modelFqcn);

        if ($ctx === null) {
            return [];
        }

        $morphName = $this->relationMorphName($ctx['instance'], $relationName) ?? '';

        return array_values(array_filter(
            $this->getMorphToTargets($modelFqcn, $morphName),
            PublishedModelRegistry::isPublished(...),
        ));
    }

    /**
     * The class a MorphTo generic is bounded by, for member reflection only — never emitted or imported.
     *
     * Unlike morphToDocblockTargets(), a bare `Model` or an abstract class still answers, because reflecting
     * a member on the bound is sound even when no concrete target is known.
     *
     * @param  class-string  $modelFqcn
     * @return class-string<Model>
     */
    public function resolveMorphToBound(string $modelFqcn, string $relationName): string
    {
        $members = $this->morphToGenericMembers($modelFqcn, $relationName) ?? [];

        if (count($members) === 1 && class_exists($members[0]) && is_a($members[0], Model::class, true)) {
            return $members[0];
        }

        return Model::class;
    }

    /**
     * An uncast column's type, narrowed to what the connection's driver returns: pdo_mysql and pdo_pgsql return a
     * DECIMAL or NUMERIC column as a string, and pdo_sqlite as a number. A user's `custom_ts_mappings` entry for the
     * column type wins over the driver, as it does over the built-in map.
     *
     * @param  class-string  $modelFqcn
     * @return TypeScriptTypeInfo
     */
    protected function columnTsType(string $modelFqcn, string $columnType): array
    {
        $tsInfo = LaravelTsPublish::toTsType($columnType);
        $driver = $tsInfo['type'] === 'number' && ! (new TypeScriptMap)->isCustomMapped($columnType)
            ? $this->connectionDriver($modelFqcn)
            : null;

        return $driver !== null && AggregateValueType::column($columnType, $driver) === 'string'
            ? [...$tsInfo, 'type' => 'string']
            : $tsInfo;
    }

    /**
     * Resolve names that are not literal attributes: camelCase aliases, and withCount()/withExists() virtuals.
     *
     * The snake_case fallback is tried first because a same-named accessor is a declared type, while the
     * suffix fallbacks are a fixed number/boolean guess.
     *
     * @param  class-string  $modelFqcn
     * @param  array{
     *     attributes: Collection<int, AttributeInfo>,
     *     relations: Collection<int, RelationInfo>,
     *     reflection: ReflectionClass<Model>,
     *     ...
     * }  $ctx
     * @return TypeScriptTypeInfo
     */
    protected function resolveAttributeFallbacks(
        string $modelFqcn,
        array $ctx,
        string $attributeName,
        bool $carriesImports,
        bool $casesAsLiterals = false,
    ): array {
        $empty = LaravelTsPublish::emptyTypeScriptInfo();

        // Guarded on the snake form being a literal attribute, so the recursive call always lands on
        // resolveAttribute()'s exact-match branch and can never re-enter this method.
        $snake = Str::snake($attributeName);
        $snakeAttr = $snake === $attributeName ? null : $ctx['attributes']->firstWhere('name', $snake);

        // Only accessors: Eloquent camel-cases the key when looking for a mutator method, but never when
        // reading $attributes, so $order->placedAt on a plain placed_at column is null at runtime.
        if ($snakeAttr !== null && ($snakeAttr['cast'] === 'attribute' || $snakeAttr['cast'] === 'accessor')) {
            return $this->resolveAttribute($modelFqcn, $snake, $carriesImports, $casesAsLiterals);
        }

        // Requires a matching relation, so a real column ending in "_count" is never guessed at here.
        foreach (['_count' => 'number', '_exists' => 'boolean'] as $suffix => $tsType) {
            if (! str_ends_with($attributeName, $suffix)) {
                continue;
            }

            $base = Str::camel(substr($attributeName, 0, -strlen($suffix)));

            if ($ctx['relations']->firstWhere('name', $base) !== null) {
                return [...$empty, 'type' => $tsType];
            }
        }

        // A relation name (or its camel alias) is excluded so an ide-helper @property-read tag that
        // merely documents a relation is never mistaken for a query-selected virtual attribute.
        $isRelation = $ctx['relations']->contains(
            fn (array $relation): bool => $relation['name'] === $attributeName || $relation['name'] === Str::camel($attributeName),
        );

        if (! $isRelation) {
            foreach ($this->propertyDocblockClasses($ctx['reflection']) as $class) {
                $refined = $this->refineFromClassDocblock($class, $attributeName, $empty);

                if ($refined !== null) {
                    return $refined;
                }
            }
        }

        return $empty;
    }

    /**
     * Refine an accessor's vague type from an `@property` tag. Without imports a vague spelling can stand for a
     * precise published type (`unknown[]` for `Comment[]`) that no tag refines, so a tag naming a class leaves it
     * alone; a token-free tag refines it as it refines any vague type.
     *
     * @param  array{instance: Model, reflection: ReflectionClass<Model>, ...}  $ctx
     * @param  TypeScriptTypeInfo  $accessorInfo
     * @return TypeScriptTypeInfo
     */
    protected function refineAccessorType(array $ctx, string $attributeName, array $accessorInfo, bool $carriesImports): array
    {
        $refined = $this->refineWithPropertyDocblock($ctx['reflection'], $attributeName, $accessorInfo);

        if ($carriesImports || $refined === $accessorInfo || ! TsTypeString::shapeValueHasUnimportableToken($refined['type'])) {
            return $refined;
        }

        $published = $this->accessorType($ctx, $attributeName);

        return $this->isVagueTsType($published['type']) ? $refined : $accessorInfo;
    }

    /**
     * Classes to search for an @property tag, in priority order: the class/parent chain first
     * (child wins), then every trait used anywhere in that chain, recursively.
     *
     * @param  ReflectionClass<Model>  $reflection
     * @return list<ReflectionClass<object>>
     */
    protected function propertyDocblockClasses(ReflectionClass $reflection): array
    {
        /** @var list<ReflectionClass<object>> $chain */
        $chain = [];

        for ($class = $reflection; $class !== false; $class = $class->getParentClass()) {
            $chain[] = $class;
        }

        $traits = [];

        foreach ($chain as $class) {
            $traits = [...$traits, ...$this->collectTraitsRecursively($class)];
        }

        return [...$chain, ...$traits];
    }

    /**
     * Every trait used by a class, and every trait those traits themselves use.
     *
     * @param  ReflectionClass<object>  $class
     * @return list<ReflectionClass<object>>
     */
    protected function collectTraitsRecursively(ReflectionClass $class): array
    {
        $traits = [];

        foreach ($class->getTraits() as $trait) {
            $traits[] = $trait;
            $traits = [...$traits, ...$this->collectTraitsRecursively($trait)];
        }

        return $traits;
    }

    /**
     * Attempt a refinement from a single class's own `@phpstan-property`, `@psalm-property`, `@property` or
     * `@property-read` docblock tag; null if none.
     *
     * Also matches a `$`-less `@property Type name` form some vendor traits use, but only when undescribed —
     * otherwise a trailing description's last word could be mistaken for the property name, yielding a wrong type.
     *
     * @param  ReflectionClass<object>  $class
     * @param  TypeScriptTypeInfo  $current
     * @return TypeScriptTypeInfo|null
     */
    protected function refineFromClassDocblock(ReflectionClass $class, string $attributeName, array $current): ?array
    {
        $doc = $class->getDocComment();

        // A tag needs the name verbatim, and most attributes a run asks about go unnamed in the docblock.
        if ($doc === false || ! str_contains($doc, $attributeName)) {
            return null;
        }

        $declared = DocblockTags::named($doc, 'property')[$attributeName] ?? null;

        if ($declared === null) {
            return null;
        }

        $useMap = LaravelTsPublish::parseFileUseStatements($class);
        $namespace = $class->getNamespaceName();

        $infos = [];

        foreach (LaravelTsPublish::splitPhpDocUnionType($declared) as $part) {
            $infos[] = LaravelTsPublish::resolveDocblockTypePartOrAlias($part, $useMap, $namespace, $class);
        }

        $resolved = count($infos) === 1 ? $infos[0] : LaravelTsPublish::mergeTypeScriptInfos($infos);

        return $this->isStrictlyMoreStructured($resolved['type'], $current['type']) ? $resolved : null;
    }

    /**
     * Whether a docblock-derived refinement is more structured than the type it would replace.
     *
     * A refinement still naming 'unknown' is accepted only when the replaced type is entirely vague
     * and the refinement isn't equally vague — e.g. `Record<string, unknown>` beats `unknown[]`, but neither wins.
     */
    protected function isStrictlyMoreStructured(string $candidate, string $current): bool
    {
        if (! TsTypeString::isVagueTsType($candidate)) {
            return true;
        }

        return $this->isEntirelyVagueTsType($current) && ! $this->isEntirelyVagueTsType($candidate);
    }

    /**
     * Whether a type carries no structure at all, as opposed to merely containing 'unknown'
     * somewhere within an otherwise structured shape (e.g. `Record<string, unknown>`).
     */
    protected function isEntirelyVagueTsType(string $type): bool
    {
        // A lone `null` is exact, though withoutNullArm() leaves `unknown` for it.
        $type = VisibleGaps::aside($type)[0];

        return $type !== 'null'
            && in_array(TsTypeString::withoutNullArm($type), ['unknown', 'unknown[]', 'object', 'unknown[] | Record<string, unknown>'], true);
    }

    /**
     * Resolve an attribute's value class uncached, asking Castable before CastsAttributes as resolveCasterClass() does.
     *
     * @param  class-string  $modelFqcn
     * @return class-string|null
     */
    protected function findAttributeClass(string $modelFqcn, string $attributeName): ?string
    {
        $ctx = $this->resolveContext($modelFqcn);
        $attr = $ctx === null ? null : $ctx['attributes']->firstWhere('name', $attributeName);

        if ($ctx === null || $attr === null) {
            return null;
        }

        $cast = (string) $attr['cast'];

        if ($cast === 'attribute' || $cast === 'accessor') {
            return $this->accessorReturnClass($ctx['reflection'], $ctx['instance'], $attributeName);
        }

        if ($this->isDateFamilyCast($cast)) {
            return str_starts_with($cast, 'immutable_') ? CarbonImmutable::class : Carbon::class;
        }

        $head = Str::before($cast, ':');

        if (is_a($head, Castable::class, true)) {
            return $this->castableValueClass($head);
        }

        if (is_a($head, CastsAttributes::class, true)) {
            return $this->methodReturnClass($head, 'get');
        }

        return enum_exists($head) ? $head : null;
    }

    /**
     * The class an accessor's getter returns: its closure's native type, its `Attribute<Get, Set>` docblock's Get,
     * or an old-style `getXAttribute()`'s native type.
     *
     * @param  ReflectionClass<Model>  $reflection
     * @return class-string|null
     */
    protected function accessorReturnClass(ReflectionClass $reflection, Model $instance, string $attributeName): ?string
    {
        ['newStyle' => $newStyle, 'oldStyle' => $oldStyle] = $this->accessorMethodNames($attributeName);

        try {
            $attribute = $reflection->hasMethod($newStyle) ? $reflection->getMethod($newStyle)->invoke($instance) : null;
        } catch (Throwable) {
            $attribute = null;
        }

        if ($attribute instanceof Attribute) {
            $getter = $attribute->get instanceof Closure ? new ReflectionFunction($attribute->get) : null;

            // A native getter type is authoritative even when builtin; only an untyped getter defers to the docblock.
            if ($getter !== null && $getter->hasReturnType()) {
                return $this->singleClass(
                    $getter->getReturnType(),
                    $getter->getClosureCalledClass()?->getName() ?? $reflection->getName(),
                    $getter->getClosureScopeClass()?->getName() ?? $reflection->getName(),
                );
            }

            return $this->attributeDocblockGetClass($reflection->getMethod($newStyle));
        }

        return $reflection->hasMethod($oldStyle) ? $this->methodReturnClass($reflection->getName(), $oldStyle) : null;
    }

    /**
     * The one class an `Attribute<Get, Set>` docblock's Get argument names, ignoring a `null` arm and generic args.
     *
     * @return class-string|null
     */
    protected function attributeDocblockGetClass(ReflectionMethod $method): ?string
    {
        $returnType = LaravelTsPublish::extractReturnTypeFromDocblock((string) $method->getDocComment());

        if ($returnType === null
            || ! preg_match('/^\\\\?(?:Illuminate\\\\Database\\\\Eloquent\\\\Casts\\\\)?Attribute\s*</', trim($returnType))
        ) {
            return null;
        }

        $get = DeclaredClasses::genericArguments($returnType)[0] ?? '';
        $names = array_values(array_filter(
            LaravelTsPublish::splitPhpDocUnionType(ltrim($get, '?')),
            fn (string $part): bool => strtolower($part) !== 'null',
        ));

        // Generic arguments never change the class, but text after the closing `>`, such as `[]`, does.
        if (count($names) !== 1 || ! preg_match('/^([\\\\\w]+)(?:<.*>)?$/s', $names[0], $match)) {
            return null;
        }

        $class = DocblockNames::resolve($match[1], LaravelTsPublish::methodDeclaringFileClass($method));

        return DeclaredClasses::isValueClass($class) ? $class : null;
    }

    /**
     * The class a `Castable` cast's value is: the native `get()` return of the caster its `castUsing()` names, read
     * from its declared return, then its returns, and never called, since it is application code. Laravel's own
     * casters are anonymous classes, so they answer null, never the Castable itself, which the value never is.
     *
     * @param  class-string<Castable>  $castable
     * @return class-string|null
     */
    protected function castableValueClass(string $castable): ?string
    {
        return $this->castersValueClass(CastCasters::declared($castable))
            ?? $this->castersValueClass(CastCasters::returned($castable));
    }

    /**
     * The one class every caster's native `get()` return names; null when one is no `CastsAttributes` or they differ.
     *
     * @param  list<class-string>|null  $casters
     * @return class-string|null
     */
    protected function castersValueClass(?array $casters): ?string
    {
        $classes = array_unique(array_map(
            fn (string $caster): ?string => is_a($caster, CastsAttributes::class, true)
                ? $this->methodReturnClass($caster, 'get')
                : null,
            $casters ?? [],
        ));

        return count($classes) === 1 ? reset($classes) : null;
    }

    /**
     * The one class a method's native return type names, with `static` as the class and `self` as its declarer.
     *
     * @return class-string|null
     */
    protected function methodReturnClass(string $class, string $method): ?string
    {
        DependencyRecorder::recordClass($class);
        $reflection = new ReflectionMethod($class, $method);

        return $this->singleClass($reflection->getReturnType(), $class, $reflection->getDeclaringClass()->getName());
    }

    /**
     * The class a reflected type names, or null for a builtin, union, or intersection type.
     *
     * `static` names the class the value was read through; `self` names the class that declared the type.
     *
     * @return class-string|null
     */
    protected function singleClass(?ReflectionType $type, string $staticClass, string $selfClass): ?string
    {
        return DeclaredClasses::singleClass($type, $staticClass, $selfClass);
    }

    /**
     * Whether a relation is a morph parent, counting custom subclasses of MorphOne/MorphMany.
     *
     * @param  class-string  $parentFqcn
     * @param  RelationInfo  $relation
     */
    protected function isMorphParentRelation(string $parentFqcn, array $relation): bool
    {
        if ($relation['type'] === 'MorphOne' || $relation['type'] === 'MorphMany') {
            return true;
        }

        $reflection = new ReflectionClass($parentFqcn);

        if (! $reflection->hasMethod($relation['name'])) {
            return false;
        }

        $returnType = $reflection->getMethod($relation['name'])->getReturnType();

        if (! $returnType instanceof ReflectionNamedType || $returnType->isBuiltin()) {
            return false;
        }

        $fqcn = $returnType->getName();

        return is_a($fqcn, MorphOne::class, true)
            || is_a($fqcn, MorphMany::class, true);
    }

    /**
     * The `Pivot|morphName` map key for a morphToMany whose custom pivot model carries the morphTo back.
     */
    protected function morphPivotKey(Model $instance, string $relationName): ?string
    {
        try {
            $relation = $instance->{$relationName}();
        } catch (Throwable) {
            return null;
        }

        if (! $relation instanceof MorphToMany || $relation->getInverse()) {
            return null;
        }

        $pivot = $relation->getPivotClass();

        // getPivotClass()'s class-string<Pivot> bound is docblock-only — using() takes no native
        // parameter type — so a caller can still hand it an unrelated class at runtime.
        /** @phpstan-ignore function.alreadyNarrowedType */
        if (in_array($pivot, [Pivot::class, MorphPivot::class], true) || ! is_a($pivot, Model::class, true)) {
            return null;
        }

        DependencyRecorder::recordClass($pivot);

        $morphType = $relation->getMorphType();

        return $pivot.'|'.(str_ends_with($morphType, '_type') ? substr($morphType, 0, -5) : $morphType);
    }

    /**
     * Concrete Model subclasses a morphTo docblock generic names, each by the name its class declares, so an alias
     * or a mis-cased spelling reads as its model. Bare `Model` and abstract targets yield `[]`, so the caller falls
     * through to the reverse-relation map instead of importing a useless base class.
     *
     * @param  class-string  $modelFqcn
     * @return list<class-string<Model>>
     */
    protected function morphToDocblockTargets(string $modelFqcn, string $relationName): array
    {
        $targets = [];

        foreach ($this->morphToGenericMembers($modelFqcn, $relationName) ?? [] as $fqcn) {
            if (! class_exists($fqcn) || ! is_a($fqcn, Model::class, true) || $fqcn === Model::class) {
                return [];
            }

            $reflection = new ReflectionClass($fqcn);

            if ($reflection->isAbstract()) {
                return [];
            }

            /** @var class-string<Model> $declared */
            $declared = $reflection->getName();
            $targets[] = $declared;
        }

        return $targets;
    }

    /**
     * The names in a morphTo method's `@return MorphTo<X|Y, ...>` first generic argument, resolved against the
     * declaring file's imports; null when the method or the generic is absent.
     *
     * @param  class-string  $modelFqcn
     * @return list<string>|null
     */
    protected function morphToGenericMembers(string $modelFqcn, string $relationName): ?array
    {
        // Reflected here, not through getReflection(), so reading a docblock never inspects the model's table.
        if (! class_exists($modelFqcn)) {
            return null;
        }

        $reflection = new ReflectionClass($modelFqcn);

        if (! $reflection->hasMethod($relationName)) {
            return null;
        }

        $method = $reflection->getMethod($relationName);
        $returnType = LaravelTsPublish::extractReturnTypeFromDocblock((string) $method->getDocComment());

        if ($returnType === null
            || ! preg_match('/^\\\\?(?:Illuminate\\\\Database\\\\Eloquent\\\\Relations\\\\)?MorphTo\s*<(.+)>$/s', trim($returnType), $m)
        ) {
            return null;
        }

        $declaringClass = LaravelTsPublish::methodDeclaringFileClass($method);

        // Only the first generic argument names the target(s) — the second ($this, by Laravel's
        // own convention) carries no target information and is discarded here.
        return array_map(
            fn (string $part): string => DocblockNames::resolve(trim($part), $declaringClass),
            LaravelTsPublish::splitPhpDocUnionType(trim(Str::before($m[1], ','))),
        );
    }

    /**
     * Build a MorphTo relation's resolveRelation()-shaped result from a resolved target list —
     * shared by the docblock-generic and reverse-map branches so both apply nullability and
     * morphFqcns identically.
     *
     * @param  list<class-string>  $targets
     * @param  RelationInfo  $relation
     * @param  array{relationNullable: RelationNullable, ...}  $ctx
     * @return RelationTypeInfo
     */
    protected function buildMorphUnionInfo(array $targets, array $relation, array $ctx): array
    {
        $type = $targets !== []
            ? implode(' | ', array_map(class_basename(...), $targets))
            : 'unknown';

        // 'unknown' already admits null, so appending the suffix would only add noise.
        if ($type !== 'unknown' && $this->typesRelationNullable($relation, $ctx['relationNullable'])) {
            $type .= ' | null';
        }

        return ['type' => $type, 'modelFqcn' => null, 'morphFqcns' => $targets];
    }

    /**
     * Whether a relation's type takes a `| null` arm: `nullable_relations` is on and its strategy calls it nullable.
     *
     * @param  RelationInfo  $relation
     */
    protected function typesRelationNullable(array $relation, RelationNullable $nullable): bool
    {
        return Config::boolean('ts-publish.models.nullable_relations') && $nullable->isNullable($relation);
    }

    /**
     * The morph "name" (e.g. 'imageable') for a MorphTo/MorphOne/MorphMany relation.
     *
     * Building an Eloquent relation queries nothing — addConstraints() only appends to the query
     * builder — so calling it on an unpersisted instance is safe.
     */
    protected function relationMorphName(Model $instance, string $relationName): ?string
    {
        try {
            $relation = $instance->{$relationName}();
        } catch (Throwable) {
            return null;
        }

        if (! $relation instanceof MorphTo && ! $relation instanceof MorphOneOrMany) {
            return null; // @codeCoverageIgnore
        }

        $morphType = $relation->getMorphType();

        return str_ends_with($morphType, '_type') ? substr($morphType, 0, -5) : $morphType;
    }

    /**
     * An accessor's waterfall type, worked out once per model, attribute, import mode, case reading and filter() reach
     * for the run: a wrap its body builds sends null where filter() reaches its reader's value, else `[]`.
     *
     * An import-less read refines its spelling against the type with imports, so the two share this one memo.
     *
     * @param  array{instance: Model, reflection: ReflectionClass<Model>, ...}  $ctx
     * @return TypeScriptTypeInfo
     */
    protected function accessorType(
        array $ctx,
        string $attributeName,
        bool $carriesImports = true,
        bool $casesAsLiterals = false,
    ): array {
        $memo = resolve(AnalysisMemo::class);

        return $memo->remember(
            'accessor-type:'.$ctx['reflection']->getName().'@'.$attributeName.($carriesImports ? '' : '@importless')
                .($casesAsLiterals ? '@casesAsLiterals' : '').($memo->filterReachesValue() ? '@filtered' : ''),
            fn (): array => $casesAsLiterals
                ? $this->readAccessorType($attributeName, $ctx['instance'], $ctx['reflection'], $carriesImports, true)
                : $this->resolveAccessorType($attributeName, $ctx['instance'], $ctx['reflection'], $carriesImports),
        );
    }

    /**
     * Lazily build and cache the model context (instance, reflection, attributes, relations).
     *
     * @param  class-string  $modelFqcn
     * @return array{instance: Model, reflection: ReflectionClass<Model>, attributes: Collection<int, AttributeInfo>, relations: Collection<int, RelationInfo>, relationNullable: RelationNullable}|null
     */
    protected function resolveContext(string $modelFqcn): ?array
    {
        // Recorded before the cache, since every caller types something from the model's declarations.
        DependencyRecorder::recordClass($modelFqcn);

        if (isset($this->contexts[$modelFqcn])) {
            return $this->contexts[$modelFqcn];
        }

        if (! class_exists($modelFqcn)) {
            return null;
        }

        try {
            /** @var Model $instance */
            $instance = resolve($modelFqcn);

            $data = $this->inspect($modelFqcn);

            /** @var Collection<int, AttributeInfo> $attributes */
            $attributes = $data->attributes;

            // Raised once, as the context is cached below, so a read unit's fallback keeps it (durable()).
            if ($attributes->isEmpty() && ! $instance->getConnection()->getSchemaBuilder()->hasTable($instance->getTable())) {
                AnalysisWarnings::durable(static fn () => AnalysisWarnings::add($modelFqcn, sprintf(
                    'Table [%s] does not exist on connection [%s], so its columns are not published. Run the migrations, then publish again.',
                    $instance->getTable(),
                    $instance->getConnection()->getName(),
                )));
            }

            /** @var ReflectionClass<Model> $reflection */
            $reflection = new ReflectionClass($modelFqcn);

            $this->contexts[$modelFqcn] = [
                'instance' => $instance,
                'reflection' => $reflection,
                'attributes' => $attributes,
                'relations' => $data->relations,
                'relationNullable' => new RelationNullable($instance, $attributes),
            ];

            return $this->contexts[$modelFqcn];
        } catch (Throwable $exception) {
            $this->contextFailures[$modelFqcn] = $exception->getMessage();

            return null;
        }
    }

    /**
     * A model's instance and relations, read without its table: the full context's when one is cached already.
     *
     * @param  class-string  $modelFqcn
     * @return RelationContext|null
     */
    protected function resolveRelationContext(string $modelFqcn): ?array
    {
        DependencyRecorder::recordClass($modelFqcn);

        if (isset($this->contexts[$modelFqcn])) {
            return [
                'instance' => $this->contexts[$modelFqcn]['instance'],
                'relations' => $this->contexts[$modelFqcn]['relations'],
            ];
        }

        if (isset($this->relationContexts[$modelFqcn])) {
            return $this->relationContexts[$modelFqcn];
        }

        if (! class_exists($modelFqcn)) {
            return null;
        }

        try {
            /** @var Model $instance */
            $instance = resolve($modelFqcn);

            return $this->relationContexts[$modelFqcn] = [
                'instance' => $instance,
                'relations' => AnalysisWarnings::durable(static fn (): Collection => resolve(ModelInspector::class)->relationsOf($instance)),
            ];
        } catch (Throwable $exception) {
            $this->contextFailures[$modelFqcn] = $exception->getMessage();

            return null;
        }
    }

    /**
     * An abstract model's declared key type unioned with each published concrete subclass's, since getKey() runs on a
     * subclass, which can key differently; null when a subclass names none or overrides getKey(). With no published
     * set to read, the declared type.
     *
     * @param  class-string  $modelFqcn
     */
    protected function subclassKeyTsType(string $modelFqcn, string $declared): ?string
    {
        if (PublishedModelRegistry::isEmpty() || ! new ReflectionClass($modelFqcn)->isAbstract()) {
            return $declared;
        }

        $types = [$declared];

        foreach (PublishedModelRegistry::all() as $model) {
            // Whether a published model is a subclass is its own declaration, so a change to it must rebuild this.
            DependencyRecorder::recordClass($model);

            if (! is_subclass_of($model, $modelFqcn) || new ReflectionClass($model)->isAbstract()) {
                continue;
            }

            $type = new ReflectionMethod($model, 'getKey')->getDeclaringClass()->getName() === Model::class
                ? $this->keyTsType($model)
                : null;

            if ($type === null) {
                return null;
            }

            $types[] = $type;
        }

        return implode(' | ', array_unique($types));
    }

    /**
     * The key type a model class declares, read without building it: `$primaryKey`, `$keyType`, Laravel 13's
     * `#[Table]`, `HasUuids`/`HasUlids` and a literal `uniqueIds()` list. Null for `Model` itself and where code sets
     * the key: a `getKeyType()` or `getKeyName()` override, a non-literal `uniqueIds()`, a constructor or initializer.
     *
     * @param  class-string  $modelFqcn
     */
    protected function declaredKeyTsType(string $modelFqcn): ?string
    {
        if (! is_subclass_of($modelFqcn, Model::class)) {
            return null;
        }

        $reflection = new ReflectionClass($modelFqcn);
        $getKeyType = $reflection->getMethod('getKeyType');
        $uniqueIds = self::runsFrameworkMethod($getKeyType, HasUniqueStringIds::class);

        if (! self::runsFrameworkMethod($reflection->getMethod('getKeyName'), Model::class)
            || ! ($uniqueIds || self::runsFrameworkMethod($getKeyType, Model::class))
            || $this->setsKeyInCode($reflection)) {
            return null;
        }

        $defaults = $reflection->getDefaultProperties();
        $table = $this->tableKeyDeclaration($reflection);
        // Model::initializeModelAttributes() lets #[Table] replace only the defaults `id` and `int`; from Laravel 13.39
        // its `key: false` declares no primary key, as `$primaryKey = null` does.
        $keyName = match (true) {
            $defaults['primaryKey'] !== 'id' => $defaults['primaryKey'],
            $table['key'] === false => null,
            default => $table['key'] ?? 'id',
        };
        $keyType = $defaults['keyType'] === 'int' ? $table['keyType'] ?? 'int' : $defaults['keyType'];

        if (! $uniqueIds) {
            return self::keyTsTypeOf($keyName, $keyType);
        }

        // HasUniqueStringIds::getKeyType() answers `string` for a key uniqueIds() lists, which its own always does.
        $listed = self::runsFrameworkMethod($reflection->getMethod('uniqueIds'), HasUniqueStringIds::class)
            ? [$keyName]
            : resolve(ReturnLiteralReader::class)->strings($modelFqcn, 'uniqueIds');

        if ($listed === null) {
            return null;
        }

        return self::keyTsTypeOf($keyName, in_array($keyName, $listed, true) ? 'string' : $keyType);
    }

    /**
     * The `key` and `keyType` of the `#[Table]` Laravel 13 applies, found where Model::resolveClassAttribute() looks:
     * on the class, then its own traits, then each parent in turn.
     *
     * @param  ReflectionClass<Model>  $reflection
     * @return array{key: string|false|null, keyType: ?string}
     */
    protected function tableKeyDeclaration(ReflectionClass $reflection): array
    {
        // String FQCN behind class_exists(): Laravel 12 has no #[Table]. See docs/laravel-version-guards.md.
        $tableAttribute = 'Illuminate\Database\Eloquent\Attributes\Table';

        for ($class = $reflection; class_exists($tableAttribute) && $class !== false; $class = $class->getParentClass()) {
            foreach ([$class, ...array_values($class->getTraits())] as $declarer) {
                foreach ($declarer->getAttributes($tableAttribute) as $attribute) {
                    try {
                        $table = $attribute->newInstance();
                    } catch (Exception) { // @codeCoverageIgnore
                        return ['key' => null, 'keyType' => null]; // @codeCoverageIgnore
                    }

                    return ['key' => $table->key, 'keyType' => $table->keyType];
                }
            }
        }

        return ['key' => null, 'keyType' => null];
    }

    /**
     * Whether a constructor or initializer outside the framework names the key, as `$this->keyType = …` does, so the
     * value an instance would hold is not the declared default.
     *
     * @param  ReflectionClass<Model>  $reflection
     */
    protected function setsKeyInCode(ReflectionClass $reflection): bool
    {
        $framework = dirname((string) new ReflectionClass(Model::class)->getFileName(), 3);
        // String FQCN behind class_exists(): #[Initialize] is new in Laravel 12.22. See docs/laravel-version-guards.md.
        $initializeAttribute = 'Illuminate\Database\Eloquent\Attributes\Initialize';
        $hasInitializeAttribute = class_exists($initializeAttribute);
        $methods = array_filter(
            $reflection->getMethods(),
            fn (ReflectionMethod $method): bool => ! $method->isStatic()
                && (str_starts_with($method->getName(), 'initialize')
                    || ($hasInitializeAttribute && $method->getAttributes($initializeAttribute) !== [])),
        );

        // Each constructor in the chain can run through parent::__construct(), so each is read.
        for ($class = $reflection; $class !== false; $class = $class->getParentClass()) {
            $constructor = $class->getConstructor();

            if ($constructor !== null && $constructor->getDeclaringClass()->getName() === $class->getName()) {
                $methods[] = $constructor;
            }
        }

        foreach ($methods as $method) {
            $path = $method->getFileName();

            // Source that is not on disk, such as eval()'d code, cannot be read, so it may set the key.
            if ($path === false || ! is_file($path)) {
                return true;
            }

            if (str_starts_with($path, $framework)) {
                continue;
            }

            $file = new SplFileObject($path);
            $file->seek($method->getStartLine() - 1);
            $code = '';

            while (! $file->eof() && $file->key() < $method->getEndLine()) {
                $line = $file->current();
                $code .= is_string($line) ? $line : '';
                $file->next();
            }

            if (preg_match('/\b(primaryKey|keyType|setKeyName|setKeyType)\b/', $code) === 1) {
                return true;
            }
        }

        return false;
    }

    /**
     * Append ' | null' to a TypeScriptTypeInfo's type when nullable and it holds no `null` yet.
     *
     * See typeHoldsNull() for which `null` counts.
     *
     * @param  TypeScriptTypeInfo  $tsInfo
     * @return TypeScriptTypeInfo
     */
    protected function appendNullable(array $tsInfo, ?bool $nullable, ?string $cast): array
    {
        $tsInfo['type'] = self::withColumnNull($tsInfo['type'], $nullable, $cast);

        return $tsInfo;
    }

    /**
     * The TypeScript key type for a key name and Model::getKeyType() value: `null` when the model has no primary key,
     * since getKey() is then getAttribute(null).
     */
    private static function keyTsTypeOf(mixed $keyName, mixed $keyType): string
    {
        if ($keyName === null || $keyName === '') {
            return 'null';
        }

        // getCasts() casts an incrementing key as getKeyType(), and castAttribute() treats `int` and `integer` alike.
        return in_array($keyType, ['int', 'integer'], true) ? 'number' : 'string';
    }

    /**
     * Whether a method runs the given framework class's or trait's own body, which a trait method's file identifies.
     *
     * @param  class-string  $declarer
     */
    private static function runsFrameworkMethod(ReflectionMethod $method, string $declarer): bool
    {
        return $method->getFileName() === new ReflectionClass($declarer)->getFileName();
    }

    /**
     * Whether a relation is a MorphTo, which resolves to one of several target models.
     *
     * @param  RelationInfo  $relation
     */
    private static function isMorphToRelation(array $relation): bool
    {
        return $relation['type'] === 'MorphTo'
            || (str_ends_with($relation['type'], 'MorphTo') && ! str_ends_with($relation['type'], 'MorphToMany'));
    }

    /**
     * Whether a relation loads a collection, by its short type or, for a package's subclass, by its class.
     *
     * @param  RelationInfo  $relation
     */
    private static function isToManyRelation(array $relation): bool
    {
        return RelationMap::isToMany($relation['type'], $relation['class']);
    }

    /**
     * A relation's name as toArray() writes it: snake-cased while the model's `$snakeAttributes` is on.
     */
    private static function relationKey(Model $instance, string $relationName): string
    {
        return $instance::$snakeAttributes ? Str::snake($relationName) : $relationName;
    }

    /**
     * Whether toArray() writes a name past the model's `$visible` and `$hidden`, as getArrayableItems() decides.
     */
    private static function isArrayable(Model $instance, string $name): bool
    {
        $visible = $instance->getVisible();

        return ($visible === [] || in_array($name, $visible, true)) && ! in_array($name, $instance->getHidden(), true);
    }

    /**
     * Whether Laravel reads a key through a class cast, by its own `isClassCastable()`: one of its primitive cast
     * types, such as `datetime:Y-m-d`, is none, and a cast it cannot resolve throws there.
     */
    private static function hasClassCast(Model $instance, string $attributeName): bool
    {
        try {
            return new ReflectionMethod($instance, 'isClassCastable')->invoke($instance, $attributeName) === true;
        } catch (Throwable) {
            return false;
        }
    }

    /**
     * Whether Model::toArray() writes a caster's serialize() for the value, which Laravel decides by the method alone.
     */
    private static function serializes(string $caster): bool
    {
        return method_exists($caster, 'serialize');
    }

    /**
     * A cast attribute's type: its cast's reading, refined by the model's `@property` tag, with the column's null.
     *
     * @param  ReflectionClass<Model>  $reflection
     * @param  AttributeInfo  $attr
     * @param  TypeScriptTypeInfo  $tsInfo
     * @return TypeScriptTypeInfo
     */
    private function castAttributeType(ReflectionClass $reflection, array $attr, array $tsInfo): array
    {
        $tsInfo = $this->refineWithPropertyDocblock($reflection, $attr['name'], $tsInfo);

        return $this->appendNullable($tsInfo, $attr['nullable'], $attr['cast']);
    }

    /**
     * Build the child → parents morph target map, reading each model's relations through the given pass's reader.
     *
     * @param  list<class-string>  $modelFqcns
     */
    private function buildMorphTargetMapFrom(array $modelFqcns, bool $withoutTables): void
    {
        /** @var array<string, list<class-string>> $map */
        $map = [];

        foreach ($modelFqcns as $parentFqcn) {
            $ctx = $this->contextFor($parentFqcn, $withoutTables);

            if ($ctx === null) {
                continue;
            }

            foreach ($ctx['relations'] as $relation) {
                if (str_contains($relation['type'], 'MorphToMany')) {
                    $pivotKey = $this->morphPivotKey($ctx['instance'], $relation['name']);

                    if ($pivotKey !== null && ! in_array($parentFqcn, $map[$pivotKey] ?? [], true)) {
                        $map[$pivotKey][] = $parentFqcn;
                    }

                    continue;
                }

                if (! $this->isMorphParentRelation($parentFqcn, $relation)) {
                    continue;
                }

                $childFqcn = $relation['related'];

                DependencyRecorder::recordClass($childFqcn);

                // Written under both keys: the morph-name-specific bucket so two differently-named
                // morphTos on one child don't share a union, and the plain childFqcn bucket as the
                // legacy aggregate a child relation falls back to when its own name can't be read.
                $keys = [$childFqcn];
                $morphName = $this->relationMorphName($ctx['instance'], $relation['name']);

                if ($morphName !== null) {
                    $keys[] = $childFqcn.'|'.$morphName;
                }

                foreach ($keys as $key) {
                    if (! isset($map[$key])) {
                        $map[$key] = [];
                    }

                    if (! in_array($parentFqcn, $map[$key], true)) {
                        $map[$key][] = $parentFqcn;
                    }
                }
            }
        }

        // Sorted so the generated union type is stable across runs.
        foreach ($map as $key => $parents) {
            sort($parents);
            $map[$key] = $parents;
        }

        $this->morphTargetMap = $map;

        // An analysis the old map typed a morph relation for would otherwise be reused under the new one.
        resolve(AnalysisMemo::class)->reset();
    }

    /**
     * A model's context through the reader a pass uses: its instance and relations alone without tables, else in full.
     *
     * @param  class-string  $modelFqcn
     * @return RelationContext|null
     */
    private function contextFor(string $modelFqcn, bool $withoutTables): ?array
    {
        return $withoutTables ? $this->resolveRelationContext($modelFqcn) : $this->resolveContext($modelFqcn);
    }

    /**
     * An accessor's type with its column's null. Laravel runs the getter for a NULL column too, so a native return
     * decides: no null when it excludes one, a top-level arm when it allows one. An untyped getter counts any null, as
     * does one declaring `mixed`, and one on a key with a class cast, which toArray() runs instead of the getter.
     *
     * @param  array{instance: Model, reflection: ReflectionClass<Model>, ...}  $ctx
     * @param  TypeScriptTypeInfo  $accessorInfo
     * @return TypeScriptTypeInfo
     */
    private function withAccessorNull(array $ctx, string $attributeName, array $accessorInfo, ?bool $nullable): array
    {
        $return = self::hasClassCast($ctx['instance'], $attributeName)
            ? null
            : $this->getterNativeReturn($ctx['reflection'], $ctx['instance'], $attributeName);

        return $return === null || ($return instanceof ReflectionNamedType && $return->getName() === 'mixed')
            ? $this->appendNullable($accessorInfo, $nullable, 'accessor')
            : $this->appendNullable($accessorInfo, $nullable && $return->allowsNull(), null);
    }

    /**
     * The native return type an accessor's getter declares: its closure's, or an old-style `getXAttribute()`'s; null
     * when it declares none.
     *
     * @param  ReflectionClass<Model>  $reflection
     */
    private function getterNativeReturn(ReflectionClass $reflection, Model $instance, string $attributeName): ?ReflectionType
    {
        $key = $reflection->getName().'@'.$attributeName;

        if (array_key_exists($key, $this->getterReturns)) {
            return $this->getterReturns[$key];
        }

        ['newStyle' => $newStyle, 'oldStyle' => $oldStyle] = $this->accessorMethodNames($attributeName);
        $attribute = $reflection->hasMethod($newStyle) ? $reflection->getMethod($newStyle)->invoke($instance) : null;

        return $this->getterReturns[$key] = match (true) {
            $attribute instanceof Attribute => $attribute->get instanceof Closure
                ? new ReflectionFunction($attribute->get)->getReturnType()
                : null,
            $reflection->hasMethod($oldStyle) => $reflection->getMethod($oldStyle)->getReturnType(),
            default => null,
        };
    }
}
