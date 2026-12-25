<?php

declare(strict_types=1);

use AbeTwoThree\LaravelTsPublish\Ast\Analysis\AnalysisScope;
use AbeTwoThree\LaravelTsPublish\Ast\Analysis\SealLedger;
use AbeTwoThree\LaravelTsPublish\Ast\Arrays\Read\BaseForm;
use AbeTwoThree\LaravelTsPublish\Ast\Arrays\Read\BaseForms;
use AbeTwoThree\LaravelTsPublish\Ast\Parsing\AstParser;
use PhpParser\Node\Expr;
use PhpParser\Node\Expr\FuncCall;
use PhpParser\Node\Expr\MethodCall;
use PhpParser\Node\Expr\Variable;
use PhpParser\Node\Name;
use PhpParser\Node\Stmt\Expression;
use Workbench\App\Http\Resources\PostResource;

it('classifies a literal and a + itself, and any other form as the host reads it', function (string $source, ?BaseForm $form) {
    $statement = resolve(AstParser::class)->parseSource('<?php '.$source.';')[0];
    $expr = $statement instanceof Expression ? $statement->expr : throw new LogicException('An expression statement.');
    $host = static fn (Expr $base): ?BaseForm => match (true) {
        $base instanceof Variable => BaseForm::Local,
        $base instanceof FuncCall => BaseForm::Merge,
        $base instanceof MethodCall => BaseForm::Host,
        default => null,
    };

    $scope = new AnalysisScope(new ReflectionClass(PostResource::class));

    expect(BaseForms::classify($expr, $scope, $host, static fn (): bool => false, static fn (): ?array => null))->toBe($form);
})->with([
    'a literal' => ['["a" => 1]', BaseForm::Literal],
    'a local' => ['$d', BaseForm::Local],
    'a +' => ['["a" => 1] + $d', BaseForm::Plus],
    'a merge' => ['array_merge(["a" => 1], ["b" => 2])', BaseForm::Merge],
    'a host base' => ['$this->basics()', BaseForm::Host],
    'a local no name spells' => ['$$name', null],
    'a form no one reads' => ['"text"', null],
]);

it('reads a local whose read is under way as no base', function () {
    $scope = new AnalysisScope(new ReflectionClass(PostResource::class));

    $form = $scope->readingLocal(
        'd',
        fn (): ?BaseForm => BaseForms::classify(
            new Variable('d'),
            $scope,
            static fn (): BaseForm => BaseForm::Local,
            static fn (): bool => true,
            static fn (): array => [new Variable('a'), new Variable('b')],
        ),
    );

    expect($form)->toBeNull();
});

/**
 * The form classify() gives a base in a unit of a kind, the host reading `$base` as a local and `$this->h()` as a
 * helper, a local `$j` seeing the writes `$writes` spells, and how many reads it noted it would have sealed. With no
 * kind, outside any unit.
 *
 * @param  list<string>  $readingLocals
 * @param  list<string>|null  $writes
 * @return array{BaseForm|null, int}
 */
function joinedBaseForm(string $source, ?string $kind = 'subject', array $readingLocals = [], ?array $writes = null): array
{
    $statement = resolve(AstParser::class)->parseSource('<?php '.$source.';')[0];
    $expr = $statement instanceof Expression ? $statement->expr : throw new LogicException('An expression statement.');
    $scope = new AnalysisScope(new ReflectionClass(PostResource::class));
    $scope->readingLocals = array_fill_keys($readingLocals, true);
    $host = static fn (Expr $base): ?BaseForm => match (true) {
        $base instanceof Variable && $base->name === 'base' => BaseForm::Local,
        $base instanceof MethodCall => BaseForm::Host,
        $base instanceof FuncCall && $base->name instanceof Name && $base->name->toString() === 'merged' => BaseForm::Merge,
        default => null,
    };
    $readsBase = static fn (Expr $arm): bool => $host($arm) !== null;
    $writesOf = static fn (Variable $read): ?array => $read->name !== 'j' || $writes === null ? null : array_map(
        static function (string $write): Expr {
            $statement = resolve(AstParser::class)->parseSource('<?php '.$write.';')[0];

            return $statement instanceof Expression ? $statement->expr : throw new LogicException('An expression.');
        },
        $writes,
    );
    $classify = static fn (): ?BaseForm => BaseForms::classify($expr, $scope, $host, $readsBase, $writesOf);
    $before = SealLedger::sealables();
    $form = $kind === null
        ? $classify()
        : SealLedger::publishing(static fn (): ?BaseForm => SealLedger::unit($kind, $classify, static fn (): array => [], $classify));

    return [$form, SealLedger::sealables() - $before];
}

