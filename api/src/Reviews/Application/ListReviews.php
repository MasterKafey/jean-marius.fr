<?php

declare(strict_types=1);

namespace App\Reviews\Application;

use App\Reviews\Domain\ReviewRepository;

/**
 * Tous les avis, affichés ou non, du plus récemment reçu au plus ancien
 * (sans date à la fin).
 */
final readonly class ListReviews
{
    public function __construct(private ReviewRepository $reviews) {}

    /**
     * @return list<ReviewView>
     */
    public function __invoke(): array
    {
        return array_map(ReviewView::from(...), $this->reviews->all());
    }
}
