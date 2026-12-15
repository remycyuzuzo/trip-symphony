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
    public function slug(string $title): string
    {
        $slug = rtrim(substr($this->slugger->slug($title)->lower()->toString(), 0, 160), '-');

        return '' === $slug ? 'article' : $slug;
    }
}
