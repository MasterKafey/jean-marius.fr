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

    #[OA\Property(description: 'Plateforme vérifiable où l\'avis a été laissé.', enum: ['malt', 'codeur', 'linkedin'])]
    public string $source;

    #[OA\Property(description: 'Lien https:// vers l\'avis d\'origine, sur la plateforme.', format: 'uri', example: 'https://www.malt.fr/profile/exemple', maxLength: 500)]
    public string $sourceUrl;

    #[OA\Property(description: 'Note de 1 à 5.', type: ['integer', 'null'], maximum: 5, minimum: 1)]
    public ?int $rating = null;

    #[OA\Property(description: 'Jour de réception (AAAA-MM-JJ, heure de Paris).', type: ['string', 'null'], format: 'date', example: '2026-11-02')]
    public ?string $receivedOn = null;
}
