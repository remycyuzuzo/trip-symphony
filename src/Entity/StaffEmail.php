<?php

declare(strict_types=1);

namespace App\Entity;

use Doctrine\ORM\Mapping as ORM;

#[ORM\Entity]
#[ORM\Table(name: 'staff_email')]
class StaffEmail
{
    use ImportedIdentity;

    #[ORM\Column(length: 90)]
    public string $address;

    #[ORM\ManyToOne]
    #[ORM\JoinColumn(nullable: false)]
    public StaffMember $staffMember;
}
