<?php

declare(strict_types=1);

use AbeTwoThree\LaravelTsPublish\Analyzers\ResourceAstAnalyzer;
use AbeTwoThree\LaravelTsPublish\Ast\Arrays\Build\ArrayWalk;
use AbeTwoThree\LaravelTsPublish\Ast\Arrays\Build\DoubtEffect;
use AbeTwoThree\LaravelTsPublish\Ast\Arrays\Build\WalkDoubt;
use AbeTwoThree\LaravelTsPublish\Ast\Arrays\Build\WalkProvenance;
use AbeTwoThree\LaravelTsPublish\Ast\Parsing\AstParser;
use Illuminate\Http\Resources\Json\JsonResource;
use PhpParser\Node;
use PhpParser\Node\Expr\AssignOp\Coalesce;
use PhpParser\Node\Expr\Variable;
use PhpParser\PrettyPrinter\Standard;

/**
 * The resource each walked body runs on: a key constant, an array property, and helpers by value and by reference.
 */
class WalkProvenanceResource extends JsonResource
{
    public const string K = 'n';

    /** @var array<string, int> */
    protected array $cfg = ['c' => 1];

    /**
     * Write an int through a reference.
     */
    protected function setInt(mixed &$value): void
    {
        $value = 5;
    }

    /**
     * Hand back a value taken by value.
     */
    protected function handBack(mixed $value): mixed
    {
        return $value;
    }
}

/**
 * An analyzer that keeps what the walk of `$m` records: before each top-level statement and after the last.
 */
final class WalkProvenanceHost extends ResourceAstAnalyzer
{
    /** @var list<WalkProvenance> */
    public array $records = [];

    /** Whether each `$m['…'] ??= …` the walk passes at the top level mints a seal, as a fill on a lacking key does. */
    public bool $mints = false;

    /**
     * Walk `$m` over a body, or over some of its statements, keeping what it records.
     *
     * @param  array<Node\Stmt>  $body
     * @param  array<Node\Stmt>|null  $walked
     */
    public function walk(array $body, ?array $walked = null): void
    {
        $this->seedVarBindings(null, $body);
        $this->resolveVariableReturnAnalysis($walked ?? $body, 'm');
    }

    /**
     * Walk to one read of `$m` inside a block of a body, keeping what it records.
     *
     * @param  array<Node\Stmt>  $body
     */
    public function readIn(Variable $read, array $body): void
    {
        $this->seedVarBindings(null, $body);
        $this->walkedLocal($read, $body);
    }

    /**
     * Keep the record before each top-level statement and after the last, minting a seal past each fill where asked.
     */
    protected function collectVariableArrayAssignments(
        array $stmts,
        string $varName,
        bool $isConditional,
        ArrayWalk $walk,
        bool $topLevel = true,
        bool $nested = false,
    ): void {
        if ($nested || $varName !== 'm') {
            parent::collectVariableArrayAssignments($stmts, $varName, $isConditional, $walk, $topLevel, $nested);

            return;
        }

        foreach ($stmts as $stmt) {
            $this->records[] = $walk->provenance();
            parent::collectVariableArrayAssignments([$stmt], $varName, $isConditional, $walk, $topLevel, $nested);

            if ($this->mints && $stmt instanceof Node\Stmt\Expression && $stmt->expr instanceof Coalesce) {
                $key = $stmt->expr->var->dim->value;
                $mint = function () use ($key): void {
                    $this->provenance = $this->provenance->sealed(count($this->provenance->minted) + 1, $key, false);
                };
                $mint->call($walk);
            }
        }

        $this->records[] = $walk->provenance();
    }
}

/**
 * The host that walked `$m` over a body given as source.
 */
function provenanceHost(string $body, bool $mints = false): WalkProvenanceHost
{
    $host = new WalkProvenanceHost(new ReflectionClass(WalkProvenanceResource::class));
    $host->mints = $mints;
    $host->walk(resolve(AstParser::class)->parseSource('<?php '.$body));

    return $host;
}

/**
 * The record the walk of `$m` over a body ends with.
 */
function walkedRecord(string $body, bool $mints = false): WalkProvenance
{
    $records = provenanceHost($body, $mints)->records;

    return $records[array_key_last($records)];
}

/**
 * A doubt in one line: its effect, then what narrows it, then the keys it spares.
 */
function doubtLabel(WalkDoubt $doubt): string
{
    return implode(' ', array_filter([
        $doubt->effect->name,
        $doubt->numbered ? 'numbered' : null,
        $doubt->sticky ? 'sticky' : null,
        $doubt->key,
        $doubt->stored === null ? null : 'to '.$doubt->stored,
        $doubt->spares === [] ? null : 'but '.implode(',', $doubt->spares),
    ], static fn (?string $part): bool => $part !== null));
}

/**
 * Each distinct doubt of a record, as doubtLabel() spells it, in record order.
 *
 * @return list<string>
 */
function doubtLabels(WalkProvenance $record): array
{
    return array_values(array_unique(array_map(doubtLabel(...), $record->doubts)));
}

/**
 * The source of each doubt's site, in record order.
 *
 * @return list<string>
 */
