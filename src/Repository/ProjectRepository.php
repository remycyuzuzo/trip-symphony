<?php

declare(strict_types=1);

namespace App\Repository;

use App\Entity\Project;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;
use Twig\Attribute\AsTwigFunction;

/** @extends ServiceEntityRepository<Project> */
final class ProjectRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, Project::class);
    }

    /** @return list<Project> */
    public function published(?int $limit = null): array
    {
        return $this->findBy(['published' => true], ['startedAt' => 'DESC', 'id' => 'DESC'], $limit);
    }

    /** @return list<array{title: string, slug: string}> */
    #[AsTwigFunction('published_project_links')]
    public function publishedLinks(): array
    {
        return $this->createQueryBuilder('project')
            ->select('project.title, project.slug')
            ->where('project.published = true')
            ->orderBy('project.startedAt', 'DESC')
            ->addOrderBy('project.id', 'DESC')
            ->getQuery()
            ->getArrayResult();
    }

    public function byPublicSlug(string $slug): ?Project
    {
        return $this->findOneBy(['slug' => $slug, 'published' => true]);
    }
}
