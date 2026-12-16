<?php

declare(strict_types=1);

namespace App\Controller;

use App\Content\RichTextSanitizer;
use App\Content\SeoMetadata;
use App\Entity\Article;
use App\Media\EditorialImages;
use App\Media\ImageStorage;
use App\Media\InlineImages;
use App\Repository\ArticleRepository;
use App\Routing\ArticleUrls;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

final class NewsController extends AbstractController
{
    private const int PER_PAGE = 12;

    public function __construct(
        private readonly ArticleRepository $articles,
        private readonly ArticleUrls $articleUrls,
    ) {
    }

    #[Route('/news', name: 'app_news', methods: ['GET'])]
    public function index(Request $request, SeoMetadata $seo): Response
    {
        $page = $request->query->getInt('page', 1);
        $pages = max(1, (int) ceil($this->articles->publishedCount() / self::PER_PAGE));
        if ($page < 1 || $page > $pages) {
            throw $this->createNotFoundException();
        }

        return $this->render('news/index.html.twig', [
            'articles' => $this->articles->published(self::PER_PAGE, ($page - 1) * self::PER_PAGE),
            'page' => $page,
            'pages' => $pages,
            'seo' => $seo->forNews($page),
        ]);
    }

    #[Route('/news/{id}-{slug}', name: 'app_article', requirements: ['id' => '[1-9][0-9]{0,9}', 'slug' => '[a-z0-9-]+'], methods: ['GET'])]
    public function show(int $id, string $slug, RichTextSanitizer $sanitizer, InlineImages $inlineImages, SeoMetadata $seo): Response
    {
        $article = $this->publishedArticle($id);
        $canonicalSlug = $this->articleUrls->slug($article->title, $article->legacyId);

        if ($slug !== $canonicalSlug) {
            return $this->redirectToRoute('app_article', ['id' => $id, 'slug' => $canonicalSlug], Response::HTTP_MOVED_PERMANENTLY);
        }

        $body = $inlineImages->publicHtml($sanitizer->forDisplay($article->body), 'app_article_inline_image', ['id' => $id]);

        return $this->render('news/show.html.twig', [
            'article' => $article,
            'body' => $sanitizer->captionImages($body),
            'seo' => $seo->forArticle($article, $body),
        ]);
    }

    #[Route('/news/{id}', name: 'app_article_by_id', requirements: ['id' => '[1-9][0-9]{0,9}'], methods: ['GET'])]
    public function byId(int $id): Response
    {
        $article = $this->publishedArticle($id);

        return $this->redirectToRoute('app_article', $this->routeParameters($article), Response::HTTP_MOVED_PERMANENTLY);
    }

    #[Route('/news/{id}/media/{name}', name: 'app_article_inline_image', requirements: ['id' => '[1-9][0-9]{0,9}', 'name' => ImageStorage::NAME_PATTERN], methods: ['GET'])]
    public function inlineImage(int $id, string $name, InlineImages $images): Response
    {
        if (!$images->contains($this->publishedArticle($id)->body, $name)) {
            throw $this->createNotFoundException();
        }

        return $images->response($name) ?? throw $this->createNotFoundException();
    }

    #[Route('/news/{id}/image', name: 'app_article_image', requirements: ['id' => '[1-9][0-9]{0,9}'], methods: ['GET'])]
    public function image(int $id, EditorialImages $images): Response
    {
        return $images->response($this->publishedArticle($id)->thumbnail) ?? throw $this->createNotFoundException();
    }

    #[Route('/article.php', name: 'legacy_article', methods: ['GET'])]
    #[Route('/article/{id}/{slug}', name: 'legacy_article_rewrite', requirements: ['id' => '[1-9][0-9]{0,9}', 'slug' => '[^/]+'], methods: ['GET'])]
    public function legacyArticle(Request $request, ?int $id = null): Response
    {
        $article = $this->publishedArticle($id ?? $request->query->getInt('article_id'));

        return $this->redirectToRoute('app_article', $this->routeParameters($article), Response::HTTP_MOVED_PERMANENTLY);
    }

    #[Route('/news.php', name: 'legacy_news', methods: ['GET'])]
    #[Route('/stories', name: 'legacy_stories', methods: ['GET'])]
    public function legacyNews(): Response
    {
        return $this->redirectToRoute('app_news', status: Response::HTTP_MOVED_PERMANENTLY);
    }

    private function publishedArticle(int $id): Article
    {
        return $this->articles->byPublicId($id) ?? throw $this->createNotFoundException();
    }

    /** @return array{id: int, slug: string} */
    private function routeParameters(Article $article): array
    {
        return ['id' => $article->id, 'slug' => $this->articleUrls->slug($article->title, $article->legacyId)];
    }
}
