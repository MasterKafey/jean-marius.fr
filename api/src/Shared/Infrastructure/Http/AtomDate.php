<?php

declare(strict_types=1);

namespace App\Shared\Infrastructure\Http;

/**
 * Lecture d'un instant saisi dans un corps JSON : ISO 8601 avec décalage
 * (DATE_ATOM, secondes facultatives, Z accepté).
 */
final class AtomDate
{
    private function __construct() {}

    /**
     * Une date impossible (30 février, 25 h) est refusée.
     */
    public static function parse(string $value): ?\DateTimeImmutable
    {
        if (1 !== preg_match('/^(\d{4}-\d{2}-\d{2}T\d{2}:\d{2})(:\d{2})?(Z|[+-]\d{2}:\d{2})$/D', $value, $parts)) {
            return null;
        }
        $normalized = $parts[1] . ('' === $parts[2] ? ':00' : $parts[2]) . ('Z' === $parts[3] ? '+00:00' : $parts[3]);
        $date = \DateTimeImmutable::createFromFormat('!' . \DATE_ATOM, $normalized);

        return $date instanceof \DateTimeImmutable && $date->format(\DATE_ATOM) === $normalized ? $date : null;
    }
}
