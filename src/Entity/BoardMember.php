<?php

declare(strict_types=1);

namespace App\Entity;

use Doctrine\ORM\Mapping as ORM;

#[ORM\Entity]
#[ORM\Table(name: 'board_member')]
class BoardMember
{
    use ImportedIdentity;

    #[ORM\Column(length: 42)]
    public string $firstName;

    #[ORM\Column(length: 42)]
    public string $lastName;

    #[ORM\Column(length: 48)]
    public string $position;

    #[ORM\Column(length: 12)]
    public string $status;
}
