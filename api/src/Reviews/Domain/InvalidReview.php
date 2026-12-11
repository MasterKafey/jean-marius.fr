<?php

declare(strict_types=1);

namespace App\Reviews\Domain;

use App\Shared\Domain\ValidationFailed;

/**
 * Le contenu d'un avis viole une règle métier. L'adaptateur HTTP la traduit
 * en 422 avec la liste des violations.
 */
final class InvalidReview extends ValidationFailed
{
    /**
     * @param list<array{field: string, message: string}> $violations
     */
    public static function withViolations(array $violations): self
    {
        return new self($violations, 'Avis invalide.');
    }

    public static function because(string $field, string $message): self
    {
        return new self([['field' => $field, 'message' => $message]], $message);
    }
}
