<?php

declare(strict_types=1);

namespace App\Contact\Domain;

/**
 * Suivi d'un message par Jean. Les trois statuts vont dans tous les sens :
 * Jean peut remettre un message lu en non lu. Ouvrir un message ne change
 * pas son statut.
 */
enum ContactMessageStatus: string
{
    case Unread = 'non_lu';
    case Read = 'lu';
    case Handled = 'traite';

    public function label(): string
    {
        return match ($this) {
            self::Unread => 'Non lu',
            self::Read => 'Lu',
            self::Handled => 'Traité',
        };
    }
}
