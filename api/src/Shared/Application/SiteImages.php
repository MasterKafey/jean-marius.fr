<?php

declare(strict_types=1);

namespace App\Shared\Application;

use App\Shared\Domain\Markdown\MarkdownImages;

/**
 * Le Markdown n'affiche que des images envoyées dans l'admin : toute autre
 * image (externe, ou chemin /media inconnu) est refusée, une violation par
 * image. Le rendu public les écarte aussi ; ce contrôle prévient l'auteur.
 */
final readonly class SiteImages
{
    public const string FOREIGN_IMAGE = 'Seules les images du site sont acceptées : envoyez l\'image dans l\'admin.';

    public function __construct(private MediaCatalog $media) {}

    /**
     * Un texte plus long que le maximum du champ n'est pas analysé : sa
     * longueur est déjà refusée, et l'analyse d'un texte démesuré occuperait
     * le serveur pour rien.
     *
     * @param int $maxLength longueur maximale du champ, en caractères
     *
     * @return list<array{field: string, message: string}>
     */
    public function violations(string $field, string $markdown, int $maxLength): array
    {
        if (mb_strlen($markdown) > $maxLength) {
            return [];
        }

        $violations = [];
        foreach (MarkdownImages::sources($markdown) as $source) {
            if (!$this->media->existsAtPublicUrl($source)) {
                $violations[] = ['field' => $field, 'message' => self::FOREIGN_IMAGE];
            }
        }

        return $violations;
    }
}
