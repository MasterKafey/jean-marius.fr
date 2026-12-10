<?php

declare(strict_types=1);

namespace App\Shared\Domain;

/**
 * UUID version 7 (RFC 9562) en PHP pur : 48 bits d'horodatage Unix en
 * millisecondes, la version, la variante, puis de l'aléa. Le domaine ne
 * dépend ainsi d'aucune bibliothèque.
 */
final class UuidV7
{
    private function __construct() {}

    public static function generate(\DateTimeImmutable $now): string
    {
        $time = str_pad(dechex((int) $now->format('Uv')), 12, '0', \STR_PAD_LEFT);
        $random = bin2hex(random_bytes(9));

        return \sprintf(
            '%s-%s-7%s-%s%s-%s',
            substr($time, 0, 8),
            substr($time, 8, 4),
            substr($random, 0, 3),
            '89ab'[random_int(0, 3)],
            substr($random, 3, 3),
            substr($random, 6, 12),
        );
    }
}
