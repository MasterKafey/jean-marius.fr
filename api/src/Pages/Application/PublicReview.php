<?php

declare(strict_types=1);

namespace App\Pages\Application;

/**
 * Avis client tel qu'une page publique l'affiche (bloc « avis »).
 */
final readonly class PublicReview
{
    /**
     * @param string $source    plateforme : malt, codeur ou linkedin
     * @param string $sourceUrl lien vers l'avis d'origine, sur cette plateforme
     */
    public function __construct(
        public string $text,
        public string $author,
        public ?string $authorRole,
        public string $source,
        public string $sourceUrl,
        public ?int $rating,
    ) {}
}
