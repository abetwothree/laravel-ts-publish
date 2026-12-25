<?php

declare(strict_types=1);

namespace AbeTwoThree\LaravelTsPublish\Tests\Unit\Ast\Fixtures;

use AbeTwoThree\LaravelTsPublish\Attributes\TsCasts;
use Illuminate\Notifications\DatabaseNotification;
use Workbench\App\Models\Post;
use Workbench\App\Models\User;
use Workbench\App\Support\Opaque;
use Workbench\Crm\Models\User as CrmUser;

/**
 * Arrays whose `x_` signature covers a key holding a class no file of the app can import.
 */
final class CoverShelf
{
    /** @var array<string, int> the counts by key */
    public array $counts = [];

    public function __construct(
        public User $owner,
        public Post $post,
        public DatabaseNotification $note,
        public CrmUser $contact,
        public string $title = '',
    ) {}

    /** A framework model beside a runtime key's text. */
    public function noteBesideText(): array
    {
        return ['x_latest' => $this->note, "x_{$this->title}" => 'text'];
    }

    /** A framework model beside a runtime key's own model. */
    public function noteBesideOwner(): array
    {
        return ['x_latest' => $this->note, "x_{$this->title}" => $this->owner];
    }

    /** A framework model and a published one beside a runtime key's text. */
    public function noteAndOwnerBesideText(): array
    {
        return ['x_latest' => $this->note, 'x_owner' => $this->owner, "x_{$this->title}" => 'text'];
    }

    /** A framework model under one pattern, a published one under another. */
    public function noteApartFromOwner(): array
    {
        return ['x_latest' => $this->note, "x_{$this->title}" => 'text', 'y_owner' => $this->owner, "y_{$this->title}" => 1];
    }

    /** A framework model under a signature the method casts. */
    #[TsCasts(['[key: string]' => 'number'])]
    public function noteUnderCast(): array
    {
        return ['latest' => $this->note];
    }

    /** Two runtime keys of one pattern, one a framework model and one untyped. */
    public function noteUnderPatternTwice(): array
    {
        return ["x_{$this->title}" => $this->note, 'x_'.$this->title => Opaque::value(1)];
    }

    /** A model whose name the cast's own import brings, beside a runtime key's text. */
    #[TsCasts(['ext' => ['type' => 'Post', 'import' => '@/types/blog']])]
    public function postBesideImportedPost(): array
    {
        return ['ext' => 1, 'x_latest' => $this->post, "x_{$this->title}" => 'text'];
    }
}
