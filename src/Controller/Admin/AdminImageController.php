<?php

declare(strict_types=1);

namespace App\Controller\Admin;

use App\Media\ImageStorage;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;

#[IsGranted('ROLE_ADMIN')]
final class AdminImageController extends AbstractController
{
    #[Route('/admin/media/{name}', name: 'admin_image_preview', requirements: ['name' => ImageStorage::NAME_PATTERN], methods: ['GET'])]
    public function __invoke(string $name, ImageStorage $storage): BinaryFileResponse
    {
        $image = $storage->locate($name) ?? throw $this->createNotFoundException();

        return new BinaryFileResponse($image['path'], headers: [
            'Cache-Control' => 'private, no-store',
            'Content-Type' => $image['mime'],
            'X-Content-Type-Options' => 'nosniff',
        ], public: false);
    }
}
