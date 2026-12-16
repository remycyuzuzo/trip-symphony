<?php

declare(strict_types=1);

namespace App\Content;

use App\Entity\Article;
use App\Entity\Project;
use App\Media\EditorialImages;
use App\Routing\ArticleUrls;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;
use Symfony\Component\String\UnicodeString;
use Twig\Attribute\AsTwigFunction;

/** @phpstan-type PageMetadata array{title: string, description: string, canonical: string, jsonLd?: string} */
final class SeoMetadata
{
    private const string SITE_NAME = 'TRIP Terimbere';

    private const array MAIN_PAGES = [
        'app_home' => ['Rural Development and Education', 'Terimbere Rural Integrated Partnership (TRIP) supports education, agriculture, and rural livelihoods in Rwanda and the Central African Republic.'],
        'app_mission' => ['What We Do', 'Explore how TRIP supports education, food security, family well-being, and sustainable agriculture in rural communities.'],
        'app_about' => ['Who We Are', 'Learn about Terimbere Rural Integrated Partnership, its mission, and its work with rural communities in Rwanda and the Central African Republic.'],
        'app_structure' => ['Organizational Structure', 'See how TRIP is organized and how its leadership and teams support its development programmes.'],
        'app_board' => ['Board Members', 'Meet the board members who provide governance and oversight for Terimbere Rural Integrated Partnership.'],
        'app_impact' => ['Our Impact', 'See how TRIP supports rural families through education, farming, and community development projects.'],
        'app_education_impact' => ['Education and Community Development', 'Explore how TRIP combines literacy, academic support, mentorship, and agriculture to strengthen rural communities.'],
        'app_video' => ['Videos and Field Updates', 'Watch videos from TRIP and explore stories about its development programmes and work in the field.'],
        'app_careers' => ['Careers', 'Find recruitment notices and career opportunities at Terimbere Rural Integrated Partnership.'],
        'app_career_archive_2025' => ['2025 Nurse Recruitment Archive', 'Read TRIP’s archived 2025 nurse recruitment notice, including the role and application information.'],
        'app_contact' => ['Contact Us', 'Contact TRIP Terimbere by phone, email, or through the website form for questions about its programmes and activities.'],
        'app_donate' => ['Support Children’s Education in Rwanda', 'Learn how to sponsor primary or secondary education for children from vulnerable families supported by TRIP in Rwanda.'],
        'app_projects' => ['Projects', 'Explore TRIP’s projects in education, agriculture, livestock, and rural community development.'],
        'app_news' => ['News and Events', 'Read TRIP news, field reports, and updates on education, agriculture, and community development.'],
    ];

    private readonly ?string $canonicalOrigin;

    public function __construct(
        private readonly UrlGeneratorInterface $urls,
        private readonly ArticleUrls $articleUrls,
        private readonly EditorialImages $images,
        #[Autowire(env: 'DEFAULT_URI')]
        string $defaultUri,
    ) {
        $parts = parse_url($defaultUri);
        $this->canonicalOrigin = 'http://localhost' !== rtrim($defaultUri, '/') && isset($parts['scheme'], $parts['host'])
            ? $parts['scheme'].'://'.$parts['host'].(isset($parts['port']) ? ':'.$parts['port'] : '')
            : null;
    }

    /** @return list<string> */
    public function mainPageUrls(): array
    {
        return array_map(fn (string $route): string => $this->url($route), array_keys(self::MAIN_PAGES));
    }

    /** @return PageMetadata|null */
    #[AsTwigFunction('public_page_seo')]
    public function forPage(?string $route): ?array
    {
        if (null === $route || !isset(self::MAIN_PAGES[$route])) {
            return null;
        }

        [$title, $description] = self::MAIN_PAGES[$route];

        return $this->page($title, $description, $this->url($route));
    }

    /** @return PageMetadata */
    public function forNews(int $page): array
    {
        [$title, $description] = self::MAIN_PAGES['app_news'];
        if ($page > 1) {
            $title .= ' – Page '.$page;
            $description = \sprintf('Page %d of TRIP news, field reports, and programme updates.', $page);
        }

        return $this->page($title, $description, $this->url('app_news', $page > 1 ? ['page' => $page] : []));
    }

    /** @return PageMetadata */
    public function forProject(Project $project, string $body): array
    {
        return $this->page(
            $project->title,
            $this->description($project->subtitle, $body, 'Explore '.$project->title.' from '.self::SITE_NAME.'.'),
            $this->url('app_project', ['slug' => $project->slug]),
        );
    }

    /** @return PageMetadata */
    public function forArticle(Article $article, string $body): array
    {
        $metadata = $this->page(
            $article->title,
            $this->description($article->description, $body, $article->title.' from '.self::SITE_NAME.'.'),
            $this->url('app_article', ['id' => $article->id, 'slug' => $this->articleUrls->slug($article->title, $article->legacyId)]),
        );
        $organization = [
            '@type' => 'Organization',
            'name' => self::SITE_NAME,
            'url' => $this->url('app_home'),
        ];
        $schema = [
            '@context' => 'https://schema.org',
            '@type' => 'Article',
            'headline' => $article->title,
            'description' => $metadata['description'],
            'mainEntityOfPage' => $metadata['canonical'],
            'author' => $organization,
            'publisher' => $organization,
        ];
        $publishedAt = $article->publicationDate();
        if (null !== $publishedAt) {
            $schema['datePublished'] = $publishedAt->setTimezone(new \DateTimeZone('UTC'))->format(\DATE_ATOM);
        }
        if ($this->images->exists($article->thumbnail)) {
            $schema['image'] = $this->url('app_article_image', ['id' => $article->id]);
        }
        $metadata['jsonLd'] = json_encode($schema, \JSON_THROW_ON_ERROR | \JSON_HEX_TAG | \JSON_INVALID_UTF8_SUBSTITUTE);

        return $metadata;
    }

    /** @param array<string, int|string|null> $parameters */
    public function url(string $route, array $parameters = []): string
    {
        if (null === $this->canonicalOrigin) {
            return $this->urls->generate($route, $parameters, UrlGeneratorInterface::ABSOLUTE_URL);
        }

        return $this->canonicalOrigin.$this->urls->generate($route, $parameters, UrlGeneratorInterface::ABSOLUTE_PATH);
    }

    /** @return PageMetadata */
    private function page(string $title, string $description, string $canonical): array
    {
        return ['title' => $title.' | '.self::SITE_NAME, 'description' => $description, 'canonical' => $canonical];
    }

    private function description(string $summary, string $body, string $fallback): string
    {
        $description = $this->plainText($summary) ?: $this->plainText($body) ?: $this->plainText($fallback);

        return (new UnicodeString($description))->truncate(160, '…', false)->toString();
    }

    private function plainText(string $html): string
    {
        $html = preg_replace('~</(?:p|div|li|h[1-6]|blockquote|td|th)>|<br\b[^>]*>~i', ' ', $html) ?? $html;
        $text = html_entity_decode(strip_tags($html), \ENT_QUOTES | \ENT_HTML5, 'UTF-8');

        return trim(preg_replace('/\s+/u', ' ', $text) ?? $text);
    }
}
