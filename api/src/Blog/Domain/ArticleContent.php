<?php

declare(strict_types=1);

namespace App\Blog\Domain;

use App\Shared\Domain\InvalidSlug;
use App\Shared\Domain\Revision\RevisableContent;
use App\Shared\Domain\Slug;
use App\Shared\Domain\Validation\Fields;

/**
 * Contenu éditable d'un article. La validité se lit avec violations() : elle
 * n'est pas vérifiée à la construction, car un brouillon peut être incomplet.
 */
final readonly class ArticleContent implements RevisableContent
{
    public const int TITLE_MAX = 120;
    public const int SEO_TITLE_MAX = 70;
    public const int DESCRIPTION_MAX = 160;
    public const int BODY_MAX = 100_000;
    public const int ALT_MAX = 200;

    private const array FIELDS = ['title', 'seoTitle', 'slug', 'description', 'body', 'categoryId', 'coverMediaId', 'coverAlt'];

    public string $title;
    public ?string $seoTitle;
    public string $description;
    public string $body;
    public ?string $categoryId;
    public ?string $coverMediaId;
    public ?string $coverAlt;

    public function __construct(
        string $title,
        public Slug $slug,
        ?string $seoTitle = null,
        string $description = '',
        string $body = '',
        ?string $categoryId = null,
        ?string $coverMediaId = null,
        ?string $coverAlt = null,
    ) {
        $this->title = Fields::clean($title);
        $this->seoTitle = $this->nullIfEmpty($seoTitle);
        $this->description = Fields::clean($description);
        $this->body = Fields::clean($body);
        $this->categoryId = $this->nullIfEmpty($categoryId);
        $this->coverMediaId = $this->nullIfEmpty($coverMediaId);
        $this->coverAlt = $this->nullIfEmpty($coverAlt);
    }

    /**
     * @param array<string, mixed> $fields clés de contenu uniquement ; "slug" accepte un Slug ou une chaîne
     *
     * @throws \InvalidArgumentException clé inconnue (erreur de programmation)
     * @throws InvalidArticle            slug au mauvais format
     */
    public function withChanges(array $fields): self
    {
        $unknown = array_diff(array_keys($fields), self::FIELDS);
        if ([] !== $unknown) {
            throw new \InvalidArgumentException(\sprintf('Champ inconnu : %s.', implode(', ', $unknown)));
        }

        $slug = \array_key_exists('slug', $fields) ? $fields['slug'] : $this->slug;
        if (\is_string($slug)) {
            try {
                $slug = Slug::fromString($slug);
            } catch (InvalidSlug $e) {
                throw InvalidArticle::withViolations($e->violations);
            }
        }
        if (!$slug instanceof Slug) {
            throw new \InvalidArgumentException('Le slug doit être un Slug ou une chaîne.');
        }

        return new self(
            title: $this->text($fields, 'title', $this->title),
            slug: $slug,
            seoTitle: $this->optional($fields, 'seoTitle', $this->seoTitle),
            description: $this->text($fields, 'description', $this->description),
            body: $this->text($fields, 'body', $this->body),
            categoryId: $this->optional($fields, 'categoryId', $this->categoryId),
            coverMediaId: $this->optional($fields, 'coverMediaId', $this->coverMediaId),
            coverAlt: $this->optional($fields, 'coverAlt', $this->coverAlt),
        );
    }

    /**
     * @param bool $forPublication ajoute les règles de complétude (relecture et publication)
     *
     * @return list<array{field: string, message: string}>
     */
    public function violations(bool $forPublication): array
    {
        $violations = [];

        if ('' === $this->title) {
            $violations[] = ['field' => 'title', 'message' => 'Le titre est obligatoire.'];
        }
        $this->checkLength($violations, 'title', $this->title, self::TITLE_MAX);
        $this->checkLength($violations, 'seoTitle', $this->seoTitle ?? '', self::SEO_TITLE_MAX);
        $this->checkLength($violations, 'description', $this->description, self::DESCRIPTION_MAX);
        $this->checkLength($violations, 'body', $this->body, self::BODY_MAX);
        $this->checkLength($violations, 'coverAlt', $this->coverAlt ?? '', self::ALT_MAX);

        if ($forPublication) {
            if ('' === $this->description) {
                $violations[] = ['field' => 'description', 'message' => 'La description est obligatoire pour publier.'];
            }
            if ('' === $this->body) {
                $violations[] = ['field' => 'body', 'message' => 'Le contenu est obligatoire pour publier.'];
            }
            if (null === $this->categoryId) {
                $violations[] = ['field' => 'categoryId', 'message' => 'Choisissez une catégorie.'];
            }
            if (null !== $this->coverMediaId && null === $this->coverAlt) {
                $violations[] = ['field' => 'coverAlt', 'message' => "Décrivez l'image de couverture."];
            }
        }

        return $violations;
    }

    /**
     * @throws \LogicException $other n'est pas un ArticleContent
     */
    public function equals(RevisableContent $other): bool
    {
        return [] === $this->changedFields($other);
    }

    /**
     * Noms des champs qui diffèrent, par ordre alphabétique (journal d'audit, diff).
     *
     * @return list<string>
     *
     * @throws \LogicException $other n'est pas un ArticleContent
     */
    public function changedFields(RevisableContent $other): array
    {
        $other = $this->same($other);
        $differs = [
            'body' => $this->body !== $other->body,
            'categoryId' => $this->categoryId !== $other->categoryId,
            'coverAlt' => $this->coverAlt !== $other->coverAlt,
            'coverMediaId' => $this->coverMediaId !== $other->coverMediaId,
            'description' => $this->description !== $other->description,
            'seoTitle' => $this->seoTitle !== $other->seoTitle,
            'slug' => !$this->slug->equals($other->slug),
            'title' => $this->title !== $other->title,
        ];

        return array_keys(array_filter($differs));
    }

    /**
     * Reporte sur ce contenu (une révision construite sur $oldBase) les champs
     * que $newBase a changés, sauf ceux que la révision avait elle-même
     * modifiés : sur un conflit, la valeur de la révision est gardée.
     *
     * @throws \LogicException $oldBase ou $newBase n'est pas un ArticleContent
     */
    public function rebase(RevisableContent $oldBase, RevisableContent $newBase): static
    {
        $oldBase = $this->same($oldBase);
        $newBase = $this->same($newBase);
        $carried = array_diff($oldBase->changedFields($newBase), $oldBase->changedFields($this));

        return $this->withChanges(array_intersect_key($newBase->values(), array_flip($carried)));
    }

    private function same(RevisableContent $other): self
    {
        return $other instanceof self ? $other : throw new \LogicException(\sprintf('Un ArticleContent ne se compare pas à un %s.', $other::class));
    }

    /**
     * @return array<string, Slug|string|null>
     */
    private function values(): array
    {
        return [
            'title' => $this->title,
            'seoTitle' => $this->seoTitle,
            'slug' => $this->slug,
            'description' => $this->description,
            'body' => $this->body,
            'categoryId' => $this->categoryId,
            'coverMediaId' => $this->coverMediaId,
            'coverAlt' => $this->coverAlt,
        ];
    }

    /**
     * @param list<array{field: string, message: string}> $violations
     */
    private function checkLength(array &$violations, string $field, string $value, int $max): void
    {
        if (mb_strlen($value) > $max) {
            $violations[] = ['field' => $field, 'message' => \sprintf('%s caractères maximum.', number_format($max, 0, '', "\u{00A0}"))];
        }
    }

    private function nullIfEmpty(?string $value): ?string
    {
        $trimmed = Fields::clean($value ?? '');

        return '' === $trimmed ? null : $trimmed;
    }

    /**
     * @param array<string, mixed> $fields
     */
    private function text(array $fields, string $key, string $current): string
    {
        if (!\array_key_exists($key, $fields)) {
            return $current;
        }

        return \is_string($fields[$key]) ? $fields[$key] : throw new \InvalidArgumentException(\sprintf('Le champ %s doit être une chaîne.', $key));
    }

    /**
     * @param array<string, mixed> $fields
     */
    private function optional(array $fields, string $key, ?string $current): ?string
    {
        if (!\array_key_exists($key, $fields)) {
            return $current;
        }

        if (null !== $fields[$key] && !\is_string($fields[$key])) {
            throw new \InvalidArgumentException(\sprintf('Le champ %s doit être une chaîne ou null.', $key));
        }

        return $fields[$key];
    }
}
