<?php

declare(strict_types=1);

namespace App\Portfolio\Application;

use App\Shared\Domain\Actor;

final readonly class SubmitCaseStudyForReview
{
    public function __construct(
        public string $caseStudyId,
        public int $version,
        public Actor $actor,
    ) {}
}
