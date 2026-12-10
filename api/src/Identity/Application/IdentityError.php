<?php

declare(strict_types=1);

namespace App\Identity\Application;

final class IdentityError extends \RuntimeException
{
    public static function emailAlreadyUsed(string $email): self
    {
        return new self(\sprintf('Un compte existe déjà pour l\'adresse "%s".', $email));
    }

    public static function emptyPassword(): self
    {
        return new self('Le mot de passe ne peut pas être vide.');
    }

    public static function accountNotFound(string $email): self
    {
        return new self(\sprintf('Aucun compte pour l\'adresse "%s".', $email));
    }

    public static function tokenNotFound(string $tokenId): self
    {
        return new self(\sprintf('Aucun jeton d\'identifiant "%s".', $tokenId));
    }
}
