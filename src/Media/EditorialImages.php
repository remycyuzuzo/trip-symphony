<?php

declare(strict_types=1);

namespace App\Media;

use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Twig\Attribute\AsTwigFunction;

final class EditorialImages
{
    private const array LEGACY_MIME = [
        'jpg' => 'image/jpeg', 'jpeg' => 'image/jpeg', 'png' => 'image/png',
        'gif' => 'image/gif', 'webp' => 'image/webp',
    ];

    public function __construct(
        private readonly ImageStorage $storage,
        #[Autowire('%kernel.project_dir%/resources/legacy-thumbnails')]
        private readonly string $legacyDirectory,
    ) {
    }

    #[AsTwigFunction('editorial_image_exists')]
    public function exists(?string $name): bool
    {
        return null !== $this->find($name);
    }

    public function response(?string $name): ?BinaryFileResponse
    {
        $file = $this->find($name);

        return null === $file ? null : new BinaryFileResponse($file['path'], headers: [
            'Content-Type' => $file['mime'],
            'Cache-Control' => 'private, no-store',
            'X-Content-Type-Options' => 'nosniff',
        ], public: false);
    }

    /** @return array{path: string, mime: string}|null */
    private function find(?string $name): ?array
    {
        if (null === $name || '' === $name || preg_match('~[/\\\\:\x00-\x1f]~', $name)) {
            return null;
        }

        if (preg_match('/\A'.ImageStorage::NAME_PATTERN.'\z/', $name)) {
            return $this->storage->locate($name);
        }

        $path = $this->legacyDirectory.'/'.$name;
        $mime = self::LEGACY_MIME[strtolower(pathinfo($name, \PATHINFO_EXTENSION))] ?? null;

        return null !== $mime && is_file($path) && !is_link($path) ? ['path' => $path, 'mime' => $mime] : null;
    }
}
