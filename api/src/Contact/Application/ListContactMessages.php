<?php

declare(strict_types=1);

namespace App\Contact\Application;

use App\Contact\Domain\ContactMessageRepository;
use App\Contact\Domain\ContactMessageStatus;
use App\Contact\Domain\InvalidContactMessage;
use App\Shared\Application\RequestShape;
use App\Shared\Domain\Actor;
use App\Shared\Domain\Forbidden;
use App\Shared\Domain\OwnerOnly;

/**
 * Les messages, non lus d'abord, puis du plus récemment reçu au plus ancien :
 * tous sauf les indésirables, ou ceux d'un seul statut (onglet
 * « Indésirables » : indesirable). Réservé à Jean.
 */
final readonly class ListContactMessages
{
    public function __construct(private ContactMessageRepository $messages) {}

    /**
     * @param string|null $status valeur saisie (non_lu, lu, traite, indesirable), vérifiée après le droit ; null : sans filtre
     *
     * @return list<ContactMessageView>
     *
     * @throws Forbidden
     * @throws InvalidContactMessage statut inconnu (champ statut)
     */
    public function __invoke(Actor $actor, ?string $status = null): array
    {
        OwnerOnly::assert($actor);
        $only = null === $status ? null : (ContactMessageStatus::tryFrom($status)
            ?? throw InvalidContactMessage::because('statut', RequestShape::INVALID));

        return array_map(ContactMessageView::from(...), $this->messages->list($only));
    }
}
