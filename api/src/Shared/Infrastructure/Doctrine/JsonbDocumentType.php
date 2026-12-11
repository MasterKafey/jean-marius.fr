<?php

declare(strict_types=1);

namespace App\Shared\Infrastructure\Doctrine;

use Doctrine\DBAL\Platforms\AbstractPlatform;
use Doctrine\DBAL\Types\Type;

/**
 * Colonne jsonb qui porte un objet du domaine sous sa forme toArray(). Le
 * domaine ne connaît que fromArray/toArray ; ce type fait le JSON, avec
 * JSON_THROW_ON_ERROR dans les deux sens. Un document illisible (JSON
 * invalide, forme inattendue, refus de fromArray) lève
 * UnreadableJsonDocument : il n'est jamais remplacé en silence. Le type ne
 * connaît pas la ligne ; le dépôt complète l'erreur avec la table et l'identifiant.
 *
 * @template T of object
 */
abstract class JsonbDocumentType extends Type
{
    /**
     * @param T $value
     *
     * @return array<mixed>
     */
    abstract protected function toArray(object $value): array;

    /**
     * @param array<mixed> $data
     *
     * @return T
     *
     * @throws \Exception document refusé par le domaine
     */
    abstract protected function fromArray(array $data): object;

    /**
     * @return class-string<T>
     */
    abstract protected function className(): string;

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
        $class = $this->className();
        if (!$value instanceof $class) {
            throw new \InvalidArgumentException(\sprintf('Le type %s attend un %s, %s reçu.', static::class, $class, get_debug_type($value)));
        }

        return json_encode($this->toArray($value), \JSON_THROW_ON_ERROR | \JSON_UNESCAPED_UNICODE | \JSON_UNESCAPED_SLASHES | \JSON_PRESERVE_ZERO_FRACTION);
    }

    /**
     * @return T|null
     *
     * @throws UnreadableJsonDocument
     */
    #[\Override]
    public function convertToPHPValue(mixed $value, AbstractPlatform $platform): ?object
    {
        if (null === $value) {
            return null;
        }

        try {
            if (!\is_string($value)) {
                throw new \UnexpectedValueException(\sprintf('Texte JSON attendu, %s reçu.', get_debug_type($value)));
            }
            $data = json_decode($value, true, 512, \JSON_THROW_ON_ERROR);
            if (!\is_array($data)) {
                throw new \UnexpectedValueException(\sprintf('Objet JSON attendu, %s reçu.', get_debug_type($data)));
            }

            return $this->fromArray($data);
        } catch (\Exception|\TypeError|\ValueError $e) {
            throw UnreadableJsonDocument::because($this->className(), $e);
        }
    }
}
