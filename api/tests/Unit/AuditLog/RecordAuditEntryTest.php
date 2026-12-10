<?php

declare(strict_types=1);

namespace App\Tests\Unit\AuditLog;

use App\AuditLog\Application\RecordAuditEntry;
use App\AuditLog\Domain\AuditEntry;
use App\AuditLog\Domain\AuditLogRepository;
use App\Shared\Domain\Actor;
use App\Shared\Domain\ActorRole;
use App\Shared\Domain\AuditableEvent;
use PHPUnit\Framework\TestCase;

final class RecordAuditEntryTest extends TestCase
{
    public function testRecordsAnyAuditableEvent(): void
    {
        $saved = [];
        $at = new \DateTimeImmutable('2026-12-10 12:00:00');
        $event = new readonly class ($at) implements AuditableEvent {
            public function __construct(private \DateTimeImmutable $at) {}

            public function occurredAt(): \DateTimeImmutable
            {
                return $this->at;
            }

            public function actor(): Actor
            {
                return new Actor('0194f5a0-0000-7000-8000-000000000001', ActorRole::Agent);
            }

            public function auditAction(): string
            {
                return 'thing.happened';
            }

            public function auditSubjectType(): string
            {
                return 'thing';
            }

            public function auditSubjectId(): string
            {
                return 'abc';
            }

            public function auditPayload(): array
            {
                return ['k' => 'v', 'n' => null];
            }
        };

        new RecordAuditEntry($this->repository($saved))($event);

        self::assertCount(1, $saved);
        $entry = $saved[0];
        self::assertMatchesRegularExpression('/^[0-9a-f]{8}-[0-9a-f]{4}-7[0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}$/', $entry->id());
        self::assertSame($at, $entry->occurredAt());
        self::assertSame('0194f5a0-0000-7000-8000-000000000001', $entry->actorAccountId());
        self::assertSame(ActorRole::Agent, $entry->actorRole());
        self::assertSame('thing.happened', $entry->action());
        self::assertSame('thing', $entry->subjectType());
        self::assertSame('abc', $entry->subjectId());
        self::assertSame(['k' => 'v', 'n' => null], $entry->payload());
    }

    /**
     * @param list<AuditEntry> $saved
     */
    private function repository(array &$saved): AuditLogRepository
    {
        return new class ($saved) implements AuditLogRepository {
            /** @param list<AuditEntry> $saved */
            public function __construct(private array &$saved) {}

            public function save(AuditEntry $entry): void
            {
                $this->saved[] = $entry;
            }
        };
    }
}
