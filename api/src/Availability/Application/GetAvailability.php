<?php

declare(strict_types=1);

namespace App\Availability\Application;

use App\Availability\Domain\AvailabilityRepository;
use Psr\Clock\ClockInterface;

final readonly class GetAvailability
{
    public function __construct(
        private AvailabilityRepository $repository,
        private ClockInterface $clock,
    ) {}

    public function __invoke(): AvailabilityView
    {
        return AvailabilityView::from($this->repository->get(), $this->clock->now());
    }
}
