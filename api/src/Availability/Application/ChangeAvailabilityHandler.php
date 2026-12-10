<?php

declare(strict_types=1);

namespace App\Availability\Application;

use App\Availability\Domain\AvailabilityRepository;
use App\Availability\Domain\InvalidAvailability;
use App\Shared\Application\EventPublisher;
use Psr\Clock\ClockInterface;

final readonly class ChangeAvailabilityHandler
{
    public function __construct(
        private AvailabilityRepository $repository,
        private EventPublisher $events,
        private ClockInterface $clock,
    ) {}

    /**
     * @throws InvalidAvailability
     */
    public function __invoke(ChangeAvailability $command): AvailabilityView
    {
        $now = $this->clock->now();
        $availability = $this->repository->get();

        $availability->change(
            $command->status,
            null === $command->availableFrom ? null : new \DateTimeImmutable($command->availableFrom, new \DateTimeZone('Europe/Paris')),
            $command->message,
            $command->actor,
            $now,
        );
        $this->repository->save($availability);
        $this->events->publish(...$availability->pullEvents());

        return AvailabilityView::from($availability, $now);
    }
}
