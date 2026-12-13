<?php

declare(strict_types=1);

namespace App\Shared\Domain\Validation;

/**
 * Validation du nombre d'un chiffre clé (valeur d'une étude de cas, d'un
 * bloc de la page d'accueil) : fini, borné, deux décimales au plus.
 */
final class FigureNumber
{
    public const float VALUE_MAX = 1e12;

    public const string INVALID_VALUE = 'Valeur invalide.';
    public const string VALUE_TOO_LARGE = "1\u{00A0}000\u{00A0}000\u{00A0}000\u{00A0}000 maximum, en valeur absolue.";
    public const string TOO_MANY_DECIMALS = '2 décimales maximum.';

    /**
     * Un flottant entier (12.0, lu d'un JSON « 12.0 ») est rangé comme entier :
     * deux saisies du même nombre se comparent égales.
     */
    public static function normalize(int|float|null $value): int|float|null
    {
        if (\is_float($value) && abs($value) <= self::VALUE_MAX && (float) (int) $value === $value) {
            return (int) $value;
        }

        return $value;
    }

    public static function check(Violations $violations, string $field, int|float|null $value): void
    {
        if (null === $value) {
            $violations->add($field, Violations::REQUIRED);
        } elseif (!is_finite($value)) {
            $violations->add($field, self::INVALID_VALUE);
        } elseif (abs($value) > self::VALUE_MAX) {
            $violations->add($field, self::VALUE_TOO_LARGE);
        } elseif (\is_float($value) && !self::hasAtMostTwoDecimals($value)) {
            $violations->add($field, self::TOO_MANY_DECIMALS);
        }
    }

    /**
     * Raisonne sur le texte et non par arithmétique flottante : écrite avec
     * deux décimales puis relue, une valeur saisie avec deux décimales au plus
     * redonne exactement le même nombre (86.84 → "86.84"), une autre non
     * (1.234 → "1.23", 0.1 + 0.2 → "0.30"). Exact tant que |valeur| ≤ 1e12.
     */
    private static function hasAtMostTwoDecimals(float $value): bool
    {
        return (float) \sprintf('%.2F', $value) === $value;
    }
}
