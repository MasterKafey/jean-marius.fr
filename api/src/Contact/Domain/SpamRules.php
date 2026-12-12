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

    /**
     * Balise HTML : « < » suivi d'une lettre ou de « / », sauf collé derrière
     * une lettre ou un chiffre (« a<b » est une comparaison), sauf une
     * adresse entre chevrons (« Jean <jean@example.com> ») et sauf une URL
     * entre chevrons (« Mon site <https://example.com> », RFC 3986 annexe C,
     * comme l'écrivent les messageries) ; collée à un mot, seule une balise
     * compacte complète compte (« ligne<br/> », « x</b> »). BBCode : [url, [link.
     */
    private const string MARKUP = '~(?<![\p{L}\p{N}])<(?![^\s<>@]+@[^\s<>]+>|https?://[^\s<>]+>)[a-z/]|</?[a-z][a-z0-9]*/?>|\[(?:url|link)~iu';

    /**
     * Une URL entière (https://www.x compte pour une). « www. » seulement en
     * début de mot : ni « awww.x » ni « user@www.example.com ».
     */
    private const string LINK = '~(?:https?://|(?<![\w@.-])www\.)\S*~iu';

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
