<?php

declare(strict_types=1);

namespace App\Shared\Application\Json;

/**
 * Liste JSON dont chaque élément a la même forme ; un objet, même vide ({}),
 * n'en est pas une. Facultative ($nullable), elle accepte null, qui la vide.
 */
final readonly class ListShape implements Shape
{
    public function __construct(
        private Shape $items,
        private bool $nullable = false,
    ) {}

    #[\Override]
    public function violations(mixed $value, string $path): array
    {
        if (null === $value && $this->nullable) {
            return [];
        }
        // Décodée avec les objets en \stdClass, une liste JSON est le seul tableau possible.
        if (!\is_array($value)) {
            return [['field' => $path, 'message' => self::INVALID]];
        }

        $violations = [];
        foreach (array_values($value) as $index => $item) {
            array_push($violations, ...$this->items->violations($item, \sprintf('%s[%d]', $path, $index)));
        }

        return $violations;
    }
}
