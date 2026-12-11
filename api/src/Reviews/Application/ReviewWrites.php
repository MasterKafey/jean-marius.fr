<?php

declare(strict_types=1);

namespace App\Reviews\Application;

use App\Reviews\Domain\Review;
use App\Reviews\Domain\ReviewRepository;
use App\Shared\Application\EventPublisher;
use App\Shared\Domain\Revision\StaleVersion;
use Psr\Clock\ClockInterface;

/**
 * Enregistrement commun aux écritures d'avis. Le contrôleur enveloppe
 * l'appel du handler dans une transaction : avis et lignes d'audit
 * (écouteur synchrone) sont écrits ensemble ou pas du tout.
 */
final readonly class ReviewWrites
{
    public function __construct(
        public ReviewRepository $reviews,
        private EventPublisher $events,
        private ClockInterface $clock,
    ) {}

    public function now(): \DateTimeImmutable
    {
        return $this->clock->now();
    }

    /**
     * Enregistre et publie les événements, seulement si l'agrégat en a
     * enregistré : une écriture sans effet ne change ni la version ni le journal.
     *
     * @throws StaleVersion
     */
    public function commit(Review $review): ReviewView
    {
        $events = $review->pullEvents();
        if ([] !== $events) {
            $this->reviews->save($review);
            $this->events->publish(...$events);
        }

        return ReviewView::from($review);
    }

    public function delete(Review $review): void
    {
        $events = $review->pullEvents();
        $this->reviews->remove($review);
        $this->events->publish(...$events);
    }
}
