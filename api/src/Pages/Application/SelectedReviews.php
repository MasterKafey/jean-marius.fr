<?php

declare(strict_types=1);

namespace App\Pages\Application;

/**
 * Port : les avis que Jean (ou l'agent) a choisi d'afficher sur le site, du
 * plus récemment reçu au plus ancien. Implémenté par le module Reviews.
 */
interface SelectedReviews
{
    /**
     * @return list<PublicReview>
     */
    public function selected(int $limit): array;
}
