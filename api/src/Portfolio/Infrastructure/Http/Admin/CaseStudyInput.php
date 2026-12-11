<?php

declare(strict_types=1);

namespace App\Portfolio\Infrastructure\Http\Admin;

use App\Shared\Application\Json\Leaf;
use App\Shared\Application\Json\ListShape;
use App\Shared\Application\Json\ObjectShape;
use App\Shared\Application\Json\Shape;
use App\Shared\Application\JsonType;
use App\Shared\Infrastructure\Http\AtomDate;

/**
 * Lecture stricte des corps JSON de l'administration des études de cas : le
 * domaine lit chiffres et liens avec tolérance, donc toute valeur présente
 * du mauvais type, et toute clé inconnue, est refusée ici avec « Valeur
 * invalide. » sur son chemin (figures[0].value, links[1].href). Un champ
 * facultatif accepte null, qui le vide (une liste nulle devient vide).
 */
final class CaseStudyInput
{
    /**
     * Profondeur JSON acceptée : corps, changes, figures, chiffre, et un
     * niveau de plus pour qu'une valeur mal typée au plus profond donne 422.
     */
    public const int DEPTH = 5;

    private const array LISTS = ['stack', 'figures', 'links'];

    private function __construct() {}

    public static function content(): ObjectShape
    {
        $text = new Leaf(JsonType::String);
        $nullableText = new Leaf(JsonType::NullableString);

        return new ObjectShape([
            'title' => $text,
            'seoTitle' => $nullableText,
            'slug' => $text,
            'description' => $text,
            'client' => $nullableText,
            'period' => $nullableText,
            'role' => $nullableText,
            'summary' => $text,
            'body' => $text,
            'stack' => new ListShape($text, nullable: true),
            'figures' => new ListShape(new ObjectShape([
                'value' => new Leaf(JsonType::Number),
                'unit' => $nullableText,
                'approximate' => new Leaf(JsonType::Bool),
                'label' => $text,
                'asOf' => $text,
                'sourceUrl' => $nullableText,
            ]), nullable: true),
            'coverMediaId' => $nullableText,
            'coverAlt' => $nullableText,
            'links' => new ListShape(new ObjectShape(['label' => $text, 'href' => $text]), nullable: true),
        ]);
    }

    /**
     * Les champs d'un contenu dont la forme a été vérifiée ; une liste nulle devient vide.
     *
     * @param array<array-key, mixed> $content
     *
     * @return array<string, mixed>
     */
    public static function fields(array $content): array
    {
        $fields = [];
        foreach ($content as $key => $value) {
            $key = (string) $key;
            $fields[$key] = null === $value && \in_array($key, self::LISTS, true) ? [] : $value;
        }

        return $fields;
    }

    /**
     * La version que le client a lue, obligatoire sur toute écriture.
     *
     * @param array<array-key, mixed>                     $payload
     * @param list<array{field: string, message: string}> $violations
     */
    public static function version(array $payload, array &$violations): int
    {
        $version = $payload['version'] ?? null;
        if (!\is_int($version)) {
            $violations[] = ['field' => 'version', 'message' => Shape::INVALID];

            return 0;
        }

        return $version;
    }

    /**
     * @param list<array{field: string, message: string}> $violations
     */
    public static function publicationDate(mixed $value, array &$violations): ?\DateTimeImmutable
    {
        if (null === $value) {
            return null;
        }
        $date = \is_string($value) ? AtomDate::parse($value) : null;
        if (!$date instanceof \DateTimeImmutable) {
            $violations[] = ['field' => 'publishedAt', 'message' => 'Date invalide.'];
        }

        return $date;
    }
}
