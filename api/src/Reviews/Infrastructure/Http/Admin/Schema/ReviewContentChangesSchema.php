<?php

declare(strict_types=1);

namespace App\Reviews\Infrastructure\Http\Admin\Schema;

use OpenApi\Attributes as OA;

/**
 * Champs modifiés : seuls les champs présents changent.
 */
#[OA\Schema(description: 'Champs de l\'avis modifiés (les autres sont conservés).', additionalProperties: false)]
final class ReviewContentChangesSchema
{
    #[OA\Property(type: 'string', default: null, maxLength: 1000)]
    public ?string $text = null;

    #[OA\Property(type: 'string', default: null, maxLength: 80)]
    public ?string $author = null;

    #[OA\Property(type: ['string', 'null'], default: null, maxLength: 120)]
    public ?string $authorRole = null;

    #[OA\Property(description: 'Changer la plateforme revérifie le lien conservé.', type: 'string', default: null, enum: ['malt', 'codeur', 'linkedin'])]
    public ?string $source = null;

    #[OA\Property(description: ReviewContentInputSchema::SOURCE_URL . ' Obligatoire : null ou vide donne « Ce champ est obligatoire. ».', type: 'string', format: 'uri', default: null, maxLength: 500)]
    public ?string $sourceUrl = null;

    #[OA\Property(type: ['integer', 'null'], default: null, maximum: 5, minimum: 1)]
    public ?int $rating = null;

    #[OA\Property(type: ['string', 'null'], format: 'date', default: null)]
    public ?string $receivedOn = null;
}
