<?php

declare(strict_types=1);

namespace App\Portfolio\Application;

/**
 * Port : une étude de cas est-elle citée par une page ? Implémenté par le
 * module Pages.
 */
interface CaseStudyUsage
{
    /**
     * Vrai si le contenu en ligne ou la révision en attente d'une page la met
     * en avant ou la cite : valider la révision remettrait la référence en ligne.
     */
    public function isUsed(string $caseStudyId): bool;
}
