<?php

declare(strict_types=1);

namespace App\Contact\Domain;

/**
 * La notification d'un message n'a pas pu partir. Le texte ne porte que
 * l'identifiant du message : l'erreur d'origine (gardée en « previous »)
 * peut citer une adresse e-mail et n'est donc jamais journalisée.
 */
final class ContactNotificationFailed extends \RuntimeException
{
    public static function forMessage(string $messageId, \Throwable $previous): self
    {
        return new self(\sprintf('Notification du message de contact %s impossible.', $messageId), 0, $previous);
    }
}
