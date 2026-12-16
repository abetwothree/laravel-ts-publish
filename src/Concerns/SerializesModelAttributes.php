<?php

declare(strict_types=1);

namespace AbeTwoThree\LaravelTsPublish\Concerns;

use AbeTwoThree\LaravelTsPublish\Attributes\TsModelAttributes;
use AbeTwoThree\LaravelTsPublish\EnumResource;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Resources\Json\JsonResource;
use InvalidArgumentException;
use LogicException;
use UnitEnum;

/** @phpstan-require-extends JsonResource */
trait SerializesModelAttributes
{
    /**
     * Serialize a model projection without changing its visibility or global appends.
     *
     * @param  list<string>|null  $only
     * @param  list<string>  $except
     * @param  list<string>  $append
     * @return array<string, mixed>
     */
    #[TsModelAttributes(only: 'only', except: 'except', append: 'append')]
    protected function resourceAttributes(?array $only = null, array $except = [], array $append = []): array
    {
        if ($only !== null && ($except !== [] || $append !== [])) {
            throw new InvalidArgumentException('only cannot be combined with append or except.');
        }

        if (! $this->resource instanceof Model) {
            throw new LogicException('Model serialization helpers require an Eloquent model.');
        }

        $model = clone $this->resource;

        foreach ($only ?? $append as $key) {
            if (! array_key_exists($key, $model->getAttributes())
                && ($model->hasGetMutator($key) || $model->hasAttributeGetMutator($key))) {
                $model->append($key);
            }
        }

        if ($only !== null) {
            $visible = $model->getVisible() === [] ? $only : array_intersect($only, $model->getVisible());

            if ($visible === []) {
                return [];
            }

            $model->setVisible($visible);
        }

        $model->makeHidden($except);
        $attributes = $model->attributesToArray();
        $casts = $model->getCasts();

        foreach ($attributes as $key => $value) {
            if (! $value instanceof UnitEnum && enum_exists($casts[$key] ?? '')) {
                $value = $model->getAttribute($key);
            }

            if ($value instanceof UnitEnum) {
                $attributes[$key] = new EnumResource($value);
            }
        }

        return array_diff_key($attributes, array_fill_keys($this->reservedResourceAttributes(), true));
    }

    /**
     * Reserve attribute names for application-owned resource metadata.
     *
     * @return list<string>
     */
    protected function reservedResourceAttributes(): array
    {
        return [];
    }
}
