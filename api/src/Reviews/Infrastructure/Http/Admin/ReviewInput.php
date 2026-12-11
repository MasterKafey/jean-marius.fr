<?php

declare(strict_types=1);

namespace App\Reviews\Infrastructure\Http\Admin;

use App\Shared\Application\JsonType;
use App\Shared\Application\RequestShape;

/**
 * Lecture typée des corps JSON de l'administration des avis : une valeur
 * présente mais mal typée, ou une clé inconnue, devient « Valeur invalide. »
 * sur son champ (RequestShape) ; les règles métier restent au domaine.
 */
final class ReviewInput
{
    /** Champs de contenu d'un avis et leur type JSON. */
    public const array CONTENT = [
        'text' => JsonType::String,
        'author' => JsonType::String,
        'authorRole' => JsonType::NullableString,
        'source' => JsonType::String,
        'sourceUrl' => JsonType::NullableString,
        'rating' => JsonType::NullableInt,
        'receivedOn' => JsonType::NullableString,
    ];

    private function __construct() {}

    /**
     * Les clés d'un contenu dont la forme a été vérifiée.
     *
     * @param array<array-key, mixed> $content
     *
     * @return array<string, mixed>
     */
    public static function fields(array $content): array
    {
        $fields = [];
        foreach ($content as $key => $value) {
            $fields[(string) $key] = $value;
        }

        return $fields;
    }

    /**
     * La version que le client a lue, obligatoire pour modifier un avis.
     *
     * @param array<array-key, mixed>                     $payload
     * @param list<array{field: string, message: string}> $violations
     */
    public static function version(array $payload, array &$violations): int
    {
        $version = $payload['version'] ?? null;
        if (!\is_int($version)) {
            $violations[] = ['field' => 'version', 'message' => RequestShape::INVALID];

            return 0;
        }

        return $version;
    }
}
