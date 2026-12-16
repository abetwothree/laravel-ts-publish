<?php

declare(strict_types=1);

namespace Workbench\App\Http\Resources;

use AbeTwoThree\LaravelTsPublish\Attributes\TsModelAttributes;
use AbeTwoThree\LaravelTsPublish\Attributes\TsModelRelationships;
use AbeTwoThree\LaravelTsPublish\Attributes\TsResource;
use AbeTwoThree\LaravelTsPublish\EnumResource;
use AbeTwoThree\LaravelTsPublish\ModelAttributeResolver;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Support\Str;
use InvalidArgumentException;
use UnitEnum;
use Workbench\App\Models\Post;

#[TsResource(model: Post::class)]
class ModelAttributesResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            ...$this->resourceAttributes(['id', 'title', 'visibility']),
            ...$this->relationships($request, ['author', 'comments']),
            'context' => 'summary',
        ];
    }

    public function emptyAttributes(): array
    {
        return $this->resourceAttributes([]);
    }

    public function allAttributes(): array
    {
        return $this->resourceAttributes();
    }

    public function namedAttributes(): array
    {
        return $this->resourceAttributes(only: ['title']);
    }

    public function dynamicAttributes(array $names): array
    {
        return $this->resourceAttributes($names);
    }

    public function hiddenSelection(): array
    {
        return $this->resourceAttributes(['content', 'not_a_column']);
    }

    public function exceptAttributes(): array
    {
        return $this->resourceAttributes(except: ['content', 'visibility']);
    }

    public function dynamicExceptAttributes(array $except): array
    {
        return $this->resourceAttributes(except: $except);
    }

    public function boundSelection(): array
    {
        $names = ['id', 'title'];

        return $this->resourceAttributes(only: $names);
    }

    public function onlyAndExceptAttributes(): array
    {
        return $this->resourceAttributes(only: ['id', 'title'], except: ['title']);
    }

    public function appendedAttributes(): array
    {
        return $this->resourceAttributes(append: ['computed_visibility', 'legacy_visibility', 'failed_names']);
    }

    public function selectedComputedAttributes(): array
    {
        return $this->resourceAttributes(only: ['id', 'computed_visibility', 'failed_names']);
    }

    public function excludedAppendedAttributes(): array
    {
        return $this->resourceAttributes(append: ['computed_visibility', 'failed_names'], except: ['computed_visibility', 'title']);
    }

    public function dynamicAppendedAttributes(array $names): array
    {
        return $this->resourceAttributes(append: $names);
    }

    public function onlyAndAppendAttributes(): array
    {
        return $this->resourceAttributes(only: ['id'], append: ['computed_visibility']);
    }

    public function exceptRelationships(Request $request): array
    {
        return $this->relationships($request, except: ['comments']);
    }

    public function requiredRelationships(Request $request): array
    {
        return $this->allRelationships($request, only: ['author', 'comments'], except: ['comments']);
    }

    public function onlyAndExceptRelationships(Request $request): array
    {
        return $this->relationships($request, only: ['author', 'comments'], except: ['comments']);
    }

    public function emptyRelationships(Request $request): array
    {
        return $this->relationships($request, only: []);
    }

    #[TsModelAttributes(only: 'only', except: 'except', append: 'append')]
    protected function resourceAttributes(?array $only = null, array $except = [], array $append = []): array
    {
        if ($only !== null && ($except !== [] || $append !== [])) {
            throw new InvalidArgumentException('only cannot be combined with append or except.');
        }

        $model = clone $this->resource;

        foreach ($only ?? $append as $name) {
            if ($model->hasGetMutator($name) || $model->hasAttributeGetMutator($name)) {
                $model->append($name);
            }
        }

        if ($only !== null) {
            $names = $model->getVisible() === [] ? $only : array_intersect($only, $model->getVisible());

            if ($names === []) {
                return [];
            }

            $model->setVisible($names);
        }

        $attributes = $model->makeHidden($except)->attributesToArray();

        foreach ($attributes as $name => $value) {
            if ($value instanceof UnitEnum) {
                $attributes[$name] = new EnumResource($value);
            }
        }

        foreach ($model->getCasts() as $name => $cast) {
            if (array_key_exists($name, $attributes) && enum_exists($cast) && $model->$name instanceof UnitEnum) {
                $attributes[$name] = new EnumResource($model->$name);
            }
        }

        return array_diff_key($attributes, array_flip($except));
    }

    #[TsModelRelationships(only: 'only', except: 'except')]
    protected function relationships(Request $request, ?array $only = null, array $except = []): array
    {
        $relationships = [];

        foreach ($this->resource->getRelations() as $name => $value) {
            if (($only !== null && ! in_array($name, $only, true))
                || in_array($name, $except, true)
                || in_array($name, $this->resource->getHidden(), true)
                || ($this->resource->getVisible() !== [] && ! in_array($name, $this->resource->getVisible(), true))) {
                continue;
            }

            $key = $this->resource::$snakeAttributes ? Str::snake($name) : $name;
            $relationships[$key] = $value instanceof Model ? $value->toResource() : $value;
        }

        return $relationships;
    }

    #[TsModelRelationships(only: 'only', except: 'except', loadedOnly: false)]
    protected function allRelationships(Request $request, ?array $only = null, array $except = []): array
    {
        $names = $only ?? resolve(ModelAttributeResolver::class)->getRelations($this->resource::class)->pluck('name')->all();
        $this->resource->loadMissing(array_values(array_diff($names, $except)));

        return $this->relationships($request, $only, $except);
    }
}
