<?php

declare(strict_types=1);

namespace App\AuditLog\Application;

use App\AuditLog\Domain\AuditEntry;
use App\AuditLog\Domain\AuditLogRepository;
use App\Shared\Domain\AuditableEvent;

/**
 * Écouteur de tout AuditableEvent. Branché sur le bus d'événements par une
 * étiquette dans config/services.yaml, pour que cette classe n'importe rien
 * de Symfony.
 */
final readonly class RecordAuditEntry
{
    public function __construct(private AuditLogRepository $auditLog) {}

    public function __invoke(AuditableEvent $event): void
    {
        $actor = $event->actor();

        $this->auditLog->save(AuditEntry::record(
            $event->occurredAt(),
            $actor->accountId,
            $actor->role,
            $event->auditAction(),
            $event->auditSubjectType(),
            $event->auditSubjectId(),
            $event->auditPayload(),
        ));
    }
}
