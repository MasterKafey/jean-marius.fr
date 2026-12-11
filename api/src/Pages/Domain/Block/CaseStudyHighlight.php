<?php

declare(strict_types=1);

namespace App\Pages\Domain\Block;

use App\Shared\Domain\Link;
use App\Shared\Domain\Validation\Fields;
use App\Shared\Domain\Validation\Violations;

/**
 * Étude de cas mise en avant. Sans titre ni introduction, le site reprend
 * ceux de l'étude. L'existence de l'étude est vérifiée par l'application.
 *
 * @phpstan-import-type MarkdownField from Block
 * @phpstan-import-type ChecklistParts from Checklist
 */
final readonly class CaseStudyHighlight extends Block
{
    public const int EYEBROW_MAX = 40;
    public const int TITLE_MAX = 120;
    public const int INTRO_MAX = 1_000;
    public const int QUOTE_MAX = 300;
    public const int LINKS_MAX = 3;

    /**
     * @param ChecklistParts|null $checklist
     * @param list<Link>          $links
     */
    private function __construct(
        string $id,
        public ?string $eyebrow,
        public string $caseStudyId,
        public ?string $title,
        public ?string $intro,
        public ?string $quote,
        public ?array $checklist,
        public array $links,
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
            Fields::text($data, 'caseStudyId'),
            Fields::optionalText($data, 'title'),
            Fields::optionalText($data, 'intro'),
            Fields::optionalText($data, 'quote'),
            self::checklist(Fields::map($data, 'checklist')),
            array_map(Link::fromArray(...), Fields::maps($data, 'links')),
        );
    }

    #[\Override]
    public function type(): BlockType
    {
        return BlockType::CaseStudyHighlight;
    }

    /**
     * @return list<MarkdownField>
     */
    #[\Override]
    public function markdownFields(string $path): array
    {
        return self::markdown($path . '.intro', $this->intro, self::INTRO_MAX);
    }

    #[\Override]
    protected function fields(): array
    {
        return [
            'eyebrow' => $this->eyebrow,
            'caseStudyId' => $this->caseStudyId,
            'title' => $this->title,
            'intro' => $this->intro,
            'quote' => $this->quote,
            'checklist' => $this->checklist,
            'links' => array_map(static fn(Link $link): array => $link->toArray(), $this->links),
        ];
    }

    #[\Override]
    protected function check(Violations $violations, string $path): void
    {
        $violations->maxLength($path . '.eyebrow', $this->eyebrow, self::EYEBROW_MAX);
        $violations->required($path . '.caseStudyId', $this->caseStudyId);
        $violations->maxLength($path . '.title', $this->title, self::TITLE_MAX);
        $violations->maxLength($path . '.intro', $this->intro, self::INTRO_MAX);
        $violations->maxLength($path . '.quote', $this->quote, self::QUOTE_MAX);
        if (null !== $this->checklist) {
            Checklist::checkParts($violations, $path . '.checklist', $this->checklist);
        }
        $violations->count($path . '.links', \count($this->links), 0, self::LINKS_MAX);
        foreach ($this->links as $index => $link) {
            $violations->merge($link->violations(\sprintf('%s.links[%d]', $path, $index)));
        }
    }

    /**
     * Liste facultative : absente, ou sans titre, point ni note, elle vaut null.
     *
     * @param array<mixed>|null $data
     *
     * @return ChecklistParts|null
     */
    private static function checklist(?array $data): ?array
    {
        $parts = Checklist::parts($data ?? []);

        return '' === $parts['title'] && [] === $parts['items'] && null === $parts['footnote'] ? null : $parts;
    }
}
