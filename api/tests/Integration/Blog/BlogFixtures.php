<?php

declare(strict_types=1);

namespace App\Tests\Integration\Blog;

use App\Blog\Domain\Article;
use App\Blog\Domain\ArticleContent;
use App\Blog\Domain\ArticleRepository;
use App\Blog\Domain\Category;
use App\Blog\Domain\CategoryRepository;
use App\Shared\Domain\Slug;
use App\Blog\Infrastructure\Doctrine\DoctrineArticleRepository;
use App\Blog\Infrastructure\Doctrine\DoctrineCategoryRepository;
use App\Shared\Domain\Actor;
use App\Shared\Domain\ActorRole;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\Uid\Uuid;

/**
 * Fabrique d'articles et de catégories pour les tests d'intégration du blog.
 * Le noyau doit être démarré (KernelTestCase::bootKernel) avant l'appel.
 */
trait BlogFixtures
{
    private ?Actor $owner = null;
    private ?Actor $agent = null;

    /*
     * Construits à la main sur l'EntityManager du conteneur de test : les
     * tests appellent les dépôts directement, sans passer par les handlers.
     */
    private function articles(): ArticleRepository
    {
        return new DoctrineArticleRepository($this->entityManager());
    }

    private function categories(): CategoryRepository
    {
        return new DoctrineCategoryRepository($this->entityManager());
    }

    private function entityManager(): EntityManagerInterface
    {
        return self::getContainer()->get(EntityManagerInterface::class);
    }

    private function owner(): Actor
    {
        return $this->owner ??= new Actor(Uuid::v7()->toRfc4122(), ActorRole::Owner);
    }

    private function agent(): Actor
    {
        return $this->agent ??= new Actor(Uuid::v7()->toRfc4122(), ActorRole::Agent);
    }

    private static function at(string $time): \DateTimeImmutable
    {
        return new \DateTimeImmutable($time, new \DateTimeZone('UTC'));
    }

    private function newCategory(string $name): Category
    {
        $category = Category::create(Uuid::v7()->toRfc4122(), $name, $this->owner(), self::at('2026-12-01 09:00:00'));
        $this->categories()->save($category);

        return $category;
    }

    /** Une image enregistrée : la couverture d'un article doit exister (clé étrangère). */
    private function newMediaId(): string
    {
        $id = Uuid::v7()->toRfc4122();
        $sha256 = hash('sha256', $id);
        $this->entityManager()->getConnection()->insert('media', [
            'id' => $id,
            'sha256' => $sha256,
            'file' => substr($sha256, 0, 32) . '.png',
            'mime_type' => 'image/png',
            'width' => 1,
            'height' => 1,
            'bytes' => 1,
            'uploaded_at' => '2026-12-01 09:00:00+00',
        ]);

        return $id;
    }

    private function content(string $slug, string $categoryId, string $title = 'Un titre'): ArticleContent
    {
        return new ArticleContent(
            title: $title,
            slug: Slug::fromString($slug),
            seoTitle: 'Titre SEO',
            description: 'Une description.',
            body: "# Corps\n\nDu texte.",
            categoryId: $categoryId,
            coverMediaId: $this->newMediaId(),
            coverAlt: 'Une image',
        );
    }

    private function draft(string $slug, string $categoryId): Article
    {
        $article = Article::create(Uuid::v7()->toRfc4122(), $this->content($slug, $categoryId), $this->owner(), self::at('2026-12-01 10:00:00'));
        $this->articles()->save($article);

        return $article;
    }

    private function published(string $slug, string $categoryId, string $publishedAt = '2026-12-02 08:00:00'): Article
    {
        $article = $this->draft($slug, $categoryId);
        $article->publish($this->owner(), false, self::at($publishedAt), self::at('2026-12-02 08:00:00'));
        $this->articles()->save($article);

        return $article;
    }

    private function storedVersion(Article $article): int
    {
        $version = $this->entityManager()->getConnection()->fetchOne('SELECT version FROM articles WHERE id = ?', [$article->id()]);
        self::assertIsInt($version);

        return $version;
    }
}
