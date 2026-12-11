<?php

declare(strict_types=1);

namespace App\Pages\Domain\Block;

use App\Shared\Domain\Validation\Fields;
use App\Shared\Domain\Validation\Violations;

/**
 * Liste de points. Ses règles servent aussi à la liste facultative d'une
 * étude de cas mise en avant (CaseStudyHighlight).
 *
 * @phpstan-type ChecklistParts array{title: string, items: list<string>, footnote: ?string}
 */
final readonly class Checklist extends Block
{
    public const int TITLE_MAX = 80;
    public const int ITEMS_MAX = 8;
    public const int ITEM_MAX = 120;
    public const int FOOTNOTE_MAX = 200;

    /**
     * @param list<string> $items
     */
    private function __construct(
        string $id,
        public string $title,
        public array $items,
        public ?string $footnote,
    ) {
        parent::__construct($id);
    }

    /**
     * @param array<mixed> $data
     */
    public static function fromData(string $id, array $data): self
    {
        $parts = self::parts($data);

        return new self($id, $parts['title'], $parts['items'], $parts['footnote']);
    }

    /**
     * @param array<mixed> $data
     *
     * @return ChecklistParts
     */
    public static function parts(array $data): array
    {
        return [
            'title' => Fields::text($data, 'title'),
            'items' => Fields::texts($data, 'items'),
            'footnote' => Fields::optionalText($data, 'footnote'),
        ];
    }

    /**
     * @param ChecklistParts $parts
     */
    public static function checkParts(Violations $violations, string $path, array $parts): void
    {
        $violations->required($path . '.title', $parts['title'], self::TITLE_MAX);
        $violations->count($path . '.items', \count($parts['items']), 1, self::ITEMS_MAX);
        foreach ($parts['items'] as $index => $item) {
            $violations->required(\sprintf('%s.items[%d]', $path, $index), $item, self::ITEM_MAX);
        }
        $violations->maxLength($path . '.footnote', $parts['footnote'], self::FOOTNOTE_MAX);
    }

    #[\Override]
    public function type(): BlockType
    {
        return BlockType::Checklist;
    }

    /**
     * @return ChecklistParts
     */
    #[\Override]
    protected function fields(): array
    {
        return ['title' => $this->title, 'items' => $this->items, 'footnote' => $this->footnote];
    }

    #[\Override]
    protected function check(Violations $violations, string $path): void
    {
        self::checkParts($violations, $path, $this->fields());
    }
}
