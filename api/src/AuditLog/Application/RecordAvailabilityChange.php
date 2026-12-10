<?php

declare(strict_types=1);

namespace App\AuditLog\Application;

use App\AuditLog\Domain\AuditEntry;
use App\AuditLog\Domain\AuditLogRepository;
use App\Availability\Domain\AvailabilityChanged;

/**
 * Écouteur de AvailabilityChanged. Branché sur le bus d'événements par une
 * étiquette dans config/services.yaml, pour que cette classe n'importe rien
 * de Symfony.
 */
final readonly class RecordAvailabilityChange
{
    public function __construct(private AuditLogRepository $auditLog) {}

    public function __invoke(AvailabilityChanged $event): void
    {
        $this->auditLog->save(AuditEntry::record(
            $event->occurredAt(),
            $event->actor->accountId,
            $event->actor->role,
            'availability.changed',
            'availability',
            'site',
            [
                'status' => $event->status->value,
                'availableFrom' => $event->availableFrom?->format('Y-m-d'),
                'message' => $event->message,
            ],
        ));
    }
}
