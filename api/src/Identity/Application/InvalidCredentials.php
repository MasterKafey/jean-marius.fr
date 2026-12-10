<?php

declare(strict_types=1);

namespace App\Identity\Application;

/**
 * Identifiants refusés, sans préciser si le compte existe.
 */
final class InvalidCredentials extends \RuntimeException
{
    public static function create(): self
    {
        return new self('Identifiants invalides.');
    }
}
