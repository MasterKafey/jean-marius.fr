<?php

declare(strict_types=1);

namespace App\Reviews\Application;

use App\Shared\Domain\Actor;

final readonly class ChangeReviewSelection
{
    /**
     * @param bool $selected        true : afficher l'avis sur le site ; false : l'en retirer
     * @param int  $expectedVersion version que le client a lue
     */
    public function __construct(
        public string $reviewId,
        public bool $selected,
        public int $expectedVersion,
        public Actor $actor,
    ) {}
}