function doubtSites(WalkProvenance $record): array
{
    return array_map(static fn (WalkDoubt $doubt): string => $doubt->site instanceof Node\Expr
        ? new Standard()->prettyPrintExpr($doubt->site)
        : $doubt->site->getType(), $record->doubts);
}

describe('a doubt', function () {
    it('covers every key but those it spares, or the one it names', function () {
        $any = new WalkDoubt(new Variable('m'), DoubtEffect::Adds, spares: ['a']);
        $named = new WalkDoubt(new Variable('m'), DoubtEffect::Retypes, 'k');

        expect($any->covers('a'))->toBeFalse()
            ->and($any->covers('k'))->toBeTrue()
            ->and($named->covers('k'))->toBeTrue()
            ->and($named->covers('a'))->toBeFalse();
    });

    it('covers only the keys PHP stores as an int where it is numbered', function () {
        $numbered = new WalkDoubt(new Variable('m'), DoubtEffect::Adds, numbered: true);

        expect($numbered->covers('3'))->toBeTrue()
            ->and($numbered->covers('-3'))->toBeTrue()
            ->and($numbered->covers('03'))->toBeFalse()
            ->and($numbered->covers('k'))->toBeFalse();
    });

    it('spares a key written whole after it, unless it is sticky', function () {
        $doubt = new WalkDoubt(new Variable('m'), DoubtEffect::Whole);
        $named = new WalkDoubt(new Variable('m'), DoubtEffect::Retypes, 'k');
        $sticky = new WalkDoubt(new Variable('m'), DoubtEffect::Whole, sticky: true);

        expect($doubt->sparing('k')->covers('k'))->toBeFalse()
            ->and($doubt->sparing('k')->covers('a'))->toBeTrue()
            ->and($doubt->sparing('k')->sparing('k')->spares)->toBe(['k'])
            ->and($named->sparing('k')->covers('k'))->toBeFalse()
            ->and($sticky->sparing('k')->covers('k'))->toBeTrue();
    });
});

describe('the record', function () {
    it('is complete until a doubt is recorded, and lacks nothing unread on a key only a removal may touch', function () {
        $record = new WalkProvenance;
        $removes = $record->doubted(new WalkDoubt(new Variable('m'), DoubtEffect::Removes));
        $adds = $record->doubted(new WalkDoubt(new Variable('m'), DoubtEffect::Adds, spares: ['a']));

        expect($record->complete())->toBeTrue()
            ->and($record->lacksUnread('k'))->toBeTrue()
            ->and($removes->complete())->toBeFalse()
            ->and($removes->lacksUnread('k'))->toBeTrue()
            ->and($removes->doubtsOn('k'))->toHaveCount(1)
            ->and($adds->lacksUnread('k'))->toBeFalse()
            ->and($adds->lacksUnread('a'))->toBeTrue()
            ->and($adds->doubtsOn('a'))->toBe([]);
    });

    it('starts unknown as one whole doubt that a replacement ends', function () {
        $start = WalkProvenance::unknownStart(new Variable('m'));

        expect(doubtLabels($start))->toBe(['Whole'])
            ->and($start->lacksUnread('k'))->toBeFalse()
            ->and($start->replaced(false)->complete())->toBeTrue();
    });

    it('outlives a replacement only in its sticky doubts', function () {
        $record = new WalkProvenance([
            new WalkDoubt(new Variable('a'), DoubtEffect::Adds),
            new WalkDoubt(new Variable('b'), DoubtEffect::Whole, sticky: true),
        ]);

        expect(doubtLabels($record->replaced(false)))->toBe(['Whole sticky']);
    });

    it('records a doubt once, keeping only the keys each recording spares', function () {
        $site = new Variable('m');
        $record = new WalkProvenance()
            ->doubted(new WalkDoubt($site, DoubtEffect::Adds, spares: ['a', 'b']))
            ->doubted(new WalkDoubt($site, DoubtEffect::Adds, spares: ['b', 'c']))
            ->doubted(new WalkDoubt($site, DoubtEffect::Retypes));

        expect(doubtLabels($record))->toBe(['Adds but b', 'Retypes']);
    });

    it('joins every path\'s doubts, sparing only what each path spares', function () {
        $site = new Variable('m');
        $before = new WalkProvenance()->doubted(new WalkDoubt($site, DoubtEffect::Adds));
        $left = $before->sparing('a', false)->sparing('k', false);
        $right = $before->sparing('k', false)->doubted(new WalkDoubt(new Variable('x'), DoubtEffect::Removes));

        expect(doubtLabels(WalkProvenance::joined($left, $right)))->toBe(['Adds but k', 'Removes'])
            ->and(doubtLabels(WalkProvenance::joined($left, $before->replaced(false))))->toBe(['Adds but a,k'])
            ->and(WalkProvenance::joined($left))->toEqual($left)
            ->and(WalkProvenance::joined())->toEqual(new WalkProvenance);
    });

    it('drops the seals of the key a write fixes, and every seal at a replacement', function () {
        $record = new WalkProvenance()->sealed(1, 'k', false)->sealed(2, 'j', false)->sealed(3, 'k', true);

        expect($record->seals)->toBe([1 => 'k', 2 => 'j', 3 => 'k'])
            ->and($record->minted)->toBe([1, 2])
            ->and($record->inherited)->toBe([3])
            ->and($record->sparing('k', false)->seals)->toBe([2 => 'j'])
            ->and($record->sparing('other', false)->seals)->toBe($record->seals)
            ->and($record->replaced(false)->seals)->toBe([]);
    });

    it('keeps a seal on the whole value past a key write, which leaves every other key it claims', function () {
        $record = new WalkProvenance()->sealed(1, '*', true);

        expect($record->sparing('k', false)->seals)->toBe([1 => '*'])
            ->and($record->replaced(false)->seals)->toBe([]);
    });

    it('registers a dropped seal only where the statement that dropped it may have read it', function () {
        $record = new WalkProvenance()->sealed(1, 'k', false)->sealed(2, 'j', false);

        expect($record->toRegister())->toBe([1, 2])
            ->and($record->replaced(true)->toRegister())->toBe([1, 2])
            ->and($record->replaced(true)->seals)->toBe([])
            ->and($record->replaced(false)->toRegister())->toBe([])
            ->and($record->sparing('k', true)->toRegister())->toBe([1, 2])
            ->and($record->sparing('k', false)->toRegister())->toBe([2]);
    });

    it('retires an inherited seal only where every path dropped it and none carried it', function () {
        $record = new WalkProvenance()->sealed(1, '*', true)->sealed(2, '*', true);
        $dropped = $record->replaced(false);

        expect($record->toRetire())->toBe([])
            ->and($record->toRegister())->toBe([])
            ->and($dropped->toRetire())->toBe([1, 2])
            ->and($record->replaced(true)->toRetire())->toBe([])
            ->and(WalkProvenance::joined($dropped, $record)->toRetire())->toBe([])
            ->and(WalkProvenance::joined($dropped, $record->replaced(true))->toRetire())->toBe([])
            ->and(WalkProvenance::joined($dropped, $dropped)->toRetire())->toBe([1, 2]);
    });

    it('keeps past a join each seal a path holds, and registers each one a path holds or carries', function () {
        $before = new WalkProvenance()->sealed(1, 'k', false);
        $joined = WalkProvenance::joined($before->sparing('k', false), $before, $before->sealed(2, 'j', false));

        expect($joined->seals)->toBe([1 => 'k', 2 => 'j'])
            ->and($joined->toRegister())->toBe([1, 2])
            ->and(WalkProvenance::joined($before->sparing('k', true), $before->sparing('k', false))->toRegister())->toBe([1]);
    });
});

