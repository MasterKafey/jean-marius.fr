<?php

declare(strict_types=1);

namespace App\Pages\Domain\Block;

use App\Shared\Domain\Validation\Fields;
use App\Shared\Domain\Validation\Violations;

/**
 * Références : missions passées, chacune pouvant renvoyer à une étude de cas.
 */
final readonly class References extends Block
{
    public const int TITLE_MAX = 120;
    public const int ITEMS_MAX = 4;
    public const int PERIOD_MAX = 40;
    public const int ITEM_TITLE_MAX = 80;
    public const int TEXT_MAX = 300;
    public const int FOOTNOTE_MAX = 200;

    /**
     * @param list<array{period: ?string, title: string, text: string, caseStudyId: ?string}> $items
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
        return new self(
            $id,
            Fields::text($data, 'title'),
            array_map(static fn(array $item): array => [
                'period' => Fields::optionalText($item, 'period'),
                'title' => Fields::text($item, 'title'),
                'text' => Fields::text($item, 'text'),
                'caseStudyId' => Fields::optionalText($item, 'caseStudyId'),
            ], Fields::maps($data, 'items')),
            Fields::optionalText($data, 'footnote'),
        );
    }

    #[\Override]
    public function type(): BlockType
    {
        return BlockType::References;
    }

    #[\Override]
    protected function fields(): array
    {
        return ['title' => $this->title, 'items' => $this->items, 'footnote' => $this->footnote];
    }

    #[\Override]
    protected function check(Violations $violations, string $path): void
    {
        $violations->required($path . '.title', $this->title, self::TITLE_MAX);
        $violations->count($path . '.items', \count($this->items), 1, self::ITEMS_MAX);
        foreach ($this->items as $index => $item) {
            $itemPath = \sprintf('%s.items[%d]', $path, $index);
            $violations->maxLength($itemPath . '.period', $item['period'], self::PERIOD_MAX);
            $violations->required($itemPath . '.title', $item['title'], self::ITEM_TITLE_MAX);
            $violations->required($itemPath . '.text', $item['text'], self::TEXT_MAX);
        }
        $violations->maxLength($path . '.footnote', $this->footnote, self::FOOTNOTE_MAX);
    }
}
