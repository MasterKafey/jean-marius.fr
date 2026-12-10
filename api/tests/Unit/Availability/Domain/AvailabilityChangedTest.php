<?php

declare(strict_types=1);

namespace App\Tests\Unit\Availability\Domain;

use App\Availability\Domain\AvailabilityChanged;
use App\Availability\Domain\AvailabilityStatus;
use App\Shared\Domain\Actor;
use App\Shared\Domain\ActorRole;
use PHPUnit\Framework\TestCase;

final class AvailabilityChangedTest extends TestCase
{
    public function testDescribesItselfForTheAuditLog(): void
    {
        $actor = new Actor('0194f5a0-0000-7000-8000-000000000001', ActorRole::Agent);
        $event = new AvailabilityChanged(
            $actor,
            AvailabilityStatus::AvailableFrom,
            new \DateTimeImmutable('2027-01-05'),
            'Rentrée',
            new \DateTimeImmutable('2026-12-10 12:00:00'),
        );

        self::assertSame($actor, $event->actor());
        self::assertSame('availability.changed', $event->auditAction());
        self::assertSame('availability', $event->auditSubjectType());
        self::assertSame('site', $event->auditSubjectId());
        self::assertSame(['status' => 'available_from', 'availableFrom' => '2027-01-05', 'message' => 'Rentrée'], $event->auditPayload());
    }

    public function testNullDateAndMessageStayNullInThePayload(): void
    {
        $event = new AvailabilityChanged(
            new Actor('a', ActorRole::Owner),
            AvailabilityStatus::OnMission,
            null,
            null,
            new \DateTimeImmutable('2026-12-10'),
        );

        self::assertSame(['status' => 'on_mission', 'availableFrom' => null, 'message' => null], $event->auditPayload());
    }
}
