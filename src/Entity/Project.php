<?php

declare(strict_types=1);

namespace App\Entity;

use App\Repository\ProjectRepository;
use Doctrine\ORM\Mapping as ORM;

#[ORM\Entity(repositoryClass: ProjectRepository::class)]
#[ORM\Table(name: 'project')]
class Project
{
    use ImportedIdentity;

    #[ORM\Column(length: 100)]
    public string $title;

    #[ORM\Column(length: 570)]
    public string $subtitle;

    #[ORM\Column(type: 'text')]
    public string $body;

    #[ORM\Column(length: 255, nullable: true)]
    public ?string $thumbnail = null;

    #[ORM\Column(length: 180, unique: true)]
    public string $slug;

    #[ORM\Column(nullable: true)]
    public ?\DateTimeImmutable $startedAt = null;

    #[ORM\Column(length: 20, nullable: true)]
    public ?string $legacyStatus = null;

    #[ORM\Column]
    public bool $published = false;
}
