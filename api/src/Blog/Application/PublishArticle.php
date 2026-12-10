<?php

declare(strict_types=1);

namespace App\Blog\Application;

use App\Shared\Domain\Actor;

final readonly class PublishArticle
{
    /**
     * @param \DateTimeImmutable|null $publishedAt instant choisi (antidaté ou programmé) ; null : maintenant, ou la date de première publication
     */
    public function __construct(
        public string $articleId,
        public int $version,
        public ?\DateTimeImmutable $publishedAt,
        public Actor $actor,
    ) {}
}
