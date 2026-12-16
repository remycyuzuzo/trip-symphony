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

    /**
     * Shows each image's description as a visible caption. Expects sanitized HTML.
     *
     * Figures that already have a caption are left alone. The wrapper uses spans because
     * editor images sit inside paragraphs, where a figure element would be invalid.
     */
    public function captionImages(string $html): string
    {
        return preg_replace_callback('~<figure\b[^>]*>(?:(?!</figure>|<figcaption\b).)*+<figcaption\b.*?</figure>(*SKIP)(*FAIL)|<img\b[^>]*>~is', static function (array $match): string {
            // Relative sources cannot load on article pages, and browsers already show their description.
            if (1 !== preg_match('~\ssrc="(?:/|https?://)~i', $match[0])
                || 1 !== preg_match('~\salt="([^"]*)"~i', $match[0], $alt)) {
                return $match[0];
            }
            $caption = trim(html_entity_decode($alt[1], \ENT_QUOTES | \ENT_HTML5, 'UTF-8'));
            if ('' === $caption) {
                return $match[0];
            }

            // Screen readers already announce the alt text, so the visible copy is hidden from them.
            return '<span class="article-image">'.$match[0].'<span class="article-image-caption" aria-hidden="true">'
                .htmlspecialchars($caption, \ENT_QUOTES | \ENT_SUBSTITUTE, 'UTF-8').'</span></span>';
        }, $html) ?? $html;
    }
}
