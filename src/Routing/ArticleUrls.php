<?php

declare(strict_types=1);

namespace App\Routing;

use Symfony\Component\String\Slugger\AsciiSlugger;
use Twig\Attribute\AsTwigFunction;

final class ArticleUrls
{
    private readonly AsciiSlugger $slugger;

    public function __construct()
    {
        $this->slugger = new AsciiSlugger('en');
    }

    #[AsTwigFunction('article_slug')]
    public function slug(string $title, ?int $legacyId): string
    {
        if (null === $legacyId) {
            return Slugs::create($title, 'article');
        }

        // Imported articles keep the longer URLs they already have.
        $slug = rtrim(substr($this->slugger->slug($title)->lower()->toString(), 0, 160), '-');

        return '' === $slug ? 'article' : $slug;
    }
}
