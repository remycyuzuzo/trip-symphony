<?php

declare(strict_types=1);

namespace App\Controller\Admin;

use App\Entity\AdminUser;
use App\Media\ImageStorage;
use App\Media\InlineImages;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Symfony\Component\HttpFoundation\File\UploadedFile;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\RateLimiter\RateLimiterFactoryInterface;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\CurrentUser;
use Symfony\Component\Security\Http\Attribute\IsGranted;

#[IsGranted('ROLE_ADMIN')]
#[Route(InlineImages::PREVIEW_PATH)]
final class InlineImageController extends AbstractController
{
    #[Route('', name: 'admin_article_image_upload', methods: ['POST'])]
    public function upload(
        #[CurrentUser] AdminUser $user,
        Request $request,
        InlineImages $images,
        #[Autowire(service: 'limiter.article_image_upload')]
        RateLimiterFactoryInterface $uploads,
    ): JsonResponse {
        if (!$this->isCsrfTokenValid('article-image-upload', $request->headers->get('X-CSRF-Token'))) {
            return $this->json(['error' => 'Refresh the editor and try the upload again.'], Response::HTTP_FORBIDDEN);
        }

        if (!$uploads->create($user->getUserIdentifier())->consume()->isAccepted()) {
            return $this->json(['error' => 'Too many image uploads. Wait a few minutes before trying again.'], Response::HTTP_TOO_MANY_REQUESTS);
        }

        $file = $request->files->get('image');
        if (!$file instanceof UploadedFile) {
            return $this->json(['error' => 'Choose a JPEG, PNG or WebP image.'], Response::HTTP_UNPROCESSABLE_ENTITY);
        }

        try {
            $source = $images->store($file);
        } catch (\InvalidArgumentException $exception) {
            return $this->json(['error' => $exception->getMessage()], Response::HTTP_UNPROCESSABLE_ENTITY);
        }

        return $this->json(['src' => $source], Response::HTTP_CREATED);
    }

    #[Route('/{name}', name: 'admin_article_image_preview', requirements: ['name' => ImageStorage::NAME_PATTERN], methods: ['GET'])]
    public function preview(string $name, InlineImages $images): BinaryFileResponse
    {
        return $images->response($name) ?? throw $this->createNotFoundException();
    }
}
