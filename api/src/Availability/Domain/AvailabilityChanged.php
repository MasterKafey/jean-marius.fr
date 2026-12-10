<?php

declare(strict_types=1);

namespace App\Availability\Domain;

use App\Shared\Domain\Actor;
use App\Shared\Domain\AuditableEvent;

final readonly class AvailabilityChanged implements AuditableEvent
{
    public function __construct(
        public Actor $actor,
        public AvailabilityStatus $status,
        public ?\DateTimeImmutable $availableFrom,
        public ?string $message,
        private \DateTimeImmutable $occurredAt,
    ) {}

    #[\Override]
    public function occurredAt(): \DateTimeImmutable
    {
        return $this->occurredAt;
    }

    #[\Override]
    public function actor(): Actor
    {
        return $this->actor;
    }

    #[\Override]
    public function auditAction(): string
    {
        return 'availability.changed';
    }

    #[\Override]
    public function auditSubjectType(): string
    {
        return 'availability';
    }

    #[\Override]
    public function auditSubjectId(): string
    {
        return 'site';
    }

    #[\Override]
    public function auditPayload(): array
    {
        return [
            'status' => $this->status->value,
            'availableFrom' => $this->availableFrom?->format('Y-m-d'),
            'message' => $this->message,
        ];
    }
}
