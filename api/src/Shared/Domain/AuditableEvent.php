<?php

declare(strict_types=1);

namespace App\Shared\Domain;

/**
 * Événement de domaine qui laisse une trace dans le journal d'audit. Le
 * journal les enregistre tous de la même façon, sans connaître les modules.
 */
interface AuditableEvent extends DomainEvent
{
    public function actor(): Actor;

    /** Code stable de l'action, par exemple "availability.changed". */
    public function auditAction(): string;

    public function auditSubjectType(): string;

    public function auditSubjectId(): string;

    /**
     * @return array<string, mixed>
     */
    public function auditPayload(): array;
}
