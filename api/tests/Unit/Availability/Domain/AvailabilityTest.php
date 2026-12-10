<?php

declare(strict_types=1);

namespace App\Tests\Unit\Availability\Domain;

use App\Availability\Domain\Availability;
use App\Availability\Domain\AvailabilityChanged;
use App\Availability\Domain\AvailabilityStatus;
use App\Availability\Domain\InvalidAvailability;
use App\Shared\Domain\Actor;
use App\Shared\Domain\ActorRole;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class AvailabilityTest extends TestCase
{
    private \DateTimeZone $paris;
    private \DateTimeImmutable $now;
    private Actor $agent;

    protected function setUp(): void
    {
        $this->paris = new \DateTimeZone('Europe/Paris');
        $this->now = new \DateTimeImmutable('2026-12-10 15:00:00', $this->paris);
        $this->agent = new Actor('agent-1', ActorRole::Agent);
    }

    public function testInitialIsAvailable(): void
    {
        $availability = Availability::initial($this->now);

        self::assertSame(AvailabilityStatus::Available, $availability->status());
        self::assertNull($availability->availableFrom());
        self::assertNull($availability->message());
        self::assertSame($this->now, $availability->updatedAt());
        self::assertSame([], $availability->pullEvents());
    }

    public function testChangeToOnMissionRecordsEventWithActor(): void
    {
        $availability = Availability::initial($this->now);
        $later = $this->now->modify('+1 hour');

        $availability->change(AvailabilityStatus::OnMission, null, 'Jusqu\'à fin mars', $this->agent, $later);

        self::assertSame(AvailabilityStatus::OnMission, $availability->status());
        self::assertSame('Jusqu\'à fin mars', $availability->message());
        self::assertSame($later, $availability->updatedAt());

        $events = $availability->pullEvents();
        self::assertCount(1, $events);
        $event = $events[0];
        self::assertInstanceOf(AvailabilityChanged::class, $event);
        self::assertSame(ActorRole::Agent, $event->actor->role);
        self::assertSame('agent-1', $event->actor->accountId);
        self::assertSame(AvailabilityStatus::OnMission, $event->status);
        self::assertNull($event->availableFrom);
        self::assertSame('Jusqu\'à fin mars', $event->message);
        self::assertSame($later, $event->occurredAt());

        self::assertSame([], $availability->pullEvents());
    }

    public function testEachChangeRecordsAnEvent(): void
    {
        $availability = Availability::initial($this->now);
        $availability->change(AvailabilityStatus::OnMission, null, null, $this->agent, $this->now);
        $availability->change(AvailabilityStatus::Available, null, null, $this->agent, $this->now);

        self::assertCount(2, $availability->pullEvents());
    }

    public function testAvailableFromRequiresDate(): void
    {
        $availability = Availability::initial($this->now);

        try {
            $availability->change(AvailabilityStatus::AvailableFrom, null, null, $this->agent, $this->now);
            self::fail('InvalidAvailability expected');
        } catch (InvalidAvailability $e) {
            self::assertSame('availableFrom', $e->field());
            self::assertSame('Indiquez la date de disponibilité.', $e->getMessage());
        }

        self::assertSame(AvailabilityStatus::Available, $availability->status());
        self::assertSame([], $availability->pullEvents());
    }

    #[DataProvider('statusesWithoutDate')]
    public function testDateNotAllowedForOtherStatuses(AvailabilityStatus $status): void
    {
        $availability = Availability::initial($this->now);

        try {
            $availability->change($status, new \DateTimeImmutable('2027-01-05', $this->paris), null, $this->agent, $this->now);
            self::fail('InvalidAvailability expected');
        } catch (InvalidAvailability $e) {
            self::assertSame('availableFrom', $e->field());
            self::assertSame('La date ne s\'applique qu\'au statut « Disponible à partir du ».', $e->getMessage());
        }
    }

    /** @return iterable<string, array{AvailabilityStatus}> */
    public static function statusesWithoutDate(): iterable
    {
        yield 'on mission' => [AvailabilityStatus::OnMission];
        yield 'available' => [AvailabilityStatus::Available];
    }

    public function testDateMustBeStrictlyInFuture(): void
    {
        $availability = Availability::initial($this->now);

        try {
            $availability->change(AvailabilityStatus::AvailableFrom, new \DateTimeImmutable('2026-12-10', $this->paris), null, $this->agent, $this->now);
            self::fail('InvalidAvailability expected');
        } catch (InvalidAvailability $e) {
            self::assertSame('availableFrom', $e->field());
            self::assertSame('La date doit être postérieure à aujourd\'hui.', $e->getMessage());
        }

        $availability->change(AvailabilityStatus::AvailableFrom, new \DateTimeImmutable('2026-12-11', $this->paris), null, $this->agent, $this->now);
        self::assertSame(AvailabilityStatus::AvailableFrom, $availability->status());
    }

    public function testPastDateIsRejected(): void
    {
        $availability = Availability::initial($this->now);

        $this->expectException(InvalidAvailability::class);
        $availability->change(AvailabilityStatus::AvailableFrom, new \DateTimeImmutable('2026-12-09', $this->paris), null, $this->agent, $this->now);
    }

    public function testTodayIsComputedInParisNotUtc(): void
    {
        // 2026-12-10 23:30 UTC = 2026-12-11 00:30 Paris : le 11 n'est plus dans le futur.
        $now = new \DateTimeImmutable('2026-12-10 23:30:00', new \DateTimeZone('UTC'));
        $availability = Availability::initial($now);

        $this->expectException(InvalidAvailability::class);
        $availability->change(AvailabilityStatus::AvailableFrom, new \DateTimeImmutable('2026-12-11', $this->paris), null, $this->agent, $now);
    }

    public function testAvailableFromIsStoredAtParisMidnight(): void
    {
        $availability = Availability::initial($this->now);
        $availability->change(
            AvailabilityStatus::AvailableFrom,
            new \DateTimeImmutable('2027-01-05 17:45:12', $this->paris),
            null,
            $this->agent,
            $this->now,
        );

        $from = $availability->availableFrom();
        self::assertNotNull($from);
        self::assertSame('2027-01-05 00:00:00', $from->format('Y-m-d H:i:s'));
        self::assertSame('Europe/Paris', $from->getTimezone()->getName());

        $event = $availability->pullEvents()[0];
        self::assertInstanceOf(AvailabilityChanged::class, $event);
        self::assertEquals($from, $event->availableFrom);
    }

    public function testChangingAwayFromAvailableFromClearsDate(): void
    {
        $availability = Availability::initial($this->now);
        $availability->change(AvailabilityStatus::AvailableFrom, new \DateTimeImmutable('2027-01-05', $this->paris), null, $this->agent, $this->now);
        $availability->change(AvailabilityStatus::Available, null, null, $this->agent, $this->now);

        self::assertNull($availability->availableFrom());
    }

    public function testMessageMax140Chars(): void
    {
        $availability = Availability::initial($this->now);
        $max = str_repeat('é', 140);

        $availability->change(AvailabilityStatus::OnMission, null, $max, $this->agent, $this->now);
        self::assertSame($max, $availability->message());

        try {
            $availability->change(AvailabilityStatus::OnMission, null, str_repeat('é', 141), $this->agent, $this->now);
            self::fail('InvalidAvailability expected');
        } catch (InvalidAvailability $e) {
            self::assertSame('message', $e->field());
            self::assertSame('140 caractères maximum.', $e->getMessage());
        }
        self::assertSame($max, $availability->message());
    }

    public function testMessageLengthIsMeasuredAfterTrim(): void
    {
        $availability = Availability::initial($this->now);
        $padded = '  ' . str_repeat('a', 140) . '  ';

        $availability->change(AvailabilityStatus::OnMission, null, $padded, $this->agent, $this->now);

        self::assertSame(str_repeat('a', 140), $availability->message());
    }

    #[DataProvider('blankMessages')]
    public function testBlankMessageIsNormalizedToNull(string $blank): void
    {
        $availability = Availability::initial($this->now);
        $availability->change(AvailabilityStatus::OnMission, null, $blank, $this->agent, $this->now);

        self::assertNull($availability->message());
        $event = $availability->pullEvents()[0];
        self::assertInstanceOf(AvailabilityChanged::class, $event);
        self::assertNull($event->message);
    }

    /** @return iterable<string, array{string}> */
    public static function blankMessages(): iterable
    {
        yield 'empty' => [''];
        yield 'spaces' => ['    '];
        yield 'whitespace' => [" \t\n "];
        yield 'non-breaking space' => ["\u{00A0}\u{00A0}"];
    }

    public function testEffectiveStatusOfNonDatedStatusIsUnchanged(): void
    {
        $availability = Availability::initial($this->now);
        self::assertSame(AvailabilityStatus::Available, $availability->effectiveStatus($this->now));

        $availability->change(AvailabilityStatus::OnMission, null, null, $this->agent, $this->now);
        self::assertSame(AvailabilityStatus::OnMission, $availability->effectiveStatus($this->now->modify('+5 years')));
    }

    public function testEffectiveStatusSwitchesAtParisMidnight(): void
    {
        $availability = Availability::initial($this->now);
        $availability->change(AvailabilityStatus::AvailableFrom, new \DateTimeImmutable('2027-01-05', $this->paris), null, $this->agent, $this->now);

        self::assertSame(AvailabilityStatus::AvailableFrom, $availability->effectiveStatus($this->now));
        self::assertSame(
            AvailabilityStatus::AvailableFrom,
            $availability->effectiveStatus(new \DateTimeImmutable('2027-01-04 23:59:59', $this->paris)),
        );
        self::assertSame(
            AvailabilityStatus::Available,
            $availability->effectiveStatus(new \DateTimeImmutable('2027-01-05 00:00:00', $this->paris)),
        );
        self::assertSame(
            AvailabilityStatus::Available,
            $availability->effectiveStatus(new \DateTimeImmutable('2027-01-04 23:30:00', new \DateTimeZone('UTC'))),
        );
        self::assertSame(
            AvailabilityStatus::AvailableFrom,
            $availability->effectiveStatus(new \DateTimeImmutable('2027-01-04 22:30:00', new \DateTimeZone('UTC'))),
        );
        self::assertSame(
            AvailabilityStatus::Available,
            $availability->effectiveStatus(new \DateTimeImmutable('2027-02-01 12:00:00', $this->paris)),
        );
    }
}
