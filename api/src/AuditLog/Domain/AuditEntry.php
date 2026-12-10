<?php

declare(strict_types=1);

namespace App\AuditLog\Domain;

use App\Shared\Domain\ActorRole;
use App\Shared\Domain\UuidV7;

final readonly class AuditEntry
{
    private string $id;

    /**
     * @param array<string, mixed> $payload
     */
    private function __construct(
        private \DateTimeImmutable $occurredAt,
        private string $actorAccountId,
        private ActorRole $actorRole,
        private string $action,
        private string $subjectType,
        private string $subjectId,
        private array $payload,
    ) {
        $this->id = UuidV7::generate($occurredAt);
    }

    /**
     * @param array<string, mixed> $payload
     */
    public static function record(
        \DateTimeImmutable $occurredAt,
        string $actorAccountId,
        ActorRole $actorRole,
        string $action,
        string $subjectType,
        string $subjectId,
        array $payload,
    ): self {
        return new self($occurredAt, $actorAccountId, $actorRole, $action, $subjectType, $subjectId, $payload);
    }

    public function id(): string
    {
        return $this->id;
    }

    public function occurredAt(): \DateTimeImmutable
    {
        return $this->occurredAt;
    }

    public function actorAccountId(): string
    {
        return $this->actorAccountId;
    }

    public function actorRole(): ActorRole
    {
        return $this->actorRole;
    }

    public function action(): string
    {
        return $this->action;
    }

    public function subjectType(): string
    {
        return $this->subjectType;
    }

    public function subjectId(): string
    {
        return $this->subjectId;
    }

    /**
     * @return array<string, mixed>
     */
    public function payload(): array
    {
        return $this->payload;
    }
}
