<?php

declare(strict_types=1);

namespace App\Portfolio\Application;

use App\Shared\Domain\Actor;

final readonly class CreateCaseStudy
{
    /**
     * @param array<string, mixed> $fields champs de contenu fournis, déjà bien typés (voir CaseStudyContent::withChanges) ;
     *                                     sans "slug", il est déduit du titre
     */
    public function __construct(
        public array $fields,
        public Actor $actor,
    ) {}
}
