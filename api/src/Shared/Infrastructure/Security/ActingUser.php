<?php

declare(strict_types=1);

namespace App\Shared\Infrastructure\Security;

use App\Shared\Domain\Actor;

/**
 * Utilisateur du pare-feu qui sait désigner l'auteur de ses actions. Permet à
 * CurrentActor de ne pas dépendre du module Identity.
 */
interface ActingUser
{
    public function actor(): Actor;
}
