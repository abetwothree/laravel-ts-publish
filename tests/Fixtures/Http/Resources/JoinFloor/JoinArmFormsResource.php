<?php

declare(strict_types=1);

namespace AbeTwoThree\LaravelTsPublish\Tests\Fixtures\Http\Resources\JoinFloor;

use AbeTwoThree\LaravelTsPublish\Tests\Fixtures\Http\Resources\InterveningResource;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use RuntimeException;
use Workbench\App\ValueObjects\CreditLine;

/**
 * A test-only resource whose helpers join arms keyed by a class constant, or a local's writes in each statement that
 * branches, or keep a `self::` arm or a local under way unjoined, one form to a key (GH-161 PR #192 T1, T7, T11, F1;
 * T6 of its second review).
 *
 * @property-read CreditLine $resource
 */
class JoinArmFormsResource extends JsonResource
{
    public const string BY = 'by';

    public const int FIVE = 5;

    public const string SIGNATURE = '[key: string]';

    protected const string HELD = 'by';

    private const string OWN = 'by';

    private const int OWN_INT = 5;

    private const string OWN_NUMERIC = '5';

    private const string OWN_FLOAT = '1.5';

    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        return [
            'constantSpread' => ['by' => $this->resource->author, ...$this->constantSpread()],
            'privateConstant' => ['by' => $this->resource->author, ...$this->privateConstant()],
            'protectedConstant' => ['by' => $this->resource->author, ...$this->protectedConstant()],
            'privateLiteral' => [...$this->privateLiteral()],
            'otherConstant' => [...$this->otherConstant()],
            'publicInt' => $this->publicInt(),
            'privateInt' => ['by' => 's', ...$this->privateInt()],
            'privateNumeric' => [...array_merge(['by' => 's'], [self::OWN_NUMERIC => 1])],
            'privateFloat' => [...$this->privateFloat()],
            'constantLocal' => [...$this->constantLocal()],
            'intConstant' => [...$this->intConstant()],
            'besideIntConstant' => [...$this->besideIntConstant()],
            'besideSignature' => [...$this->besideSignature()],
            'selfArm' => [...$this->selfArm()],
            'underWay' => [...$this->underWay()],
            'tried' => [...$this->tried()],
            'looped' => [...$this->looped()],
            'switched' => [...$this->switched()],
            'elseIf' => [...$this->elseIf()],
            'matched' => [...$this->matched()],
        ];
    }

    /** @return array<string, mixed> */
    private static function fixed(): array
    {
        return ['a' => 1];
    }

    /** @return array<string, mixed> */
    private function constantSpread(): array
    {
        return $this->resource->flag ? [self::BY => 1] : [self::BY => 'z'];
    }

    /** @return array<string, mixed> */
    private function privateConstant(): array
    {
        return $this->resource->flag ? [self::OWN => 1] : [self::OWN => 'z'];
    }

    /** @return array<string, mixed> */
    private function protectedConstant(): array
    {
        return $this->resource->flag ? [static::HELD => 1] : [static::HELD => 'z'];
    }

    /** @return array<string, mixed> */
    private function privateLiteral(): array
    {
        return [self::OWN => 1, 'k' => 2];
    }

    /** @return array<string, mixed> */
    private function otherConstant(): array
    {
        return [InterveningResource::WRITER => 1, 'k' => 2];
    }

    /** @return array<int|string, mixed> */
    private function publicInt(): array
    {
        return ['by' => 's', self::FIVE => 1];
    }

    /** @return array<int|string, mixed> */
    private function privateInt(): array
    {
        return [self::OWN_INT => 1];
    }

    /** @return array<string, mixed> */
    private function privateFloat(): array
    {
        $row = ['a' => 1, $this->merge([self::OWN_FLOAT => 1])];
        $row['q'] ??= 2;

        return ['row' => $row];
    }

    /** @return array<string, mixed> */
    private function constantLocal(): array
    {
        $row = $this->resource->flag ? [self::BY => 1] : ['id' => 2];
        $row['k'] = 1;

        return $row;
    }

    /** @return array<int|string, mixed> */
    private function intConstant(): array
    {
        $row = $this->resource->flag ? [self::FIVE => 1] : ['id' => 2];
        $row['k'] = 1;

        return $row;
    }

    /** @return array<string, mixed> */
    private function besideIntConstant(): array
    {
        $five = $this->resource->flag ? [self::FIVE => 1] : ['id' => 2];
        $five['k'] = 1;
        $row = $this->resource->flag ? ['a' => 1] : ['a' => 'x'];
        $row['k'] = 1;

        return ['five' => $five, 'row' => $row];
    }

    /** @return array<string, mixed> */
    private function besideSignature(): array
    {
        $signature = $this->resource->flag ? [self::SIGNATURE => 1] : ['id' => 2];
        $signature['k'] = 1;
        $row = $this->resource->flag ? ['a' => 1] : ['a' => 'x'];
        $row['k'] = 1;

        return ['signature' => $signature, 'row' => $row];
    }

    /** @return array<string, mixed> */
    private function selfArm(): array
    {
        $row = $this->resource->flag ? self::fixed() : ['z' => 1];
        $row['k'] = 1;

        return $row;
    }

    /** @return array<string, mixed> */
    private function underWay(): array
    {
        $base = ['k0' => 0];
        $x = $this->resource->flag ? $base : array_merge($base, ['k1' => 1]);
        $base = $this->resource->pick === 'x' ? $x : array_merge($x, ['k2' => 2]);
        $y = $this->resource->flag ? $x : $base;
        $y['z'] = 1;

        return ['row' => [...$y]];
    }

    /** @return array<string, mixed> */
    private function tried(): array
    {
        try {
            $this->resource->audit();
            $row = ['a' => 1];
        } catch (RuntimeException) {
            $row = ['a' => 'x'];
        }

        $copy = $row;
        $copy['z'] = 1;

        return $copy;
    }

    /** @return array<string, mixed> */
    private function looped(): array
    {
        $row = ['a' => 1];

        foreach ($this->resource->flag ? [1, 2] : [] as $ignored) {
            $row = ['a' => 'x'];
        }

        $copy = $row;
        $copy['z'] = 1;

        return $copy;
    }

    /** @return array<string, mixed> */
    private function switched(): array
    {
        $row = ['a' => 1];

        switch ($this->resource->pick) {
            case 'x':
                $row = ['a' => 'x'];
                break;
        }

        $copy = $row;
        $copy['z'] = 1;

        return $copy;
    }

    /** @return array<string, mixed> */
    private function elseIf(): array
    {
        if ($this->resource->flag) {
            $row = ['a' => 1];
        } elseif ($this->resource->pick === 'x') {
            $row = ['a' => 'x'];
        } else {
            $row = ['a' => true];
        }

        $copy = $row;
        $copy['z'] = 1;

        return $copy;
    }

    /** @return array<string, mixed> */
    private function matched(): array
    {
        $row = ['a' => 1];

        match (true) {
            $this->resource->flag => $row = ['a' => 'x'],
            default => null,
        };

        $copy = $row;
        $copy['z'] = 1;

        return $copy;
    }
}
