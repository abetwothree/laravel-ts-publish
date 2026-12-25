<?php

declare(strict_types=1);

use AbeTwoThree\LaravelTsPublish\Ast\Composition\ModelInterfaceKeys;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Workbench\App\Models\Address;
use Workbench\App\Models\Artist;
use Workbench\App\Models\Attachment;
use Workbench\App\Models\Laravel13Connection;
use Workbench\App\Models\User;
use Workbench\App\Models\Venue;
use Workbench\App\Models\Warehouse;

test('an interface requires each published column no cast leaves optional', function () {
    $keys = resolve(ModelInterfaceKeys::class);

    expect($keys->required(Venue::class))->toBe(['id', 'name', 'created_at', 'updated_at'])
        ->and($keys->required(Address::class))->toContain('longitude')->not->toContain('latitude')
        ->and($keys->required(Laravel13Connection::class))->toBe([]);
});

test('a hidden column is required only while hidden columns publish', function (bool $excluded) {
    config()->set('ts-publish.models.exclude_hidden', $excluded);

    expect(in_array('internal_notes', resolve(ModelInterfaceKeys::class)->required(Attachment::class), true))->toBe(! $excluded);
})->with([true, false]);

test('a model lacks a column of another only where its own keys are at hand', function (string $model, string $other, bool $lacks) {
    expect(resolve(ModelInterfaceKeys::class)->lacksColumnOf($model, $other))->toBe($lacks);
})->with([
    'the same model' => [User::class, User::class, false],
    'the same columns' => [Venue::class, Artist::class, false],
    'more columns' => [User::class, Venue::class, false],
    'fewer columns' => [Venue::class, User::class, true],
    'an extends clause' => [Warehouse::class, User::class, false],
    'no table' => [Laravel13Connection::class, User::class, false],
]);

test('a model whose table is missing leaves its keys open, whatever relations it has', function () {
    $venue = new class extends Venue
    {
        protected $table = 'unmigrated_venues';
    };

    expect(resolve(ModelInterfaceKeys::class)->lacksColumnOf($venue::class, User::class))->toBeFalse();
});

test('an extends clause the config adds to every model leaves its keys open', function () {
    config()->set('ts-publish.ts_extends.models', ['HasTimestamps']);

    expect(resolve(ModelInterfaceKeys::class)->lacksColumnOf(Venue::class, User::class))->toBeFalse();
});

test('a relation, its count and its exists key may stand for a column, as the full template prints them', function (string $column, bool $lacks) {
    Schema::create('tallies', static function (Blueprint $table) use ($column): void {
        $table->id();
        $table->string($column);
    });
    $tally = new class extends Model
    {
        protected $table = 'tallies';
    };

    expect(resolve(ModelInterfaceKeys::class)->lacksColumnOf(Venue::class, $tally::class))->toBe($lacks);
})->with([
    'the relation' => ['reviews', false],
    'its count' => ['reviews_count', false],
    'its exists key' => ['reviews_exists', false],
    'no relation' => ['owners_count', true],
]);
