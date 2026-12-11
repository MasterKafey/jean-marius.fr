<?php

declare(strict_types=1);

namespace App\Pages\Application;

use App\Pages\Domain\PageContent;

/**
 * Contenu d'une page (en ligne ou révision), dans la forme canonique des
 * blocs : ce que l'API renvoie se renvoie tel quel dans "changes".
 */
final readonly class PageContentView
{
    /**
     * @param list<array<string, mixed>> $blocks
     */
    public function __construct(
        public ?string $seoTitle,
        public string $description,
        public array $blocks,
    ) {}

    public static function from(PageContent $content): self
    {
        return new self($content->seoTitle, $content->description, $content->blocks->toArray());
    }
}
