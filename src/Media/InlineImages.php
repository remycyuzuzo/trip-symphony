<?php

declare(strict_types=1);

namespace App\Media;

use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Symfony\Component\HttpFoundation\File\UploadedFile;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;

final class InlineImages
{
    public const string PREVIEW_PATH = '/admin/articles/media';

    public function __construct(
        #[Autowire(service: 'app.inline_image_storage')]
        private readonly ImageStorage $storage,
        private readonly UrlGeneratorInterface $urls,
    ) {
    }

    public function store(UploadedFile $upload): string
    {
        return self::PREVIEW_PATH.'/'.$this->storage->store($upload);
    }

    /** @param array<string, int|string> $parameters */
    public function publicHtml(string $html, string $route, array $parameters): string
    {
        return preg_replace_callback($this->sourcePattern(ImageStorage::NAME_PATTERN), fn (array $match): string => $match[1].$this->urls->generate(
            $route, ['name' => $match[2]] + $parameters,
        ).'"', $html) ?? $html;
    }

    public function contains(string $html, string $name): bool
    {
        return 1 === preg_match($this->sourcePattern(preg_quote($name, '~')), $html);
    }

    public function response(string $name): ?BinaryFileResponse
    {
        $file = $this->storage->locate($name);

        return null === $file ? null : new BinaryFileResponse($file['path'], headers: [
            'Cache-Control' => 'private, no-store',
            'Content-Type' => $file['mime'],
            'X-Content-Type-Options' => 'nosniff',
        ], public: false);
    }

    private function sourcePattern(string $namePattern): string
    {
        return '~(<img\b[^>]*?\ssrc=")'.self::PREVIEW_PATH.'/('.$namePattern.')"~';
    }
}
