<?php

declare(strict_types=1);

namespace App\Availability\Domain;

final class InvalidAvailability extends \DomainException
{
    private function __construct(
        string $message,
        private readonly string $field,
    ) {
        parent::__construct($message);
    }

    public static function missingDate(): self
    {
        return new self('Une date est requise pour « Disponible à partir du ».', 'availableFrom');
    }

    public static function dateNotAllowed(): self
    {
        return new self('Une date n\'est autorisée que pour « Disponible à partir du ».', 'availableFrom');
    }

    public static function dateNotInFuture(): self
    {
        return new self('La date doit être postérieure à aujourd\'hui.', 'availableFrom');
    }

    public static function messageTooLong(): self
    {
        return new self('Le message ne peut pas dépasser 140 caractères.', 'message');
    }

    public function field(): string
    {
        return $this->field;
    }
}
