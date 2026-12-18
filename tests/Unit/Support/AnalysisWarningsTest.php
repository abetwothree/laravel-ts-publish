<?php

declare(strict_types=1);

use AbeTwoThree\LaravelTsPublish\Support\AnalysisWarnings;

afterEach(fn () => AnalysisWarnings::reset());

it('starts empty', function () {
    expect(AnalysisWarnings::all())->toBe([]);
});

it('records a warning with its subject and message', function () {
    AnalysisWarnings::add('App\Http\Controllers\PostController@index', 'TypeError: bad type');

    expect(AnalysisWarnings::all())->toBe([
        ['subject' => 'App\Http\Controllers\PostController@index', 'message' => 'TypeError: bad type'],
    ]);
});

it('accumulates across add() calls', function () {
    AnalysisWarnings::add('Foo@bar', 'first');
    AnalysisWarnings::add('Baz@qux', 'second');

    expect(AnalysisWarnings::all())->toHaveCount(2)
        ->and(AnalysisWarnings::all()[0])->toBe(['subject' => 'Foo@bar', 'message' => 'first'])
        ->and(AnalysisWarnings::all()[1])->toBe(['subject' => 'Baz@qux', 'message' => 'second']);
});

it('records a warning once through addOnce(), however often it is raised', function () {
    AnalysisWarnings::addOnce('Foo', 'first');
    AnalysisWarnings::addOnce('Foo', 'first');
    AnalysisWarnings::addOnce('Foo', 'second');

    expect(AnalysisWarnings::all())->toBe([
        ['subject' => 'Foo', 'message' => 'first'],
        ['subject' => 'Foo', 'message' => 'second'],
    ]);
});

it('records a warning once per once-key through addOnce(), whatever its text, and a keyless one by its text', function () {
    AnalysisWarnings::addOnce('Foo', 'first', 'site');
    AnalysisWarnings::addOnce('Foo', 'second', 'site');
    AnalysisWarnings::addOnce('Foo', 'first', 'other');
    AnalysisWarnings::addOnce('Foo', 'first');
    AnalysisWarnings::addOnce('Foo', 'third');

    expect(AnalysisWarnings::all())->toBe([
        ['subject' => 'Foo', 'message' => 'first'],
        ['subject' => 'Foo', 'message' => 'first'],
        ['subject' => 'Foo', 'message' => 'third'],
    ]);
});

it('forgets the once-keys on reset()', function () {
    AnalysisWarnings::addOnce('Foo', 'first', 'site');
    AnalysisWarnings::reset();
    AnalysisWarnings::addOnce('Foo', 'again', 'site');

    expect(AnalysisWarnings::all())->toBe([['subject' => 'Foo', 'message' => 'again']]);
});

it('returns to empty on reset()', function () {
    AnalysisWarnings::add('Foo@bar', 'first');
    AnalysisWarnings::reset();

    expect(AnalysisWarnings::all())->toBe([]);
});

// A read unit that falls back reads again as develop does, so what its attempt raised must not stand twice or alone.
it('rolls back to a mark: the warnings added since go, with their once-keys, and earlier ones stay', function () {
    AnalysisWarnings::addOnce('Foo', 'before', 'kept-key');
    $mark = AnalysisWarnings::mark();
    AnalysisWarnings::addOnce('Foo', 'since', 'freed-key');
    AnalysisWarnings::addOnce('Foo', 'by text');
    AnalysisWarnings::add('Foo', 'plain');

    AnalysisWarnings::rollBackTo($mark);
    AnalysisWarnings::addOnce('Foo', 'again', 'freed-key');
    AnalysisWarnings::addOnce('Foo', 'not again', 'kept-key');
    AnalysisWarnings::addOnce('Foo', 'by text');

    expect($mark)->toBe(1)
        ->and(AnalysisWarnings::all())->toBe([
            ['subject' => 'Foo', 'message' => 'before'],
            ['subject' => 'Foo', 'message' => 'again'],
            ['subject' => 'Foo', 'message' => 'by text'],
        ]);
});

it('rolls back an inner mark, then an outer one', function () {
    $outer = AnalysisWarnings::mark();
    AnalysisWarnings::add('Foo', 'outer');
    $inner = AnalysisWarnings::mark();
    AnalysisWarnings::add('Foo', 'inner');

    AnalysisWarnings::rollBackTo($inner);
    $afterInner = AnalysisWarnings::all();
    AnalysisWarnings::rollBackTo($outer);

    expect($afterInner)->toBe([['subject' => 'Foo', 'message' => 'outer']])
        ->and(AnalysisWarnings::all())->toBe([]);
});

// G2: a cache outside the memo raises nothing on a hit, so a warning raised behind one must outlive a rollback.
it('keeps a durable warning through a rollback, with its once-key, beside the others it drops', function () {
    $mark = AnalysisWarnings::mark();
    AnalysisWarnings::add('Foo', 'dropped');
    AnalysisWarnings::durable(static function (): void {
        AnalysisWarnings::addOnce('Foo', 'cached', 'cache-key');
    });
    AnalysisWarnings::addOnce('Foo', 'dropped too', 'other-key');

    AnalysisWarnings::rollBackTo($mark);
    AnalysisWarnings::addOnce('Foo', 'twice', 'cache-key');

    expect(AnalysisWarnings::all())->toBe([['subject' => 'Foo', 'message' => 'cached']]);
});

it('makes a warning the attempt already raised durable where a durable read raises it again', function (?string $onceKey) {
    $mark = AnalysisWarnings::mark();
    AnalysisWarnings::addOnce('Foo', 'shared', $onceKey);
    AnalysisWarnings::durable(static fn () => AnalysisWarnings::addOnce('Foo', 'shared', $onceKey));

    AnalysisWarnings::rollBackTo($mark);

    expect(AnalysisWarnings::all())->toBe([['subject' => 'Foo', 'message' => 'shared']]);
})->with(['by once-key' => ['key'], 'by text' => [null]]);
