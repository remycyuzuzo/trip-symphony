<?php

declare(strict_types=1);

namespace App\Controller;

use App\Content\RichTextSanitizer;
use App\Content\SeoMetadata;
use App\Entity\Project;
use App\Media\EditorialImages;
use App\Media\ImageStorage;
use App\Media\InlineImages;
use App\Repository\ProjectRepository;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\String\Slugger\AsciiSlugger;

final class ProjectController extends AbstractController
{
    private const array LEGACY_SLUGS = [
        'modernizing-banana-farming' => 'twiteze-imbere-mu-buhinzi-project',
        'pig-farming' => 'twiteze-imbere-mu-bworozi-bw-ingurube-project',
    ];

    public function __construct(private readonly ProjectRepository $projects)
    {
    }

    #[Route('/projects', name: 'app_projects', methods: ['GET'])]
    public function index(): Response
    {
        return $this->render('projects/index.html.twig', ['projects' => $this->projects->published()]);
    }

    #[Route('/projects/{slug}', name: 'app_project', requirements: ['slug' => '[a-zA-Z0-9-]+'], methods: ['GET'])]
    public function show(string $slug, RichTextSanitizer $sanitizer, InlineImages $inlineImages, SeoMetadata $seo): Response
    {
        $project = $this->projectForPage(strtolower($slug));
        if ($slug !== $project->slug) {
            return $this->redirectToRoute('app_project', ['slug' => $project->slug], Response::HTTP_MOVED_PERMANENTLY);
        }

        $body = $inlineImages->publicHtml($sanitizer->forDisplay($project->body), 'app_project_inline_image', ['slug' => $slug]);

        return $this->render('projects/show.html.twig', [
            'project' => $project,
            'body' => $body,
            'seo' => $seo->forProject($project, $body),
        ]);
    }

    #[Route('/projects/{slug}/media/{name}', name: 'app_project_inline_image', requirements: ['slug' => '[a-z0-9-]+', 'name' => ImageStorage::NAME_PATTERN], methods: ['GET'])]
    public function inlineImage(string $slug, string $name, InlineImages $images): Response
    {
        if (!$images->contains($this->publishedProject($slug)->body, $name)) {
            throw $this->createNotFoundException();
        }

        return $images->response($name) ?? throw $this->createNotFoundException();
    }

    #[Route('/projects/{slug}/image', name: 'app_project_image', requirements: ['slug' => '[a-z0-9-]+'], methods: ['GET'])]
    public function image(string $slug, EditorialImages $images): Response
    {
        return $images->response($this->publishedProject($slug)->thumbnail) ?? throw $this->createNotFoundException();
    }

    #[Route('/projects.php', name: 'legacy_project', methods: ['GET'])]
    public function legacy(Request $request): Response
    {
        $title = $request->query->getString('project_title');
        if ('' === $title) {
            return $this->redirectToRoute('app_projects', status: Response::HTTP_MOVED_PERMANENTLY);
        }

        $slug = (new AsciiSlugger('en'))->slug($title)->lower()->toString();

        return $this->redirectToRoute('app_project', ['slug' => $this->projectForPage($slug)->slug], Response::HTTP_MOVED_PERMANENTLY);
    }

    private function projectForPage(string $slug): Project
    {
        return $this->projects->byPublicSlug($slug) ?? (isset(self::LEGACY_SLUGS[$slug])
            ? $this->publishedProject(self::LEGACY_SLUGS[$slug])
            : throw $this->createNotFoundException());
    }

    private function publishedProject(string $slug): Project
    {
        return $this->projects->byPublicSlug($slug) ?? throw $this->createNotFoundException();
    }
}
