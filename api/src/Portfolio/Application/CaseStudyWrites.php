<?php

declare(strict_types=1);

namespace App\Portfolio\Application;

use App\Portfolio\Domain\CaseStudy;
use App\Portfolio\Domain\CaseStudyNotFound;
use App\Portfolio\Domain\CaseStudyRepository;
use App\Shared\Application\EventPublisher;
use App\Shared\Domain\Revision\StaleVersion;
use Psr\Clock\ClockInterface;

/**
 * Chargement et enregistrement communs aux écritures d'étude de cas. Le
 * contrôleur enveloppe l'appel du handler dans une transaction : étude de
 * cas et lignes d'audit (écouteur synchrone) sont écrites ensemble ou pas du tout.
 */
final readonly class CaseStudyWrites
{
    public function __construct(
        public CaseStudyRepository $caseStudies,
        private EventPublisher $events,
        private ClockInterface $clock,
    ) {}

    public function now(): \DateTimeImmutable
    {
        return $this->clock->now();
    }

    /**
     * Toute écriture porte la version que le client a vue : Jean publie,
     * valide ou supprime exactement l'état qu'il a lu.
     *
     * @throws CaseStudyNotFound
     * @throws StaleVersion
     */
    public function load(string $id, int $version): CaseStudy
    {
        $caseStudy = $this->caseStudies->get($id);
        if ($version !== $caseStudy->version()) {
            throw StaleVersion::create();
        }

        return $caseStudy;
    }

    /**
     * Enregistre et publie les événements, seulement si l'agrégat en a
     * enregistré : une modification sans effet n'écrit rien.
     *
     * @throws StaleVersion
     */
    public function commit(CaseStudy $caseStudy): void
    {
        $events = $caseStudy->pullEvents();
        if ([] === $events) {
            return;
        }

        $this->caseStudies->save($caseStudy);
        $this->events->publish(...$events);
    }

    /**
     * @throws StaleVersion l'étude de cas a changé depuis son chargement
     */
    public function delete(CaseStudy $caseStudy): void
    {
        $events = $caseStudy->pullEvents();
        $this->caseStudies->remove($caseStudy);
        $this->events->publish(...$events);
    }
}
