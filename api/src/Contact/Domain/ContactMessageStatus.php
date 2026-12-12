<?php

declare(strict_types=1);

namespace App\Contact\Domain;

/**
 * Suivi d'un message par Jean. Les statuts vont dans tous les sens : Jean
 * peut remettre un message lu en non lu, sortir un indésirable de la
 * quarantaine (« Ce n'est pas du spam ») ou y mettre un message. Ouvrir un
 * message ne change pas son statut. Indésirable : mis en quarantaine à la
 * réception (SpamRules) ou par Jean, hors de la liste par défaut et du
 * compteur, purgé au bout de 30 jours.
 */
enum ContactMessageStatus: string
{
    case Unread = 'non_lu';
    case Read = 'lu';
    case Handled = 'traite';
    case Spam = 'indesirable';

    public function label(): string
    {
        return match ($this) {
            self::Unread => 'Non lu',
            self::Read => 'Lu',
            self::Handled => 'Traité',
            self::Spam => 'Indésirable',
        };
    }
}
