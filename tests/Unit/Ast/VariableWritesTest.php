<?php

declare(strict_types=1);

use AbeTwoThree\LaravelTsPublish\Ast\Analysis\AnalysisScope;
use AbeTwoThree\LaravelTsPublish\Ast\Analysis\VariableWrites;
use AbeTwoThree\LaravelTsPublish\Ast\Parsing\AstParser;
use AbeTwoThree\LaravelTsPublish\Tests\Fixtures\Http\Resources\WalkReadsEveryResource;
use PhpParser\Node;
use PhpParser\Node\Expr\Variable;
use PhpParser\NodeFinder;
use PhpParser\PrettyPrinter\Standard;

/**
 * A scope over WalkReadsEveryResource, `$d` bound to a parameter's value where one is given.
 *
 * @param  array<string, mixed>|null  $bound
 */
function walkReadsScope(?array $bound = null): AnalysisScope
{
    $scope = new AnalysisScope(new ReflectionClass(WalkReadsEveryResource::class));

    if ($bound !== null) {
        $scope->varValueBindings['d'] = ['type' => '{ b: number }', 'optional' => false, ...$bound];
    }

    return $scope;
}

/**
 * Whether the walk reads every write a body given as source makes to `$d`.
 *
 * @param  array<string, mixed>|null  $bound
 */
function walkReadsEveryWrite(string $body, ?array $bound = null): bool
{
    return VariableWrites::walkReadsEvery(resolve(AstParser::class)->parseSource('<?php '.$body), 'd', walkReadsScope($bound));
}

/**
 * The writes to `$d` a body given as source makes that the walk does not read, printed, by how they write.
 *
 * @return array{plain: list<string>, references: list<string>, unseen: list<string>}
 */
function unreadWritesOf(string $body): array
{
    $unread = VariableWrites::unreadWrites(resolve(AstParser::class)->parseSource('<?php '.$body), 'd', walkReadsScope());
    $printed = static fn (Node $node): string => $node instanceof Node\Expr
        ? new Standard()->prettyPrintExpr($node)
        : $node->getType();

    return [
        'plain' => array_map(static fn (array $write): string => $printed($write[0]), $unread['plain']),
        'references' => array_map($printed, $unread['references']),
        'unseen' => array_map($printed, $unread['unseen']),
    ];
}

test('the walk reads every write a statement of its own makes in a form it reads', function (string $body) {
    expect(walkReadsEveryWrite($body))->toBeTrue();
})->with([
    'a whole write' => ['$d = [\'a\' => 1];'],
    'a chain of whole writes, the variable last' => ['$x = $d = [\'a\' => 1];'],
    'a chain of whole writes, the variable first' => ['$d = $x = [\'a\' => 1];'],
    'a += of the variable' => ['$d = [\'a\' => 1]; $d += [\'k\' => 1];'],
    'a literal key' => ['$d = []; $d[\'k\'] = 1; $d[3] = 2;'],
    'a ??= of a literal key' => ['$d = []; $d[\'k\'] ??= 1;'],
    'an append' => ['$d = []; $d[] = 1;'],
    'an unset() of a literal key' => ['$d = [\'k\' => 1]; unset($d[\'k\']);'],
    'by-value reads' => ['$d = [\'a\' => 1]; $n = count($d); $x = $d[\'a\']; foreach ($d as $v) {} $c = compact(\'d\');'],
    'writes in the blocks a statement holds' => ['$d = []; if ($f) { $d[\'k\'] = 1; } else { $d[\'k\'] = 2; } foreach ([1] as $i) { $d[\'m\'] = $i; }'],
    'a chain whose other link writes another variable' => ['$d = []; $d[\'m\'] = $x = 5;'],
    'a callee the engine names that takes it by value' => ['$d = []; $this->peek($d);'],
    'a method PHP sends to __call(), which takes it by value' => ['$d = []; $this->undeclared($d);'],
    'a read in a closure' => ['$d = []; $f = fn () => $d[\'a\'];'],
]);

