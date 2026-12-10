<?php

declare(strict_types=1);

namespace App\AuditLog\Domain;

interface AuditLogRepository
{
    public function save(AuditEntry $entry): void;
}
