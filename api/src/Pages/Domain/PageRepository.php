<?php

declare(strict_types=1);

namespace App\Pages\Domain;

interface PageRepository
{
    /**
     * @throws PageNotFound
     */
    public function get(PageKey $key): Page;

    /**
     * @return list<Page>
     */
    public function all(): array;

    public function save(Page $page): void;

    /**
     * Pages dont le contenu en ligne ou la révision en attente met en avant
     * ou cite cette étude de cas.
     *
     * @return list<PageKey>
     */
    public function pagesUsingCaseStudy(string $caseStudyId): array;
}
