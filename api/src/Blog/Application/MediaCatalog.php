<?php

declare(strict_types=1);

namespace App\Blog\Application;

/**
 * Port : les images que le blog peut utiliser comme couverture.
 * Implémenté par le module Media.
 */
interface MediaCatalog
{
    public function exists(string $mediaId): bool;

    /** Chemin public de l'image (/media/{fichier}), null si le média n'existe pas. */
    public function publicUrl(string $mediaId): ?string;
}