test('the walk declines every write it does not read', function (string $body) {
    expect(walkReadsEveryWrite($body))->toBeFalse();
})->with([
    // A compound write or an increment of a key (B3's C01 and its `=` twins).
    'a .= of a key after its default' => ['$d = []; $d[\'k\'] ??= 0; $d[\'k\'] .= \'x\';'],
    'a ++ of a key' => ['$d = [\'k\' => 1]; $d[\'k\']++;'],
    'a -- of a key' => ['$d = [\'k\' => 1]; --$d[\'k\'];'],
    'a += of a key' => ['$d = [\'k\' => 1]; $d[\'k\'] += 1;'],
    // A write inside an expression (E01, E05).
    'a key write in a chain' => ['$d = []; $d[\'k\'] ??= \'z\'; $d[\'m\'] = $d[\'k\'] = 5;'],
    'a key write in a condition' => ['$d = []; $d[\'k\'] ??= \'z\'; $f && ($d[\'k\'] = 5);'],
    'a key write in an if condition' => ['$d = []; if ($d[\'k\'] = 5) {}'],
    'a key write in an argument' => ['$d = []; count([$d[\'k\'] = 5]);'],
    'a ??= inside an expression' => ['$d = []; $x = ($d[\'k\'] ??= \'z\');'],
    'a whole write inside an expression' => ['$d = []; $f && ($d = [\'x\' => 1]);'],
    'a foreach writing a key' => ['$d = []; foreach ([1] as $d[\'k\']) {}'],
    // References (C13, C33 and their kin).
    'an & item' => ['$d = []; $refs = [&$d]; $refs[0][\'k\'] = 5;'],
    'an & item of a key' => ['$d = [\'k\' => 1]; $r = [&$d[\'k\']];'],
    'call_user_func_array() with an & item' => ['$d = []; call_user_func_array([$this, \'fillK\'], [&$d]);'],
    'a destructuring that takes references' => ['$d = [\'k\' => 1]; [\'k\' => &$r] = $d; $r = 5;'],
    'a foreach destructuring that takes references' => ['$d = [[1]]; foreach ($d as [&$r]) {}'],
    'an =&' => ['$d = []; $r = &$d;'],
    'a by-reference foreach' => ['$d = [\'k\' => 1]; foreach ($d as &$v) { $v = 5; }'],
    'a by-reference use' => ['$d = []; $f = function () use (&$d) { $d[\'k\'] = 5; };'],
    'a by-reference argument the engine names' => ['$d = []; $this->fillK($d);'],
    'a reference a named callee keeps, before the last whole write' => ['$this->bindRef($d); $d = [\'a\' => 1]; $d[\'k\'] = 1;'],
    'global' => ['global $d; $d[\'k\'] = 1;'],
    'static' => ['static $d = []; $d[\'k\'] = 1;'],
    // A write no scan can see.
    'extract()' => ['$d = []; extract([\'d\' => [\'k\' => 5]]);'],
    'an upper-case, fully qualified extract()' => ['$d = []; \EXTRACT([\'d\' => [\'k\' => 5]]);'],
    'eval' => ['$d = []; eval(\'$d = 1;\');'],
    'include' => ['$d = []; include \'x.php\';'],
    'a variable variable' => ['$d = []; $n = \'d\'; $$n = [\'k\' => 5];'],
    'a goto' => ['$d = []; goto end; $d[\'k\'] = 1; end:'],
    // A callee the engine cannot name (B3's R02, which keeps a reference before the last whole write).
    'an unnamed receiver keeping a reference before the last whole write' => ['$o = $this; $o->bindRef($d); $d = [\'a\' => 1]; $d[\'k\'] = 1; $o->poke();'],
    'an unnamed receiver' => ['$d = []; $o = $this; $o->fillK($d);'],
    'a dynamic method name' => ['$d = []; $m = \'fillK\'; $this->{$m}($d);'],
    'a variable class' => ['$d = []; $c = self::class; $c::fillK($d);'],
    'a closure variable' => ['$d = []; $fn($d);'],
    'a function no one defines' => ['$d = []; undefined_function_r0b($d);'],
    // A key the walk cannot name.
    'a computed key' => ['$d = []; $d[$k] = 1;'],
    'a class-constant key' => ['$d = []; $d[self::KEY] = 1;'],
    'a nested key' => ['$d = [\'a\' => []]; $d[\'a\'][\'b\'] = 1;'],
    'a dynamic unset()' => ['$d = [\'k\' => 1]; unset($d[$k]);'],
    'an unset() of the whole variable' => ['$d = [\'k\' => 1]; unset($d);'],
    // A whole write of another form.
    'a compound whole write' => ['$d = \'a\'; $d .= \'x\';'],
    'a whole ??=' => ['$d ??= [];'],
    'a destructuring' => ['[$d] = [[1]];'],
    'a foreach target' => ['foreach ([[1]] as $d) {}'],
    'a catch variable' => ['try {} catch (Exception $d) {}'],
]);

