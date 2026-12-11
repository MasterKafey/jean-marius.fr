<?php

declare(strict_types=1);

namespace App\Pages\Application;

use App\Pages\Domain\PageNotFound;
use App\Pages\Domain\PageRepository;
use Psr\Clock\ClockInterface;

/**
 * Une page fixe telle que le site l'affiche : contenu en ligne, références
 * résolues à l'instant de la requête.
 */
final readonly class GetPublicPage
{
    public function __construct(
        private PageRepository $pages,
        private PublicBlocks $blocks,
        private ClockInterface $clock,
    ) {}

    /**
     * @throws PageNotFound clé qui n'est pas celle d'une page fixe
     */
    public function __invoke(string $key): PublicPageView
    {
        $page = $this->pages->get(PageWrites::key($key));
        $content = $page->content();

        return new PublicPageView(
            key: $page->key()->value,
            seoTitle: $content->seoTitle,
            description: $content->description,
            blocks: $this->blocks->resolve($content->blocks, $this->clock->now()),
        );
    }
}
