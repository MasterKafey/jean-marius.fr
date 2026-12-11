<?php

declare(strict_types=1);

namespace App\Blog\Infrastructure\Doctrine;

use App\Blog\Domain\Article;
use App\Blog\Domain\ArticleContent;
use App\Shared\Domain\Revision\PendingRevision;
use App\Shared\Domain\Slug;
use App\Shared\Domain\ActorRole;
use Doctrine\DBAL\Connection;
use Doctrine\DBAL\Types\Type;
use Doctrine\DBAL\Types\Types;

/**
 * Révision en attente et anciens slugs d'un article, dans article_revisions et
 * article_former_slugs. Doctrine ne les voit pas (une révision est nullable, ce
 * qu'un embeddable ne sait pas exprimer) : cette classe les lit après
 * l'hydratation et les écrit à l'enregistrement, en DBAL.
 */
final readonly class ArticleSideTables
{
    public function __construct(private Connection $connection) {}

    /**
     * Complète un article que Doctrine vient d'hydrater.
     */
    public function load(Article $article): void
    {
        $this->assign($article, 'pendingRevision', $this->storedRevision($article->id()));
        $this->assign($article, 'formerSlugs', $this->storedFormerSlugs($article->id()));
    }

    /**
     * Vrai si la révision ou les anciens slugs de l'agrégat diffèrent de la base.
     */
    public function differ(Article $article): bool
    {
        return !$this->sameRevision($article->pendingRevision(), $this->storedRevision($article->id()))
            || $article->formerSlugs() !== $this->storedFormerSlugs($article->id());
    }

    /**
     * Réécrit la révision et les anciens slugs de l'agrégat.
     */
    public function write(Article $article): void
    {
        $id = $article->id();
        $this->connection->delete('article_revisions', ['article_id' => $id]);
        $this->connection->delete('article_former_slugs', ['article_id' => $id]);

        $revision = $article->pendingRevision();
        if ($revision instanceof PendingRevision) {
            $content = $revision->content;
            $this->connection->insert('article_revisions', [
                'article_id' => $id,
                'title' => $content->title,
                'seo_title' => $content->seoTitle,
                'slug' => $content->slug->value,
                'description' => $content->description,
                'body' => $content->body,
                'category_id' => $content->categoryId,
                'cover_media_id' => $content->coverMediaId,
                'cover_alt' => $content->coverAlt,
                'author_id' => $revision->authorId,
                'author_role' => $revision->authorRole->value,
                'created_at' => $revision->createdAt,
            ], ['created_at' => Types::DATETIMETZ_IMMUTABLE]);
        }

        foreach ($article->formerSlugs() as $position => $slug) {
            $this->connection->insert('article_former_slugs', ['slug' => $slug, 'article_id' => $id, 'position' => $position]);
        }
    }

    /**
     * @return PendingRevision<ArticleContent>|null
     */
    private function storedRevision(string $articleId): ?PendingRevision
    {
        $row = $this->connection->fetchAssociative('SELECT * FROM article_revisions WHERE article_id = ?', [$articleId]);
        if (false === $row) {
            return null;
        }

        $createdAt = Type::getType(Types::DATETIMETZ_IMMUTABLE)->convertToPHPValue($row['created_at'], $this->connection->getDatabasePlatform());
        \assert($createdAt instanceof \DateTimeImmutable);

        return new PendingRevision(
            new ArticleContent(
                title: $this->string($row['title']),
                slug: Slug::fromString($this->string($row['slug'])),
                seoTitle: $this->nullableString($row['seo_title']),
                description: $this->string($row['description']),
                body: $this->string($row['body']),
                categoryId: $this->nullableString($row['category_id']),
                coverMediaId: $this->nullableString($row['cover_media_id']),
                coverAlt: $this->nullableString($row['cover_alt']),
            ),
            $this->string($row['author_id']),
            ActorRole::from($this->string($row['author_role'])),
            $createdAt,
        );
    }

    /**
     * @return list<string>
     */
    private function storedFormerSlugs(string $articleId): array
    {
        $slugs = $this->connection->fetchFirstColumn('SELECT slug FROM article_former_slugs WHERE article_id = ? ORDER BY position', [$articleId]);

        return array_map($this->string(...), $slugs);
    }

    /**
     * La base garde la date à la seconde : une révision relue n'a plus ses microsecondes.
     *
     * @param PendingRevision<ArticleContent>|null $current
     * @param PendingRevision<ArticleContent>|null $stored
     */
    private function sameRevision(?PendingRevision $current, ?PendingRevision $stored): bool
    {
        if (!$current instanceof PendingRevision || !$stored instanceof PendingRevision) {
            return $current === $stored;
        }

        return $current->content->equals($stored->content)
            && $current->authorId === $stored->authorId
            && $current->authorRole === $stored->authorRole
            && $current->createdAt->getTimestamp() === $stored->createdAt->getTimestamp();
    }

    private function assign(Article $article, string $property, mixed $value): void
    {
        new \ReflectionProperty(Article::class, $property)->setValue($article, $value);
    }

    private function string(mixed $value): string
    {
        \assert(\is_string($value));

        return $value;
    }

    private function nullableString(mixed $value): ?string
    {
        return null === $value ? null : $this->string($value);
    }
}
