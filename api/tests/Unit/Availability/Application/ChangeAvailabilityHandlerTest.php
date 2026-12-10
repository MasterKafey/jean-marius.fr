<?php

declare(strict_types=1);

namespace App\Tests\Unit\Availability\Application;

use App\Availability\Application\ChangeAvailability;
use App\Availability\Application\ChangeAvailabilityHandler;
use App\Availability\Domain\Availability;
use App\Availability\Domain\AvailabilityChanged;
use App\Availability\Domain\AvailabilityRepository;
use App\Availability\Domain\AvailabilityStatus;
use App\Availability\Domain\InvalidAvailability;
use App\Shared\Application\EventPublisher;
use App\Shared\Domain\Actor;
use App\Shared\Domain\ActorRole;
use App\Shared\Domain\DomainEvent;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Clock\MockClock;

final class ChangeAvailabilityHandlerTest extends TestCase
{
    private MockClock $clock;
    private Availability $availability;
    private int $saves = 0;
    /** @var list<DomainEvent> */
    private array $published = [];

    protected function setUp(): void
    {
        $this->clock = new MockClock('2026-12-10 12:00:00', 'UTC');
        $this->availability = Availability::initial($this->clock->now());
    }

    public function testChangeSavesAndPublishesEventWithActor(): void
    {
        $actor = new Actor('account-1', ActorRole::Agent);

        $view = $this->handler()(new ChangeAvailability(AvailabilityStatus::AvailableFrom, '2027-01-05', ' Rentrée ', $actor));

        self::assertSame(1, $this->saves);
        self::assertSame(AvailabilityStatus::AvailableFrom, $this->availability->status());
        self::assertSame('available_from', $view->status);
        self::assertSame('2027-01-05', $view->availableFrom);
        self::assertSame('Rentrée', $view->message);
        self::assertCount(1, $this->published);
        $event = $this->published[0];
        self::assertInstanceOf(AvailabilityChanged::class, $event);
        self::assertSame($actor, $event->actor);
        self::assertEquals($this->clock->now(), $event->occurredAt());
        self::assertSame([], $this->availability->pullEvents());
    }

    public function testChangeWithoutDateStoresNullDate(): void
    {
        $view = $this->handler()(new ChangeAvailability(AvailabilityStatus::OnMission, null, null, new Actor('a', ActorRole::Owner)));

        self::assertNull($view->availableFrom);
        self::assertSame('on_mission', $view->effectiveStatus);
    }

    public function testInvalidChangeSavesAndPublishesNothing(): void
    {
        try {
            $this->handler()(new ChangeAvailability(AvailabilityStatus::AvailableFrom, '2026-12-10', null, new Actor('a', ActorRole::Owner)));
            self::fail('InvalidAvailability attendue.');
        } catch (InvalidAvailability $e) {
            self::assertSame('availableFrom', $e->field());
        }

        self::assertSame(0, $this->saves);
        self::assertSame([], $this->published);
    }

    private function handler(): ChangeAvailabilityHandler
    {
        $repository = new class ($this->availability, $this->saves) implements AvailabilityRepository {
            public function __construct(private readonly Availability $availability, private int &$saves) {}

            public function get(): Availability
            {
                return $this->availability;
            }

            public function save(Availability $availability): void
            {
                ++$this->saves;
            }
        };
        $publisher = new class ($this->published) implements EventPublisher {
            /** @param list<DomainEvent> $published */
            public function __construct(private array &$published) {}

            public function publish(DomainEvent ...$events): void
            {
                array_push($this->published, ...$events);
            }
        };

        return new ChangeAvailabilityHandler($repository, $publisher, $this->clock);
    }
}
