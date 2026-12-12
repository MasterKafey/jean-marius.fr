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
     * réservé à Jean, retirer est ouvert aux deux rôles. Les deux portent la
     * version lue : Jean affiche exactement l'avis qu'il a relu.
     *
     * @throws ReviewNotFound
     * @throws Forbidden      l'agent demande l'affichage
     * @throws StaleVersion   la version lue n'est plus courante, ou l'avis a changé entre son
     *                        chargement et l'enregistrement
     */
    public function __invoke(ChangeReviewSelection $command): ReviewView
    {
        $review = $this->writes->reviews->get($command->reviewId);
        if ($command->selected) {
            $review->select($command->expectedVersion, $command->actor, $this->writes->now());
        } else {
            $review->unselect($command->expectedVersion, $command->actor, $this->writes->now());
        }

        return $this->writes->commit($review);
    }
}