// One row per write form: what the walk records where the statement stands at the top level, then inside an `if` with
// no `else`, whose other path keeps the record from before it.
it('records each write form\'s doubt', function (string $write, array $top, array $nested) {
    $start = '$m = [\'a\' => 1, \'n\' => 1]; ';

    expect(doubtLabels(walkedRecord($start.$write.' return $m;')))->toBe($top)
        ->and(doubtLabels(walkedRecord($start.'if ($this->resource->on) { '.$write.' } return $m;')))->toBe($nested);
})->with([
    'a whole write of named keys' => ['$m = [\'b\' => 2];', [], []],
    'a whole write of a constant key' => ['$m = [self::K => 2];', [], []],
    'a whole write of a helper\'s array' => ['$m = $this->cfg;', ['Whole'], ['Whole']],
    'a whole write of a value that may name no key' => ['$m = [$this->mergeWhen(true, [\'b\' => 1])];', ['Whole'], ['Whole']],
    'a whole write of a key it cannot name' => ['$m = [$this->resource->pick => 2];', ['Whole'], ['Whole']],
    'a whole write of a reference' => ['$m = [\'b\' => &$x];', ['Whole'], ['Whole']],
    'a whole write it cannot read' => ['$m = $this->resource->toArray();', ['Whole'], ['Whole']],
    'a + the variable follows' => ['$m = $this->resource->toArray() + $m;', ['Whole'], ['Whole']],
    'a call on the variable' => ['$m = $this->handBack($m);', ['Whole'], ['Whole']],
    'Arr::prepend() on the variable' => ['$m = \\Illuminate\\Support\\Arr::prepend($m, 1);', ['Whole'], ['Whole']],
    'array_merge() on the variable' => ['$m = array_merge($m, $this->resource->toArray());', ['Whole'], ['Whole']],
    'array_filter() on the variable' => ['$m = array_filter($m);', ['Whole'], ['Whole']],
    'a spread of the variable' => ['$m = [...$m, ...$this->resource->toArray()];', ['Whole'], ['Whole']],
    'a spread of the variable beside a named key' => ['$m = [...$m, \'b\' => 2];', ['Whole'], ['Whole']],
    'a + the variable leads' => ['$m = $m + $this->resource->toArray();', ['Adds but a,n'], ['Adds but a,n']],
    'a += of named keys' => ['$m += [\'b\' => 2];', [], []],
    'a += it cannot read' => ['$m += $this->resource->toArray();', ['Adds but a,n'], ['Adds but a,n']],
    'a += of a property' => ['$m += $this->cfg;', ['Adds but a,n'], ['Adds but a,n']],
    'a named key' => ['$m[\'k\'] = \'y\';', [], []],
    'a constant key' => ['$m[self::K] = 1;', [], []],
    '??= on a held key' => ['$m[\'n\'] ??= \'z\';', [], []],
    '??= on a held constant key' => ['$m[self::K] ??= 1;', [], []],
    '+= on a held key' => ['$m[\'n\'] += 1;', [], []],
    '.= on a held key' => ['$m[\'n\'] .= \'x\';', [], []],
    '++ on a held key' => ['$m[\'n\']++;', [], []],
    '-- before a held key' => ['--$m[\'n\'];', [], []],
    'a compound write no rule types' => ['$m[\'n\'] &= $this->resource->pick;', ['Whole'], ['Whole']],
    'a nested key' => ['$m[\'a\'][\'b\'] = 1;', ['Adds but a,n', 'Retypes'], ['Adds but a,n', 'Retypes']],
    '.= on a key it does not hold' => ['$m[\'q\'] .= \'x\';', ['Adds but a,n', 'Retypes'], ['Adds but a,n', 'Retypes']],
    '++ on a key it does not hold' => ['$m[\'q\']++;', ['Adds but a,n', 'Retypes'], ['Adds but a,n', 'Retypes']],
    '??= on a key it does not hold' => ['$m[\'q\'] ??= 1;', ['Adds but a,n', 'Retypes'], ['Adds but a,n', 'Retypes']],
    'a key it cannot name, of a literal' => ['$m[$this->resource->pick] = 1;', ['Adds but a,n', 'Retypes to number'], ['Adds but a,n', 'Retypes to number']],
    'a key it cannot name, of null' => ['$m[$this->resource->pick] = null;', ['Adds but a,n', 'Retypes to null'], ['Adds but a,n', 'Retypes to null']],
    'a key it cannot name, of another value' => ['$m[$this->resource->pick] = $this->handBack(1);', ['Adds but a,n', 'Retypes'], ['Adds but a,n', 'Retypes']],
    'an append' => ['$m[] = \'x\';', ['Adds but a,n', 'Retypes to string'], ['Adds but a,n', 'Retypes to string']],
    'a key spelled around a value' => ['$m["p_{$this->resource->pick}"] = 1;', ['Whole'], ['Whole']],
    'array_push()' => ['array_push($m, 1);', ['Adds numbered'], ['Adds numbered']],
    'array_unshift()' => ['array_unshift($m, 1);', ['Adds numbered', 'Whole'], ['Adds numbered', 'Whole']],
    'unset() of a named key' => ['unset($m[\'n\']);', [], []],
    'unset() of a key it cannot name' => ['unset($m[$this->resource->pick]);', ['Removes'], ['Removes']],
    'unset() of the variable' => ['unset($m);', ['Removes'], ['Removes']],
    'unset() inside a key' => ['unset($m[\'a\'][\'b\']);', ['Removes', 'Whole'], ['Removes', 'Whole']],
    'a statement that only reads it' => ['$x = $m[\'a\'];', [], []],
]);

