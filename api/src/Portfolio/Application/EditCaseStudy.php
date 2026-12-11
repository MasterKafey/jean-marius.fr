<?php

declare(strict_types=1);

namespace App\Portfolio\Application;

use App\Shared\Domain\Actor;

final readonly class EditCaseStudy
{
    /**
     * @param array<string, mixed> $changes    champs de contenu modifiés, déjà bien typés (voir CaseStudyContent::withChanges)
     * @param bool                 $asRevision Jean propose sa modification comme révision (étude de cas publiée)
     */
    public function __construct(
        public string $caseStudyId,
        public int $version,
        public array $changes,
        public bool $asRevision,
        public Actor $actor,
    ) {}
}
