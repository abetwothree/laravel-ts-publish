<?php

declare(strict_types=1);

use AbeTwoThree\LaravelTsPublish\Analyzers\ResourceAstAnalyzer;
use AbeTwoThree\LaravelTsPublish\Ast\Members\MethodReturnTypeResolver;
use AbeTwoThree\LaravelTsPublish\Ast\Parsing\AstParser;
use AbeTwoThree\LaravelTsPublish\Ast\Parsing\OwnReturns;
use AbeTwoThree\LaravelTsPublish\Tests\Fixtures\Http\Resources\ReturnedMergeClosureVariableResource;
use PhpParser\Node\Expr;
use PhpParser\Node\Expr\Array_;
use PhpParser\Node\Expr\Variable;
use PhpParser\Node\Stmt;
use PhpParser\Node\Stmt\Return_;
use PhpParser\PrettyPrinter\Standard;
use Workbench\App\Models\Tag;

/**
 * A returned value printed on one line; null for a bare `return`.
 */
function ownReturnLabel(?Expr $value): ?string
{
    return $value === null ? null : (string) preg_replace('/\s+/', ' ', new Standard()->prettyPrintExpr($value));
}

/**
 * Each own return a reader lists, labelled, beside its flag.
 *
 * @param  list<array{Return_, bool}>|null  $returns
 * @return list<array{string|null, bool}>|null
 */
function ownReturnLabels(?array $returns): ?array
{
    return $returns === null ? null : array_map(static fn (array $own): array => [ownReturnLabel($own[0]->expr), $own[1]], $returns);
}

/**
 * A body's own returns as OwnReturns, MethodReturnTypeResolver and ResourceAstAnalyzer's branch sweep list them.
 *
 * @return array{list<array{string|null, bool}>|null, list<array{string|null, bool}>|null, list<string|null>}
 */
function ownReturnReadings(string $body): array
{
    /** @var list<Stmt> $stmts */
    $stmts = new AstParser()->parseSource('<?php '.$body);
    $analyzer = new class(new ReflectionClass(ReturnedMergeClosureVariableResource::class), Tag::class) extends ResourceAstAnalyzer
    {
        /**
         * The array literals and variables the branch sweep reads.
         *
         * @param  array<Stmt>  $stmts
         * @return list<Array_|Variable>
         */
        public function directReturnsOf(array $stmts): array
        {
            return $this->collectDirectReturns($stmts);
        }
    };
    $resolver = resolve(MethodReturnTypeResolver::class);
    $resolved = new ReflectionMethod($resolver, 'ownReturns')->invoke($resolver, $stmts);

    return [
        ownReturnLabels(OwnReturns::of($stmts)),
        ownReturnLabels($resolved),
        array_map(ownReturnLabel(...), $analyzer->directReturnsOf($stmts)),
    ];
}