it('reads a key a local names as the key it holds', function () {
    expect(doubtLabels(walkedRecord('$key = \'n\'; $m = [\'a\' => 1]; $m[$key] = 1; return $m;')))->toBe([]);
});

// A key spelled around a value is no one key, so no write of it lands, built on its own value or not.
it('doubts everything past each write of a key spelled around a value', function (string $write) {
    $record = walkedRecord('$m = [\'a\' => 1]; $m["p_{$this->resource->pick}"] = 1; '.$write.' return $m;');

    expect(doubtLabels($record))->toBe(['Whole'])
        ->and(doubtSites($record))->toBe(['$m["p_{$this->resource->pick}"] = 1', rtrim($write, ';')]);
})->with([
    '??=' => ['$m["p_{$this->resource->pick}"] ??= 2;'],
    '.=' => ['$m["p_{$this->resource->pick}"] .= \'x\';'],
]);

// A read in a block takes a value only as the walk reads it, so a key given a local a reference may write stays unread.
it('doubts everything past a key write a block read holds unread', function () {
    $host = new WalkProvenanceHost(new ReflectionClass(WalkProvenanceResource::class));
    $stmts = resolve(AstParser::class)->parseSource(
        '<?php if ($this->resource->on) { $o = [\'x\' => 1]; $r = &$o; $m = [\'a\' => 1]; $m[\'k\'] = $o; return [\'v\' => $m]; }',
    );
    $host->readIn($stmts[0]->stmts[4]->expr->items[0]->value, $stmts);

    expect(doubtLabels($host->records[array_key_last($host->records)]))->toBe(['Whole']);
});

it('spares each key an unconditional write fixes, and none a write that may not run does', function () {
    $start = '$m = [\'a\' => 1]; $m[$this->resource->pick] = 1; ';
    $fix = '$m[\'k\'] = \'y\';';

    expect(doubtLabels(walkedRecord($start.$fix.' return $m;')))->toBe(['Adds but a,k', 'Retypes to number but k'])
        ->and(doubtLabels(walkedRecord($start.'if ($this->resource->on) { '.$fix.' } return $m;')))->toBe(['Adds but a', 'Retypes to number'])
        ->and(doubtLabels(walkedRecord($start.'switch ($this->resource->on) { case 1: '.$fix.' } return $m;')))->toBe(['Adds but a', 'Retypes to number'])
        ->and(doubtLabels(walkedRecord($start.'if ($this->resource->on) { '.$fix.' } else { '.$fix.' } return $m;')))->toBe(['Adds but a,k', 'Retypes to number but k']);
});

