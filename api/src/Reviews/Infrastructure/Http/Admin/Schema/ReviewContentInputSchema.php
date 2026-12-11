<?php

declare(strict_types=1);

namespace App\Reviews\Infrastructure\Http\Admin\Schema;

use OpenApi\Attributes as OA;

/**
 * Contenu d'un nouvel avis. Une clé inconnue ou une valeur mal typée donne 422 « Valeur invalide. ».
 */
#[OA\Schema(description: 'Contenu d\'un nouvel avis client.', required: ['text', 'author', 'source'], additionalProperties: false)]
final class ReviewContentInputSchema
{
    #[OA\Property(maxLength: 1000)]
    public string $text;

    #[OA\Property(maxLength: 80)]
    public string $author;

    // "default: null" : sans lui, Nelmio marquerait la propriété obligatoire.
    #[OA\Property(type: ['string', 'null'], default: null, maxLength: 120)]
    public ?string $authorRole = null;

    #[OA\Property(enum: ['codeur', 'linkedin', 'malt', 'google', 'autre'])]
    public string $source;

    #[OA\Property(description: 'Adresse https:// avec un hôte.', type: ['string', 'null'], format: 'uri', default: null, maxLength: 500)]
    public ?string $sourceUrl = null;

    #[OA\Property(description: 'Note de 1 à 5.', type: ['integer', 'null'], default: null, maximum: 5, minimum: 1)]
    public ?int $rating = null;

    #[OA\Property(description: 'Jour de réception (AAAA-MM-JJ), pas dans le futur (heure de Paris).', type: ['string', 'null'], format: 'date', default: null)]
    public ?string $receivedOn = null;
}
