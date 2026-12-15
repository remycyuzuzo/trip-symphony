<?php

declare(strict_types=1);

namespace App\Controller;

use App\Entity\BoardMember;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

final class BoardController extends AbstractController
{
    #[Route('/about/board', name: 'app_board', methods: ['GET'])]
    public function index(EntityManagerInterface $entities): Response
    {
        return $this->render('page/board.html.twig', [
            'members' => $entities->getRepository(BoardMember::class)->findBy(['status' => 'active'], ['id' => 'ASC']),
        ]);
    }

    #[Route('/members.php', name: 'legacy_board', methods: ['GET'])]
    public function legacy(): Response
    {
        return $this->redirectToRoute('app_board', status: Response::HTTP_MOVED_PERMANENTLY);
    }
}
