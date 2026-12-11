<?php

declare(strict_types=1);

namespace App\Blog\Application;

use App\Blog\Domain\Article;
use App\Blog\Domain\ArticleNotFound;
use App\Blog\Domain\ArticleRepository;
use App\Shared\Domain\Revision\StaleVersion;
use App\Shared\Application\EventPublisher;
use Psr\Clock\ClockInterface;

/**
 * Chargement et enregistrement communs aux écritures d'article. Le
 * contrôleur enveloppe l'appel du handler dans une transaction : article et
 * lignes d'audit (écouteur synchrone) sont écrits ensemble ou pas du tout.
 */
final readonly class ArticleWrites
{
    public function __construct(
        private ArticleRepository $articles,
        private EventPublisher $events,
        private ClockInterface $clock,
    ) {}

    public function now(): \DateTimeImmutable
    {
        return $this->clock->now();
    }

    /**
     * Toute écriture porte la version que le client a vue : Jean publie,
     * valide ou supprime exactement l'état qu'il a lu, même si l'agent a
     * modifié l'article entre-temps.
     *
     * @throws ArticleNotFound
     * @throws StaleVersion
     */
    public function load(string $id, int $version): Article
    {
        $article = $this->articles->get($id);
        if ($version !== $article->version()) {
            throw StaleVersion::create();
        }

        return $article;
    }

    /**
     * Enregistre et publie les événements, seulement si l'agrégat en a
     * enregistré : une modification sans effet n'écrit rien.
     *
     * @throws StaleVersion
     */
    public function commit(Article $article): void
    {
        $events = $article->pullEvents();
        if ([] === $events) {
            return;
        }

        $this->articles->save($article);
        $this->events->publish(...$events);
    }

    /**
     * @throws StaleVersion l'article a changé depuis son chargement
     */
    public function delete(Article $article): void
    {
        $events = $article->pullEvents();
        $this->articles->remove($article);
        $this->events->publish(...$events);
    }
}
