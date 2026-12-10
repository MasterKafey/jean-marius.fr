<?php

declare(strict_types=1);

namespace App\Blog\Application;

final readonly class PublicCategoryView
{
    /**
     * @param int $articleCount articles visibles à l'instant de la requête
     */
    public function __construct(
        public string $slug,
        public string $name,
        public int $articleCount,
    ) {}
}
