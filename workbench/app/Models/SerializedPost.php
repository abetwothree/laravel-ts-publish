<?php

declare(strict_types=1);

namespace Workbench\App\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Workbench\App\Models\Concerns\HasSharedModelResource;

class SerializedPost extends Post
{
    use HasSharedModelResource;

    protected $table = 'posts';

    protected $hidden = ['content'];

    public function peer(): BelongsTo
    {
        return $this->belongsTo(SerializedChildPost::class, 'user_id');
    }
}