test('a seed whose literal holds a keyless or computed item is not complete', function (array $bound, string $body, bool $reads) {
    expect(walkReadsEveryWrite($body, $bound))->toBe($reads);
})->with([
    'a keyless merge item (M04)' => [['unnamedKeys' => true], '$d[\'n\'] = 1;', false],
    'a class-constant key (Q05)' => [['unnamedKeys' => true], '$d[\'k\'] ??= \'z\';', false],
    'every key named' => [[], '$d[\'n\'] = 1;', true],
    'a signature beside a named key' => [['type' => '{ b: number; [key: string]: number }'], '$d[\'n\'] = 1;', false],
    'replaced before the walk starts' => [['unnamedKeys' => true], '$d = [\'a\' => 1]; $d[\'n\'] = 1;', true],
    'spread into its own replacement' => [['unnamedKeys' => true], '$d = [...$d, \'a\' => 1];', false],
]);

// A plain write off the statements the walk reads cannot reach the read; a reference anywhere in the body can.
test('the walk reads every write among the statements it walks, and no reference anywhere in the body', function () {
    $parsed = resolve(AstParser::class)->parseSource('<?php $d = []; $d[\'k\'] .= \'x\'; $d = [\'a\' => 1]; $d[\'b\'] = 2;');
    $reference = resolve(AstParser::class)->parseSource('<?php $r = &$d; $d = [\'a\' => 1]; $d[\'b\'] = 2;');

    expect(VariableWrites::walkReadsEvery($parsed, 'd', walkReadsScope(), array_slice($parsed, 2)))->toBeTrue()
        ->and(VariableWrites::walkReadsEvery($parsed, 'd', walkReadsScope()))->toBeFalse()
        ->and(VariableWrites::walkReadsEvery($reference, 'd', walkReadsScope(), array_slice($reference, 1)))->toBeFalse();
});

// The caller's reference may write a by-reference parameter where the body never looks, as a callback holding it does.
test('the walk reads no write of a by-reference parameter, whatever the body writes', function () {
    $body = resolve(AstParser::class)->parseSource('<?php $d[\'n\'] = 1;');
    $scope = walkReadsScope();
    $scope->referenceParameters['d'] = true;

    expect(VariableWrites::walkReadsEvery($body, 'd', $scope))->toBeFalse()
        ->and(VariableWrites::walkReadsEvery($body, 'd', walkReadsScope()))->toBeTrue();
});

test('each write the walk does not read is plain, a reference, or unseen', function () {
    expect(unreadWritesOf('$d = []; $d[\'k\'] = 0; $d[\'k\'] .= \'x\'; $r = &$d; $refs = [&$d]; extract([]); sort($d); $this->fillK($d);'))
        ->toBe([
            'plain' => ['$d[\'k\'] .= \'x\'', '\\sort($d)'],
            'references' => ['$r =& $d', '$this->fillK($d)', 'ArrayItem'],
            'unseen' => ['\\extract([])'],
        ]);
});

