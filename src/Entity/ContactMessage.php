<?php

declare(strict_types=1);

namespace App\Entity;

use Doctrine\ORM\Mapping as ORM;

#[ORM\Entity]
#[ORM\Table(name: 'contact_message')]
class ContactMessage
{
    use ImportedIdentity;

    #[ORM\Column(length: 70)]
    public string $senderName;

    #[ORM\Column(length: 180)]
    public string $senderEmail;

    #[ORM\Column(length: 150)]
    public string $subject;

    #[ORM\Column(type: 'text')]
    public string $body;

    #[ORM\Column(length: 50)]
    public string $country;

    #[ORM\Column]
    public \DateTimeImmutable $receivedAt;
}
