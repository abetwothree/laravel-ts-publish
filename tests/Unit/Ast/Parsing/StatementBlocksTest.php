<?php

declare(strict_types=1);

use AbeTwoThree\LaravelTsPublish\Ast\Analysis\VariableWrites;
use AbeTwoThree\LaravelTsPublish\Ast\Parsing\AstParser;
use AbeTwoThree\LaravelTsPublish\Ast\Parsing\StatementBlocks;
use PhpParser\Node;
use PhpParser\Node\ArrayItem;
use PhpParser\Node\Expr\Assign;
use PhpParser\Node\Expr\Variable;
use PhpParser\Node\Scalar\String_;
use PhpParser\Node\Stmt;
use PhpParser\Node\Stmt\Expression;
use PhpParser\NodeFinder;
use PhpParser\PrettyPrinter\Standard;

/**
 * The statements pathTo() finds before the read of `$m` a body's `'row' => $m` item makes, each printed on one line;
 * null where it declines.
 *
 * @return list<string>|null
 */
function blockPathTo(string $body): ?array
{
    /** @var list<Stmt> $stmts */
    $stmts = new AstParser()->parseSource('<?php '.$body);
    $item = new NodeFinder()->findFirst($stmts, static fn (Node $node): bool => $node instanceof ArrayItem
        && $node->key instanceof String_ && $node->key->value === 'row');
    $read = $item instanceof ArrayItem && $item->value instanceof Variable ? $item->value : null;

    if ($read === null) {
        throw new LogicException('The body reads no `row`.');
    }

    $path = StatementBlocks::pathTo(
        $read,
        'm',
        $stmts,
        static fn (array $nodes): bool => array_any(VariableWrites::of($nodes), static fn (array $write): bool => $write[0] === 'm'),
        static fn (Stmt $stmt): bool => $stmt instanceof Expression && $stmt->expr instanceof Assign
            && $stmt->expr->var instanceof Variable && $stmt->expr->var->name === 'm',
    );

    return $path === null ? null : array_map(
        static fn (Stmt $stmt): string => (string) preg_replace('/\s+/', ' ', new Standard()->prettyPrint([$stmt])),
        $path,
    );
}

it('reads the statements before a block that does not write the local, as the walk always has', function () {
    expect(blockPathTo('$m = ["a" => 1]; if ($f) { $x = 1; return ["row" => $m]; }'))->toBe(['$m = ["a" => 1];']);
});

it('enters the branch, try body, loop body or case holding a read that writes the local', function (string $body, array $path) {
    expect(blockPathTo($body))->toBe($path);
})->with([
    'if' => ['$m = ["a" => 1]; if ($f) { $m["b"] = 2; return ["row" => $m]; }', ['$m = ["a" => 1];', '$m["b"] = 2;']],
    'elseif' => [
        'if ($g) { $m = [1]; } elseif ($f) { $m = ["a" => 1]; $m["b"] = 2; return ["row" => $m]; }',
        ['$m = ["a" => 1];', '$m["b"] = 2;'],
    ],
    'else' => ['if ($g) { $m = [1]; } else { $m = ["a" => 1]; return ["row" => $m]; }', ['$m = ["a" => 1];']],
    'try body' => ['try { $m = ["a" => 1]; $this->f(); return ["row" => $m]; } catch (E $e) {}', ['$m = ["a" => 1];', '$this->f();']],
    'foreach body written whole first' => [
        'foreach ($rows as $r) { $m = ["d" => $r]; $m["k"] = 1; return ["row" => $m]; }',
        ['$m = ["d" => $r];', '$m["k"] = 1;'],
    ],
    'for body' => ['for ($i = 0; $i < 2; $i++) { $m = ["i" => $i]; return ["row" => $m]; }', ['$m = ["i" => $i];']],
    'while body past a head that writes another variable' => [
        'while ($r = $this->next()) { $m = ["r" => $r]; return ["row" => $m]; }',
        ['$m = ["r" => $r];'],
    ],
    'do body' => ['do { $m = ["a" => 1]; if ($f) { return ["row" => $m]; } } while ($g);', ['$m = ["a" => 1];']],
    'switch case written whole first' => [
        'switch ($p) { case "x": $m = ["a" => 1]; return ["row" => $m]; default: $m = []; }',
        ['$m = ["a" => 1];'],
    ],
    'nested blocks' => [
        '$m = []; if ($f) { foreach ($rows as $r) { $m = ["d" => $r]; if ($g) { $m["k"] = 1; return ["row" => $m]; } } }',
        ['$m = [];', '$m = ["d" => $r];', '$m["k"] = 1;'],
    ],
    'a block whose write follows the read' => [
        '$m = ["a" => 1]; if ($f) { $out = ["row" => $m]; $m["b"] = 2; return $out; }',
        ['$m = ["a" => 1];'],
    ],
]);

it('declines where an expression the path evaluates may write the local', function (string $body) {
    expect(blockPathTo($body))->toBeNull();
})->with([
    'an if condition' => ['if ($m = $this->f()) { $m["z"] = 1; return ["row" => $m]; }'],
    'an elseif past a writing if condition' => ['if (($m = ["b" => 2]) === []) { return []; } elseif ($f) { $m["c"] = 3; return ["row" => $m]; }'],
    'a while head' => ['while ($m = $this->f()) { $m = ["a" => 1]; return ["row" => $m]; }'],
    'a for head' => ['for ($m = []; $f; ) { $m = ["a" => 1]; return ["row" => $m]; }'],
    'a foreach target' => ['foreach ($rows as $m) { $m = ["a" => 1]; return ["row" => $m]; }'],
    'a foreach key' => ['foreach ($rows as $m => $r) { $m = ["a" => $r]; return ["row" => $m]; }'],
    'a switch subject' => ['switch ($m = $this->f()) { default: $m = ["a" => 1]; return ["row" => $m]; }'],
    'a case expression' => ['switch (true) { case $f: $m = ["a" => 1]; return ["row" => $m]; case ($m = []) === []: break; }'],
]);

