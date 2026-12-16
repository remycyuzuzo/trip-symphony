<?php

declare(strict_types=1);

namespace App\Routing;

use Symfony\Component\String\Slugger\AsciiSlugger;

final class Slugs
{
    /** Leaves room for a uniqueness suffix within 80 characters. */
    public const int MAX_LENGTH = 70;

    /** Creates a lowercase ASCII slug, shortened at a word boundary. */
    public static function create(string $title, string $fallback): string
    {
        $slug = (new AsciiSlugger('en'))->slug($title)->lower()->toString();
        if (\strlen($slug) > self::MAX_LENGTH) {
            // The extra character shows whether a word ends exactly at the limit.
            $end = strrpos(substr($slug, 0, self::MAX_LENGTH + 1), '-');
            $slug = substr($slug, 0, false === $end ? self::MAX_LENGTH : $end);
        }

        return '' === $slug ? $fallback : $slug;
    }

    public static function withSuffix(string $slug): string
    {
        return $slug.'-'.bin2hex(random_bytes(4));
    }
}
