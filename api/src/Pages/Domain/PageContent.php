<?php

declare(strict_types=1);

namespace App\Pages\Domain;

use App\Pages\Domain\Block\Blocks;
use App\Shared\Domain\Revision\RevisableContent;
use App\Shared\Domain\Validation\Fields;
use App\Shared\Domain\Validation\Violations;

/**
 * Contenu éditable d'une page fixe : référencement et blocs. La validité se
 * lit avec violations(), comme pour un article ; seul un type de bloc
 * inconnu est refusé dès la construction.
 *
 * @phpstan-import-type MarkdownField from \App\Pages\Domain\Block\Block
 */
final readonly class PageContent implements RevisableContent
{
    public const int SEO_TITLE_MAX = 70;
    public const int DESCRIPTION_MAX = 160;

    private const array FIELDS = ['seoTitle', 'description', 'blocks'];

    public ?string $seoTitle;
    public string $description;
    public Blocks $blocks;

    public function __construct(?string $seoTitle = null, string $description = '', ?Blocks $blocks = null)
    {
        $seoTitle = Fields::clean($seoTitle ?? '');
        $this->seoTitle = '' === $seoTitle ? null : $seoTitle;
        $this->description = Fields::clean($description);
        $this->blocks = $blocks ?? Blocks::empty();
    }

    /**
     * @param array<mixed> $data forme de toArray() ; une clé absente vaut vide
     *
     * @throws InvalidPage type de bloc absent ou inconnu
     */
    public static function fromArray(array $data): self
    {
        return new self(
            Fields::optionalText($data, 'seoTitle'),
            Fields::text($data, 'description'),
            Blocks::fromArray(Fields::map($data, 'blocks') ?? []),
        );
    }

    /**
     * Forme canonique : persistance, API et comparaison.
     *
     * @return array{seoTitle: ?string, description: string, blocks: list<array<string, mixed>>}
     */
    public function toArray(): array
    {
        return ['seoTitle' => $this->seoTitle, 'description' => $this->description, 'blocks' => $this->blocks->toArray()];
    }

    /**
     * @param array<string, mixed> $fields "seoTitle" (chaîne ou null), "description" (chaîne),
     *                                     "blocks" (Blocks ou liste de blocs sous forme de tableaux)
     *
     * @throws \InvalidArgumentException clé inconnue ou type inattendu (erreur de programmation)
     * @throws InvalidPage               type de bloc absent ou inconnu
     */
    public function withChanges(array $fields): self
    {
        $unknown = array_diff(array_keys($fields), self::FIELDS);
        if ([] !== $unknown) {
            throw new \InvalidArgumentException(\sprintf('Champ inconnu : %s.', implode(', ', $unknown)));
        }

        $seoTitle = \array_key_exists('seoTitle', $fields) ? $fields['seoTitle'] : $this->seoTitle;
        if (null !== $seoTitle && !\is_string($seoTitle)) {
            throw new \InvalidArgumentException('Le champ seoTitle doit être une chaîne ou null.');
        }
        $description = \array_key_exists('description', $fields) ? $fields['description'] : $this->description;
        if (!\is_string($description)) {
            throw new \InvalidArgumentException('Le champ description doit être une chaîne.');
        }

        return new self($seoTitle, $description, $this->blocksFrom($fields));
    }

    /**
     * @return list<array{field: string, message: string}>
     */
    public function violations(): array
    {
        $violations = new Violations();
        $violations->maxLength('seoTitle', $this->seoTitle, self::SEO_TITLE_MAX);
        $violations->maxLength('description', $this->description, self::DESCRIPTION_MAX);
        $violations->merge($this->blocks->violations());

        return $violations->all();
    }

    /**
     * Textes Markdown des blocs, avec leur chemin et leur longueur maximale :
     * l'application y applique le contrôle des images (SiteImages).
     *
     * @return list<MarkdownField>
     */
    public function markdownFields(): array
    {
        return $this->blocks->markdownFields();
    }

    /**
     * Compare les formes canoniques : l'ordre des clés du JSON reçu n'y compte pas.
     *
     * @throws \LogicException $other n'est pas un PageContent
     */
    #[\Override]
    public function equals(RevisableContent $other): bool
    {
        return $this->toArray() === $this->same($other)->toArray();
    }

    /**
     * seoTitle, description et blocks[<id>] pour chaque bloc ajouté, retiré,
     * modifié ou déplacé, par ordre alphabétique.
     *
     * @return list<string>
     *
     * @throws \LogicException $other n'est pas un PageContent
     */
    #[\Override]
    public function changedFields(RevisableContent $other): array
    {
        $other = $this->same($other);
        $fields = array_diff($this->changedParts($other), ['blocks']);
        foreach ($this->blocks->changedIds($other->blocks) as $id) {
            $fields[] = \sprintf('blocks[%s]', $id);
        }
        sort($fields);

        return $fields;
    }

    /**
     * seoTitle et description sont reportés champ par champ ; la liste des
     * blocs l'est d'un bloc : modifiée des deux côtés, celle de la révision
     * est gardée.
     *
     * @throws \LogicException $oldBase ou $newBase n'est pas un PageContent
     */
    #[\Override]
    public function rebase(RevisableContent $oldBase, RevisableContent $newBase): static
    {
        $oldBase = $this->same($oldBase);
        $newBase = $this->same($newBase);
        $carried = array_diff($oldBase->changedParts($newBase), $oldBase->changedParts($this));

        return $this->withChanges(array_intersect_key($newBase->values(), array_flip($carried)));
    }

    /**
     * @return list<string>
     */
    private function changedParts(self $other): array
    {
        $differs = [
            'blocks' => $this->blocks->toArray() !== $other->blocks->toArray(),
            'description' => $this->description !== $other->description,
            'seoTitle' => $this->seoTitle !== $other->seoTitle,
        ];

        return array_keys(array_filter($differs));
    }

    /**
     * @return array{seoTitle: ?string, description: string, blocks: Blocks}
     */
    private function values(): array
    {
        return ['seoTitle' => $this->seoTitle, 'description' => $this->description, 'blocks' => $this->blocks];
    }

    /**
     * @param array<string, mixed> $fields
     */
    private function blocksFrom(array $fields): Blocks
    {
        $blocks = \array_key_exists('blocks', $fields) ? $fields['blocks'] : $this->blocks;
        if (\is_array($blocks)) {
            return Blocks::fromArray($blocks);
        }

        return $blocks instanceof Blocks ? $blocks : throw new \InvalidArgumentException('Le champ blocks doit être un Blocks ou une liste.');
    }

    private function same(RevisableContent $other): self
    {
        return $other instanceof self ? $other : throw new \LogicException(\sprintf('Un PageContent ne se compare pas à un %s.', $other::class));
    }
}
