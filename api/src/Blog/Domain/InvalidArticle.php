<?php

declare(strict_types=1);

namespace App\Blog\Domain;

/**
 * Le contenu ou la transition demandée viole une règle métier. L'adaptateur
 * HTTP la traduit en 422 avec la liste des violations.
 */
final class InvalidArticle extends \DomainException
{
    /**
     * @param list<array{field: string, message: string}> $violations
     */
    private function __construct(public readonly array $violations)
    {
        parent::__construct($violations[0]['message'] ?? 'Article invalide.');
    }

    /**
     * @param list<array{field: string, message: string}> $violations
     */
    public static function withViolations(array $violations): self
    {
        return new self($violations);
    }

    public static function because(string $field, string $message): self
    {
        return new self([['field' => $field, 'message' => $message]]);
    }
}
