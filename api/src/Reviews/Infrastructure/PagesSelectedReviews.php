<?php

declare(strict_types=1);

namespace App\Reviews\Infrastructure;

use App\Pages\Application\PublicReview;
use App\Pages\Application\SelectedReviews;
use App\Reviews\Domain\Review;
use App\Reviews\Domain\ReviewRepository;

/**
 * Adaptateur du port SelectedReviews du module Pages : les avis affichés, sans
 * ce qui ne regarde que l'administration (date, version).
 */
final readonly class PagesSelectedReviews implements SelectedReviews
{
    public function __construct(private ReviewRepository $reviews) {}

    #[\Override]
    public function selected(int $limit): array
    {
        return array_map(static function (Review $review): PublicReview {
            $content = $review->content();

            return new PublicReview($content->text, $content->author, $content->authorRole, $content->source->value, $content->sourceUrl, $content->rating);
        }, $this->reviews->selected($limit));
    }
}
