<?php

declare(strict_types=1);

namespace App\Portfolio\Domain;

use App\Shared\Domain\Publication\PublicationStatus;
use App\Shared\Domain\Revision\StaleVersion;
use App\Shared\Domain\Slug;

interface CaseStudyRepository
{
    /**
     * @throws CaseStudyNotFound
     */
    public function get(string $id): CaseStudy;

    public function save(CaseStudy $caseStudy): void;

    /**
     * Supprime l'étude de cas seulement si elle est encore à la version chargée.
     *
     * @throws StaleVersion
     */
    public function remove(CaseStudy $caseStudy): void;

    /** Vrai si une autre étude de cas (hors $exceptId) utilise ce slug, courant ou ancien. */
    public function slugTaken(Slug $slug, ?string $exceptId): bool;

    /**
     * Études de cas publiées et déjà visibles, de la plus récente à la plus ancienne (publishedAt).
     *
     * @return list<CaseStudy>
     */
    public function findVisible(\DateTimeImmutable $now): array;

    /** Étude de cas visible à $now dont le slug courant ou un ancien slug correspond. */
    public function findVisibleBySlug(string $slug, \DateTimeImmutable $now): ?CaseStudy;

    public function findVisibleById(string $id, \DateTimeImmutable $now): ?CaseStudy;

    /**
     * @return list<CaseStudy>
     */
    public function findForAdmin(?PublicationStatus $status): array;
}
