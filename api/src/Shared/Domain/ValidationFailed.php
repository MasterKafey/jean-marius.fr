<?php

declare(strict_types=1);

namespace App\Shared\Domain;

/**
 * Une saisie viole une ou plusieurs règles. Chaque violation nomme le champ
 * fautif et porte un message en français, montré tel quel. L'adaptateur HTTP
 * la traduit en 422 {"violations": [...]}.
 */
abstract class ValidationFailed extends \DomainException
{
    /**
     * @param list<array{field: string, message: string}> $violations
     */
    protected function __construct(public readonly array $violations, string $fallbackMessage)
    {
        parent::__construct($violations[0]['message'] ?? $fallbackMessage);
    }
}
