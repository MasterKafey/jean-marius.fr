<?php

declare(strict_types=1);

namespace App\Contact\Domain;

/**
 * Règles de quarantaine qui ne regardent que le texte du message. Les
 * autres (doublon, volume, preuve ALTCHA) demandent le dépôt ou le HTTP :
 * SubmitContactMessageHandler les applique avec les fenêtres ci-dessous.
 */
final class SpamRules
{
    /** Au-delà, le message est en quarantaine : une seule URL reste acceptée (le site d'un prospect). */
    public const int MAX_LINKS = 1;

    /** Un message identique (normalisé) reçu dans cette fenêtre est un doublon. */
    public const string DUPLICATE_WINDOW = '-30 days';

    /** Fenêtre glissante du volume de messages non indésirables. */
    public const string VOLUME_WINDOW = '-24 hours';

    /** Volume par défaut (CONTACT_DAILY_LIMIT) : à partir de ce nombre de messages déjà reçus, le suivant est en quarantaine. */
    public const int DAILY_LIMIT = 20;

    /**
     * Balise HTML : « < » suivi d'une lettre ou de « / », sauf collé derrière
     * une lettre ou un chiffre (« a<b » est une comparaison). BBCode : [url, [link.
     */
    private const string MARKUP = '~(?<![\p{L}\p{N}])<[a-z/]|\[(?:url|link)~iu';

    /** Une URL entière (https://www.x compte pour une). */
    private const string LINK = '~(?:https?://|www\.)\S*~i';

    private function __construct() {}

    public static function hasMarkup(string $subject, string $message): bool
    {
        return 1 === preg_match(self::MARKUP, $subject) || 1 === preg_match(self::MARKUP, $message);
    }

    public static function hasTooManyLinks(string $message): bool
    {
        return preg_match_all(self::LINK, $message) > self::MAX_LINKS;
    }
}
