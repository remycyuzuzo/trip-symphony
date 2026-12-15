<?php

declare(strict_types=1);

namespace App\Entity;

use Doctrine\ORM\Mapping as ORM;

#[ORM\Entity]
class Fundraiser
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    public ?int $id = null;

    #[ORM\Column(length: 255)]
    public string $title = '';

    #[ORM\Column(length: 180, unique: true)]
    public string $slug;

    #[ORM\Column(type: 'text')]
    public string $body = '';

    #[ORM\Column(length: 2)]
    public string $language = 'en';

    #[ORM\Column(type: 'text', nullable: true)]
    public ?string $emailFooter = null;

    #[ORM\Column]
    public bool $published = false;
}
