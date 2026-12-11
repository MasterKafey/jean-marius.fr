<?php

declare(strict_types=1);

namespace App\Reviews\Application;

use App\Reviews\Domain\ReviewNotFound;
use App\Shared\Domain\Forbidden;
use App\Shared\Domain\Revision\StaleVersion;

final readonly class ChangeReviewSelectionHandler
{
    public function __construct(private ReviewWrites $writes) {}

    /**
     * Immédiat ; sans effet si l'avis est déjà dans cet état. Afficher est
     * réservé à Jean, retirer est ouvert aux deux rôles.
     *
     * @throws ReviewNotFound
     * @throws Forbidden      l'agent demande l'affichage
     * @throws StaleVersion   l'avis a changé entre son chargement et l'enregistrement
     */
    public function __invoke(ChangeReviewSelection $command): ReviewView
    {
        $review = $this->writes->reviews->get($command->reviewId);
        if ($command->selected) {
            $review->select($command->actor, $this->writes->now());
        } else {
            $review->unselect($command->actor, $this->writes->now());
        }

        return $this->writes->commit($review);
    }
}
