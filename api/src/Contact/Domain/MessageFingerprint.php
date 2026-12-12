<?php

declare(strict_types=1);

namespace App\Contact\Domain;

/**
 * Empreinte d'un message pour repérer les doublons : sha256 (hexadécimal,
 * 64 caractères) du texte en minuscules, espaces réduits à une seule et
 * bords coupés. La migration Version20261212000004 calcule la même chose en
 * SQL pour les messages déjà reçus.
 */
final class MessageFingerprint
{
    private function __construct() {}

    public static function of(string $message): string
    {
        $normalised = trim((string) preg_replace('~\s+~u', ' ', mb_strtolower($message)));

        return hash('sha256', $normalised);
    }
}
