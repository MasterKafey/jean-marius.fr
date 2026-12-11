<?php

declare(strict_types=1);

namespace App\Pages\Domain\Block;

use App\Shared\Domain\Validation\Fields;
use App\Shared\Domain\Validation\Violations;

/**
 * Avis affichés sur le site : au plus $max, choisis parmi ceux que Jean a
 * sélectionnés.
 */
final readonly class ReviewsSelection extends Block
{
    public const int TITLE_MAX = 120;
    public const int MAX = 6;

    private function __construct(
        string $id,
        public string $title,
        public int $max,
    ) {
        parent::__construct($id);
    }

    /**
     * @param array<mixed> $data
     */
    public static function fromData(string $id, array $data): self
    {
        return new self($id, Fields::text($data, 'title'), Fields::int($data, 'max'));
    }

    #[\Override]
    public function type(): BlockType
    {
        return BlockType::Reviews;
    }

    #[\Override]
    protected function fields(): array
    {
        return ['title' => $this->title, 'max' => $this->max];
    }

    #[\Override]
    protected function check(Violations $violations, string $path): void
    {
        $violations->required($path . '.title', $this->title, self::TITLE_MAX);
        $violations->count($path . '.max', $this->max, 1, self::MAX);
    }
}
