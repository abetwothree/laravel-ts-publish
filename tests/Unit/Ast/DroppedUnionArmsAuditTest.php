<?php

declare(strict_types=1);

use AbeTwoThree\LaravelTsPublish\Analyzers\ResourceAstAnalyzer;
use AbeTwoThree\LaravelTsPublish\Ast\Analysis\DroppedUnionArms;
use AbeTwoThree\LaravelTsPublish\Ast\AstEngine;
use AbeTwoThree\LaravelTsPublish\Ast\Parsing\AstParser;
use AbeTwoThree\LaravelTsPublish\Collectors\ResourcesCollector;
use AbeTwoThree\LaravelTsPublish\Facades\LaravelTsPublish;
use Illuminate\Http\Resources\Json\JsonResource;

use function Orchestra\Testbench\workbench_path;

use PhpParser\Node\Arg;
use PhpParser\Node\Expr\Array_;
use PhpParser\Node\Expr\StaticCall;
use PhpParser\Node\Identifier;
use PhpParser\Node\Name;
use PhpParser\Node\Scalar\String_;
use PhpParser\Node\Stmt;
use PhpParser\NodeFinder;
use Symfony\Component\Finder\Finder;
use Workbench\App\Http\Resources\ClassConstantResource;
use Workbench\App\Http\Resources\StaticCallResource;
use Workbench\App\Http\Resources\UnionHonestyResource;
use Workbench\App\Models\Post;

/**
 * The recording sites one parsed source file names: each DroppedUnionArms::record() or leftBeside() call's site, and
 * each `[$arm, '<site>']` pair or `[$arm, '<site>', $path]` part written in a file holding an entry call; the file's
 * location where a site is no string literal, or its entries take no literal pair.
 *
 * @param  array<Stmt>  $stmts
 * @return list<string>
 */
function droppedArmsRecordingSites(array $stmts, string $file): array
{
    $finder = new NodeFinder;
    $sites = [];
    $entries = false;

    foreach ($finder->findInstanceOf($stmts, StaticCall::class) as $call) {
        if (! $call->class instanceof Name || $call->class->toString() !== DroppedUnionArms::class
            || ! $call->name instanceof Identifier) {
            continue;
        }

        $entries = $entries
            || in_array($call->name->toString(), ['leftOut', 'leftOutOfJoin', 'leftOutOfKey', 'leftOutOfKeys'], true);

        // record() takes its site third, leftBeside() second.
        $at = ['record' => 2, 'leftBeside' => 1][$call->name->toString()] ?? null;

        if ($at === null) {
            continue;
        }

        // A site that is not a string literal cannot be pinned, so its location stands in and fails below.
        $arg = $call->args[$at] ?? null;
        $sites[] = $arg instanceof Arg && $arg->value instanceof String_
            ? $arg->value->value
            : $file.':'.$call->getStartLine();
    }

    // An entry takes each arm beside the site that dropped it as an `[$arm, '<site>']` pair written in its file,
    // or as an `[$arm, '<site>', $path]` part naming the path inside the arm that could not be typed.
    $pairSites = [];

    foreach ($entries ? $finder->findInstanceOf($stmts, Array_::class) : [] as $array) {
        [$arm, $site] = in_array(count($array->items), [2, 3], true) ? $array->items : [null, null];

        if ($arm !== null && $site !== null && $arm->key === null && $site->key === null && ! $arm->unpack
            && ! $arm->value instanceof String_ && $site->value instanceof String_) {
            $pairSites[] = $site->value->value;
        }
    }

    // A file whose entries take no literal pair passes sites the scan cannot read, so its location fails below.
    return [...$sites, ...($entries && $pairSites === [] ? [$file] : $pairSites)];
}

test('a union records the arm it leaves out, and its published type is unchanged', function () {
    DroppedUnionArms::start();

    try {
        $props = collect(new ResourceAstAnalyzer(new ReflectionClass(UnionHonestyResource::class), Post::class)->analyze()->properties)->keyBy('name');
    } finally {
        $dropped = DroppedUnionArms::stop();
    }

    // 29/30 reach analyzeClosureUnion(), 32 is TernaryHandler's narrowed path, 33 data_get()'s default, 34 when()'s
    // default, 36 a match arm and 38 a `??` right operand; 40 and 50 are a parameter's join past its block, the value
    // passed and the one written, 59 a local's branch join and 67 a merge call's. All but 29/30 resolve their own arms.
    expect(array_column($dropped, 'expression'))->toContain('$this->opaqueValue()')
        ->and(array_unique(array_column($dropped, 'subject')))->toBe([UnionHonestyResource::class])
        ->and(array_column($dropped, 'line'))->toBe([29, 30, 32, 33, 34, 36, 38, 40, 50, 59, 67])
        ->and(array_column($dropped, 'site'))->toBe([
            'closure-union', 'closure-union', 'ternary-narrowed', 'data-get-default', 'conditional-default', 'match-arm',
            'coalesce-right', 'binding-join', 'binding-join', 'walk-branch-join', 'merge-branch-join',
        ])
        ->and($props['coalesce_right']['type'])->toBe('string')
        ->and($props['elvis']['type'])->toBe('null')
        ->and($props['ternary']['type'])->toBe('null')
        ->and($props['narrowed']['type'])->toBe('null')
        ->and($props['data_get_default']['type'])->toBe('string | null')
        ->and($props['conditional_default']['type'])->toBe('string')
        ->and($props['conditional_default']['optional'])->toBeFalse()
        ->and($props['match_arm']['type'])->toBe('string')
        ->and($props['still_typed']['type'])->toBe('string | null')
        ->and($props['binding_join_old']['type'])->toBe('string')
        ->and($props['binding_join_written']['type'])->toBe('string')
        ->and($props['walk_branch_join']['type'])->toBe('{ id: number; value: string }')
        ->and($props['merge_branch_join']['type'])->toBe('string');
});

