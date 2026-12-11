<?php

declare(strict_types=1);

namespace App\Reviews\Infrastructure\Doctrine;

use App\Reviews\Domain\Review;
use App\Reviews\Domain\ReviewNotFound;
use App\Reviews\Domain\ReviewRepository;
use App\Shared\Domain\Revision\StaleVersion;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\OptimisticLockException;
use Doctrine\ORM\QueryBuilder;
use Symfony\Component\Uid\Uuid;

/**
 * save() flushe : la colonne version (verrou optimiste) monte à chaque
 * enregistrement qui change l'avis, sélection comprise.
 */
final readonly class DoctrineReviewRepository implements ReviewRepository
{
    public function __construct(private EntityManagerInterface $entityManager) {}

    #[\Override]
    public function get(string $id): Review
    {
        $review = Uuid::isValid($id) ? $this->entityManager->find(Review::class, $id) : null;

        return $review ?? throw ReviewNotFound::withId($id);
    }

    #[\Override]
    public function save(Review $review): void
    {
        try {
            $this->entityManager->persist($review);
            $this->entityManager->flush();
        } catch (OptimisticLockException) {
            throw StaleVersion::create();
        }
    }

    #[\Override]
    public function remove(Review $review): void
    {
        $this->entityManager->remove($review);
        $this->entityManager->flush();
    }

    #[\Override]
    public function all(): array
    {
        return $this->reviews($this->ordered()->getQuery()->getResult());
    }

    #[\Override]
    public function selected(int $limit): array
    {
        if ($limit < 1) {
            return [];
        }

        $query = $this->ordered()->where('r.selected = true')->setMaxResults($limit);

        return $this->reviews($query->getQuery()->getResult());
    }

    /**
     * Reçu le plus récemment d'abord, sans date à la fin (PostgreSQL les
     * placerait en tête d'un tri décroissant), puis créé le plus récemment.
     */
    private function ordered(): QueryBuilder
    {
        return $this->entityManager->createQueryBuilder()
            ->select('r')
            ->addSelect('CASE WHEN r.content.receivedOn IS NULL THEN 1 ELSE 0 END AS HIDDEN undated')
            ->from(Review::class, 'r')
            ->orderBy('undated', \SortDirection::Ascending)
            ->addOrderBy('r.content.receivedOn', \SortDirection::Descending)
            ->addOrderBy('r.createdAt', \SortDirection::Descending)
            ->addOrderBy('r.id', \SortDirection::Descending);
    }

    /**
     * @return list<Review>
     */
    private function reviews(mixed $result): array
    {
        \assert(\is_array($result));

        return array_values(array_filter($result, static fn(mixed $review): bool => $review instanceof Review));
    }
}
