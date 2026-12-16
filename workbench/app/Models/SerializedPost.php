<?php

declare(strict_types=1);

namespace Workbench\App\Models;

use AbeTwoThree\LaravelTsPublish\Attributes\TsDefaultResource;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Workbench\App\Http\Resources\SharedModelResource;

#[TsDefaultResource(SharedModelResource::class)]
class SerializedPost extends Post
{
    protected $table = 'posts';

    protected $hidden = ['content'];

    public function peer(): BelongsTo
    {
        return $this->belongsTo(SerializedChildPost::class, 'user_id');
    }
}
