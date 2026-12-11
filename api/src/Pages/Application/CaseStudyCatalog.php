<?php

declare(strict_types=1);

namespace App\Pages\Application;

/**
 * Port : les études de cas que les blocs d'une page peuvent citer.
 * Implémenté par le module Portfolio.
 */
interface CaseStudyCatalog
{
    /** Vrai si l'étude de cas existe, quel que soit son statut. */
    public function exists(string $id): bool;

    /** Résumé de l'étude de cas si elle est visible à $now (publiée, date atteinte), sinon null. */
    public function visibleSummary(string $id, \DateTimeImmutable $now): ?PublicCaseStudySummary;
}
