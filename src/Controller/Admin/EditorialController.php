<?php

declare(strict_types=1);

namespace App\Controller\Admin;

use App\Content\RichTextSanitizer;
use App\Entity\AdminUser;
use App\Entity\Article;
use App\Entity\ArticleStatus;
use App\Entity\Project;
use App\Form\EditorialType;
use App\Media\EditorialImages;
use App\Media\ImageStorage;
use App\Repository\ArticleRepository;
use App\Repository\ProjectRepository;
use Doctrine\DBAL\Exception\UniqueConstraintViolationException;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\Form\FormError;
use Symfony\Component\Form\SubmitButton;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Symfony\Component\HttpFoundation\File\UploadedFile;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\String\Slugger\AsciiSlugger;

#[Route('/admin/{kind}', requirements: ['kind' => 'articles|projects'])]
final class EditorialController extends AbstractController
{
    public function __construct(
        private readonly ArticleRepository $articles,
        private readonly ProjectRepository $projects,
        private readonly EntityManagerInterface $entities,
        private readonly ImageStorage $images,
        private readonly RichTextSanitizer $sanitizer,
    ) {
    }

    #[Route('', name: 'admin_editor_index', methods: ['GET'])]
    public function index(string $kind): Response
    {
        $items = 'projects' === $kind ? $this->projects->findBy([], ['id' => 'DESC']) : $this->articles->findBy([], ['id' => 'DESC']);

        return $this->render('admin/editorial/index.html.twig', ['items' => $items, 'kind' => $kind]);
    }

    #[Route('/{id}/thumbnail', name: 'admin_editor_thumbnail', requirements: ['id' => '[1-9][0-9]{0,9}'], methods: ['GET'])]
    public function thumbnail(string $kind, int $id, EditorialImages $images): BinaryFileResponse
    {
        $item = $this->findItem($kind, $id);

        return $images->response($item?->thumbnail) ?? throw $this->createNotFoundException();
    }

    #[Route('/new', name: 'admin_editor_new', methods: ['GET', 'POST'])]
    #[Route('/{id}/edit', name: 'admin_editor_edit', requirements: ['id' => '[1-9][0-9]{0,9}'], methods: ['GET', 'POST'])]
    public function edit(string $kind, Request $request, ?int $id = null): Response
    {
        $project = 'projects' === $kind;
        $item = null === $id
            ? ($project ? new Project() : new Article())
            : $this->findItem($kind, $id);

        if (null === $item) {
            throw $this->createNotFoundException();
        }

        $alreadyPublished = $item instanceof Project ? $item->published : ArticleStatus::Published === $item->status;
        $form = $this->createForm(EditorialType::class, [
            'title' => $item->title ?? '',
            'summary' => $item instanceof Project ? ($item->subtitle ?? '') : ($item->description ?? ''),
            'body' => $this->sanitizer->forEditing($item->body ?? ''),
        ] + ($item instanceof Project ? ['startedAt' => $item->startedAt] : ['category' => $item->type ?? '']), [
            'project' => $project,
            'already_published' => $alreadyPublished,
        ]);
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            $title = (string) $form->get('title')->getData();
            $title = preg_replace('/\s*\R\s*/u', ' ', $title) ?? $title;
            $summary = (string) $form->get('summary')->getData();
            $body = (string) $form->get('body')->getData();
            $body = $this->sanitizer->sanitize($body === strip_tags($body)
                ? nl2br(htmlspecialchars($body, \ENT_QUOTES | \ENT_SUBSTITUTE, 'UTF-8'), false)
                : $body);
            $action = $form->get('publish');
            $published = $alreadyPublished || ($action instanceof SubmitButton && $action->isClicked());
            $upload = $form->get('image')->getData();

            if ('' === trim($body)) {
                $form->get('body')->addError(new FormError('Enter content that can be displayed on the site.'));
            } else {
                try {
                    $this->images->saveWithUpload($upload instanceof UploadedFile ? $upload : null, function (?string $image) use ($item, $title, $summary, $body, $published, $form, $id): void {
                        $item->title = $title;
                        $item->body = $body;
                        $item->thumbnail = $image ?? $item->thumbnail;
                        if ($item instanceof Project) {
                            $item->subtitle = $summary;
                            $item->published = $published;
                            $startedAt = $form->get('startedAt')->getData();
                            $item->startedAt = $startedAt instanceof \DateTimeImmutable ? $startedAt : null;
                            if (null === $id) {
                                $item->slug = $this->newSlug($title);
                            }
                        } else {
                            $item->description = $summary;
                            $item->type = (string) $form->get('category')->getData();
                            if ($published && ArticleStatus::Published !== $item->status) {
                                $item->publishedAt ??= new \DateTimeImmutable('now', new \DateTimeZone('UTC'));
                            }
                            $item->status = $published ? ArticleStatus::Published : ArticleStatus::Draft;
                            if (null === $id) {
                                $author = $this->getUser();
                                if (!$author instanceof AdminUser) {
                                    throw $this->createAccessDeniedException();
                                }
                                $item->author = $author;
                                $item->createdAt = new \DateTimeImmutable('now', new \DateTimeZone('UTC'));
                            }
                        }
                        $this->entities->persist($item);
                        $this->entities->flush();
                    });

                    $this->addFlash('success', match (true) {
                        $alreadyPublished => 'Changes published.',
                        $published => $project ? 'Project published.' : 'Article published.',
                        default => 'Draft saved.',
                    });

                    return $this->redirectToRoute('admin_editor_edit', ['kind' => $kind, 'id' => $item->id], Response::HTTP_SEE_OTHER);
                } catch (\InvalidArgumentException $exception) {
                    $form->get('image')->addError(new FormError($exception->getMessage()));
                } catch (UniqueConstraintViolationException) {
                    $form->addError(new FormError('A project with this URL already exists. Please try again.'));
                }
            }
        }

        return $this->render('admin/editorial/edit.html.twig', ['form' => $form, 'kind' => $kind, 'item' => $item]);
    }

    private function findItem(string $kind, int $id): Article|Project|null
    {
        return 'projects' === $kind ? $this->projects->find($id) : $this->articles->find($id);
    }

    private function newSlug(string $title): string
    {
        $base = rtrim(substr((new AsciiSlugger('en'))->slug($title)->lower()->toString(), 0, 150), '-') ?: 'project';

        return null === $this->projects->findOneBy(['slug' => $base]) ? $base : $base.'-'.bin2hex(random_bytes(4));
    }
}
