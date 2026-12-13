<?php

declare(strict_types=1);

namespace App\Pages\Infrastructure\Http\Admin;

use App\Shared\Application\Json\Leaf;
use App\Shared\Application\Json\ListShape;
use App\Shared\Application\Json\ObjectShape;
use App\Shared\Application\Json\Shape;
use App\Shared\Application\Json\TaggedShape;
use App\Shared\Application\JsonType;

/**
 * Forme stricte des modifications d'une page, blocs compris : le domaine lit
 * les blocs avec tolérance (une valeur mal typée y deviendrait vide), donc
 * toute valeur présente du mauvais type, et tout champ de bloc inconnu, est
 * refusé ici avec « Valeur invalide. » sur son chemin (blocks[2].items[0].title).
 *
 * Un champ facultatif accepte null, qui le vide ; un champ obligatoire, un
 * booléen ou une liste obligatoire, non. Un type de bloc inconnu est laissé
 * au domaine (« Type de bloc inconnu. »).
 */
final class PageInput
{
    /**
     * Profondeur JSON acceptée : corps, changes, blocks, bloc, objet ou liste
     * du bloc, liste imbriquée (checklist.items), et un niveau de plus pour
     * qu'une valeur mal typée au plus profond donne 422, pas 400.
     */
    public const int DEPTH = 7;

    private function __construct() {}

    public static function changes(): ObjectShape
    {
        return new ObjectShape([
            'seoTitle' => self::nullableText(),
            'description' => self::text(),
            'blocks' => new ListShape(self::block()),
        ]);
    }

    /**
     * Les clés d'un objet dont la forme a été vérifiée.
     *
     * @param array<array-key, mixed> $changes
     *
     * @return array<string, mixed>
     */
    public static function fields(array $changes): array
    {
        $fields = [];
        foreach ($changes as $key => $value) {
            $fields[(string) $key] = $value;
        }

        return $fields;
    }

    private static function block(): TaggedShape
    {
        $link = self::link(false);
        $optionalLink = self::link(true);
        $checklist = [
            'title' => self::text(),
            'items' => new ListShape(self::text()),
            'footnote' => self::nullableText(),
        ];

        return new TaggedShape('type', [
            'hero' => self::blockOf([
                'eyebrow' => self::nullableText(),
                'title' => self::text(),
                'lead' => self::text(),
                'primaryCta' => $link,
                'secondaryCta' => $optionalLink,
                'portrait' => new ObjectShape(['mediaId' => self::text(), 'alt' => self::text()], nullable: true),
                'bio' => self::nullableText(),
            ]),
            'rich_text' => self::blockOf(['title' => self::nullableText(), 'body' => self::text()]),
            'steps' => self::blockOf([
                'title' => self::text(),
                'numbered' => new Leaf(JsonType::Bool),
                'items' => new ListShape(new ObjectShape(['label' => self::nullableText(), 'title' => self::text(), 'text' => self::text()])),
            ]),
            'case_study_highlight' => self::blockOf([
                'eyebrow' => self::nullableText(),
                'caseStudyId' => self::text(),
                'title' => self::nullableText(),
                'intro' => self::nullableText(),
                'quote' => self::nullableText(),
                'checklist' => new ObjectShape($checklist, nullable: true),
                'links' => new ListShape($link, nullable: true),
            ]),
            'checklist' => self::blockOf($checklist),
            'references' => self::blockOf([
                'title' => self::text(),
                'items' => new ListShape(new ObjectShape([
                    'period' => self::nullableText(),
                    'title' => self::text(),
                    'text' => self::text(),
                    'caseStudyId' => self::nullableText(),
                ])),
                'footnote' => self::nullableText(),
            ]),
            'reviews' => self::blockOf(['title' => self::text(), 'max' => new Leaf(JsonType::Int)]),
            'faq' => self::blockOf([
                'title' => self::text(),
                'items' => new ListShape(new ObjectShape(['question' => self::text(), 'answer' => self::text()])),
            ]),
            'cta' => self::blockOf([
                'title' => self::text(),
                'text' => self::nullableText(),
                'button' => $link,
                'secondary' => $optionalLink,
                'showAvailability' => new Leaf(JsonType::Bool),
            ]),
            'key_figures' => self::blockOf([
                'eyebrow' => self::nullableText(),
                'title' => self::nullableText(),
                'items' => new ListShape(new ObjectShape([
                    'value' => new Leaf(JsonType::Number),
                    'unit' => self::nullableText(),
                    'label' => self::text(),
                    'approximate' => new Leaf(JsonType::Bool),
                ])),
                'footnote' => self::nullableText(),
            ]),
        ]);
    }

    /**
     * @param array<string, Shape> $fields champs propres au type
     */
    private static function blockOf(array $fields): ObjectShape
    {
        return new ObjectShape(['id' => self::text(), 'type' => self::text(), ...$fields]);
    }

    private static function link(bool $nullable): ObjectShape
    {
        return new ObjectShape(['label' => self::text(), 'href' => self::text()], $nullable);
    }

    private static function text(): Leaf
    {
        return new Leaf(JsonType::String);
    }

    private static function nullableText(): Leaf
    {
        return new Leaf(JsonType::NullableString);
    }
}
