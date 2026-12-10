<?php

declare(strict_types=1);

namespace App\Identity\Application;

final class IdentityError extends \RuntimeException
{
    public static function emailAlreadyUsed(string $email): self
    {
        return new self(\sprintf('Un compte existe déjà pour l\'adresse "%s".', $email));
    }

    public static function passwordTooShort(int $minLength): self
    {
        return new self(\sprintf('Le mot de passe doit contenir au moins %d caractères.', $minLength));
    }

    public static function accountNotFound(string $email): self
    {
        return new self(\sprintf('Aucun compte pour l\'adresse "%s".', $email));
    }

    public static function personalTokenReservedToAgent(): self
    {
        return new self('Les jetons personnels sont réservés au compte agent.');
    }

    public static function tokenNotFound(string $tokenId): self
    {
        return new self(\sprintf('Aucun jeton d\'identifiant "%s".', $tokenId));
    }
}
