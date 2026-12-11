<?php

declare(strict_types=1);

namespace App\Pages\Application;

use App\Pages\Domain\Page;
use App\Pages\Domain\PageKey;
use App\Pages\Domain\PageNotFound;
use App\Pages\Domain\PageRepository;
use App\Shared\Application\EventPublisher;
use App\Shared\Domain\Revision\StaleVersion;
use Psr\Clock\ClockInterface;

/**
 * Chargement et enregistrement communs aux écritures de page. Le contrôleur
 * enveloppe l'appel du handler dans une transaction : page et lignes d'audit
 * (écouteur synchrone) sont écrites ensemble ou pas du tout.
 */
final readonly class PageWrites
{
    public function __construct(
        private PageRepository $pages,
        private EventPublisher $events,
        private ClockInterface $clock,
    ) {}

    public function now(): \DateTimeImmutable
    {
        return $this->clock->now();
    }

    /**
     * La clé vient de l'URL : une clé qui n'est pas celle d'une page fixe n'existe pas.
     *
     * @throws PageNotFound
     */
    public static function key(string $key): PageKey
    {
        return PageKey::tryFrom($key) ?? throw new PageNotFound(\sprintf('Page introuvable : %s.', $key));
    }

    /**
     * Toute écriture porte la version que le client a vue : Jean valide
     * exactement la révision qu'il a lue, même si l'agent l'a changée entre-temps.
     *
     * @throws PageNotFound
     * @throws StaleVersion
     */
    public function load(string $key, int $version): Page
    {
        $page = $this->pages->get(self::key($key));
        if ($version !== $page->version()) {
            throw StaleVersion::create();
        }

        return $page;
    }

    /**
     * Enregistre et publie les événements, seulement si la page en a
     * enregistré : une modification sans effet n'écrit rien.
     *
     * @throws StaleVersion
     */
    public function commit(Page $page): void
    {
        $events = $page->pullEvents();
        if ([] === $events) {
            return;
        }

        $this->pages->save($page);
        $this->events->publish(...$events);
    }
}
