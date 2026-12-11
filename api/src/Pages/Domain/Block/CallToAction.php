<?php

declare(strict_types=1);

namespace App\Pages\Domain\Block;

use App\Shared\Domain\Link;
use App\Shared\Domain\Validation\Fields;
use App\Shared\Domain\Validation\Violations;

/**
 * Bandeau d'appel à l'action, avec la disponibilité de Jean si demandé.
 *
 * @phpstan-import-type MarkdownField from Block
 */
final readonly class CallToAction extends Block
{
    public const int TITLE_MAX = 120;
    public const int TEXT_MAX = 600;

    private function __construct(
        string $id,
        public string $title,
        public ?string $text,
        public Link $button,
        public ?Link $secondary,
        public bool $showAvailability,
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
            Fields::optionalText($data, 'text'),
            Link::fromArray(Fields::map($data, 'button') ?? []),
            Link::optional(Fields::map($data, 'secondary')),
            Fields::bool($data, 'showAvailability'),
        );
    }

    #[\Override]
    public function type(): BlockType
    {
        return BlockType::CallToAction;
    }

    /**
     * @return list<MarkdownField>
     */
    #[\Override]
    public function markdownFields(string $path): array
    {
        return self::markdown($path . '.text', $this->text, self::TEXT_MAX);
    }

    #[\Override]
    protected function fields(): array
    {
        return [
            'title' => $this->title,
            'text' => $this->text,
            'button' => $this->button->toArray(),
            'secondary' => $this->secondary?->toArray(),
            'showAvailability' => $this->showAvailability,
        ];
    }

    #[\Override]
    protected function check(Violations $violations, string $path): void
    {
        $violations->required($path . '.title', $this->title, self::TITLE_MAX);
        $violations->maxLength($path . '.text', $this->text, self::TEXT_MAX);
        $violations->merge($this->button->violations($path . '.button'));
        $violations->merge($this->secondary?->violations($path . '.secondary') ?? []);
    }
}
