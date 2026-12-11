<?php

declare(strict_types=1);

namespace App\Portfolio\Application;

use App\Shared\Domain\Actor;

final readonly class PublishCaseStudy
{
    /**
     * @param \DateTimeImmutable|null $publishedAt instant choisi (antidaté ou programmé) ; null : maintenant, ou la date de première publication
     */
    public function __construct(
        public string $caseStudyId,
        public int $version,
        public ?\DateTimeImmutable $publishedAt,
        public Actor $actor,
    ) {}
}
