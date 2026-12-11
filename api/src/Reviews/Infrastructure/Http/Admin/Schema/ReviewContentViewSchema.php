<?php

declare(strict_types=1);

namespace App\Reviews\Infrastructure\Http\Admin\Schema;

use OpenApi\Attributes as OA;

#[OA\Schema(description: 'Contenu d\'un avis client.', required: ['text', 'author', 'authorRole', 'source', 'sourceUrl', 'rating', 'receivedOn'])]
final class ReviewContentViewSchema
{
    #[OA\Property(maxLength: 1000)]
    public string $text;

    #[OA\Property(example: 'Claire Martin', maxLength: 80)]
    public string $author;

    #[OA\Property(type: ['string', 'null'], example: 'CTO', maxLength: 120)]
    public ?string $authorRole = null;

    #[OA\Property(description: 'Plateforme où l\'avis a été laissé.', enum: ['codeur', 'linkedin', 'malt', 'google', 'autre'])]
    public string $source;

    #[OA\Property(description: 'Adresse https:// de l\'avis.', type: ['string', 'null'], format: 'uri', maxLength: 500)]
    public ?string $sourceUrl = null;

    #[OA\Property(description: 'Note de 1 à 5.', type: ['integer', 'null'], maximum: 5, minimum: 1)]
    public ?int $rating = null;

    #[OA\Property(description: 'Jour de réception (AAAA-MM-JJ, heure de Paris).', type: ['string', 'null'], format: 'date', example: '2026-11-02')]
    public ?string $receivedOn = null;
}
