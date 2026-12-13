<?php

declare(strict_types=1);

namespace App\Pages\Domain\Block;

use App\Shared\Domain\Validation\Fields;
use App\Shared\Domain\Validation\FigureNumber;
use App\Shared\Domain\Validation\Violations;

/**
 * Bande de chiffres clés : de deux à six nombres, chacun avec son unité et
 * son libellé. La valeur est un nombre (formaté par le front), jamais un
 * texte ; une valeur d'un autre type est lue null et signalée.
 *
 * @phpstan-type KeyFigure array{value: int|float|null, unit: ?string, label: string, approximate: bool}
 */
final readonly class KeyFigures extends Block
{
    public const int EYEBROW_MAX = 40;
    public const int TITLE_MAX = 120;
    public const int ITEMS_MIN = 2;
    public const int ITEMS_MAX = 6;
    public const int UNIT_MAX = 8;
    public const int LABEL_MAX = 80;
    public const int FOOTNOTE_MAX = 200;

    /**
     * @param list<KeyFigure> $items
     */
    private function __construct(
        string $id,
        public ?string $eyebrow,
        public ?string $title,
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
            Fields::optionalText($data, 'eyebrow'),
            Fields::optionalText($data, 'title'),
            array_map(static function (array $item): array {
                $value = $item['value'] ?? null;

                return [
                    'value' => FigureNumber::normalize(\is_int($value) || \is_float($value) ? $value : null),
                    'unit' => Fields::optionalText($item, 'unit'),
                    'label' => Fields::text($item, 'label'),
                    'approximate' => Fields::bool($item, 'approximate'),
                ];
            }, Fields::maps($data, 'items')),
            Fields::optionalText($data, 'footnote'),
        );
    }

    #[\Override]
    public function type(): BlockType
    {
        return BlockType::KeyFigures;
    }

    #[\Override]
    protected function fields(): array
    {
        return ['eyebrow' => $this->eyebrow, 'title' => $this->title, 'items' => $this->items, 'footnote' => $this->footnote];
    }

    #[\Override]
    protected function check(Violations $violations, string $path): void
    {
        $violations->maxLength($path . '.eyebrow', $this->eyebrow, self::EYEBROW_MAX);
        $violations->maxLength($path . '.title', $this->title, self::TITLE_MAX);
        $violations->count($path . '.items', \count($this->items), self::ITEMS_MIN, self::ITEMS_MAX);
        foreach ($this->items as $index => $item) {
            $itemPath = \sprintf('%s.items[%d]', $path, $index);
            FigureNumber::check($violations, $itemPath . '.value', $item['value']);
            $violations->maxLength($itemPath . '.unit', $item['unit'], self::UNIT_MAX);
            $violations->required($itemPath . '.label', $item['label'], self::LABEL_MAX);
        }
        $violations->maxLength($path . '.footnote', $this->footnote, self::FOOTNOTE_MAX);
    }
}
