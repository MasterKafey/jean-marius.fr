<?php

declare(strict_types=1);

namespace App\Blog\Infrastructure\Http\Admin;

/**
 * Lecture typée des corps JSON de l'administration du blog. Chaque valeur
 * mal typée devient une violation « Valeur invalide. » sur son champ ; les
 * règles métier (longueurs, complétude, slug) restent au domaine.
 */
final class ArticleInput
{
    public const string INVALID = 'Valeur invalide.';

    /** Champs de contenu : true si la valeur peut être null. */
    private const array CONTENT_FIELDS = [
        'title' => false,
        'seoTitle' => true,
        'slug' => false,
        'description' => false,
        'body' => false,
        'categoryId' => true,
        'coverMediaId' => true,
        'coverAlt' => true,
    ];

    private function __construct() {}

    /**
     * @param list<array{field: string, message: string}> $violations
     *
     * @return array<string, string|null> les champs fournis et bien typés
     */
    public static function content(mixed $fields, array &$violations, string $field = 'changes'): array
    {
        if (!\is_array($fields)) {
            $violations[] = ['field' => $field, 'message' => self::INVALID];

            return [];
        }

        $content = [];
        foreach ($fields as $key => $value) {
            $key = (string) $key;
            $nullable = self::CONTENT_FIELDS[$key] ?? null;
            $wellTyped = \is_string($value) || (null === $value && true === $nullable);
            if (null === $nullable || !$wellTyped) {
                $violations[] = ['field' => $key, 'message' => self::INVALID];

                continue;
            }
            $content[$key] = $value;
        }

        return $content;
    }

    /**
     * La version que le client a lue, obligatoire sur toute écriture d'article.
     *
     * @param array<array-key, mixed>                     $payload
     * @param list<array{field: string, message: string}> $violations
     */
    public static function version(array $payload, array &$violations): int
    {
        $version = $payload['version'] ?? null;
        if (!\is_int($version)) {
            $violations[] = ['field' => 'version', 'message' => self::INVALID];

            return 0;
        }

        return $version;
    }

    /**
     * ISO 8601 avec décalage (DATE_ATOM, secondes facultatives, Z accepté).
     * Une date impossible (30 février, 25 h) est refusée.
     *
     * @param list<array{field: string, message: string}> $violations
     */
    public static function publicationDate(mixed $value, array &$violations): ?\DateTimeImmutable
    {
        if (null === $value) {
            return null;
        }
        $date = \is_string($value) ? self::parseAtom($value) : null;
        if (!$date instanceof \DateTimeImmutable) {
            $violations[] = ['field' => 'publishedAt', 'message' => 'Date invalide.'];
        }

        return $date;
    }

    private static function parseAtom(string $value): ?\DateTimeImmutable
    {
        if (1 !== preg_match('/^(\d{4}-\d{2}-\d{2}T\d{2}:\d{2})(:\d{2})?(Z|[+-]\d{2}:\d{2})$/D', $value, $parts)) {
            return null;
        }
        $normalized = $parts[1] . ('' === $parts[2] ? ':00' : $parts[2]) . ('Z' === $parts[3] ? '+00:00' : $parts[3]);
        $date = \DateTimeImmutable::createFromFormat('!' . \DATE_ATOM, $normalized);

        return $date instanceof \DateTimeImmutable && $date->format(\DATE_ATOM) === $normalized ? $date : null;
    }
}