// The scan skips a plain variable, which holds no node, but one whose name is computed may hold a write.
test('finds a write in the name of a variable variable', function () {
    expect(unreadWritesOf('$d = []; $x = ${$d[\'k\'] = \'n\'};')['plain'])->toBe(['$d[\'k\'] = \'n\'']);
});

// The walk asks for the writes of one statement once it has read it, so each sits at the innermost it reads.
test('places each plain unread write at the innermost statement the walk reads', function () {
    $source = <<<'PHP'
        <?php
        sort($d);
        $d['k'] = 1;
        if (preg_match('/h/', 'hi', $d['k'])) { $d['k'] .= 'x'; } elseif ($b) { $d[$x] = 1; }
        foreach ([1] as $d['v']) { rsort($d); }
        while (array_pop($d)) { { shuffle($d); } }
        try { $x = $d['k'] = 5; } catch (Exception $d) { usort($d, 'strcmp'); } finally { [$d] = [[]]; }
        switch (array_shift($d)) { case $d['n']++: $d['n']--; }
        declare(ticks=1) { settype($d, 'array'); }
        $r = &$d; $e['k'] .= 'x';
        PHP;
    $sites = VariableWrites::unreadSites(resolve(AstParser::class)->parseSource($source), 'd', walkReadsScope());
    $placed = [];

    foreach ($sites as $offset => $nodes) {
        foreach ($nodes as $node) {
            $line = strtok(substr($source, $offset), PHP_EOL);
            $placed[] = [substr($line, 0, 12), $node instanceof Node\Expr ? new Standard()->prettyPrintExpr($node) : $node->getType()];
        }
    }

    expect($placed)->toBe([
        ['sort($d);', '\\sort($d)'],
        ['if (preg_mat', '\\preg_match(\'/h/\', \'hi\', $d[\'k\'])'],
        ['$d[\'k\'] .= \'', '$d[\'k\'] .= \'x\''],
        ['$d[$x] = 1; ', '$d[$x] = 1'],
        ['foreach ([1]', 'Stmt_Foreach'],
        ['rsort($d); }', '\\rsort($d)'],
        ['while (array', '\\array_pop($d)'],
        ['shuffle($d);', '\\shuffle($d)'],
        ['$x = $d[\'k\']', '$d[\'k\'] = 5'],
        ['try { $x = $', 'Stmt_Catch'],
        ['usort($d, \'s', '\\usort($d, \'strcmp\')'],
        ['[$d] = [[]];', '[$d] = [[]]'],
        ['switch (arra', '\\array_shift($d)'],
        ['switch (arra', '$d[\'n\']++'],
        ['$d[\'n\']--; }', '$d[\'n\']--'],
        ['declare(tick', '\\settype($d, \'array\')'],
    ]);
});

// A write the walk does not read counts against a read only where it may run first; a plain one never does.
test('finds an unseen or reference write that may run before a read', function (string $body, bool $runs) {
    $source = '<?php '.$body;
    $stmts = resolve(AstParser::class)->parseSource($source);
    $read = new NodeFinder()->findFirst(
        $stmts,
        static fn (Node $node): bool => $node instanceof Variable && $node->name === 'd'
            && $node->getStartFilePos() > strpos($source, 'return'),
    );

    expect($read)->toBeInstanceOf(Variable::class)
        ->and(VariableWrites::unreadWriteRunsBefore($stmts, $read, 'd', walkReadsScope()))->toBe($runs);
})->with([
    'extract() before the read' => ['extract([]); return $d;', true],
    'a reference before the read' => ['$r = &$d; return $d;', true],
    'extract() after the read' => ['if ($c) { return $d; } extract([]);', false],
    'a plain write before the read' => ['$d = []; return $d;', false],
]);
