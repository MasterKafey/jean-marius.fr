<?php

declare(strict_types=1);

namespace App\Blog\Infrastructure\Doctrine;

use App\Blog\Domain\Article;
use App\Blog\Domain\ArticleStatus;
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
            ->setParameter('published', ArticleStatus::Published->value)
            ->setParameter('now', $now, Types::DATETIMETZ_IMMUTABLE);

        if (null !== $categoryId) {
            $query->andWhere('a.content.categoryId = :category')->setParameter('category', $categoryId);
        }

        return $query;
    }

    public static function count(QueryBuilder $query): int
    {
        $count = (clone $query)->select('COUNT(a.id)')->getQuery()->getSingleScalarResult();
        \assert(is_numeric($count));

        return (int) $count;
    }
}
