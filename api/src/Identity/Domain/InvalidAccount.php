<?php

declare(strict_types=1);

namespace App\Identity\Domain;

final class InvalidAccount extends \DomainException
{
    public static function invalidEmail(): self
    {
        return new self('Adresse e-mail invalide.');
    }
}
