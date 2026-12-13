<?php

declare(strict_types=1);

namespace App\Pages\Domain\Block;

use App\Pages\Domain\InvalidPage;
use App\Shared\Domain\Validation\Fields;
use App\Shared\Domain\Validation\Violations;

/**
 * Un bloc de page : objet valeur immuable, un par type. Comme le contenu
 * d'un article, il se construit même invalide ; sa validité se lit avec
 * violations(), chaque champ étant nommé par son chemin
 * (blocks[2].items[0].title).
 *
 * @phpstan-type MarkdownField array{field: string, markdown: string, maxLength: int}
 */
abstract readonly class Block
{
    /** UUID en minuscules, toutes versions. */
    private const string UUID = '/^[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}$/D';

    protected function __construct(public string $id) {}

    /**
     * @param array<mixed> $data forme de toArray(), clés dans n'importe quel ordre
     *
     * @throws InvalidPage type absent ou inconnu (champ "type")
     */
    public static function fromArray(array $data): self
    {
        $type = $data['type'] ?? null;
        $id = strtolower(Fields::text($data, 'id'));

        return match (\is_string($type) ? BlockType::tryFrom($type) : null) {
            BlockType::Hero => Hero::fromData($id, $data),
            BlockType::RichText => RichText::fromData($id, $data),
            BlockType::Steps => Steps::fromData($id, $data),
            BlockType::CaseStudyHighlight => CaseStudyHighlight::fromData($id, $data),
            BlockType::Checklist => Checklist::fromData($id, $data),
            BlockType::References => References::fromData($id, $data),
            BlockType::Reviews => ReviewsSelection::fromData($id, $data),
            BlockType::Faq => Faq::fromData($id, $data),
            BlockType::CallToAction => CallToAction::fromData($id, $data),
            BlockType::KeyFigures => KeyFigures::fromData($id, $data),
            null => throw InvalidPage::because('type', 'Type de bloc inconnu.'),
        };
    }

    abstract public function type(): BlockType;

    /**
     * Forme canonique : persistance, API et comparaison.
     *
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        return ['id' => $this->id, 'type' => $this->type()->value, ...$this->fields()];
    }

    /**
     * @param string $path chemin du bloc, par exemple "blocks[2]"
     *
     * @return list<array{field: string, message: string}>
     */
    public function violations(string $path): array
    {
        $violations = new Violations();
        if (1 !== preg_match(self::UUID, $this->id)) {
            $violations->add($path . '.id', Violations::REQUIRED);
        }
        $this->check($violations, $path);

        return $violations->all();
    }

    /**
     * Textes Markdown non vides du bloc, avec leur chemin et leur longueur
     * maximale : le contrôle des images (SiteImages) s'y applique.
     *
     * @return list<MarkdownField>
     */
    public function markdownFields(string $path): array
    {
        return [];
    }

    /**
     * Champs propres au type, dans leur ordre canonique.
     *
     * @return array<string, mixed>
     */
    abstract protected function fields(): array;

    abstract protected function check(Violations $violations, string $path): void;

    /**
     * @return list<MarkdownField>
     */
    protected static function markdown(string $field, ?string $markdown, int $maxLength): array
    {
        return null === $markdown || '' === $markdown ? [] : [['field' => $field, 'markdown' => $markdown, 'maxLength' => $maxLength]];
    }
}
