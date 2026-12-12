<?php

declare(strict_types=1);

namespace App\Contact\Application;

use App\Contact\Domain\ContactMessageRepository;
use App\Shared\Domain\Actor;
use App\Shared\Domain\Forbidden;
use App\Shared\Domain\OwnerOnly;

/**
 * Nombre de messages non lus (pastille de l'admin). Réservé à Jean.
 */
final readonly class CountUnreadContactMessages
{
    public function __construct(private ContactMessageRepository $messages) {}

    /**
     * @throws Forbidden
     */
    public function __invoke(Actor $actor): int
    {
        OwnerOnly::assert($actor);

        return $this->messages->countUnread();
    }
}
