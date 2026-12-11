<?php

declare(strict_types=1);

namespace App\Portfolio\Application;

final readonly class EditCaseStudyResult
{
    /**
     * @param string $outcome applied, revision_saved ou unchanged (voir EditOutcome)
     */
    public function __construct(
        public string $outcome,
        public CaseStudyAdminView $caseStudy,
    ) {}
}
