<?php

declare(strict_types=1);

namespace App\Portfolio\Application;

use App\Shared\Domain\Actor;

final readonly class ApproveCaseStudyRevision
{
    public function __construct(
        public string $caseStudyId,
        public int $version,
        public Actor $actor,
    ) {}
}
