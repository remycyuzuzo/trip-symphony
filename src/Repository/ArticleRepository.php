<?php

declare(strict_types=1);

namespace App\Repository;

use App\Entity\Article;
use App\Entity\ArticleStatus;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/** @extends ServiceEntityRepository<Article> */
final class ArticleRepository extends ServiceEntityRepository
{
    private const array PUBLIC = ['status' => ArticleStatus::Published->value];

    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, Article::class);
    }

    /** @return list<array{id: int, legacyId: ?int, title: string, description: string, thumbnail: ?string, type: string, createdAt: \DateTimeImmutable}> */
    public function published(int $limit, int $offset = 0): array
    {
        return $this->createQueryBuilder('article')
            ->select('article.id, article.legacyId, article.title, article.description, article.thumbnail, article.type, article.createdAt')
            ->where('article.status = :status')
            ->setParameter('status', ArticleStatus::Published->value)
            ->orderBy('article.createdAt', 'DESC')
            ->addOrderBy('article.id', 'DESC')
            ->setMaxResults($limit)
            ->setFirstResult($offset)
            ->getQuery()
            ->getArrayResult();
    }

    public function publishedCount(): int
    {
        return $this->count(self::PUBLIC);
    }

    /** @return list<array{id: int, legacyId: ?int, title: string}> */
    public function publishedLinks(): array
    {
        return $this->createQueryBuilder('article')
            ->select('article.id, article.legacyId, article.title')
            ->where('article.status = :status')
            ->setParameter('status', self::PUBLIC['status'])
            ->orderBy('article.id', 'ASC')
            ->getQuery()
            ->getArrayResult();
    }

    /** @return list<array{id: int, title: string, createdAt: \DateTimeImmutable, published: int}> */
    public function recentForDashboard(int $limit): array
    {
        return $this->createQueryBuilder('article')
            ->select('article.id, article.title, article.createdAt, CASE WHEN article.status = :published THEN 1 ELSE 0 END AS published')
            ->setParameter('published', ArticleStatus::Published->value)
            ->orderBy('article.createdAt', 'DESC')
            ->addOrderBy('article.id', 'DESC')
            ->setMaxResults($limit)
            ->getQuery()
            ->getArrayResult();
    }

    public function byPublicId(int $id): ?Article
    {
        return $this->findOneBy(self::PUBLIC + ['id' => $id]);
    }
}
