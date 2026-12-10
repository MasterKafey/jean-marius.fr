<?php

declare(strict_types=1);

namespace App\Tests\Unit\AuditLog\Application;

use App\AuditLog\Application\RecordAvailabilityChange;
use App\AuditLog\Domain\AuditEntry;
use App\AuditLog\Domain\AuditLogRepository;
use App\Availability\Domain\AvailabilityChanged;
use App\Availability\Domain\AvailabilityStatus;
use App\Shared\Domain\Actor;
use App\Shared\Domain\ActorRole;
use PHPUnit\Framework\TestCase;

final class RecordAvailabilityChangeTest extends TestCase
{
    public function testRecordsAnEntryDescribingTheChange(): void
    {
        $saved = [];
        $at = new \DateTimeImmutable('2026-12-10 12:00:00');
        $event = new AvailabilityChanged(
            new Actor('0194f5a0-0000-7000-8000-000000000001', ActorRole::Agent),
            AvailabilityStatus::AvailableFrom,
            new \DateTimeImmutable('2027-01-05'),
            'Rentrée',
            $at,
        );

        new RecordAvailabilityChange($this->repository($saved))($event);

        self::assertCount(1, $saved);
        $entry = $saved[0];
        self::assertMatchesRegularExpression('/^[0-9a-f]{8}-[0-9a-f]{4}-7[0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}$/', $entry->id());
        self::assertSame($at, $entry->occurredAt());
        self::assertSame('0194f5a0-0000-7000-8000-000000000001', $entry->actorAccountId());
        self::assertSame(ActorRole::Agent, $entry->actorRole());
        self::assertSame('availability.changed', $entry->action());
        self::assertSame('availability', $entry->subjectType());
        self::assertSame('site', $entry->subjectId());
        self::assertSame(['status' => 'available_from', 'availableFrom' => '2027-01-05', 'message' => 'Rentrée'], $entry->payload());
    }

    public function testRecordsNullDateAndMessage(): void
    {
        $saved = [];

        new RecordAvailabilityChange($this->repository($saved))(new AvailabilityChanged(
            new Actor('a', ActorRole::Owner),
            AvailabilityStatus::OnMission,
            null,
            null,
            new \DateTimeImmutable('2026-12-10'),
        ));

        self::assertSame(['status' => 'on_mission', 'availableFrom' => null, 'message' => null], $saved[0]->payload());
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
