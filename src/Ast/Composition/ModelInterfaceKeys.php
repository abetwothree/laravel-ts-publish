<?php

declare(strict_types=1);

namespace AbeTwoThree\LaravelTsPublish\Ast\Composition;

use AbeTwoThree\LaravelTsPublish\Concerns\ParsesTsCasts;
use AbeTwoThree\LaravelTsPublish\Facades\TsNaming;
use AbeTwoThree\LaravelTsPublish\ModelAttributeResolver;
use AbeTwoThree\LaravelTsPublish\Transformers\Concerns\ParsesTsExtends;
use Illuminate\Support\Facades\Config;

/**
 * What is sure about the keys of a model's published interface, as this package's transformer and templates print it.
 *
 * @internal
 */
final class ModelInterfaceKeys
{
    use ParsesTsCasts;
    use ParsesTsExtends;

    /**
     * Read a model's columns through the resolver every publisher shares.
     */
    public function __construct(private readonly ModelAttributeResolver $models) {}

    /**
     * The columns a model's interface requires: each one it publishes that no #[TsCasts] leaves optional.
     *
     * @param  class-string  $model
     * @return list<string>
     */
    public function required(string $model): array
    {
        $reflection = $this->models->getReflection($model);
        $optional = $reflection === null ? [] : array_filter($this->parseTsCastsFromReflection($reflection)['optionalOverrides']);

        return array_values(array_filter(
            $this->models->publishedColumnNames($model),
            static fn (string $column): bool => ! isset($optional[$column]),
        ));
    }

    /**
     * Whether a model's interface is sure to have no property for some column another one's requires.
     *
     * @param  class-string  $model
     * @param  class-string  $other
     */
    public function lacksColumnOf(string $model, string $other): bool
    {
        $held = $this->possible($model);

        return $held !== [] && array_diff($this->required($other), $held) !== [];
    }

    /**
     * Whether a model's interface has an extends clause, whose keys and signatures no analysis sees.
     *
     * @param  class-string  $model
     */
    public function extendsAnother(string $model): bool
    {
        $reflection = $this->models->getReflection($model);

        return $reflection !== null && $this->parseTsExtendsFromReflection($reflection, 'models')['extends'] !== [];
    }

    /**
     * Every key a model's interface may hold, or none where its columns are not at hand or an extends clause may bring
     * any.
     *
     * @param  class-string  $model
     * @return list<string>
     */
    private function possible(string $model): array
    {
        $reflection = $this->models->getReflection($model);

        if ($reflection === null
            || $this->models->databaseColumnNames($model) === []
            || $this->extendsAnother($model)) {
            return [];
        }

        $case = Config::string('ts-publish.models.relationship_case');
        $keys = array_column($this->models->getAttributes($model)?->all() ?? [], 'name');

        foreach ($this->models->getRelations($model) ?? [] as $relation) {
            $key = TsNaming::keyCase($relation['name'], $case);
            array_push($keys, $key, "{$key}_count", "{$key}_exists");
        }

        return $keys;
    }
}
