<?php

declare(strict_types=1);

namespace App\Shared\Application\Json;

/**
 * Objet dont la forme dépend d'une clé discriminante (le "type" d'un bloc de
 * page). Le discriminant présent doit être un texte ; absent ou inconnu, il
 * est laissé au domaine, qui le signale (« Type de bloc inconnu. »), et le
 * reste de l'objet n'est pas examiné.
 */
final readonly class TaggedShape implements Shape
{
    /**
     * @param array<string, ObjectShape> $variants forme complète de l'objet (discriminant compris) par valeur
     */
    public function __construct(
        private string $tag,
        private array $variants,
    ) {}

    #[\Override]
    public function violations(mixed $value, string $path): array
    {
        if (!$value instanceof \stdClass) {
            return [['field' => $path, 'message' => self::INVALID]];
        }
        if (!property_exists($value, $this->tag)) {
            return [];
        }

        $tag = $value->{$this->tag};
        if (!\is_string($tag)) {
            return [['field' => $path . '.' . $this->tag, 'message' => self::INVALID]];
        }
        $variant = $this->variants[$tag] ?? null;

        return $variant instanceof ObjectShape ? $variant->violations($value, $path) : [];
    }
}
