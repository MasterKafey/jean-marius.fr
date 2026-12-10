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
        return new self('Indiquez la date de disponibilité.', 'availableFrom');
    }

    public static function dateNotAllowed(): self
    {
        return new self('La date ne s\'applique qu\'au statut « Disponible à partir du ».', 'availableFrom');
    }

    public static function dateNotInFuture(): self
    {
        return new self('La date doit être postérieure à aujourd\'hui.', 'availableFrom');
    }

    public static function messageTooLong(): self
    {
        return new self('140 caractères maximum.', 'message');
    }

    public function field(): string
    {
        return $this->field;
    }
}
