<?php

declare(strict_types=1);

namespace AbeTwoThree\LaravelTsPublish\Tests\Fixtures\Models;

use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Support\Collection;
use Workbench\App\Enums\Visibility;
use Workbench\App\Models\SerializedPost;

class ComputedSerializedPost extends SerializedPost
{
    public function getLegacyVisibilityAttribute(): ?Visibility
    {
        return $this->visibility;
    }

    /** @return Attribute<Visibility|null, never> */
    protected function computedVisibility(): Attribute
    {
        return Attribute::get(fn (): ?Visibility => $this->visibility);
    }

    /** @return Attribute<Collection<int, string>, never> */
    protected function failedNames(): Attribute
    {
        return Attribute::get(fn (): Collection => collect(['Alpha', 'Beta']));
    }
}
