<?php

declare(strict_types=1);

namespace App\Content;

use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\HtmlSanitizer\HtmlSanitizer;
use Symfony\Component\HtmlSanitizer\HtmlSanitizerConfig;

final class RichTextSanitizer
{
    private readonly HtmlSanitizer $sanitizer;
    private readonly HtmlSanitizer $fundraiserSanitizer;

    public function __construct(
        #[Autowire('%kernel.project_dir%/public')]
        private readonly string $publicDirectory,
    ) {
        $config = (new HtmlSanitizerConfig())
            ->allowSafeElements()
            ->allowElement('img', ['src', 'alt', 'width', 'height', 'loading'])
            ->allowRelativeLinks()
            ->allowRelativeMedias()
            ->withMaxInputLength(16_777_215);
        $this->sanitizer = new HtmlSanitizer($config);
        $this->fundraiserSanitizer = new HtmlSanitizer($config->allowElement('div', ['data-fundraiser-form']));
    }

    public function sanitize(string $html, bool $fundraiser = false): string
    {
        return ($fundraiser ? $this->fundraiserSanitizer : $this->sanitizer)->sanitize($html);
    }

    public function forEditing(string $html, bool $fundraiser = false): string
    {
        $html = $this->sanitize($html, $fundraiser);

        return preg_replace(
            '~\b(src|href)="(?:https?://(?:www\.)?trip-terimbere\.org/|(?:\.\.?/)*)?(?=(?:images|media)/)~i',
            '$1="/',
            $html,
        ) ?? $html;
    }

    public function forDisplay(string $html, bool $fundraiser = false): string
    {
        $html = $this->forEditing($html, $fundraiser);

        return preg_replace_callback('~<img\b[^>]*\bsrc="(/images/[^"]*)"[^>]*>~i', function (array $match): string {
            $url = html_entity_decode($match[1], \ENT_QUOTES | \ENT_HTML5, 'UTF-8');
            $path = rawurldecode((string) parse_url($url, \PHP_URL_PATH));
            if (str_contains($path, "\0") || str_contains($path, '\\') || \in_array('..', explode('/', $path), true)) {
                return '';
            }

            return is_file($this->publicDirectory.$path) ? $match[0] : '';
        }, $html) ?? $html;
    }
}
