<?php

declare(strict_types=1);

namespace App\Entity;

use Doctrine\ORM\Mapping as ORM;

#[ORM\Entity]
#[ORM\Table(name: 'staff_member')]
class StaffMember
{
    use ImportedIdentity;

    #[ORM\Column(length: 50)]
    public string $firstName;

    #[ORM\Column(length: 50)]
    public string $lastName;

    #[ORM\Column(length: 400)]
    public string $bio;

    #[ORM\Column(length: 255, nullable: true)]
    public ?string $photo = null;

    #[ORM\Column(length: 10)]
    public string $status;

    #[ORM\ManyToOne]
    #[ORM\JoinColumn(nullable: false)]
    public StaffPosition $position;
}