test('a coalesce operand the engine cannot type is recorded too', function () {
    DroppedUnionArms::start();

    try {
        resolve(AstEngine::class)->analyzeMethod(StaticCallResource::class);
        resolve(AstEngine::class)->analyzeMethod(ClassConstantResource::class);
    } finally {
        $dropped = DroppedUnionArms::stop();
    }

    // Both fixtures say in their own comments that the left operand degrades to unknown, so `??`
    // drops an arm exactly like a ternary does — invisible to the audit until CoalesceHandler records.
    $located = array_map(fn (array $arm): string => class_basename($arm['subject']).':'.$arm['line'].':'.$arm['site'], $dropped);

    expect($located)->toContain('StaticCallResource:67:coalesce-left')
        ->and($located)->toContain('ClassConstantResource:43:coalesce-left');
});

test('the workbench corpus drops no union arm beyond the pinned baseline', function () {
    /** @var list<array{subject: string, line: int, expression: string}> $baseline */
    $baseline = require __DIR__.'/Fixtures/dropped-union-arms-baseline.php';

    // The corpus beside the workbench holds a key for each site no workbench key drops at.
    $corpus = glob(dirname(__DIR__, 2).'/Fixtures/DroppedArmsCorpus/*.php') ?: [];
    DroppedUnionArms::start();

    try {
        foreach ([...(glob(workbench_path('app/Http/Resources/{,*/}*.php'), GLOB_BRACE) ?: []), ...$corpus] as $file) {
            $class = LaravelTsPublish::resolveClassFromFile($file);

            // An excluded class may extend one this Laravel lacks, so it is left out before is_a() loads it.
            if ($class === null
                || ! resolve(ResourcesCollector::class)->allows($class)
                || ! is_a($class, JsonResource::class, true)
                || (new ReflectionClass($class))->isAbstract()
            ) {
                continue;
            }

            resolve(AstEngine::class)->analyzeMethod($class);
        }
    } finally {
        $dropped = DroppedUnionArms::stop();
    }

    $new = array_values(array_filter($dropped, fn (array $arm): bool => ! in_array($arm, $baseline, true)));

    expect($new)->toBe([])
        ->and($dropped)->toBe($baseline);
});

// A site no baseline row names has no workbench key whose drop the audit watches fire, so it could go silent unseen.
test('a new recording site cannot go unpinned', function () {
    /** @var list<array{site: string}> $baseline */
    $baseline = require __DIR__.'/Fixtures/dropped-union-arms-baseline.php';
    $parser = new AstParser;
    $sites = [];
    $unparsed = [];

    foreach (Finder::create()->files()->in(dirname(__DIR__, 3).'/src')->name('*.php') as $file) {
        $stmts = $parser->parseSource($file->getContents());

        // parseSource() answers [] for a file that does not parse, which would hide the record() calls in it.
        if ($stmts === []) {
            $unparsed[] = $file->getRelativePathname();

            continue;
        }

        array_push($sites, ...droppedArmsRecordingSites($stmts, $file->getRelativePathname()));
    }

    $remedy = 'A DroppedUnionArms::record() or leftBeside() site, or an `[$arm, \'<site>\']` pair a leftOut() entry takes, '
        .'that no baseline row names. Give it a permanent UnionHonestyResource key that drops an arm there, or a class in '
        .'tests/Fixtures/DroppedArmsCorpus/ where no workbench key can, then pin that drop in '
        .'dropped-union-arms-baseline.php: a bare row fails the corpus test.';

    expect($unparsed)->toBe([], 'These src/ files do not parse, so the scan read none of their DroppedUnionArms::record() calls.')
        ->and(in_array('closure-union', $sites, true))->toBeTrue('The scan did not find the closure-union recording site, so it may have read no pair and proves nothing.')
        ->and(array_intersect(['merge-branch-join', 'unalike-fill'], $sites))->toBe(['merge-branch-join', 'unalike-fill'], 'The scan read no leftBeside() site.')
        ->and(in_array('return-join', $sites, true) && in_array('method-return', $sites, true))->toBeTrue('The scan read no `[$arm, \'<site>\', $path]` part.')
        ->and(array_values(array_diff($sites, array_column($baseline, 'site'))))->toBe([], $remedy);
});

// Each entry call marks its file for the pair scan, so a file calling only leftOutOfKeys() still has its parts read.
test('the recording-site scan reads the parts of a file whose only entry is leftOutOfKeys()', function () {
    $source = <<<'PHP'
        <?php

        use AbeTwoThree\LaravelTsPublish\Ast\Analysis\DroppedUnionArms;

        DroppedUnionArms::leftOutOfKeys(['k' => [$union, [[$arm, 'keys-only-site', ['k']]]]], $scope);
        PHP;

    expect(droppedArmsRecordingSites(new AstParser()->parseSource($source), 'KeysOnly.php'))->toBe(['keys-only-site']);
});