it('ends the doubts before a replacement that always runs, and keeps them past one that may not', function (string $replace, array $top) {
    $start = '$m = [\'a\' => 1]; $m[$this->resource->pick] = 1; ';
    $before = ['Adds but a', 'Retypes to number'];

    expect(doubtLabels(walkedRecord($start.$replace.' return $m;')))->toBe($top)
        ->and(doubtLabels(walkedRecord($start.'if ($this->resource->on) { '.$replace.' } return $m;')))->toBe([...$before, ...$top])
        ->and(doubtLabels(walkedRecord($start.'switch ($this->resource->on) { case 1: '.$replace.' } return $m;')))->toBe([...$before, ...$top]);
})->with([
    'named keys' => ['$m = [\'b\' => $m[\'a\']];', []],
    'a value it reads' => ['$m = $this->handBack([\'b\' => $m[\'a\']]);', ['Whole']],
    'a value it cannot read' => ['$m = $this->resource->toArray();', ['Whole']],
    'a merge' => ['$m = array_merge($m, $this->cfg);', ['Whole']],
]);

it('keeps the doubts before a write that keeps every key held', function () {
    expect(doubtLabels(walkedRecord('$m = [\'a\' => 1]; $m[$this->resource->pick] = 1; $m = $m + $this->resource->toArray(); return $m;')))
        ->toBe(['Adds but a', 'Retypes to number']);
});

// A removal may take a key the walk still holds, which a later write may then add back.
it('spares no key an earlier removal may have taken', function () {
    expect(doubtLabels(walkedRecord('$m = [\'a\' => 1]; unset($m[$this->resource->pick]); $m[\'k\'] = 1; $m += $this->resource->toArray(); return $m;')))
        ->toBe(['Removes but k', 'Adds but k']);
});

it('joins a body that returns the variable, and leaves out one that returns or throws past it', function () {
    $doubt = '$m[$this->resource->pick] = 1; ';
    $body = static fn (string $end): string => '$m = [\'a\' => 1]; if ($this->resource->on) { '.$doubt.$end.' } return $m;';

    expect(doubtLabels(walkedRecord($body('return $m;'))))->toBe(['Adds but a', 'Retypes to number'])
        ->and(doubtLabels(walkedRecord($body('return [];'))))->toBe([])
        ->and(doubtLabels(walkedRecord($body('throw new Exception;'))))->toBe([]);
});

it('retypes no key a += names that it holds, whatever an append may have added', function () {
    expect(doubtLabels(walkedRecord('$m = [0 => 1]; array_push($m, 2); $m += [0 => 5, ...$this->resource->toArray()]; return $m;')))
        ->toBe(['Adds numbered', 'Adds but 0']);
});

it('retypes a key a += names where an earlier write may already have set it', function () {
    $start = '$m = [\'a\' => 1]; $m[$this->resource->pick] = 1; ';

    expect(doubtLabels(walkedRecord($start.'$m += [\'a\' => 2, \'b\' => 2, ...$this->cfg]; return $m;')))
        ->toBe(['Adds but a', 'Retypes to number', 'Retypes b'])
        ->and(doubtLabels(walkedRecord($start.'$m += [\'b\' => 2]; return $m;')))->toBe(['Adds but a', 'Retypes to number']);
});

it('retypes a named key a write of its own value builds on, where an unread write may have set it', function (string $write) {
    $held = '$m = [\'a\' => 1, \'n\' => 1]; sort($m); ';
    $maybe = '$m = [\'a\' => 1]; if ($this->resource->on) { $m[\'n\'] = 1; } $m[$this->resource->pick] = 1; ';

    expect(doubtLabels(walkedRecord($held.$write.' return $m;')))->toBe(['Whole', 'Retypes n'])
        ->and(doubtLabels(walkedRecord($held.'if ($this->resource->on) { '.$write.' } return $m;')))->toBe(['Whole', 'Retypes n'])
        ->and(doubtLabels(walkedRecord($maybe.$write.' return $m;')))->toBe(['Adds but a', 'Retypes to number', 'Retypes n']);
})->with([
    '??=' => ['$m[\'n\'] ??= \'z\';'],
    '+=' => ['$m[\'n\'] += 1;'],
    '.=' => ['$m[\'n\'] .= \'x\';'],
    '++' => ['$m[\'n\']++;'],
    '??= of a constant key' => ['$m[self::K] ??= 1;'],
]);

it('starts from a doubt over everything, which a replacement or a key write narrows', function () {
    $host = provenanceHost('$m[\'a\'] = 1; $m[\'k\'] ??= \'z\'; return $m;');

    expect(doubtLabels($host->records[0]))->toBe(['Whole'])
        ->and($host->records[0]->doubts[0]->sticky)->toBeFalse()
        ->and(doubtLabels($host->records[1]))->toBe(['Whole but a'])
        ->and($host->records[1]->lacksUnread('k'))->toBeFalse();
});

