<?php

declare(strict_types=1);

namespace Workbench\App\Support;

/** Hands back the row it is given, for fixtures that pass a literal through a static call before sending it. */
final class RowRelay
{
    /** Returns the row as given. */
    public static function relay(array $row): array
    {
        return $row;
    }
}
