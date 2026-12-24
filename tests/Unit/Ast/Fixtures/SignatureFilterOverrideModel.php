<?php

declare(strict_types=1);

namespace AbeTwoThree\LaravelTsPublish\Tests\Unit\Ast\Fixtures;

use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Workbench\App\Models\User;

/**
 * Filter overrides returning runtime keys beside a key holding a model, each read by an accessor.
 *
 * @property string $title
 */
class SignatureFilterOverrideModel extends Model
{
    protected $table = 'posts';

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /** @return BelongsTo<SignatureFilterOverrideModel, $this> */
    public function twin(): BelongsTo
    {
        return $this->belongsTo(self::class, 'user_id');
    }

    /** A runtime key's own text, and its own number beside a covered one. */
    public function only($attributes): array
    {
        return [
            'x_user' => $this->user,
            "x_{$this->title}" => 'text',
            'y' => ['y_count' => 1, 'y_user' => $this->user, "y_{$this->title}" => 2],
        ];
    }

    /** A runtime key's own model. */
    public function except($attributes): array
    {
        return ['x_user' => $this->user, "x_{$this->title}" => $this->title === '' ? $this->user : 'text'];
    }

    protected function picked(): Attribute
    {
        return Attribute::get(fn () => $this->twin->only('x_user'));
    }

    protected function rest(): Attribute
    {
        return Attribute::get(fn () => $this->twin->except('id'));
    }
}
