<?php

declare(strict_types=1);

namespace App\Shared\Application\Json;

/**
 * Objet JSON aux clés connues, chacune avec sa forme. Facultatif ($nullable),
 * il accepte null, qui le vide.
 */
final readonly class ObjectShape implements Shape
{
    /**
     * @param array<string, Shape> $fields
     */
    public function __construct(
        private array $fields,
        private bool $nullable = false,
    ) {}

    #[\Override]
    public function violations(mixed $value, string $path): array
    {
        return $this->violationsAt($value, $path, $path);
    }

    /**
     * Pour un objet dont les clés sont nommées sans son propre chemin : les
     * champs de "changes" s'appellent "seoTitle" et "blocks[0].title", pas
     * "changes.seoTitle".
     *
     * @param string $field chemin signalé si la valeur n'est pas un objet
     * @param string $base  préfixe du chemin de chaque clé ('' : aucun)
     *
     * @return list<array{field: string, message: string}>
     */
    public function violationsAt(mixed $value, string $field, string $base): array
    {
        if (null === $value && $this->nullable) {
            return [];
        }
        if (!$value instanceof \stdClass) {
            return [['field' => $field, 'message' => self::INVALID]];
        }

        $violations = [];
        foreach (get_object_vars($value) as $key => $item) {
            $key = (string) $key;
            $path = '' === $base ? $key : $base . '.' . $key;
            $shape = $this->fields[$key] ?? null;
            if (!$shape instanceof Shape) {
                $violations[] = ['field' => $path, 'message' => self::INVALID];

                continue;
            }
            array_push($violations, ...$shape->violations($item, $path));
        }

        return $violations;
    }
}
