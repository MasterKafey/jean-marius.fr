<?php

declare(strict_types=1);

namespace App\Reviews\Application;

use App\Reviews\Domain\InvalidReview;
use App\Reviews\Domain\Review;
use App\Reviews\Domain\ReviewContent;
use App\Shared\Domain\UuidV7;

final readonly class CreateReviewHandler
{
    public function __construct(private ReviewWrites $writes) {}

    /**
     * Un nouvel avis n'est pas encore affiché sur le site.
     *
     * @throws InvalidReview
     */
    public function __invoke(CreateReview $command): ReviewView
    {
        $now = $this->writes->now();
        $review = Review::create(UuidV7::generate($now), ReviewContent::fromArray($command->fields, $now), $command->actor, $now);

        return $this->writes->commit($review);
    }
}
