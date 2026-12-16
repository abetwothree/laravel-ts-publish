<?php

declare(strict_types=1);

use AbeTwoThree\LaravelTsPublish\Concerns\SerializesModelAttributes;
use AbeTwoThree\LaravelTsPublish\EnumResource;
use AbeTwoThree\LaravelTsPublish\Tests\Fixtures\Models\ComputedSerializedPost;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Resources\Json\JsonResource;
use Workbench\App\Enums\Visibility;

test('serializes visible defaults and resource-local enum accessors on an ordinary resource', function () {
    $model = new ComputedSerializedPost;
    $model->forceFill(['id' => 7, 'title' => 'Hello', 'content' => 'Hidden', 'visibility' => Visibility::Public]);
    $model->append('computed_visibility');

    $data = new PackageAttributeProjectionResource($model)->projection(append: ['legacy_visibility', 'failed_names']);

    expect($data)->toHaveKeys(['id', 'title', 'visibility', 'computed_visibility', 'legacy_visibility', 'failed_names'])
        ->not->toHaveKey('content')
        ->and($data['visibility'])->toBeInstanceOf(EnumResource::class)
        ->and($data['computed_visibility']->resource)->toBe(Visibility::Public)
        ->and($data['legacy_visibility']->resource)->toBe(Visibility::Public)
        ->and($data['failed_names'])->toBe(['Alpha', 'Beta'])
        ->and($model->getAppends())->toBe(['computed_visibility'])
        ->and($model->getVisible())->toBe([]);
});

test('strict selection includes computed fields and preserves nullable enums', function () {
    $model = new ComputedSerializedPost;
    $model->forceFill(['id' => 7, 'title' => 'Hello', 'visibility' => null]);

    $resource = new PackageAttributeProjectionResource($model);
    $data = $resource->projection(only: ['id', 'computed_visibility', 'legacy_visibility']);

    expect($data)->toBe(['id' => 7, 'computed_visibility' => null, 'legacy_visibility' => null])
        ->and($resource->projection(only: []))->toBe([])
        ->and($model->getAppends())->toBe([]);
});

test('visibility and exclusions prevent appended accessors from being emitted or evaluated', function () {
    $model = new class extends ComputedSerializedPost
    {
        public function getExplosiveAttribute(): string
        {
            throw new LogicException('Excluded accessor evaluated');
        }
    };
    $model->forceFill(['id' => 7, 'visibility' => Visibility::Public]);
    $model->setVisible(['id', 'explosive', 'computed_visibility', 'legacy_visibility'])->makeHidden('computed_visibility');

    $data = new PackageAttributeProjectionResource($model)->projection(
        append: ['explosive', 'computed_visibility', 'legacy_visibility', 'failed_names'],
        except: ['explosive'],
    );

    expect(array_keys($data))->toBe(['id', 'legacy_visibility'])
        ->and($data['legacy_visibility'])->toBeInstanceOf(EnumResource::class)
        ->and($model->getAppends())->toBe([])
        ->and($model->getHidden())->toBe(['content', 'computed_visibility']);
});

test('applications reserve their own metadata names without changing the model', function () {
    $model = new ComputedSerializedPost;
    $model->forceFill(['id' => 7, 'title' => 'Forged', 'authorizations' => ['view' => true]]);
    $resource = new class($model) extends PackageAttributeProjectionResource
    {
        protected function reservedResourceAttributes(): array
        {
            return ['title', 'authorizations'];
        }
    };

    expect($resource->projection())->toBe(['id' => 7])
        ->and($resource->projection(only: ['title', 'authorizations']))->toBe([])
        ->and($model->getHidden())->toBe(['content'])
        ->and($model->title)->toBe('Forged');
});

test('rejects conflicting attribute selector modes', function (array $except, array $append) {
    $resource = new PackageAttributeProjectionResource(new ComputedSerializedPost);

    expect(fn () => $resource->projection(only: ['id'], except: $except, append: $append))
        ->toThrow(InvalidArgumentException::class, 'only cannot be combined');
})->with([
    'exclusions' => [['title'], []],
    'appends' => [[], ['computed_visibility']],
]);

test('rejects resource values that are not Eloquent models', function (mixed $value) {
    expect(fn () => new PackageAttributeProjectionResource($value)->projection())
        ->toThrow(LogicException::class, 'require an Eloquent model');
})->with([null, [[]], new stdClass]);

/** @extends JsonResource<Model> */
class PackageAttributeProjectionResource extends JsonResource
{
    use SerializesModelAttributes;

    /**
     * @param  list<string>|null  $only
     * @param  list<string>  $except
     * @param  list<string>  $append
     * @return array<string, mixed>
     */
    public function projection(?array $only = null, array $except = [], array $append = []): array
    {
        return $this->resourceAttributes(only: $only, except: $except, append: $append);
    }
}
