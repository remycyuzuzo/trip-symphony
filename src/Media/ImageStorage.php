<?php

declare(strict_types=1);

namespace App\Media;

use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\Filesystem\Filesystem;
use Symfony\Component\HttpFoundation\File\UploadedFile;

final class ImageStorage
{
    public const string NAME_PATTERN = '[0-9a-f]{32}\.(?:jpg|png|webp)';

    private const int MAX_BYTES = 5 * 1024 * 1024;
    private const int MAX_PIXELS = 12_000_000;
    private const int MAX_SIDE = 8192;
    private const array EXTENSIONS = [
        \IMAGETYPE_JPEG => 'jpg',
        \IMAGETYPE_PNG => 'png',
        \IMAGETYPE_WEBP => 'webp',
    ];
    private const array MIME_TYPES = [
        'jpg' => 'image/jpeg',
        'png' => 'image/png',
        'webp' => 'image/webp',
    ];

    public function __construct(
        private readonly Filesystem $filesystem,
        #[Autowire('%kernel.project_dir%/var/uploads/images')]
        private readonly string $directory,
    ) {
    }

    public function store(UploadedFile $upload): string
    {
        $size = $upload->isValid() ? $upload->getSize() : false;
        if (false === $size || $size < 1 || $size > self::MAX_BYTES) {
            throw new \InvalidArgumentException('Upload a non-empty image no larger than 5 MiB.');
        }

        $bytes = $upload->getContent();
        $info = @getimagesizefromstring($bytes);
        $extension = $info ? (self::EXTENSIONS[$info[2]] ?? null) : null;
        if (null === $extension || (new \finfo(\FILEINFO_MIME_TYPE))->buffer($bytes) !== self::MIME_TYPES[$extension]) {
            throw new \InvalidArgumentException('Use a valid JPEG, PNG or WebP image.');
        }

        [$width, $height] = $info;
        if ($width < 1 || $height < 1 || $width > self::MAX_SIDE || $height > self::MAX_SIDE || $width * $height > self::MAX_PIXELS) {
            throw new \InvalidArgumentException('Use an image with at most 12 million pixels and no side longer than 8192 pixels.');
        }

        $image = @imagecreatefromstring($bytes);
        if (false === $image) {
            throw new \InvalidArgumentException('The image could not be decoded.');
        }

        $this->filesystem->mkdir($this->directory, 0700);
        $name = bin2hex(random_bytes(16)).'.'.$extension;
        $temporary = $this->filesystem->tempnam($this->directory, '.upload-');

        try {
            imagesavealpha($image, true);
            $written = match ($extension) {
                'jpg' => @imagejpeg($image, $temporary, 88),
                'png' => @imagepng($image, $temporary),
                'webp' => @imagewebp($image, $temporary, 88),
            };

            if (!$written || !$this->filesystem->exists($temporary) || !filesize($temporary)) {
                throw new \RuntimeException('The processed image could not be written.');
            }

            $this->filesystem->rename($temporary, $this->directory.'/'.$name);
        } finally {
            $this->filesystem->remove($temporary);
        }

        return $name;
    }

    /** @param callable(?string): void $save */
    public function saveWithUpload(?UploadedFile $upload, callable $save): void
    {
        $name = $upload ? $this->store($upload) : null;

        try {
            $save($name);
        } catch (\Throwable $exception) {
            if (null !== $name) {
                $this->filesystem->remove($this->directory.'/'.$name);
            }

            throw $exception;
        }
    }

    /** @return array{path: string, mime: string}|null */
    public function locate(string $name): ?array
    {
        if (!preg_match('/\A'.self::NAME_PATTERN.'\z/', $name)) {
            return null;
        }

        $path = $this->directory.'/'.$name;
        if (!is_file($path) || is_link($path)) {
            return null;
        }

        return ['path' => $path, 'mime' => self::MIME_TYPES[pathinfo($name, \PATHINFO_EXTENSION)]];
    }
}
