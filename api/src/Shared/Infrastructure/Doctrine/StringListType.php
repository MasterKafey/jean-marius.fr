<?php

declare(strict_types=1);

namespace App\Shared\Infrastructure\Doctrine;

use Doctrine\DBAL\Platforms\AbstractPlatform;
use Doctrine\DBAL\Types\Type;

/**
 * Liste de textes dans une colonne jsonb (anciens slugs d'une étude de cas).
 * Même règle que JsonbDocumentType : JSON_THROW_ON_ERROR dans les deux
 * sens, et un document qui n'est pas une liste de textes lève
 * UnreadableJsonDocument au lieu d'être remplacé.
 */
final class StringListType extends Type
{
    public const string NAME = 'string_list';

    #[\Override]
    public function getSQLDeclaration(array $column, AbstractPlatform $platform): string
    {
        return $platform->getJsonbTypeDeclarationSQL($column);
    }

    #[\Override]
    public function convertToDatabaseValue(mixed $value, AbstractPlatform $platform): ?string
    {
        if (null === $value) {
            return null;
        }
        if (!\is_array($value) || !array_is_list($value) || [] !== array_filter($value, static fn(mixed $item): bool => !\is_string($item))) {
            throw new \InvalidArgumentException(\sprintf('Le type %s attend une liste de textes.', self::NAME));
        }

        return json_encode($value, \JSON_THROW_ON_ERROR | \JSON_UNESCAPED_UNICODE | \JSON_UNESCAPED_SLASHES);
    }

    /**
     * @return list<string>|null
     *
     * @throws UnreadableJsonDocument
     */
    #[\Override]
    public function convertToPHPValue(mixed $value, AbstractPlatform $platform): ?array
    {
        if (null === $value) {
            return null;
        }

        try {
            $list = \is_string($value) ? json_decode($value, true, 512, \JSON_THROW_ON_ERROR) : null;
            if (!\is_array($list) || !array_is_list($list)) {
                throw new \UnexpectedValueException('Liste JSON attendue.');
            }

            return array_map(static fn(mixed $item): string => \is_string($item) ? $item : throw new \UnexpectedValueException('Liste de textes attendue.'), $list);
        } catch (\JsonException|\UnexpectedValueException $e) {
            throw UnreadableJsonDocument::because('liste de textes', $e);
        }
    }
}