it('declines a loop body or case with no whole write of the local among its own statements before the read', function (string $body) {
    expect(blockPathTo($body))->toBeNull();
})->with([
    'a loop body written by key only' => ['$m = ["a" => 1]; foreach ($rows as $r) { $m["k"] = $r; return ["row" => $m]; }'],
    'a loop body whose whole write only sometimes runs' => [
        '$m = ["n" => 1]; foreach ($rows as $r) { if ($r) { $m = ["n" => 2]; } $m["k"] = 1; return ["row" => $m]; }',
    ],
    'a loop body written whole after the read' => ['foreach ($rows as $r) { $out = ["row" => $m]; $m = ["a" => 1]; }'],
    'a case reached by fall-through' => ['$m = []; switch ($p) { case "x": $m = ["x" => 1]; case "y": $m["y"] = 2; return ["row" => $m]; }'],
]);

it('declines a block kind it does not enter, or a statement on the path it does not pass', function (string $body) {
    expect(blockPathTo($body))->toBeNull();
})->with([
    'a catch' => ['try { $f(); } catch (E $e) { $m = ["a" => 1]; return ["row" => $m]; }'],
    'a finally' => ['try { $f(); } finally { $m = ["a" => 1]; return ["row" => $m]; }'],
    'a bare block' => ['if ($f) { { $m = ["a" => 1]; return ["row" => $m]; } }'],
    'a by-reference foreach' => ['foreach ($rows as &$r) { $m = ["a" => $r]; return ["row" => $m]; }'],
    'a goto on the path' => ['if ($f) { $m = ["a" => 1]; goto end; $m["b"] = 2; end: return ["row" => $m]; }'],
    'a static on the path' => ['if ($f) { static $s = 1; $m = ["a" => $s]; return ["row" => $m]; }'],
    'a read inside the statement that writes the local' => ['if ($f) { $m = ["a" => 1]; $m["b"] = ["row" => $m]; }'],
]);

// A call of `f()` and the read of `$m` an item `'row' => $m` makes: two branches of one `if` never both run, and a
// block that always exits, holding no `break` or `continue` at any depth, never runs before a read past it.
it('finds whether a node may run before a read', function (string $body, bool $before) {
    /** @var list<Stmt> $stmts */
    $stmts = new AstParser()->parseSource('<?php '.$body);
    $finder = new NodeFinder;
    $call = $finder->findFirst($stmts, static fn (Node $node): bool => $node instanceof Node\Expr\FuncCall
        && $node->name instanceof Node\Name && $node->name->toString() === 'f');
    $item = $finder->findFirst($stmts, static fn (Node $node): bool => $node instanceof ArrayItem
        && $node->key instanceof String_ && $node->key->value === 'row');

    if ($call === null || ! $item instanceof ArrayItem) {
        throw new LogicException('The body calls no `f()` or reads no `row`.');
    }

    expect(StatementBlocks::mayRunBefore($stmts, $call, $item->value))->toBe($before);
})->with([
    'an earlier statement' => ['f($m); $x = [\'row\' => $m];', true],
    'a later statement' => ['$x = [\'row\' => $m]; f($m);', false],
    'an earlier statement in the same block' => ['if ($c) { f($m); $x = [\'row\' => $m]; }', true],
    'a later statement in the same block' => ['if ($c) { $x = [\'row\' => $m]; f($m); }', false],
    'a branch before the read' => ['if ($c) { f($m); } $x = [\'row\' => $m];', true],
    'another branch of the same if' => ['if ($c) { f($m); } else { $x = [\'row\' => $m]; }', false],
    'an elseif of the same if' => ['if ($c) { $x = [\'row\' => $m]; } elseif ($d) { f($m); }', false],
    'the condition of the if holding the read' => ['if (f($m)) { $x = [\'row\' => $m]; }', true],
    'a case a case falls through from' => ['switch ($c) { case 1: f($m); case 2: $x = [\'row\' => $m]; }', true],
    'a try whose catch reads' => ['try { f($m); } catch (\Exception) { $x = [\'row\' => $m]; }', true],
    'a loop body past the read' => ['foreach ($l as $i) { $x = [\'row\' => $m]; f($m); }', true],
    'a branch that returns before the read' => ['if ($c) { f($m); return 1; } $x = [\'row\' => $m];', false],
    'a branch that throws before the read' => ['if ($c) { f($m); throw new \Exception; } $x = [\'row\' => $m];', false],
    'a case that returns before the read' => ['switch ($c) { case 1: f($m); return 1; case 2: $x = [\'row\' => $m]; }', false],
    'a branch that returns holding the read' => ['if ($c) { f($m); $x = [\'row\' => $m]; return 1; }', true],
    'a branch that returns past a break' => ['if ($c) { foreach ($l as $i) { break; } f($m); return 1; } $x = [\'row\' => $m];', true],
    'a branch that returns in a try with a catch' => ['try { if ($c) { f($m); return 1; } } catch (\Exception) {} $x = [\'row\' => $m];', true],
]);
