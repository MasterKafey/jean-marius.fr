<?php

declare(strict_types=1);

namespace App\Shared\Application\Json;

use App\Shared\Application\JsonType;

/**
 * Valeur scalaire : texte, nombre, booléen, éventuellement null. Objets et
 * listes ont leur propre forme (ObjectShape, ListShape).
 */
final readonly class Leaf implements Shape
{
    /**
     * @throws \InvalidArgumentException JsonType::Object ou JsonType::List
     */
    public function __construct(private JsonType $type)
    {
        if (JsonType::Object === $type || JsonType::List === $type) {
            throw new \InvalidArgumentException('Un objet ou une liste se décrit avec ObjectShape ou ListShape.');
        }
    }

    #[\Override]
    public function violations(mixed $value, string $path): array
    {
        return $this->type->accepts($value) ? [] : [['field' => $path, 'message' => self::INVALID]];
    }
}
