<?php

declare(strict_types=1);

namespace App\Blog\Application;

/**
 * Image de couverture publique : chemin relatif servi par le front (/media/...).
 */
final readonly class PublicCover
{
    public function __construct(
        public string $url,
        public string $alt,
    ) {}
}
