<?php

declare(strict_types=1);

namespace App\Shared\Application;

/**
 * Port : les images téléversées que les contenus peuvent utiliser (couverture,
 * images du Markdown). Implémenté par le module Media.
 */
interface MediaCatalog
{
    public function exists(string $mediaId): bool;

    /** Chemin public de l'image (/media/{fichier}), null si le média n'existe pas. */
    public function publicUrl(string $mediaId): ?string;

    /**
     * Vrai seulement pour un chemin exact /media/{32 hex}.{jpg|png|webp} dont
     * le fichier est un média connu.
     */
    public function existsAtPublicUrl(string $url): bool;
}
