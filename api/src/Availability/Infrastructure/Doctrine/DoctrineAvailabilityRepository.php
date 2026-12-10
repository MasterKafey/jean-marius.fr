<?php

declare(strict_types=1);

namespace App\Availability\Infrastructure\Doctrine;

use App\Availability\Domain\Availability;
use App\Availability\Domain\AvailabilityRepository;
use Doctrine\ORM\EntityManagerInterface;

final readonly class DoctrineAvailabilityRepository implements AvailabilityRepository
{
    public function __construct(private EntityManagerInterface $entityManager) {}

    #[\Override]
    public function get(): Availability
    {
        $availability = $this->entityManager->find(Availability::class, Availability::ID);
        if (!$availability instanceof Availability) {
            throw new \LogicException('La ligne de disponibilite "site" est absente : les migrations n\'ont pas ete executees.');
        }

        return $availability;
    }

    #[\Override]
    public function save(Availability $availability): void
    {
        $this->entityManager->persist($availability);
        $this->entityManager->flush();
    }
}
