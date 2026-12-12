<?php

declare(strict_types=1);

namespace App\Contact\Application;

use App\Contact\Domain\ContactMessageRepository;
use App\Shared\Domain\Actor;
use App\Shared\Domain\Forbidden;
use App\Shared\Domain\OwnerOnly;

/**
 * Tous les messages, non lus d'abord, puis du plus récemment reçu au plus
 * ancien. Réservé à Jean.
 */
final readonly class ListContactMessages
{
    public function __construct(private ContactMessageRepository $messages) {}

    /**
     * @return list<ContactMessageView>
     *
     * @throws Forbidden
     */
    public function __invoke(Actor $actor): array
    {
        OwnerOnly::assert($actor);

        return array_map(ContactMessageView::from(...), $this->messages->list());
    }
}
