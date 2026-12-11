<?php

declare(strict_types=1);

namespace App\Blog\Infrastructure\Doctrine;

use App\Blog\Domain\Article;
use App\Blog\Domain\ArticleNotFound;
use App\Blog\Domain\ArticleRepository;
use App\Shared\Domain\Publication\PublicationStatus;
use App\Blog\Domain\InvalidArticle;
use App\Shared\Domain\Slug;
use App\Shared\Domain\Revision\StaleVersion;
use Doctrine\DBAL\Exception\UniqueConstraintViolationException;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\OptimisticLockException;
use Symfony\Component\Uid\Uuid;

/**
 * Le contenu en ligne est mappé par Doctrine ; la révision en attente et les
 * anciens slugs passent par ArticleSideTables. save() flushe : la colonne
 * version (verrou optimiste) monte à chaque enregistrement qui change quelque
 * chose, y compris une révision seule, que Doctrine ne voit pas.
 */
final readonly class DoctrineArticleRepository implements ArticleRepository
{
    public function __construct(private EntityManagerInterface $entityManager) {}

    #[\Override]
    public function get(string $id): Article
    {
        $article = Uuid::isValid($id) ? $this->entityManager->find(Article::class, $id) : null;

        return $article ?? throw ArticleNotFound::withId($id);
    }

    /**
     * @throws StaleVersion   l'article a changé en base depuis son chargement
     * @throws InvalidArticle « Ce slug est déjà utilisé. » : slugTaken est vérifié
     *                        avant, mais un enregistrement concurrent peut
     *                        s'intercaler ; les index uniques tranchent
     */
    #[\Override]
    public function save(Article $article): void
    {
        try {
            $this->entityManager->getConnection()->transactional(fn() => $this->flush($article));
        } catch (OptimisticLockException) {
            throw StaleVersion::create();
        } catch (UniqueConstraintViolationException) {
            // Les seuls index uniques en jeu portent sur des slugs (en ligne,
            // de révision, anciens) : l'identifiant est un UUIDv7 du domaine.
            throw InvalidArticle::because('slug', 'Ce slug est déjà utilisé.');
        }
    }

    /**
     * Supprime l'article dans l'état où il a été chargé : la condition sur la
     * version (Doctrine ne la met pas dans ses DELETE) refuse de supprimer un
     * article modifié entre-temps. Révision et anciens slugs suivent par
     * ON DELETE CASCADE.
     *
     * @throws StaleVersion
     */
    #[\Override]
    public function remove(Article $article): void
    {
        $deleted = $this->entityManager->getConnection()->executeStatement(
            'DELETE FROM articles WHERE id = ? AND version = ?',
            [$article->id(), $article->version()],
        );
        if (1 !== $deleted) {
            throw StaleVersion::create();
        }

        // Supprimé hors de l'unité de travail : un flush ultérieur ne doit plus le voir.
        $this->entityManager->detach($article);
    }

    #[\Override]
    public function slugTaken(Slug $slug, ?string $exceptArticleId): bool
    {
        $except = null !== $exceptArticleId && Uuid::isValid($exceptArticleId) ? $exceptArticleId : null;

        return (bool) $this->entityManager->getConnection()->fetchOne(
            'SELECT EXISTS (
                SELECT 1 FROM articles WHERE slug = :slug AND id IS DISTINCT FROM CAST(:except AS uuid)
                UNION ALL
                SELECT 1 FROM article_revisions WHERE slug = :slug AND article_id IS DISTINCT FROM CAST(:except AS uuid)
                UNION ALL
                SELECT 1 FROM article_former_slugs WHERE slug = :slug AND article_id IS DISTINCT FROM CAST(:except AS uuid)
            )',
            ['slug' => $slug->value, 'except' => $except],
        );
    }

    #[\Override]
    public function findVisible(\DateTimeImmutable $now, ?string $categoryId, int $page, int $pageSize): array
    {
        if (null !== $categoryId && !Uuid::isValid($categoryId)) {
            return ['items' => [], 'total' => 0];
        }

        $query = VisibleArticles::query($this->entityManager, $now, $categoryId);
        $items = (clone $query)
            ->orderBy('a.publishedAt', \SortDirection::Descending)
            ->addOrderBy('a.id', \SortDirection::Descending)
            ->setFirstResult((max(1, $page) - 1) * $pageSize)
            ->setMaxResults($pageSize)
            ->getQuery()
            ->getResult();

        return ['items' => $this->articles($items), 'total' => VisibleArticles::count($query)];
    }

    /**
     * Le slug en ligne d'abord, puis un ancien slug ; jamais celui d'une révision en attente.
     */
    #[\Override]
    public function findVisibleBySlug(string $slug, \DateTimeImmutable $now): ?Article
    {
        $article = $this->entityManager->getRepository(Article::class)->findOneBy(['content.slug.value' => $slug]);
        if (!$article instanceof Article) {
            $id = $this->entityManager->getConnection()->fetchOne('SELECT article_id FROM article_former_slugs WHERE slug = ?', [$slug]);
            $article = \is_string($id) ? $this->entityManager->find(Article::class, $id) : null;
        }

        return $article instanceof Article && $article->isVisibleAt($now) ? $article : null;
    }

    /**
     * Du plus récent au plus ancien : l'identifiant UUIDv7 suit l'ordre de création.
     */
    #[\Override]
    public function findForAdmin(?PublicationStatus $status): array
    {
        $criteria = $status instanceof PublicationStatus ? ['status' => $status] : [];

        return $this->articles($this->entityManager->getRepository(Article::class)->findBy($criteria, ['id' => 'DESC']));
    }

    /**
     * Doctrine ne monte la version que si une colonne d'articles change. Si
     * seules la révision ou les anciens slugs changent, la version monte ici,
     * avec la même condition WHERE version = :lue que Doctrine, avant toute
     * écriture dans les tables annexes.
     *
     * @throws StaleVersion
     */
    private function flush(Article $article): void
    {
        $isNew = !$this->entityManager->contains($article);
        $loadedVersion = $article->version();
        $this->entityManager->persist($article);
        $this->entityManager->flush();

        $sideTables = new ArticleSideTables($this->entityManager->getConnection());
        if (!$sideTables->differ($article)) {
            return;
        }
        if (!$isNew && $article->version() === $loadedVersion) {
            $this->bumpVersion($article);
        }
        $sideTables->write($article);
    }

    /**
     * @throws StaleVersion
     */
    private function bumpVersion(Article $article): void
    {
        $next = $article->version() + 1;
        $updated = $this->entityManager->getConnection()->executeStatement(
            'UPDATE articles SET version = ? WHERE id = ? AND version = ?',
            [$next, $article->id(), $article->version()],
        );
        if (1 !== $updated) {
            throw StaleVersion::create();
        }

        $this->entityManager->getClassMetadata(Article::class)->setFieldValue($article, 'version', $next);
        $this->entityManager->getUnitOfWork()->setOriginalEntityProperty(spl_object_id($article), 'version', $next);
    }

    /**
     * @return list<Article>
     */
    private function articles(mixed $result): array
    {
        \assert(\is_array($result));

        return array_values(array_filter($result, static fn(mixed $item): bool => $item instanceof Article));
    }
}
