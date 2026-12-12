<?php

declare(strict_types=1);

namespace App\Contact\Application;

use App\Shared\Domain\Actor;

final readonly class ChangeContactMessageStatus
{
    /**
     * @param string $status valeur saisie, vérifiée par le handler après le droit (non_lu, lu, traite, indesirable)
     */
    public function __construct(
        public string $messageId,
        public string $status,
        public Actor $actor,
    ) {}
}
