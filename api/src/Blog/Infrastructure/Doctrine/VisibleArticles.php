<?php

declare(strict_types=1);

namespace App\Blog\Infrastructure\Doctrine;

use App\Blog\Domain\Article;
use App\Shared\Domain\Publication\PublicationStatus;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\QueryBuilder;

/**
 * Règle de visibilité publique en DQL (pendant d'Article::isVisibleAt) :
 * publié et date de publication passée.
 */
final class VisibleArticles
{
    public static function query(EntityManagerInterface $entityManager, \DateTimeImmutable $now, ?string $categoryId): QueryBuilder
    {
        $query = $entityManager->createQueryBuilder()
            ->select('a')
            ->from(Article::class, 'a')
            ->where('a.status = :published')
            ->andWhere('a.publishedAt <= :now')
            ->setParameter('published', PublicationStatus::Published->value)
            ->setParameter('now', $now, Types::DATETIMETZ_IMMUTABLE);

        if (null !== $categoryId) {
            $query->andWhere('a.content.categoryId = :category')->setParameter('category', $categoryId);
        }

        return $query;
    }

    /**
     * @return array<string, int> nombre d'articles par identifiant de catégorie
     */
    public static function countsByCategory(QueryBuilder $query): array
    {
        $rows = (clone $query)
            ->select('a.content.categoryId AS category', 'COUNT(a.id) AS total')
            ->andWhere('a.content.categoryId IS NOT NULL')
            ->groupBy('a.content.categoryId')
            ->getQuery()
            ->getArrayResult();

        $counts = [];
        foreach ($rows as $row) {
            \assert(\is_array($row) && \is_string($row['category']) && is_numeric($row['total']));
            $counts[$row['category']] = (int) $row['total'];
        }

        return $counts;
    }

    public static function count(QueryBuilder $query): int
    {
        $count = (clone $query)->select('COUNT(a.id)')->getQuery()->getSingleScalarResult();
        \assert(is_numeric($count));

        return (int) $count;
    }
}
