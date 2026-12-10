<?php

declare(strict_types=1);

namespace App\AuditLog\Infrastructure\Doctrine;

use App\AuditLog\Domain\AuditEntry;
use App\AuditLog\Domain\AuditLogRepository;
use Doctrine\ORM\EntityManagerInterface;

final readonly class DoctrineAuditLogRepository implements AuditLogRepository
{
    public function __construct(private EntityManagerInterface $entityManager) {}

    #[\Override]
    public function save(AuditEntry $entry): void
    {
        $this->entityManager->persist($entry);
        $this->entityManager->flush();
    }
}
