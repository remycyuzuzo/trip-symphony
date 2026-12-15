<?php

declare(strict_types=1);

namespace App\Entity;

use App\Repository\ArticleRepository;
use Doctrine\ORM\Mapping as ORM;

#[ORM\Entity(repositoryClass: ArticleRepository::class)]
#[ORM\Table(name: 'article')]
class Article
{
    use ImportedIdentity;

    #[ORM\Column(length: 1000)]
    public string $title;

    #[ORM\Column(length: 2000)]
    public string $description;

    #[ORM\Column(type: 'text', length: 16777215)]
    public string $body;

    #[ORM\Column(length: 255, nullable: true)]
    public ?string $thumbnail = null;

    #[ORM\Column]
    public \DateTimeImmutable $createdAt;

    #[ORM\Column(nullable: true)]
    public ?\DateTimeImmutable $publishedAt = null;

    #[ORM\Column(length: 20)]
    public string $type;

    #[ORM\Column(length: 16, enumType: ArticleStatus::class)]
    public ArticleStatus $status = ArticleStatus::Draft;

    #[ORM\ManyToOne]
    #[ORM\JoinColumn(nullable: false)]
    public AdminUser $author;

    public function publicationDate(): ?\DateTimeImmutable
    {
        return $this->publishedAt ?? (null !== $this->legacyId ? $this->createdAt : null);
    }
}