// One row per return structure the suite's fixture bodies hold, named for it (A an array literal, V a variable, O any
// other value, N a bare return, F a nested function), then ones they lack. Each expectation is what the code OwnReturns
// replaced gave: MethodReturnTypeResolver's own returns, and the branch sweep's array or variable ones.
it('reads a body\'s own returns in source order, flagging those only if and loop blocks enclose', function (string $body, array $own, array $direct) {
    expect(ownReturnReadings($body))->toBe([$own, $own, $direct]);
})->with([
    'F' => ['$g = function () { return [0]; };', [], []],
    'F RA' => ['$g = function () { return [0]; }; return [1];', [['[1]', true]], ['[1]']],
    'F RAF' => [
        '$g = function () { return [0]; }; return [1, function () { return [0]; }];',
        [['[1, function () { return [0]; }]', true]],
        ['[1, function () { return [0]; }]'],
    ],
    'F RO' => ['$g = function () { return [0]; }; return $this->f1();', [['$this->f1()', true]], []],
    'F RV' => ['$g = function () { return [0]; }; return $v1;', [['$v1', true]], ['$v1']],
    'RA' => ['return [1];', [['[1]', true]], ['[1]']],
    'RAF' => [
        'return [1, function () { return [0]; }];',
        [['[1, function () { return [0]; }]', true]],
        ['[1, function () { return [0]; }]'],
    ],
    'RO' => ['return $this->f1();', [['$this->f1()', true]], []],
    'ROF' => ['return $this->f1(function () { return [0]; });', [['$this->f1(function () { return [0]; })', true]], []],
    'RV' => ['return $v1;', [['$v1', true]], ['$v1']],
    'catch{RO} RO' => [
        'try {  } catch (Throwable $e) { return $this->f1(); } return $this->f2();',
        [['$this->f1()', false], ['$this->f2()', true]],
        [],
    ],
    'catch{RV} RO' => [
        'try {  } catch (Throwable $e) { return $v1; } return $this->f2();',
        [['$v1', false], ['$this->f2()', true]],
        [],
    ],
    'if{F RA} RA' => [
        'if ($c1) { $g = function () { return [0]; }; return [1]; } return [2];',
        [['[1]', true], ['[2]', true]],
        ['[1]', '[2]'],
    ],
    'if{RA} RA' => ['if ($c1) { return [1]; } return [2];', [['[1]', true], ['[2]', true]], ['[1]', '[2]']],
    'if{RA} RAF' => [
        'if ($c1) { return [1]; } return [2, function () { return [0]; }];',
        [['[1]', true], ['[2, function () { return [0]; }]', true]],
        ['[1]', '[2, function () { return [0]; }]'],
    ],
    'if{RA} RO' => ['if ($c1) { return [1]; } return $this->f2();', [['[1]', true], ['$this->f2()', true]], ['[1]']],
    'if{RA} RV' => ['if ($c1) { return [1]; } return $v2;', [['[1]', true], ['$v2', true]], ['[1]', '$v2']],
    'if{RA} if{RA} RA' => [
        'if ($c1) { return [1]; } if ($c2) { return [2]; } return [3];',
        [['[1]', true], ['[2]', true], ['[3]', true]],
        ['[1]', '[2]', '[3]'],
    ],
    'if{RA} if{RA} RV' => [
        'if ($c1) { return [1]; } if ($c2) { return [2]; } return $v3;',
        [['[1]', true], ['[2]', true], ['$v3', true]],
        ['[1]', '[2]', '$v3'],
    ],
    'if{RA}elseif{RA} RA' => [
        'if ($c1) { return [1]; } elseif ($c2) { return [2]; } return [3];',
        [['[1]', true], ['[2]', true], ['[3]', true]],
        ['[1]', '[2]', '[3]'],
    ],
    'if{RA}elseif{RA}else{RA}' => [
        'if ($c1) { return [1]; } elseif ($c2) { return [2]; } else { return [3]; }',
        [['[1]', true], ['[2]', true], ['[3]', true]],
        ['[1]', '[2]', '[3]'],
    ],
    'if{RA}else{RA}' => [
        'if ($c1) { return [1]; } else { return [2]; }',
        [['[1]', true], ['[2]', true]],
        ['[1]', '[2]'],
    ],
    'if{RN}' => ['if ($c1) { return; }', [[null, true]], []],
    'if{RN} RO' => ['if ($c1) { return; } return $this->f1();', [[null, true], ['$this->f1()', true]], []],
    'if{ROF} RO' => [
        'if ($c1) { return $this->f1(function () { return [0]; }); } return $this->f2();',
        [['$this->f1(function () { return [0]; })', true], ['$this->f2()', true]],
        [],
    ],
    'if{RO}' => ['if ($c1) { return $this->f1(); }', [['$this->f1()', true]], []],
    'if{RO} RA' => ['if ($c1) { return $this->f1(); } return [2];', [['$this->f1()', true], ['[2]', true]], ['[2]']],
    'if{RO} RO' => [
        'if ($c1) { return $this->f1(); } return $this->f2();',
        [['$this->f1()', true], ['$this->f2()', true]],
        [],
    ],
    'if{RO} RV' => ['if ($c1) { return $this->f1(); } return $v2;', [['$this->f1()', true], ['$v2', true]], ['$v2']],
    'if{RO} if{RA} RA' => [
        'if ($c1) { return $this->f1(); } if ($c2) { return [2]; } return [3];',
        [['$this->f1()', true], ['[2]', true], ['[3]', true]],
        ['[2]', '[3]'],
    ],
    'if{RO} if{RO} RO' => [
        'if ($c1) { return $this->f1(); } if ($c2) { return $this->f2(); } return $this->f3();',
        [['$this->f1()', true], ['$this->f2()', true], ['$this->f3()', true]],
        [],
    ],
    'if{RO}elseif{RO} RO' => [
        'if ($c1) { return $this->f1(); } elseif ($c2) { return $this->f2(); } return $this->f3();',
        [['$this->f1()', true], ['$this->f2()', true], ['$this->f3()', true]],
        [],
    ],
    'if{RO}else{RO}' => [
        'if ($c1) { return $this->f1(); } else { return $this->f2(); }',
        [['$this->f1()', true], ['$this->f2()', true]],
        [],
    ],
    'if{RV} RA' => ['if ($c1) { return $v1; } return [2];', [['$v1', true], ['[2]', true]], ['$v1', '[2]']],
    'if{RV} RO' => ['if ($c1) { return $v1; } return $this->f2();', [['$v1', true], ['$this->f2()', true]], ['$v1']],
    'if{RV} RV' => ['if ($c1) { return $v1; } return $v2;', [['$v1', true], ['$v2', true]], ['$v1', '$v2']],
    'if{RV} if{RO} RA' => [
        'if ($c1) { return $v1; } if ($c2) { return $this->f2(); } return [3];',
        [['$v1', true], ['$this->f2()', true], ['[3]', true]],
        ['$v1', '[3]'],
    ],
    'if{else{RA} RA} RA' => [
        'if ($c1) { if ($c2) { } else { return [1]; } return [2]; } return [3];',
        [['[1]', true], ['[2]', true], ['[3]', true]],
        ['[1]', '[2]', '[3]'],
    ],
    'if{if{RA} RA} RA' => [
        'if ($c1) { if ($c2) { return [1]; } return [2]; } return [3];',
        [['[1]', true], ['[2]', true], ['[3]', true]],
        ['[1]', '[2]', '[3]'],
    ],
    'if{if{RA} RA} if{RA} RA' => [
        'if ($c1) { if ($c2) { return [1]; } return [2]; } if ($c3) { return [3]; } return [4];',
        [['[1]', true], ['[2]', true], ['[3]', true], ['[4]', true]],
        ['[1]', '[2]', '[3]', '[4]'],
    ],
    'if{if{RA} if{RA} RA} RA' => [
        'if ($c1) { if ($c2) { return [1]; } if ($c3) { return [2]; } return [3]; } return [4];',
        [['[1]', true], ['[2]', true], ['[3]', true], ['[4]', true]],
        ['[1]', '[2]', '[3]', '[4]'],
    ],
    'if{if{RA}} RA' => [
        'if ($c1) { if ($c2) { return [1]; } } return [2];',
        [['[1]', true], ['[2]', true]],
        ['[1]', '[2]'],
    ],
    'if{if{RV}} F RV' => [
        'if ($c1) { if ($c2) { return $v1; } } $g = function () { return [0]; }; return $v2;',
        [['$v1', true], ['$v2', true]],
        ['$v1', '$v2'],
    ],
    'if{if{RV}} RV' => [
        'if ($c1) { if ($c2) { return $v1; } } return $v2;',
        [['$v1', true], ['$v2', true]],
        ['$v1', '$v2'],
    ],
    'if{loop{if{RA}}} RA' => [
        'if ($c1) { foreach ($rows as $row) { if ($c2) { return [1]; } } } return [2];',
        [['[1]', true], ['[2]', true]],
        ['[1]', '[2]'],
    ],
    'loop{RA}' => ['foreach ($rows as $row) { return [1]; }', [['[1]', true]], ['[1]']],
    'loop{RA} RA' => [
        'foreach ($rows as $row) { return [1]; } return [2];',
        [['[1]', true], ['[2]', true]],
        ['[1]', '[2]'],
    ],
    'loop{if{RA}} RA' => [
        'foreach ($rows as $row) { if ($c1) { return [1]; } } return [2];',
        [['[1]', true], ['[2]', true]],
        ['[1]', '[2]'],
    ],
    'loop{if{RO}}' => ['foreach ($rows as $row) { if ($c1) { return $this->f1(); } }', [['$this->f1()', true]], []],
    'loop{if{RO}} RO' => [
        'foreach ($rows as $row) { if ($c1) { return $this->f1(); } } return $this->f2();',
        [['$this->f1()', true], ['$this->f2()', true]],
        [],
    ],
    'sw{case{RA}case{RA}case{RA}}' => [
        'switch ($c1) { case 1: return [1]; case 2: return [2]; case 3: return [3]; }',
        [['[1]', false], ['[2]', false], ['[3]', false]],
        [],
    ],
    'sw{case{RA}case{RA}}' => [
        'switch ($c1) { case 1: return [1]; case 2: return [2]; }',
        [['[1]', false], ['[2]', false]],
        [],
    ],
    'sw{case{RA}}' => ['switch ($c1) { case 1: return [1]; }', [['[1]', false]], []],
    'sw{case{RA}} RA' => ['switch ($c1) { case 1: return [1]; } return [2];', [['[1]', false], ['[2]', true]], ['[2]']],
    'sw{case{RO}case{RO}}' => [
        'switch ($c1) { case 1: return $this->f1(); case 2: return $this->f2(); }',
        [['$this->f1()', false], ['$this->f2()', false]],
        [],
    ],
    'try{F} RV' => [
        'try { $g = function () { return [0]; }; } catch (Throwable $e) { } return $v1;',
        [['$v1', true]],
        ['$v1'],
    ],
    'try{RA}' => ['try { return [1]; } catch (Throwable $e) { }', [['[1]', false]], []],
    'try{RA} RV' => [
        'try { return [1]; } catch (Throwable $e) { } return $v2;',
        [['[1]', false], ['$v2', true]],
        ['$v2'],
    ],
    'try{RA}catch{RA}' => [
        'try { return [1]; } catch (Throwable $e) { return [2]; }',
        [['[1]', false], ['[2]', false]],
        [],
    ],
    'try{RA}catch{RA}finally{RA}' => [
        'try { return [1]; } catch (Throwable $e) { return [2]; } finally { return [3]; }',
        [['[1]', false], ['[2]', false], ['[3]', false]],
        [],
    ],
    'try{RO}' => ['try { return $this->f1(); } catch (Throwable $e) { }', [['$this->f1()', false]], []],
    'try{RO}catch{RO}' => [
        'try { return $this->f1(); } catch (Throwable $e) { return $this->f2(); }',
        [['$this->f1()', false], ['$this->f2()', false]],
        [],
    ],
    'a bare block and a declare block' => [
        '{ return $v1; } declare(ticks=1) { return [2]; } return $this->f3();',
        [['$v1', false], ['[2]', false], ['$this->f3()', true]],
        [],
    ],
    'each loop kind' => [
        'for ($i = 0; $i < 3; $i++) { return [1]; } while ($c1) { return $v2; } do { return $this->f3(); } while ($c2); return [4];',
        [['[1]', true], ['$v2', true], ['$this->f3()', true], ['[4]', true]],
        ['[1]', '$v2', '[4]'],
    ],
    'an if inside a switch, a loop inside a try' => [
        'switch ($c1) { case 1: if ($c2) { return $v1; } } try { foreach ($rows as $row) { return [2]; } } finally { return $v3; } return [4];',
        [['$v1', false], ['[2]', false], ['$v3', false], ['[4]', true]],
        ['[4]'],
    ],
    'a return inside an else inside an elseif' => [
        'if ($c1) { return [1]; } elseif ($c2) { if ($c3) { return $v2; } else { return $this->f3(); } } return [4];',
        [['[1]', true], ['$v2', true], ['$this->f3()', true], ['[4]', true]],
        ['[1]', '$v2', '[4]'],
    ],
    'an anonymous class, an arrow function and a named function skipped' => [
        '$o = new class { public function m() { return [0]; } }; $f = fn () => [0]; function named() { return [0]; } return $v1;',
        [['$v1', true]],
        ['$v1'],
    ],
    'a bare return beside values' => [
        'if ($c1) { return; } foreach ($rows as $row) { return; } return [1];',
        [[null, true], [null, true], ['[1]', true]],
        ['[1]'],
    ],
    'a variable variable' => [
        'if ($c1) { return $$name; } return [1];',
        [['${$name}', true], ['[1]', true]],
        ['${$name}', '[1]'],
    ],
]);

it('reads the own returns of a body that yields, which MethodReturnTypeResolver declines', function () {
    expect(ownReturnReadings('yield 0; if ($c1) { return [1]; } return $v2;'))
        ->toBe([[['[1]', true], ['$v2', true]], null, ['[1]', '$v2']]);
});
