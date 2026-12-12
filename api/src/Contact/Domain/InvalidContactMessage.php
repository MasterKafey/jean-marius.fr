<?php

declare(strict_types=1);

namespace App\Contact\Domain;

use App\Shared\Domain\ValidationFailed;

/**
 * Un message de contact, ou un changement de statut, viole une règle.
 * L'adaptateur HTTP la traduit en 422 avec la liste des violations.
 */
final class InvalidContactMessage extends ValidationFailed
{
    /**
     * @param list<array{field: string, message: string}> $violations
     */
    public static function withViolations(array $violations): self
    {
        return new self($violations, 'Message invalide.');
    }

    public static function because(string $field, string $message): self
    {
        return new self([['field' => $field, 'message' => $message]], $message);
    }
}
