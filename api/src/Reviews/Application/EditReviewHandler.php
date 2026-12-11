<?php

declare(strict_types=1);

namespace App\Reviews\Application;

use App\Reviews\Domain\InvalidReview;
use App\Reviews\Domain\ReviewNotFound;
use App\Shared\Domain\Forbidden;
use App\Shared\Domain\Revision\StaleVersion;

final readonly class EditReviewHandler
{
    public function __construct(private ReviewWrites $writes) {}

    /**
     * @throws ReviewNotFound
     * @throws StaleVersion
     * @throws InvalidReview
     * @throws Forbidden      l'agent change le texte, l'auteur ou son rôle d'un avis affiché
     */
    public function __invoke(EditReview $command): ReviewView
    {
        $review = $this->writes->reviews->get($command->reviewId);
        $review->edit($command->changes, $command->version, $command->actor, $this->writes->now());

        return $this->writes->commit($review);
    }
}
