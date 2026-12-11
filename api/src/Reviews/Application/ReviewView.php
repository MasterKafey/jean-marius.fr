<?php

declare(strict_types=1);

namespace App\Reviews\Application;

use App\Reviews\Domain\Review;

/**
 * Avis vu par l'administration. Les instants sont rendus en ISO 8601 avec le
 * décalage qu'a Europe/Paris à cet instant ; receivedOn est un jour AAAA-MM-JJ.
 */
final readonly class ReviewView
{
    /**
     * @param array{text: string, author: string, authorRole: ?string, source: string, sourceUrl: ?string, rating: ?int, receivedOn: ?string} $content
     */
    public function __construct(
        public string $id,
        public int $version,
        public bool $selected,
        public array $content,
        public string $createdAt,
        public string $updatedAt,
    ) {}

    public static function from(Review $review): self
    {
        return new self(
            $review->id(),
            $review->version(),
            $review->isSelected(),
            $review->content()->toArray(),
            self::paris($review->createdAt()),
            self::paris($review->updatedAt()),
        );
    }

    private static function paris(\DateTimeImmutable $date): string
    {
        return $date->setTimezone(new \DateTimeZone('Europe/Paris'))->format(\DATE_ATOM);
    }
}
