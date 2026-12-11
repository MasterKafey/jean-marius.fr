<?php

declare(strict_types=1);

namespace App\Pages\Infrastructure\Doctrine;

use App\Pages\Domain\PageKey;
use Doctrine\DBAL\Platforms\AbstractPlatform;
use Doctrine\DBAL\Types\StringType;

/**
 * Clé d'une page, identifiant de la table pages. Le schéma XML de Doctrine
 * n'accepte pas enum-type sur un <id> : ce type fait la conversion.
 */
final class PageKeyType extends StringType
{
    public const string NAME = 'page_key';

    #[\Override]
    public function convertToDatabaseValue(mixed $value, AbstractPlatform $platform): ?string
    {
        if (null === $value || \is_string($value)) {
            return $value;
        }

        return $value instanceof PageKey ? $value->value : throw new \InvalidArgumentException(\sprintf('Clé de page attendue, %s reçu.', get_debug_type($value)));
    }

    #[\Override]
    public function convertToPHPValue(mixed $value, AbstractPlatform $platform): ?PageKey
    {
        if (null === $value) {
            return null;
        }
        if (!\is_string($value)) {
            throw new \UnexpectedValueException(\sprintf('Clé de page attendue, %s reçu.', get_debug_type($value)));
        }

        return PageKey::tryFrom($value) ?? throw new \UnexpectedValueException(\sprintf('Clé de page inconnue dans la table pages : %s.', $value));
    }
}