it('doubts a reference or an unseen write from the start to the end', function (string $write, string $site) {
    $before = provenanceHost($write.' $m = [\'a\' => 1]; $m[\'k\'] = 1; return $m;');
    $after = provenanceHost('$m = [\'a\' => 1]; $m[\'k\'] = 1; '.$write.' return $m;');
    $nested = walkedRecord('$m = [\'a\' => 1]; $m[\'k\'] = 1; if ($this->resource->on) { '.$write.' } $m[\'k\'] = 2; return $m;');

    foreach ([$before, $after] as $host) {
        $last = $host->records[array_key_last($host->records)];

        expect(doubtLabels($host->records[0]))->toBe(['Whole', 'Whole sticky'])
            ->and(doubtLabels($last))->toBe(['Whole sticky'])
            ->and(doubtSites($last))->toBe([$site])
            ->and($last->lacksUnread('k'))->toBeFalse();
    }

    // In a block, a write of the whole variable also loosens the walk, with a doubt the next key write narrows.
    expect(array_map(doubtLabel(...), $nested->doubtsOn('k')))->toBe(['Whole sticky'])
        ->and(doubtSites($nested))->toContain($site);
})->with([
    'a reference' => ['$r = &$m;', '$r =& $m'],
    'a reference to a key' => ['$r = &$m[\'k\'];', '$r =& $m[\'k\']'],
    'a closure importing it by reference' => ['$f = function () use (&$m) {};', 'function () use (&$m) {
}'],
    'global' => ['global $m;', 'Stmt_Global'],
    'static' => ['static $m;', 'Stmt_Static'],
    'an `&` item' => ['$refs = [&$m];', 'ArrayItem'],
    'a variable variable' => ['$$x = 1;', '${$x}'],
    'a helper taking it by reference' => ['$this->setInt($m);', '$this->setInt($m)'],
    'a helper taking a key by reference' => ['$this->setInt($m[\'k\']);', '$this->setInt($m[\'k\'])'],
]);

// A read in a block walks fewer statements than its body, and a reference made outside those reaches it too.
it('doubts a reference the body makes outside the statements it walks', function (string $body, Closure $walked) {
    $host = new WalkProvenanceHost(new ReflectionClass(WalkProvenanceResource::class));
    $stmts = resolve(AstParser::class)->parseSource('<?php '.$body);
    $host->walk($stmts, $walked($stmts));
    $last = $host->records[array_key_last($host->records)];

    expect(doubtLabels($last))->toBe(['Whole sticky'])
        ->and(doubtSites($last))->toBe(['$r =& $m']);
})->with([
    'before them' => [
        '$r = &$m; $m = [\'a\' => 1]; $m[\'b\'] = 2; return $m;',
        static fn (array $stmts): array => array_slice($stmts, 1),
    ],
    'after the block that holds them' => [
        'if ($this->resource->on) { $m = [\'a\' => 1]; $m[\'b\'] = 2; } $r = &$m;',
        static fn (array $stmts): array => $stmts[0]->stmts,
    ],
]);

// The walk reads past each of these silently, so without the default doubt a later fill would count its key unset.
it('doubts everything past a built-in that writes the variable or a key of it by reference', function (string $whole, string $key) {
    foreach ([$whole, $key] as $call) {
        $top = walkedRecord('$m = [\'a\' => 1]; '.$call.' $m[\'j\'] = 1; return $m;');
        $nested = walkedRecord('$m = [\'a\' => 1]; if ($this->resource->on) { '.$call.' } $m[\'j\'] = 1; return $m;');
        $site = '\\'.rtrim($call, ';');

        foreach ([$top, $nested] as $record) {
            expect(doubtLabels($record))->toContain('Whole but j')
                ->and(doubtSites($record))->toContain($site)
                ->and($record->lacksUnread('k'))->toBeFalse();
        }
    }
})->with([
    'sort()' => ['sort($m);', 'sort($m[\'k\']);'],
    'rsort()' => ['rsort($m);', 'rsort($m[\'k\']);'],
    'usort()' => ['usort($m, \'strcmp\');', 'usort($m[\'k\'], \'strcmp\');'],
    'shuffle()' => ['shuffle($m);', 'shuffle($m[\'k\']);'],
    'array_pop()' => ['array_pop($m);', 'array_pop($m[\'k\']);'],
    'array_shift()' => ['array_shift($m);', 'array_shift($m[\'k\']);'],
    'array_splice()' => ['array_splice($m, 0, 1);', 'array_splice($m[\'k\'], 0, 1);'],
    'array_walk()' => ['array_walk($m, \'trim\');', 'array_walk($m[\'k\'], \'trim\');'],
    'preg_match()' => ['preg_match(\'/h/\', \'hi\', $m);', 'preg_match(\'/h/\', \'hi\', $m[\'k\']);'],
    'preg_match_all()' => ['preg_match_all(\'/h/\', \'hi\', $m);', 'preg_match_all(\'/h/\', \'hi\', $m[\'k\']);'],
    'parse_str()' => ['parse_str(\'a=1\', $m);', 'parse_str(\'a=1\', $m[\'k\']);'],
    'settype()' => ['settype($m, \'array\');', 'settype($m[\'k\'], \'int\');'],
    'array_unshift(), and array_push() into a key' => ['array_unshift($m, 1);', 'array_push($m[\'k\'], 1);'],
]);

