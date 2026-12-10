<?php

declare(strict_types=1);

namespace App\Availability\Domain;

use App\Shared\Domain\Actor;
use App\Shared\Domain\DomainEvent;

final readonly class AvailabilityChanged implements DomainEvent
{
    public function __construct(
        public Actor $actor,
        public AvailabilityStatus $status,
        public ?\DateTimeImmutable $availableFrom,
        public ?string $message,
        private \DateTimeImmutable $occurredAt,
    ) {}

    public function occurredAt(): \DateTimeImmutable
    {
        return $this->occurredAt;
    }
}
