<?php

declare(strict_types=1);

namespace App\Shared\Domain\Validation;

/**
 * Collecte des violations {field, message} d'une saisie, avec les messages
 * communs : champ obligatoire, longueur (même format que ArticleContent),
 * nombre d'éléments.
 */
final class Violations
{
    public const string REQUIRED = 'Ce champ est obligatoire.';
    public const string AT_LEAST_ONE = 'Au moins un élément.';

    /** @var list<array{field: string, message: string}> */
    private array $violations = [];

    public function add(string $field, string $message): void
    {
        $this->violations[] = ['field' => $field, 'message' => $message];
    }

    /**
     * @param list<array{field: string, message: string}> $violations
     */
    public function merge(array $violations): void
    {
        $this->violations = [...$this->violations, ...$violations];
    }

    /**
     * Texte obligatoire : vide, il est signalé ; sinon sa longueur est vérifiée.
     */
    public function required(string $field, string $value, int $max = \PHP_INT_MAX): void
    {
        if ('' === $value) {
            $this->add($field, self::REQUIRED);

            return;
        }
        $this->maxLength($field, $value, $max);
    }

    public function maxLength(string $field, ?string $value, int $max): void
    {
        if (mb_strlen($value ?? '') > $max) {
            $this->add($field, \sprintf('%s caractères maximum.', number_format($max, 0, '', "\u{00A0}")));
        }
    }

    public function count(string $field, int $count, int $min, int $max): void
    {
        if ($count < $min) {
            $this->add($field, $min > 1 ? \sprintf('Au moins %d éléments.', $min) : self::AT_LEAST_ONE);
        } elseif ($count > $max) {
            $this->add($field, \sprintf('%d éléments maximum.', $max));
        }
    }

    /**
     * @return list<array{field: string, message: string}>
     */
    public function all(): array
    {
        return $this->violations;
    }
}
