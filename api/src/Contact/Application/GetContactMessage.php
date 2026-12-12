<?php

declare(strict_types=1);

namespace App\Contact\Application;

use App\Contact\Domain\ContactMessageNotFound;
use App\Contact\Domain\ContactMessageRepository;
use App\Shared\Domain\Actor;
use App\Shared\Domain\Forbidden;
use App\Shared\Domain\OwnerOnly;

/**
 * Un message, sans changer son statut. Réservé à Jean : le droit est vérifié
 * avant la recherche, l'agent n'apprend donc pas si l'id existe.
 */
final readonly class GetContactMessage
{
    public function __construct(private ContactMessageRepository $messages) {}

    /**
     * @throws Forbidden
     * @throws ContactMessageNotFound
     */
    public function __invoke(string $id, Actor $actor): ContactMessageView
    {
        OwnerOnly::assert($actor);

        return ContactMessageView::from($this->messages->get($id));
    }
}
