<?php

declare(strict_types=1);

namespace App\Reviews\Infrastructure\Http\Admin\Schema;

use Nelmio\ApiDocBundle\Attribute\Model;
use OpenApi\Attributes as OA;

/**
 * Description OpenAPI de App\Reviews\Application\ReviewView.
 */
#[OA\Schema(description: 'Avis client vu par l\'administration.', required: ['id', 'version', 'selected', 'content', 'createdAt', 'updatedAt'])]
final class ReviewViewSchema
{
    #[OA\Property(format: 'uuid')]
    public string $id;

    #[OA\Property(description: 'Verrou optimiste : à renvoyer pour modifier l\'avis. Monte à chaque changement, sélection comprise.', example: 2)]
    public int $version;

    #[OA\Property(description: 'Avis affiché sur le site.')]
    public bool $selected;

    #[OA\Property(ref: new Model(type: ReviewContentViewSchema::class))]
    public ReviewContentViewSchema $content;

    #[OA\Property(description: 'Création (ISO 8601, heure de Paris).', format: 'date-time', example: '2026-12-10T09:30:00+01:00')]
    public string $createdAt;

    #[OA\Property(description: 'Dernier changement : contenu ou sélection (ISO 8601, heure de Paris).', format: 'date-time', example: '2026-12-10T09:30:00+01:00')]
    public string $updatedAt;
}
