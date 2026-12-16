<?php

declare(strict_types=1);

namespace App\Controller;

use App\Content\SeoMetadata;
use App\Repository\ArticleRepository;
use App\Repository\ProjectRepository;
use App\Routing\ArticleUrls;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

final class SitemapController extends AbstractController
{
    #[Route('/sitemap.xml', name: 'app_sitemap', methods: ['GET'])]
    public function sitemap(SeoMetadata $seo, ArticleRepository $articles, ProjectRepository $projects, ArticleUrls $articleUrls): Response
    {
        $urls = $seo->mainPageUrls();

        foreach ($articles->publishedLinks() as $article) {
            $urls[] = $seo->url('app_article', ['id' => $article['id'], 'slug' => $articleUrls->slug($article['title'], $article['legacyId'])]);
        }
        foreach ($projects->publishedLinks() as $project) {
            $urls[] = $seo->url('app_project', ['slug' => $project['slug']]);
        }

        return $this->render('seo/sitemap.xml.twig', ['urls' => $urls], new Response(headers: ['Content-Type' => 'application/xml; charset=UTF-8']));
    }

    #[Route('/robots.txt', name: 'app_robots', methods: ['GET'])]
    public function robots(SeoMetadata $seo): Response
    {
        return new Response("User-agent: *\nAllow: /\nSitemap: ".$seo->url('app_sitemap')."\n", headers: ['Content-Type' => 'text/plain; charset=UTF-8']);
    }
}