it('doubts everything past a write it reads past, at the statement that holds it', function (string $write, string $site) {
    $top = walkedRecord('$m = [\'a\' => 1]; '.$write.' return $m;');
    $nested = walkedRecord('$m = [\'a\' => 1]; if ($this->resource->on) { '.$write.' } return $m;');

    expect(doubtLabels($top))->toBe(['Whole'])
        ->and(doubtSites($top))->toBe([$site])
        ->and(doubtLabels($nested))->toBe(['Whole'])
        ->and(doubtSites($nested))->toContain($site);
})->with([
    'a chained key write' => ['$x = $m[\'k\'] = 5;', '$m[\'k\'] = 5'],
    'a destructured key' => ['[$m[\'k\']] = [5];', '[$m[\'k\']] = [5]'],
    'the destructured variable' => ['[$m] = [[\'k\' => 5]];', '[$m] = [[\'k\' => 5]]'],
    'a foreach target key' => ['foreach ([5] as $m[\'k\']) {}', 'Stmt_Foreach'],
    'a foreach target' => ['foreach ([[\'k\' => 5]] as $m) {}', 'Stmt_Foreach'],
    'a foreach key target' => ['foreach ([5] as $m[\'k\'] => $v) {}', 'Stmt_Foreach'],
    'a catch target' => ['try { $x = 1; } catch (Exception $m) {}', 'Stmt_Catch'],
    'a condition' => ['if (preg_match(\'/h/\', \'hi\', $m[\'k\'])) {}', '\\preg_match(\'/h/\', \'hi\', $m[\'k\'])'],
    'a write in a key' => ['$x[$m[\'k\'] = 5] = 1;', '$m[\'k\'] = 5'],
]);

it('holds a loop body\'s own doubts beside the path that runs none of it', function (string $loop, array $doubts) {
    expect(doubtLabels(walkedRecord('$m = [\'a\' => 1, \'k\' => 1]; '.$loop.' return $m;')))->toBe($doubts);
})->with([
    'a write of a key the body keeps' => [
        'foreach ($this->cfg as $v) { $m[$v] = 1; }',
        ['Adds but a,k', 'Retypes to number'],
    ],
    // The next pass writes past the unset(), where the key is no longer held.
    'a write of a key the body may take later' => [
        'foreach ($this->cfg as $v) { $m[$v] = 1; if ($v) { unset($m[\'k\']); } }',
        ['Adds but a', 'Retypes to number'],
    ],
    'the same in a do body' => [
        'do { $m[$this->resource->pick] = 1; if ($this->resource->on) { unset($m[\'k\']); } } while ($this->resource->on);',
        ['Adds but a', 'Retypes to number'],
    ],
    // A pass that leaves at the `continue` never reaches the write that replaces the doubted value.
    'a replacement a continue may skip' => [
        'foreach ($this->cfg as $v) { $m = $this->resource->toArray(); if ($v) { continue; } $m = [\'a\' => 1]; }',
        ['Whole'],
    ],
    'a key write a break may skip' => [
        'foreach ($this->cfg as $v) { $m[$v] = 1; if ($v) { break; } $m[\'j\'] = 1; }',
        ['Adds', 'Retypes to number'],
    ],
    // The pass that leaves early ends without the key, so the next one may write it.
    'a key a pass may take as it leaves early' => [
        'foreach ($this->cfg as $v) { $m[$v] = 1; if ($v) { unset($m[\'k\']); continue; } $m = [\'k\' => 1]; }',
        ['Adds', 'Retypes to number'],
    ],
    'a replacement past an if that may leave early' => [
        'foreach ($this->cfg as $v) { if ($v) { $m = $this->resource->toArray(); if ($this->resource->on) { continue; } } $m = [\'a\' => 1]; }',
        ['Whole'],
    ],
    'a key the body takes from a write before the loop' => [
        '$m[$this->resource->pick] = 1; foreach ($this->cfg as $v) { unset($m[\'k\']); $m[\'j\'] = 1; }',
        ['Adds but a,k', 'Retypes to number'],
    ],
    'a replacement nothing skips' => [
        'foreach ($this->cfg as $v) { $m = $this->resource->toArray(); $m = [\'a\' => count($m)]; }',
        [],
    ],
]);

// Each of these lands by its own arm, so the fill after it still proves its key lacking.
it('leaves the record complete before a fill where each write lands', function (string $write) {
    $host = provenanceHost('$m = [\'a\' => 1, \'n\' => 1]; '.$write.' $m[\'j\'] ??= \'z\'; return $m;');

    expect($host->records[2]->complete())->toBeTrue()
        ->and($host->records[2]->lacksUnread('j'))->toBeTrue()
        ->and(doubtLabels($host->records[3]))->toBe(['Adds but a,n', 'Retypes']);
})->with([
    '+=' => ['$m[\'n\'] += 1;'],
    '.=' => ['$m[\'n\'] .= \'x\';'],
    '++' => ['$m[\'n\']++;'],
    'a constant key' => ['$m[self::K] = 1;'],
    '??= of a constant key' => ['$m[self::K] ??= 1;'],
]);

