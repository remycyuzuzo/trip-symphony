<?php

declare(strict_types=1);

namespace App\Controller;

use App\Repository\ArticleRepository;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

final class PublicPageController extends AbstractController
{
    #[Route('/what-we-do', name: 'app_mission', defaults: ['page' => 'mission'], methods: ['GET'])]
    #[Route('/about/who-we-are', name: 'app_about', defaults: ['page' => 'about'], methods: ['GET'])]
    #[Route('/about/structure', name: 'app_structure', defaults: ['page' => 'structure'], methods: ['GET'])]
    #[Route('/our-impact', name: 'app_impact', defaults: ['page' => 'impact'], methods: ['GET'])]
    #[Route('/our-impact/education-and-community-development', name: 'app_education_impact', defaults: ['page' => 'education_impact'], methods: ['GET'])]
    #[Route('/video', name: 'app_video', defaults: ['page' => 'video'], methods: ['GET'])]
    #[Route('/careers', name: 'app_careers', defaults: ['page' => 'careers'], methods: ['GET'])]
    #[Route('/careers/nurse-recruitment-2025', name: 'app_career_archive_2025', defaults: ['page' => 'career_archive_2025'], methods: ['GET'])]
    public function show(string $page, ArticleRepository $articles): Response
    {
        return $this->render("page/$page.html.twig", 'video' === $page ? ['articles' => $articles->published(3)] : []);
    }

    #[Route('/index.php', name: 'legacy_home', defaults: ['target' => 'app_home'], methods: ['GET'])]
    #[Route('/what-we-do.php', name: 'legacy_mission', defaults: ['target' => 'app_mission'], methods: ['GET'])]
    #[Route('/who-we-are.php', name: 'legacy_about', defaults: ['target' => 'app_about'], methods: ['GET'])]
    #[Route('/who-we-are', name: 'legacy_about_clean', defaults: ['target' => 'app_about'], methods: ['GET'])]
    #[Route('/stracture.php', name: 'legacy_structure', defaults: ['target' => 'app_structure'], methods: ['GET'])]
    #[Route('/our-impact.php', name: 'legacy_impact', defaults: ['target' => 'app_impact'], methods: ['GET'])]
    #[Route('/impact.php', name: 'legacy_education_impact', defaults: ['target' => 'app_education_impact'], methods: ['GET'])]
    #[Route('/video.php', name: 'legacy_video', defaults: ['target' => 'app_video'], methods: ['GET'])]
    #[Route('/video.html', name: 'legacy_video_html', defaults: ['target' => 'app_video'], methods: ['GET'])]
    #[Route('/careers.php', name: 'legacy_careers', defaults: ['target' => 'app_careers'], methods: ['GET'])]
    #[Route('/open-positions.php', name: 'legacy_open_positions', defaults: ['target' => 'app_careers'], methods: ['GET'])]
    #[Route('/careers/open-positions', name: 'legacy_open_positions_clean', defaults: ['target' => 'app_careers'], methods: ['GET'])]
    #[Route('/careers/nurse-recruitment-2024', name: 'legacy_retired_career_archive', defaults: ['target' => 'app_careers'], methods: ['GET'])]
    #[Route('/call-for-application-nurse-position-deadline-30-dec-2024.php', name: 'legacy_career_archive', defaults: ['target' => 'app_career_archive_2025'], methods: ['GET'])]
    #[Route('/contact-us.php', name: 'legacy_contact', defaults: ['target' => 'app_contact'], methods: ['GET'])]
    #[Route('/donate.php', name: 'legacy_donate', defaults: ['target' => 'app_donate'], methods: ['GET'])]
    public function legacy(string $target): RedirectResponse
    {
        return $this->redirectToRoute($target, status: Response::HTTP_MOVED_PERMANENTLY);
    }
}
