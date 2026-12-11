<?php

declare(strict_types=1);

namespace App\Pages\Domain\Block;

use App\Shared\Domain\Validation\Fields;
use App\Shared\Domain\Validation\Violations;

/**
 * @phpstan-import-type MarkdownField from Block
 */
final readonly class RichText extends Block
{
    public const int TITLE_MAX = 120;
    public const int BODY_MAX = 20_000;

    private function __construct(
        string $id,
        public ?string $title,
        public string $body,
    ) {
        parent::__construct($id);
    }

    /**
     * @param array<mixed> $data
     */
    public static function fromData(string $id, array $data): self
    {
        return new self($id, Fields::optionalText($data, 'title'), Fields::text($data, 'body'));
    }

    #[\Override]
    public function type(): BlockType
    {
        return BlockType::RichText;
    }

    /**
     * @return list<MarkdownField>
     */
    #[\Override]
    public function markdownFields(string $path): array
    {
        return self::markdown($path . '.body', $this->body, self::BODY_MAX);
    }

    #[\Override]
    protected function fields(): array
    {
        return ['title' => $this->title, 'body' => $this->body];
    }

    #[\Override]
    protected function check(Violations $violations, string $path): void
    {
        $violations->maxLength($path . '.title', $this->title, self::TITLE_MAX);
        $violations->required($path . '.body', $this->body, self::BODY_MAX);
    }
}
