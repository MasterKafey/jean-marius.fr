<?php

declare(strict_types=1);

namespace App\Shared\Domain;

/**
 * Slug mal formé ou trop long. Chaque module reprend sa violation (champ
 * "slug") dans sa propre exception de validation (InvalidArticle,
 * InvalidCaseStudy…).
 */
final class InvalidSlug extends ValidationFailed
{
    public static function because(string $message): self
    {
        return new self([['field' => 'slug', 'message' => $message]], $message);
    }
}
