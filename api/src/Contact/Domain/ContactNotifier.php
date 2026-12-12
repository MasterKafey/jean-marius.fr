<?php

declare(strict_types=1);

namespace App\Contact\Domain;

/**
 * Prévient Jean qu'un message vient d'arriver. Appelé après
 * l'enregistrement : un échec ne fait jamais perdre le message.
 */
interface ContactNotifier
{
    /**
     * @throws ContactNotificationFailed l'envoi a échoué
     */
    public function notify(ContactMessage $message): void;
}
