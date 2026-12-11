<?php

declare(strict_types=1);

namespace App\Shared\Application;

/**
 * Forme d'un objet JSON décodé : chaque clé présente doit être connue et du
 * type attendu, sinon elle devient une violation « Valeur invalide. » sur son
 * chemin. Une valeur mal typée n'est donc jamais ignorée en silence. Les
 * clés absentes ne sont pas signalées : obligations, longueurs et valeurs
 * permises restent au domaine.
 *
 * Pour un objet imbriqué (un bloc d'une page, par exemple), le préfixe donne
 * le chemin de ses clés : RequestShape::violations($bloc, $forme, 'blocks[2]', 'blocks[2].').
 */
final class RequestShape
{
    public const string INVALID = 'Valeur invalide.';

    private function __construct() {}

    /**
     * @param mixed                   $object valeur qui doit être un objet JSON
     * @param array<string, JsonType> $shape  clés permises et leur type
     * @param string                  $field  chemin de l'objet, signalé s'il n'en est pas un
     * @param string                  $prefix ajouté devant chaque clé signalée
     *
     * @return list<array{field: string, message: string}>
     */
    public static function violations(mixed $object, array $shape, string $field, string $prefix = ''): array
    {
        if (!JsonType::Object->accepts($object)) {
            return [['field' => $field, 'message' => self::INVALID]];
        }
        \assert(\is_array($object));

        $violations = [];
        foreach ($object as $key => $value) {
            $type = $shape[$key] ?? null;
            if (!$type instanceof JsonType || !$type->accepts($value)) {
                $violations[] = ['field' => $prefix . $key, 'message' => self::INVALID];
            }
        }

        return $violations;
    }
}
