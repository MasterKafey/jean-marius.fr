<?php

declare(strict_types=1);

namespace App\Shared\Domain\Revision;

use App\Shared\Domain\Conflict;

/**
 * La version envoyée n'est plus la version courante : quelqu'un a modifié
 * le contenu entre-temps. L'adaptateur HTTP la traduit en 409 conflict.
 */
final class StaleVersion extends Conflict
{
    public static function create(): self
    {
        return new self('Le contenu a été modifié entre-temps. Rechargez la page.');
    }
}
