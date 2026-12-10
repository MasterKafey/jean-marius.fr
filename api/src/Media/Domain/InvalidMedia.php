<?php

declare(strict_types=1);

namespace App\Media\Domain;

/**
 * Les données d'un média violent une règle du domaine. L'Application contrôle
 * le contenu avant de construire le média : cette erreur signale un défaut de
 * programmation, pas une saisie à corriger.
 */
final class InvalidMedia extends \DomainException
{
    public static function because(string $reason): self
    {
        return new self($reason);
    }
}
