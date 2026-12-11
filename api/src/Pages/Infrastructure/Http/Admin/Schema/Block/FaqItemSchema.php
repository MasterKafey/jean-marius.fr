<?php

declare(strict_types=1);

namespace App\Pages\Infrastructure\Http\Admin\Schema\Block;

use OpenApi\Attributes as OA;

#[OA\Schema(description: 'Une question et sa réponse.', required: ['question', 'answer'])]
final class FaqItemSchema
{
    #[OA\Property(maxLength: 200)]
    public string $question;

    #[OA\Property(description: 'Markdown.', maxLength: 2000)]
    public string $answer;
}
