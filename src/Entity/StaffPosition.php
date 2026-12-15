<?php

declare(strict_types=1);

namespace App\Entity;

use Doctrine\ORM\Mapping as ORM;

#[ORM\Entity]
#[ORM\Table(name: 'staff_position')]
class StaffPosition
{
    use ImportedIdentity;

    #[ORM\Column(length: 50)]
    public string $title;

    #[ORM\Column]
    public int $maxHeadcount;
}
