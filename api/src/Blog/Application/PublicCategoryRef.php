<?php

declare(strict_types=1);

namespace App\Blog\Application;

/**
 * Catégorie d'un article, telle que le site public la montre.
 */
final readonly class PublicCategoryRef
{
    public function __construct(
        public string $slug,
        public string $name,
    ) {}
}
