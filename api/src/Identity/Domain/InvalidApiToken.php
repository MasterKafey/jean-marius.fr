<?php

declare(strict_types=1);

namespace App\Identity\Domain;

final class InvalidApiToken extends \DomainException
{
    public static function blankName(): self
    {
        return new self('Le nom du jeton est obligatoire.');
    }

    public static function nameTooLong(int $max): self
    {
        return new self(\sprintf('Le nom du jeton ne doit pas dépasser %d caractères.', $max));
    }
}
