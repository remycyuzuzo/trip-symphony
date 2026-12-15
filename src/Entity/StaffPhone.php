<?php

declare(strict_types=1);

namespace App\Entity;

use Doctrine\ORM\Mapping as ORM;

#[ORM\Entity]
#[ORM\Table(name: 'staff_phone')]
class StaffPhone
{
    use ImportedIdentity;

    #[ORM\Column(length: 30)]
    public string $number;

    #[ORM\ManyToOne]
    #[ORM\JoinColumn(nullable: false)]
    public StaffMember $staffMember;
}
