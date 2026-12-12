<?php

declare(strict_types=1);

namespace App\Pages\Domain;

/**
 * Les pages fixes du site : leur liste ne change pas, seul leur contenu.
 */
enum PageKey: string
{
    case Accueil = 'accueil';
    case Offre = 'offre';
    case APropos = 'a-propos';
    case Realisations = 'realisations';
    case Contact = 'contact';
    case MentionsLegales = 'mentions-legales';

    public function label(): string
    {
        return match ($this) {
            self::Accueil => 'Accueil',
            self::Offre => 'Offre',
            self::APropos => 'À propos',
            self::Realisations => 'Réalisations',
            self::Contact => 'Contact',
            self::MentionsLegales => 'Mentions légales',
        };
    }
}
