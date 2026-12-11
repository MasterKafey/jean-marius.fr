<?php

declare(strict_types=1);

namespace App\Reviews\Application;

use App\Reviews\Domain\ReviewNotFound;
use App\Shared\Domain\Forbidden;

final readonly class DeleteReviewHandler
{
    public function __construct(private ReviewWrites $writes) {}

    /**
     * @throws ReviewNotFound
     * @throws Forbidden      réservé à Jean
     */
    public function __invoke(DeleteReview $command): void
    {
        $review = $this->writes->reviews->get($command->reviewId);
        $review->markDeleted($command->actor, $this->writes->now());

        $this->writes->delete($review);
    }
}
