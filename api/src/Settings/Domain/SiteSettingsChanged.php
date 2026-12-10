<?php

declare(strict_types=1);

namespace App\Settings\Domain;

use App\Shared\Domain\Actor;
use App\Shared\Domain\AuditableEvent;

final readonly class SiteSettingsChanged implements AuditableEvent
{
    public function __construct(
        public Actor $actor,
        public bool $agentCanPublish,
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
        return 'settings.changed';
    }

    #[\Override]
    public function auditSubjectType(): string
    {
        return 'settings';
    }

    #[\Override]
    public function auditSubjectId(): string
    {
        return SiteSettings::ID;
    }

    #[\Override]
    public function auditPayload(): array
    {
        return ['agentCanPublish' => $this->agentCanPublish];
    }
}
