<?php

declare(strict_types=1);

namespace App\Portfolio\Infrastructure\Doctrine;

use App\Portfolio\Domain\CaseStudy;
use App\Portfolio\Domain\CaseStudyNotFound;
use App\Portfolio\Domain\CaseStudyRepository;
use App\Portfolio\Domain\InvalidCaseStudy;
use App\Shared\Domain\Publication\PublicationStatus;
use App\Shared\Domain\Revision\StaleVersion;
use App\Shared\Domain\Slug;
use App\Shared\Infrastructure\Doctrine\StringListType;
use App\Shared\Infrastructure\Doctrine\UnreadableJsonDocument;
use Doctrine\DBAL\Exception\UniqueConstraintViolationException;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\OptimisticLockException;
use Symfony\Component\Uid\Uuid;

/**
 * Contenu, révision en attente et anciens slugs sont des colonnes jsonb
 * mappées : save() flushe, et la colonne version (verrou optimiste) monte à
 * chaque enregistrement qui change l'étude de cas, révision seule comprise.
 * La colonne slug suit content.slug (déclencheur, voir CaseStudySlugColumn).
 */
final readonly class DoctrineCaseStudyRepository implements CaseStudyRepository
{
    private const string TABLE = 'case_studies';

    public function __construct(private EntityManagerInterface $entityManager) {}

    /**
     * @throws UnreadableJsonDocument document illisible en base
     */
    #[\Override]
    public function get(string $id): CaseStudy
    {
        return $this->find($id) ?? throw CaseStudyNotFound::withId($id);
    }

    /**
     * @throws StaleVersion     l'étude de cas a changé en base depuis son chargement
     * @throws InvalidCaseStudy « Ce slug est déjà utilisé. » : slugTaken est vérifié
     *                          avant, mais un enregistrement concurrent peut
     *                          s'intercaler ; l'index unique du slug en ligne tranche
     */
    #[\Override]
    public function save(CaseStudy $caseStudy): void
    {
        try {
            $this->entityManager->persist($caseStudy);
            $this->entityManager->flush();
        } catch (OptimisticLockException) {
            throw StaleVersion::create();
        } catch (UniqueConstraintViolationException) {
            // Seul index unique en jeu : le slug en ligne (l'identifiant est un UUIDv7 du domaine).
            throw InvalidCaseStudy::because('slug', 'Ce slug est déjà utilisé.');
        }
    }

    /**
     * Supprime l'étude de cas dans l'état où elle a été chargée : la condition
     * sur la version (Doctrine ne la met pas dans ses DELETE) refuse de
     * supprimer une étude de cas modifiée entre-temps.
     *
     * @throws StaleVersion
     */
    #[\Override]
    public function remove(CaseStudy $caseStudy): void
    {
        $deleted = $this->entityManager->getConnection()->executeStatement(
            'DELETE FROM case_studies WHERE id = ? AND version = ?',
            [$caseStudy->id(), $caseStudy->version()],
        );
        if (1 !== $deleted) {
            throw StaleVersion::create();
        }

        // Supprimée hors de l'unité de travail : un flush ultérieur ne doit plus la voir.
        $this->entityManager->detach($caseStudy);
    }

    /**
     * Slug en ligne, slug de la révision en attente ou ancien slug d'une autre étude de cas.
     */
    #[\Override]
    public function slugTaken(Slug $slug, ?string $exceptId): bool
    {
        $except = null !== $exceptId && Uuid::isValid($exceptId) ? $exceptId : null;

        return (bool) $this->entityManager->getConnection()->fetchOne(
            <<<'SQL'
                SELECT EXISTS (
                    SELECT 1 FROM case_studies
                    WHERE id IS DISTINCT FROM CAST(:except AS uuid)
                      AND (slug = :slug
                           OR pending_revision -> 'content' ->> 'slug' = :slug
                           OR former_slugs @> jsonb_build_array(CAST(:slug AS text)))
                )
                SQL,
            ['slug' => $slug->value, 'except' => $except],
        );
    }

    /**
     * @throws UnreadableJsonDocument
     */
    #[\Override]
    public function findVisible(\DateTimeImmutable $now): array
    {
        $query = $this->entityManager->createQueryBuilder()
            ->select('c')
            ->from(CaseStudy::class, 'c')
            ->where('c.status = :published')
            ->andWhere('c.publishedAt <= :now')
            ->orderBy('c.publishedAt', \SortDirection::Descending)
            ->addOrderBy('c.id', \SortDirection::Descending)
            ->setParameter('published', PublicationStatus::Published->value)
            ->setParameter('now', $now, Types::DATETIMETZ_IMMUTABLE);

        return $this->caseStudies(fn(): mixed => $query->getQuery()->getResult());
    }

    /**
     * Le slug en ligne d'abord, puis un ancien slug ; jamais celui d'une révision en attente.
     *
     * @throws UnreadableJsonDocument
     */
    #[\Override]
    public function findVisibleBySlug(string $slug, \DateTimeImmutable $now): ?CaseStudy
    {
        $id = $this->entityManager->getConnection()->fetchOne(
            <<<'SQL'
                SELECT id FROM (
                    SELECT id, 0 AS priority FROM case_studies WHERE slug = :slug
                    UNION ALL
                    SELECT id, 1 AS priority FROM case_studies WHERE former_slugs @> jsonb_build_array(CAST(:slug AS text))
                ) found
                ORDER BY priority, id
                LIMIT 1
                SQL,
            ['slug' => $slug],
        );
        $caseStudy = \is_string($id) ? $this->find($id) : null;

        return $caseStudy instanceof CaseStudy && $caseStudy->isVisibleAt($now) ? $caseStudy : null;
    }

    /**
     * @throws UnreadableJsonDocument
     */
    #[\Override]
    public function findVisibleById(string $id, \DateTimeImmutable $now): ?CaseStudy
    {
        $caseStudy = $this->find($id);

        return $caseStudy instanceof CaseStudy && $caseStudy->isVisibleAt($now) ? $caseStudy : null;
    }

    /**
     * Du plus récent au plus ancien : l'identifiant UUIDv7 suit l'ordre de création.
     *
     * @throws UnreadableJsonDocument
     */
    #[\Override]
    public function findForAdmin(?PublicationStatus $status): array
    {
        $criteria = $status instanceof PublicationStatus ? ['status' => $status] : [];

        return $this->caseStudies(fn(): array => $this->entityManager->getRepository(CaseStudy::class)->findBy($criteria, ['id' => 'DESC']));
    }

    /**
     * @throws UnreadableJsonDocument
     */
    private function find(string $id): ?CaseStudy
    {
        if (!Uuid::isValid($id)) {
            return null;
        }

        try {
            return $this->entityManager->find(CaseStudy::class, $id);
        } catch (UnreadableJsonDocument $e) {
            throw $e->inRow(self::TABLE, $id);
        }
    }

    /**
     * @param \Closure(): mixed $load
     *
     * @return list<CaseStudy>
     *
     * @throws UnreadableJsonDocument avec la ligne fautive
     */
    private function caseStudies(\Closure $load): array
    {
        try {
            $result = $load();
        } catch (UnreadableJsonDocument $e) {
            throw UnreadableJsonDocument::locate($this->entityManager->getConnection(), self::TABLE, 'id', ['content' => CaseStudyContentType::NAME, 'pending_revision' => CaseStudyPendingRevisionType::NAME, 'former_slugs' => StringListType::NAME], $e);
        }
        \assert(\is_array($result));

        return array_values(array_filter($result, static fn(mixed $item): bool => $item instanceof CaseStudy));
    }
}
