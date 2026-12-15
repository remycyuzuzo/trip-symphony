<?php

declare(strict_types=1);

namespace App\Controller\Admin;

use App\Entity\ArticleStatus;
use App\Entity\StaffMember;
use App\Repository\ArticleRepository;
use App\Repository\ProjectRepository;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Authentication\AuthenticationUtils;

final class AdminController extends AbstractController
{
    #[Route('/admin', name: 'admin_home', methods: ['GET'])]
    public function home(ArticleRepository $articles, ProjectRepository $projects, EntityManagerInterface $entities): Response
    {
        if ($this->isGranted('ROLE_SET_PASSWORD')) {
            return $this->redirectToRoute('admin_account_password');
        }

        return $this->render('admin/home.html.twig', [
            'articles_published' => $articles->publishedCount(),
            'articles_draft' => $articles->count(['status' => ArticleStatus::Draft->value]),
            'projects_published' => $projects->count(['published' => true]),
            'projects_draft' => $projects->count(['published' => false]),
            'staff_total' => $entities->getRepository(StaffMember::class)->count([]),
            'recent_articles' => $articles->recentForDashboard(5),
        ], $this->privateResponse());
    }

    #[Route('/admin/login', name: 'admin_login', methods: ['GET', 'POST'])]
    public function login(AuthenticationUtils $authentication): Response
    {
        if ($this->isGranted('ROLE_SET_PASSWORD')) {
            return $this->redirectToRoute('admin_account_password');
        }

        if ($this->isGranted('ROLE_ADMIN')) {
            return $this->redirectToRoute('admin_home');
        }

        return $this->render('admin/login.html.twig', [
            'last_email' => $authentication->getLastUsername(),
            'failed' => null !== $authentication->getLastAuthenticationError(),
        ], $this->privateResponse());
    }

    #[Route('/admin/logout', name: 'admin_logout', methods: ['POST'])]
    public function logout(): never
    {
        throw new \LogicException('The security firewall handles logout.');
    }

    private function privateResponse(): Response
    {
        return new Response(headers: ['Cache-Control' => 'private, no-store']);
    }
}
