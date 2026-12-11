<?php

declare(strict_types=1);

namespace App\Pages\Application;

final readonly class EditPageResult
{
    /**
     * @param string $outcome applied, revision_saved ou unchanged (voir EditOutcome)
     */
    public function __construct(
        public string $outcome,
        public PageAdminView $page,
    ) {}
}
