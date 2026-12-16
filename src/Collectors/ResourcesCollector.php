<?php

declare(strict_types=1);

namespace AbeTwoThree\LaravelTsPublish\Collectors;

use AbeTwoThree\LaravelTsPublish\Ast\Resources\ModelSerialization;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Config;
use ReflectionClass;

/**
 * @extends CoreCollector<JsonResource|Model>
 */
class ResourcesCollector extends CoreCollector
{
    /** @return Collection<int, class-string<JsonResource|Model>> */
    public function collect(): Collection
    {
        $resources = parent::collect();
        /** @var ModelsCollector $collector */
        $collector = resolve(Config::string('ts-publish.models.collector_class', ModelsCollector::class));
        $models = $collector->collect();
        $resolver = resolve(ModelSerialization::class);

        foreach ($models as $model) {
            if ($this->admits($model) && $resolver->usesDefaultResource($model)) {
                $resources->push($model);
            }
        }

        return $resources->unique()->values();
    }

    protected function defaultDirectory(): string
    {
        return app_path('Http/Resources');
    }

    /** @param ReflectionClass<object> $reflection */
    protected function classFilter(ReflectionClass $reflection): bool
    {
        return $this->validateResource($reflection);
    }

    protected function finderSettings(): array
    {
        return [
            'included' => $this->sanitizeAllowSetting(Config::array('ts-publish.resources.included')),
            'excluded' => $this->sanitizeAllowSetting(Config::array('ts-publish.resources.excluded')),
            'additional_directories' => $this->sanitizeAllowSetting(Config::array('ts-publish.resources.additional_directories')),
        ];
    }
}
