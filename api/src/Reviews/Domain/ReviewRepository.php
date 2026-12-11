<?php

declare(strict_types=1);

namespace App\Reviews\Domain;

use App\Shared\Domain\Revision\StaleVersion;

/**
 * Ordre des listes : date de réception la plus récente d'abord, les avis
 * sans date à la fin, puis le plus récemment créé d'abord.
 */
interface ReviewRepository
{
    /**
     * @throws ReviewNotFound
     */
    public function get(string $id): Review;

    /**
     * @throws StaleVersion l'avis a changé en base depuis son chargement
     */
    public function save(Review $review): void;

    public function remove(Review $review): void;

    /** @return list<Review> */
    public function all(): array;

    /**
     * Les $limit premiers avis affichés sur le site, dans le même ordre.
     *
     * @return list<Review>
     */
    public function selected(int $limit): array;
}
