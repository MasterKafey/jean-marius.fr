<?php

declare(strict_types=1);

namespace App\Tests\Unit\Pages;

/**
 * Blocs de test : un bloc complet par type, dans la forme canonique de
 * toArray() (ordre des clés compris).
 */
trait PageFixtures
{
    private static function id(int $n): string
    {
        return \sprintf('00000000-0000-4000-8000-%012d', $n);
    }

    /**
     * @return list<array<string, mixed>>
     */
    private static function fullBlocks(): array
    {
        return [
            [
                'id' => self::id(1),
                'type' => 'hero',
                'eyebrow' => 'Architecte',
                'title' => 'Industrialiser le code assisté',
                'lead' => 'Une accroche.',
                'primaryCta' => ['label' => "Voir l'offre", 'href' => '/offre'],
                'secondaryCta' => ['label' => 'La preuve', 'href' => '#preuve'],
                'portrait' => ['mediaId' => 'media-1', 'alt' => 'Portrait de Jean'],
                'bio' => "Président d'[ArchiLAN](https://archilan.fr).",
            ],
            ['id' => self::id(2), 'type' => 'rich_text', 'title' => 'Pourquoi', 'body' => 'Du **texte**.'],
            [
                'id' => self::id(3),
                'type' => 'steps',
                'title' => 'Méthode',
                'numbered' => true,
                'items' => [['label' => 'Étape 1', 'title' => 'Cadrer', 'text' => 'Un texte.']],
            ],
            [
                'id' => self::id(4),
                'type' => 'case_study_highlight',
                'eyebrow' => 'Preuve',
                'caseStudyId' => 'cs-1',
                'title' => 'ArchiLAN',
                'intro' => 'Une *intro*.',
                'quote' => 'Une citation.',
                'checklist' => ['title' => 'Contrôles', 'items' => ['Tests'], 'footnote' => 'Une note.'],
                'links' => [['label' => 'Code', 'href' => 'https://github.com/ArchiLAN-dev']],
            ],
            ['id' => self::id(5), 'type' => 'checklist', 'title' => 'Livrables', 'items' => ['Un', 'Deux'], 'footnote' => 'Une note.'],
            [
                'id' => self::id(6),
                'type' => 'references',
                'title' => 'Références',
                'items' => [['period' => '2024', 'title' => 'Mission', 'text' => 'Un texte.', 'caseStudyId' => 'cs-1']],
                'footnote' => 'Une note.',
            ],
            ['id' => self::id(7), 'type' => 'reviews', 'title' => 'Avis', 'max' => 3],
            ['id' => self::id(8), 'type' => 'faq', 'title' => 'Questions', 'items' => [['question' => 'Quoi ?', 'answer' => 'Ceci.']]],
            [
                'id' => self::id(9),
                'type' => 'cta',
                'title' => 'Parlons-en',
                'text' => 'Un *texte*.',
                'button' => ['label' => 'Écrire', 'href' => 'mailto:jean.marius@dyosis.com'],
                'secondary' => ['label' => "L'offre", 'href' => '/offre'],
                'showAvailability' => true,
            ],
            [
                'id' => self::id(10),
                'type' => 'key_figures',
                'eyebrow' => 'En chiffres',
                'title' => 'Quelques repères',
                'items' => [
                    ['value' => 12, 'unit' => null, 'label' => 'Modules', 'approximate' => false],
                    ['value' => 86.5, 'unit' => '%', 'label' => 'Couverture', 'approximate' => true],
                ],
                'footnote' => 'Une note.',
            ],
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private static function fullBlock(string $type): array
    {
        foreach (self::fullBlocks() as $block) {
            if ($type === $block['type']) {
                return $block;
            }
        }

        throw new \LogicException($type);
    }

    /**
     * @return array<string, mixed>
     */
    private static function richText(int $n, string $body = 'Texte'): array
    {
        return ['id' => self::id($n), 'type' => 'rich_text', 'title' => null, 'body' => $body];
    }

    /**
     * Copie de $data où la valeur au chemin $path est remplacée (ou retirée si $remove).
     *
     * @param array<mixed>     $data
     * @param list<int|string> $path
     *
     * @return array<mixed>
     */
    private static function with(array $data, array $path, mixed $value, bool $remove = false): array
    {
        $key = array_shift($path);
        if (null === $key) {
            throw new \LogicException('Chemin vide.');
        }
        if ([] === $path) {
            if ($remove) {
                unset($data[$key]);
            } else {
                $data[$key] = $value;
            }

            return $data;
        }
        $child = $data[$key] ?? [];
        $data[$key] = self::with(\is_array($child) ? $child : [], $path, $value, $remove);

        return $data;
    }

    /**
     * @param array<mixed>     $data
     * @param list<int|string> $path
     */
    private static function at(array $data, array $path): mixed
    {
        $value = $data;
        foreach ($path as $key) {
            if (!\is_array($value)) {
                throw new \LogicException('Chemin absent.');
            }
            $value = $value[$key] ?? null;
        }

        return $value;
    }
}
