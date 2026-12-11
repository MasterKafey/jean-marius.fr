<?php

declare(strict_types=1);

namespace App\Shared\Application;

/**
 * Les dates sont des instants ; les vues les rendent en ISO 8601 (DATE_ATOM)
 * avec le décalage qu'a Europe/Paris à cet instant (+01:00 ou +02:00).
 */
final class ParisDate
{
    private function __construct() {}

    public static function format(\DateTimeImmutable $date): string
    {
        return $date->setTimezone(new \DateTimeZone('Europe/Paris'))->format(\DATE_ATOM);
    }

    public static function formatNullable(?\DateTimeImmutable $date): ?string
    {
        return $date instanceof \DateTimeImmutable ? self::format($date) : null;
    }
}
