<?php

namespace App\Support;

/**
 * Builds a "contains" pattern for a SQL LIKE, with the characters that have a
 * meaning inside LIKE (%, _ and the escape character) escaped so a search for
 * "50%" finds "50%" and not everything.
 */
final class LikePattern
{
    public static function contains(string $term): string
    {
        return '%'.str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], $term).'%';
    }
}
