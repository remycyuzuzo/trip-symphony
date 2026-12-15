<?php

declare(strict_types=1);

namespace App\Controller;

use App\Repository\ArticleRepository;
use App\Repository\ProjectRepository;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

final class HomeController extends AbstractController
{
    #[Route('/', name: 'app_home', methods: ['GET'])]
    public function __invoke(Request $request, ArticleRepository $articles, ProjectRepository $projects): Response
    {
        if (str_ends_with($request->getBaseUrl(), '/index.php')) {
            return $this->redirect($request->getBasePath().'/', Response::HTTP_MOVED_PERMANENTLY);
        }

        return $this->render('home/index.html.twig', [
            'articles' => $articles->published(3),
            'projects' => $projects->published(3),
        ]);
    }
}
