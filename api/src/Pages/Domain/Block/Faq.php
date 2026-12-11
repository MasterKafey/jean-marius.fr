<?php

declare(strict_types=1);

namespace App\Pages\Domain\Block;

use App\Shared\Domain\Validation\Fields;
use App\Shared\Domain\Validation\Violations;

/**
 * @phpstan-import-type MarkdownField from Block
 */
final readonly class Faq extends Block
{
    public const int TITLE_MAX = 120;
    public const int ITEMS_MAX = 20;
    public const int QUESTION_MAX = 200;
    public const int ANSWER_MAX = 2_000;

    /**
     * @param list<array{question: string, answer: string}> $items
     */
    private function __construct(
        string $id,
        public string $title,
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
            array_map(static fn(array $item): array => [
                'question' => Fields::text($item, 'question'),
                'answer' => Fields::text($item, 'answer'),
            ], Fields::maps($data, 'items')),
        );
    }

    #[\Override]
    public function type(): BlockType
    {
        return BlockType::Faq;
    }

    /**
     * @return list<MarkdownField>
     */
    #[\Override]
    public function markdownFields(string $path): array
    {
        $fields = [];
        foreach ($this->items as $index => $item) {
            $fields = [...$fields, ...self::markdown(\sprintf('%s.items[%d].answer', $path, $index), $item['answer'], self::ANSWER_MAX)];
        }

        return $fields;
    }

    #[\Override]
    protected function fields(): array
    {
        return ['title' => $this->title, 'items' => $this->items];
    }

    #[\Override]
    protected function check(Violations $violations, string $path): void
    {
        $violations->required($path . '.title', $this->title, self::TITLE_MAX);
        $violations->count($path . '.items', \count($this->items), 1, self::ITEMS_MAX);
        foreach ($this->items as $index => $item) {
            $itemPath = \sprintf('%s.items[%d]', $path, $index);
            $violations->required($itemPath . '.question', $item['question'], self::QUESTION_MAX);
            $violations->required($itemPath . '.answer', $item['answer'], self::ANSWER_MAX);
        }
    }
}
