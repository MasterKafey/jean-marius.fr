<?php

declare(strict_types=1);

namespace App\Pages\Application;

use App\Pages\Domain\PageRepository;

/**
 * Les pages fixes, dans l'ordre de PageKey (celui de la navigation).
 */
final readonly class ListPages
{
    public function __construct(private PageRepository $pages) {}

    /**
     * @return list<PageAdminSummary>
     */
    public function __invoke(): array
    {
        return array_map(PageViews::summary(...), $this->pages->all());
    }
}
