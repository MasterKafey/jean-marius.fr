<?php

declare(strict_types=1);

namespace App\Shared\Domain;

/**
 * L'acteur n'a pas le droit d'effectuer cette action. L'adaptateur HTTP la
 * traduit en 403.
 */
final class Forbidden extends \DomainException
{
    public static function ownerOnly(): self
    {
        return new self('Action réservée au compte de Jean.');
    }

    public static function agentCannotPublish(): self
    {
        return new self("L'agent n'a pas le droit de publier directement.");
    }
}
