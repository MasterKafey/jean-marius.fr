<?php

declare(strict_types=1);

namespace App\Blog\Application;

final readonly class PublicArticlePage
{
    /**
     * @param list<PublicArticleSummary> $items
     */
    public function __construct(
        public array $items,
        public int $page,
        public int $pageSize,
        public int $total,
    ) {}
}