// §5.1: a branched base or an `array_merge()` no host reads joins only where a read may seal it; elsewhere it reads as
// develop does and notes that it would have sealed. A form an arm of which reads a variable under way notes nothing.
it('classifies a branched or closed-merge base as a join only where a read may join', function (string $source, ?string $kind, array $underWay, ?BaseForm $form, int $noted, ?array $writes = null) {
    SealLedger::reset();

    expect(joinedBaseForm($source, $kind, $underWay, $writes))->toBe([$form, $noted]);
})->with([
    'a ternary, sealing' => ['$c ? ["a" => 1] : []', 'subject', [], BaseForm::Branches, 0],
    'a match, sealing' => ['match ($k) { 1 => $base, default => [] }', 'subject', [], BaseForm::Branches, 0],
    'a ?:, sealing' => ['$this->h() ?: ["a" => 1]', 'subject', [], BaseForm::Branches, 0],
    'a closed merge, sealing' => ['array_merge(["a" => 1], $this->h())', 'subject', [], BaseForm::ClosedMerge, 0],
    'a ternary, not sealing' => ['$c ? ["a" => 1] : []', null, [], null, 1],
    'a closed merge, not sealing' => ['array_merge(["a" => 1], $this->h())', null, [], null, 1],
    'a ternary, in a refused frame' => ['$c ? ["a" => 1] : []', 'value', [], null, 1],
    'a ternary whose arm is a local under way' => ['$c ? $d : ["a" => 1]', 'subject', ['d'], null, 0],
    'a closed merge with an unpack' => ['array_merge(["a" => 1], ...$rows)', 'subject', [], null, 0],
    'a closed merge with a named argument' => ['array_merge(arrays: ["a" => 1])', 'subject', [], null, 0],
    'a closed merge with an int key' => ['array_merge(["a" => 1], [5 => 1])', 'subject', [], null, 0],
    'a closed merge with a non-A1 argument' => ['array_merge(["a" => 1], $this->resource->meta)', 'subject', [], null, 0],
    'a closed merge of a local the host reads' => ['array_merge(["a" => 1], $base)', 'subject', [], BaseForm::ClosedMerge, 0],
    'a ternary with a non-A1 arm' => ['$c ? ["a" => 1] : null', 'subject', [], null, 0],
    'a merge the host reads itself' => ['merged(["a" => 1])', 'subject', [], BaseForm::Merge, 0],
    'a local seeing two writes, sealing' => ['$j', 'subject', [], BaseForm::JoinedLocal, 0, ['["a" => 1]', '$this->h()']],
    'a local seeing two writes, not sealing' => ['$j', null, [], null, 1, ['["a" => 1]', '["a" => "x"]']],
    'a local seeing two writes, in a refused frame' => ['$j', 'value', [], null, 1, ['["a" => 1]', '[]']],
    'a local seeing one write' => ['$j', 'subject', [], null, 0, ['["a" => 1]']],
    'a local whose writes no syntax spells' => ['$j', 'subject', [], null, 0, null],
    'a local with a non-A1 write' => ['$j', 'subject', [], null, 0, ['["a" => 1]', '$this->resource->meta']],
    'a local with an int-keyed write' => ['$j', 'subject', [], null, 0, ['["a" => 1]', '[5 => 1]']],
    'a local a write of which reads a local under way' => ['$j', 'subject', ['d'], null, 0, ['["a" => 1]', '$d']],
]);

it('classifies a branched base whose arms the host reads as no base outside a unit, as before', function () {
    $statement = resolve(AstParser::class)->parseSource('<?php $c ? ["a" => 1] : [];')[0];
    $expr = $statement instanceof Expression ? $statement->expr : throw new LogicException('An expression statement.');

    expect(BaseForms::classify(
        $expr,
        new AnalysisScope(new ReflectionClass(PostResource::class)),
        static fn (): ?BaseForm => null,
        static fn (): bool => true,
        static fn (): ?array => null,
    ))->toBeNull();
});
