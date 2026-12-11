<?php

declare(strict_types=1);

namespace App\Reviews\Domain;

/**
 * Plateforme où l'avis a été laissé.
 */
enum ReviewSource: string
{
    case Codeur = 'codeur';
    case Linkedin = 'linkedin';
    case Malt = 'malt';
    case Google = 'google';
    case Autre = 'autre';
}
