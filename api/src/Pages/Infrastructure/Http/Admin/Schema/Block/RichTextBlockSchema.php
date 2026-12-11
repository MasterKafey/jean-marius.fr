<?php

declare(strict_types=1);

namespace App\Pages\Infrastructure\Http\Admin\Schema\Block;

use OpenApi\Attributes as OA;

#[OA\Schema(description: 'Texte libre en Markdown.', required: ['id', 'type', 'title', 'body'])]
final class RichTextBlockSchema
{
    #[OA\Property(format: 'uuid')]
    public string $id;

    #[OA\Property(type: 'string', enum: ['rich_text'])]
    public string $type;

    #[OA\Property(type: ['string', 'null'], maxLength: 120)]
    public ?string $title = null;

    #[OA\Property(description: 'Markdown ; seules les images du site sont acceptées.', maxLength: 20000)]
    public string $body;
}
