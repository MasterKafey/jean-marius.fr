<?php

declare(strict_types=1);

namespace App\Pages\Domain\Block;

use App\Shared\Domain\Validation\Fields;
use App\Shared\Domain\Validation\Violations;

final readonly class Steps extends Block
{
    public const int TITLE_MAX = 120;
    public const int ITEMS_MAX = 6;
    public const int LABEL_MAX = 40;
    public const int ITEM_TITLE_MAX = 120;
    public const int TEXT_MAX = 400;

    /**
     * @param list<array{label: ?string, title: string, text: string}> $items
     */
    private function __construct(
        string $id,
        public string $title,
        public bool $numbered,
        public array $items,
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
            Fields::bool($data, 'numbered'),
            array_map(static fn(array $item): array => [
                'label' => Fields::optionalText($item, 'label'),
                'title' => Fields::text($item, 'title'),
                'text' => Fields::text($item, 'text'),
            ], Fields::maps($data, 'items')),
        );
    }

    #[\Override]
    public function type(): BlockType
    {
        return BlockType::Steps;
    }

    #[\Override]
    protected function fields(): array
    {
        return ['title' => $this->title, 'numbered' => $this->numbered, 'items' => $this->items];
    }

    #[\Override]
    protected function check(Violations $violations, string $path): void
    {
        $violations->required($path . '.title', $this->title, self::TITLE_MAX);
        $violations->count($path . '.items', \count($this->items), 1, self::ITEMS_MAX);
        foreach ($this->items as $index => $item) {
            $itemPath = \sprintf('%s.items[%d]', $path, $index);
            $violations->maxLength($itemPath . '.label', $item['label'], self::LABEL_MAX);
            $violations->required($itemPath . '.title', $item['title'], self::ITEM_TITLE_MAX);
            $violations->required($itemPath . '.text', $item['text'], self::TEXT_MAX);
        }
    }
}
