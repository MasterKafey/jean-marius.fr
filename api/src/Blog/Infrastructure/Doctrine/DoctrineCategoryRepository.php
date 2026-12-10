<?php

declare(strict_types=1);

namespace App\Blog\Infrastructure\Doctrine;

use App\Blog\Domain\Category;
use App\Blog\Domain\CategoryNotFound;
use App\Blog\Domain\CategoryRepository;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\Uid\Uuid;

final readonly class DoctrineCategoryRepository implements CategoryRepository
{
    public function __construct(private EntityManagerInterface $entityManager) {}

    #[\Override]
    public function get(string $id): Category
    {
        $category = Uuid::isValid($id) ? $this->entityManager->find(Category::class, $id) : null;

        return $category ?? throw CategoryNotFound::withId($id);
    }

    #[\Override]
    public function findBySlug(string $slug): ?Category
    {
        return $this->entityManager->getRepository(Category::class)->findOneBy(['slug.value' => $slug]);
    }

    #[\Override]
    public function all(): array
    {
        return $this->entityManager->getRepository(Category::class)->findBy([], ['name' => 'ASC']);
    }

    #[\Override]
    public function save(Category $category): void
    {
        $this->entityManager->persist($category);
        $this->entityManager->flush();
    }

    /**
     * La base refuse (ON DELETE RESTRICT) une catégorie encore utilisée par le
     * contenu en ligne ou par une révision en attente : l'application vérifie
     * hasArticles avant.
     */
    #[\Override]
    public function remove(Category $category): void
    {
        $this->entityManager->remove($category);
        $this->entityManager->flush();
    }

    #[\Override]
    public function countVisibleArticles(string $categoryId, \DateTimeImmutable $now): int
    {
        if (!Uuid::isValid($categoryId)) {
            return 0;
        }

        return VisibleArticles::count(VisibleArticles::query($this->entityManager, $now, $categoryId));
    }

    /**
     * Tout statut, contenu en ligne ou révision en attente.
     */
    #[\Override]
    public function hasArticles(string $categoryId): bool
    {
        if (!Uuid::isValid($categoryId)) {
            return false;
        }

        return (bool) $this->entityManager->getConnection()->fetchOne(
            'SELECT EXISTS (
                SELECT 1 FROM articles WHERE category_id = :category
                UNION ALL
                SELECT 1 FROM article_revisions WHERE category_id = :category
            )',
            ['category' => $categoryId],
        );
    }
}
