<?php

declare(strict_types=1);

namespace App\Shared\Domain;

/**
 * Adresse https:// saisie dans un contenu (source d'un chiffre, d'un avis).
 * Elle doit nommer un hôte réel : nom de domaine (accents permis), IPv4 ou
 * IPv6 entre crochets, port facultatif ; jamais d'identifiants (user@), ni
 * d'espace, d'antislash ou de caractère de contrôle. « https://?x » ou
 * « https://: » n'ont pas d'hôte et sont refusées.
 */
final class HttpsUrl
{
    public const string INVALID = 'Adresse invalide : utilisez une adresse https://.';

    private const string PATTERN = '~^https://'
        . '(?:[\p{L}\p{N}](?:[\p{L}\p{N}-]*[\p{L}\p{N}])?(?:\.[\p{L}\p{N}](?:[\p{L}\p{N}-]*[\p{L}\p{N}])?)*|\[[0-9a-f:.]+\])'
        . '(?::\d{1,5})?'
        . '(?:[/?#][^\s\\\\\x00-\x1F\x7F]*)?$~iDu';

    private function __construct() {}

    public static function isValid(string $url): bool
    {
        return 1 === preg_match(self::PATTERN, $url);
    }
}
