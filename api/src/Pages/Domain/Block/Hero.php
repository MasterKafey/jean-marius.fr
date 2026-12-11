<?php

declare(strict_types=1);

namespace App\Pages\Domain\Block;

use App\Shared\Domain\Link;
use App\Shared\Domain\Validation\Fields;
use App\Shared\Domain\Validation\Violations;

/**
 * Accroche : premier bloc de la page, une seule fois (règle portée par Blocks).
 *
 * @phpstan-import-type MarkdownField from Block
 */
final readonly class Hero extends Block
{
    public const int EYEBROW_MAX = 80;
    public const int TITLE_MAX = 160;
    public const int LEAD_MAX = 400;
    public const int ALT_MAX = 200;
    public const int BIO_MAX = 300;

    /**
     * @param array{mediaId: string, alt: string}|null $portrait
     */
    private function __construct(
        string $id,
        public ?string $eyebrow,
        public string $title,
        public string $lead,
        public Link $primaryCta,
        public ?Link $secondaryCta,
        public ?array $portrait,
        public ?string $bio,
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
            Fields::text($data, 'title'),
            Fields::text($data, 'lead'),
            Link::fromArray(Fields::map($data, 'primaryCta') ?? []),
            Link::optional(Fields::map($data, 'secondaryCta')),
            self::portrait(Fields::map($data, 'portrait')),
            Fields::optionalText($data, 'bio'),
        );
    }

    #[\Override]
    public function type(): BlockType
    {
        return BlockType::Hero;
    }

    /**
     * @return list<MarkdownField>
     */
    #[\Override]
    public function markdownFields(string $path): array
    {
        return self::markdown($path . '.bio', $this->bio, self::BIO_MAX);
    }

    #[\Override]
    protected function fields(): array
    {
        return [
            'eyebrow' => $this->eyebrow,
            'title' => $this->title,
            'lead' => $this->lead,
            'primaryCta' => $this->primaryCta->toArray(),
            'secondaryCta' => $this->secondaryCta?->toArray(),
            'portrait' => $this->portrait,
            'bio' => $this->bio,
        ];
    }

    #[\Override]
    protected function check(Violations $violations, string $path): void
    {
        $violations->maxLength($path . '.eyebrow', $this->eyebrow, self::EYEBROW_MAX);
        $violations->required($path . '.title', $this->title, self::TITLE_MAX);
        $violations->required($path . '.lead', $this->lead, self::LEAD_MAX);
        $violations->merge($this->primaryCta->violations($path . '.primaryCta'));
        $violations->merge($this->secondaryCta?->violations($path . '.secondaryCta') ?? []);
        if (null !== $this->portrait) {
            $violations->required($path . '.portrait.mediaId', $this->portrait['mediaId']);
            $violations->required($path . '.portrait.alt', $this->portrait['alt'], self::ALT_MAX);
        }
        $violations->maxLength($path . '.bio', $this->bio, self::BIO_MAX);
    }

    /**
     * Portrait facultatif : absent, ou sans image ni texte alternatif, il vaut null.
     *
     * @param array<mixed>|null $data
     *
     * @return array{mediaId: string, alt: string}|null
     */
    private static function portrait(?array $data): ?array
    {
        $portrait = ['mediaId' => Fields::text($data ?? [], 'mediaId'), 'alt' => Fields::text($data ?? [], 'alt')];

        return '' === $portrait['mediaId'] && '' === $portrait['alt'] ? null : $portrait;
    }
}