it('leaves a fill no proof past a write it holds unread', function (string $write, array $doubts) {
    $host = provenanceHost('$m = [\'a\' => 1, \'n\' => 1]; '.$write.' $m[\'j\'] ??= \'z\'; return $m;');

    expect(doubtLabels($host->records[2]))->toBe($doubts)
        ->and($host->records[2]->lacksUnread('j'))->toBeFalse();
})->with([
    'a key it cannot name' => ['$m[$this->resource->pick] = 1;', ['Adds but a,n', 'Retypes to number']],
    'a nested key' => ['$m[\'a\'][\'b\'] = 1;', ['Adds but a,n', 'Retypes']],
    '.= on a key it does not hold' => ['$m[\'q\'] .= \'x\';', ['Adds but a,n', 'Retypes']],
]);

// Read today with `null` beside the default, each of these holds a value a fill may not count as unset.
it('leaves a fill no proof where the walk read past a write of its key', function (string $body, array $doubts) {
    $host = provenanceHost($body);
    $fill = $host->records[count($host->records) - 3];

    expect($fill->complete())->toBeFalse()
        ->and($fill->lacksUnread('k'))->toBeFalse()
        ->and(doubtLabels($fill))->toBe($doubts);
})->with([
    'parse_str()' => ['parse_str(\'page=2&q=x\', $m); $m[\'k\'] ??= 1; return $m;', ['Whole']],
    'a destructured key' => ['$m = [\'a\' => 1]; [$m[\'k\']] = [5]; $m[\'k\'] ??= \'z\'; return $m;', ['Whole']],
    'a chained key write' => ['$m = [\'a\' => 1]; $x = $m[\'k\'] = 5; $m[\'k\'] ??= \'z\'; return $m;', ['Whole']],
    'preg_match() into a key' => ['$m = [\'a\' => 1]; preg_match(\'/h/\', \'hi\', $m[\'k\']); $m[\'k\'] ??= \'z\'; return $m;', ['Whole']],
    'a helper writing a key by reference' => ['$m = [\'a\' => 1]; $this->setInt($m[\'k\']); $m[\'k\'] ??= \'z\'; return $m;', ['Whole sticky']],
    'a foreach target' => ['$m = [\'a\' => 1]; foreach ([[\'a\' => 2, \'k\' => 5]] as $m) {} $m[\'k\'] ??= \'z\'; return $m;', ['Whole']],
    'the destructured variable' => ['[$m] = [[\'a\' => 2, \'k\' => 5]]; $m[\'k\'] ??= \'z\'; return $m;', ['Whole']],
]);

// A seal stays to be delivered where the statement that drops it may have read what it claims.
it('carries a seal past a write that reads the variable, and drops it at one that does not', function (
    string $write, array $seals, array $registers,
) {
    $record = walkedRecord('$m = [\'a\' => 1]; $m[\'k\'] ??= \'z\'; '.$write.' return $m;', mints: true);

    expect($record->minted)->toBe([1])
        ->and($record->seals)->toBe($seals)
        ->and($record->toRegister())->toBe($registers)
        ->and($record->toRetire())->toBe([]);
})->with([
    'no write' => ['', [1 => 'k'], [1]],
    'array_merge() on the variable' => ['$m = array_merge($m, $this->cfg);', [], [1]],
    'a spread of the variable' => ['$m = [...$m, ...$this->cfg];', [], [1]],
    'a value it cannot read, on the variable' => ['$m = $this->handBack($m);', [], [1]],
    'a call on the key it claims' => ['$m[\'k\'] = $this->handBack($m[\'k\']);', [], [1]],
    'a closure reading the variable' => ['$m[\'k\'] = (fn () => $m[\'k\'])();', [], [1]],
    'a property' => ['$m = $this->cfg;', [], []],
    'a value it cannot read' => ['$m = $this->resource->toArray();', [], []],
    'a literal at the key it claims' => ['$m[\'k\'] = \'y\';', [], []],
    'a literal at another key' => ['$m[\'j\'] = \'y\';', [1 => 'k'], [1]],
    'a compound write of the key it claims' => ['$m[\'k\'] .= \'y\';', [1 => 'k'], [1]],
    'a literal at the key on one path' => ['if ($this->resource->on) { $m[\'k\'] = \'y\'; }', [1 => 'k'], [1]],
    'a literal at the key on every path' => ['if ($this->resource->on) { $m[\'k\'] = \'y\'; } else { $m[\'k\'] = \'x\'; }', [], []],
]);

// The part a nested write brings has doubts that may add or retype, so nothing may discount it as a removal.
it('keeps the part of a nested write in a merge closure doubted, and reads the closure as before', function () {
    $body = '$m = [\'a\' => null]; $m[\'a\'][\'b\'] = \'z\'; return $m;';
    $record = walkedRecord($body);

    expect(doubtLabels($record))->toBe(['Adds but a', 'Retypes'])
        ->and(array_all($record->doubts, static fn (WalkDoubt $doubt): bool => $doubt->effect === DoubtEffect::Removes))->toBeFalse()
        ->and(gappedValue('[$this->merge(function () { '.$body.' })]', WalkProvenanceResource::class)['type'])->toBe('{ a: null }');
});
