<?php

declare(strict_types=1);

namespace App\Blog\Infrastructure\Doctrine;

use App\Blog\Domain\Category;
use App\Blog\Domain\CategoryNotFound;
use App\Blog\Domain\CategoryRepository;
use App\Blog\Domain\InvalidArticle;
use Doctrine\DBAL\Exception\ForeignKeyConstraintViolationException;
use Doctrine\DBAL\Exception\UniqueConstraintViolationException;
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

    /**
     * L'application vérifie findBySlug avant de créer ; l'index unique tranche
     * une création concurrente (le seul index unique porte sur le slug).
     */
    #[\Override]
    public function save(Category $category): void
    {
        try {
            $this->entityManager->persist($category);
            $this->entityManager->flush();
        } catch (UniqueConstraintViolationException) {
            throw InvalidArticle::because('name', 'Cette catégorie existe déjà.');
        }
    }

    /**
     * La base refuse (ON DELETE RESTRICT) une catégorie encore utilisée par le
     * contenu en ligne ou par une révision en attente. L'application vérifie
     * hasArticles avant ; si un article y est classé entre-temps, la violation
     * de l'une de ces deux clés devient le même refus métier. Toute autre
     * violation reste une panne.
     */
    #[\Override]
    public function remove(Category $category): void
    {
        try {
            $this->entityManager->remove($category);
            $this->entityManager->flush();
        } catch (ForeignKeyConstraintViolationException $e) {
            if (!$this->isArticleCategoryKey($e)) {
                throw $e;
            }

            throw InvalidArticle::because('name', 'Cette catégorie contient des articles.');
        }
    }

    #[\Override]
    public function countVisibleArticles(string $categoryId, \DateTimeImmutable $now): int
    {
        if (!Uuid::isValid($categoryId)) {
            return 0;
        }

        return VisibleArticles::count(VisibleArticles::query($this->entityManager, $now, $categoryId));
    }

    #[\Override]
    public function visibleCounts(\DateTimeImmutable $now): array
    {
        return VisibleArticles::countsByCategory(VisibleArticles::query($this->entityManager, $now, null));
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

    #[\Override]
    public function articleCounts(): array
    {
        $counts = [];
        $rows = $this->entityManager->getConnection()->fetchAllKeyValue(
            'SELECT category_id, COUNT(DISTINCT article_id) FROM (
                SELECT id AS article_id, category_id FROM articles
                UNION ALL
                SELECT article_id, category_id FROM article_revisions
            ) used WHERE category_id IS NOT NULL GROUP BY category_id',
        );
        foreach ($rows as $id => $count) {
            \assert(\is_string($id) && \is_int($count));
            $counts[$id] = $count;
        }

        return $counts;
    }

    private function isArticleCategoryKey(ForeignKeyConstraintViolationException $e): bool
    {
        $message = $e->getMessage();

        return str_contains($message, '"fk_articles_category_id"') || str_contains($message, '"fk_article_revisions_category_id"');
    }
}
