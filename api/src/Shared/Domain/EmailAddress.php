<?php

declare(strict_types=1);

namespace App\Shared\Domain;

/**
 * Adresse e-mail saisie (compte, message de contact) : syntaxe acceptée par
 * PHP, caractères Unicode permis, 180 octets au plus. La saisie est supposée
 * déjà rognée.
 */
final class EmailAddress
{
    public const string INVALID = 'Adresse e-mail invalide.';
    public const int MAX_LENGTH = 180;

    private function __construct() {}

    public static function isValid(string $email): bool
    {
        return \strlen($email) <= self::MAX_LENGTH && false !== filter_var($email, \FILTER_VALIDATE_EMAIL, \FILTER_FLAG_EMAIL_UNICODE);
    }
}
