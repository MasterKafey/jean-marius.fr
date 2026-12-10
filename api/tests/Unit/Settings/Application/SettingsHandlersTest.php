<?php

declare(strict_types=1);

namespace App\Tests\Unit\Settings\Application;

use App\Settings\Application\ChangeSettings;
use App\Settings\Application\ChangeSettingsHandler;
use App\Settings\Application\GetSettings;
use App\Settings\Domain\SiteSettings;
use App\Settings\Domain\SiteSettingsChanged;
use App\Settings\Domain\SiteSettingsRepository;
use App\Shared\Application\EventPublisher;
use App\Shared\Domain\Actor;
use App\Shared\Domain\ActorRole;
use App\Shared\Domain\DomainEvent;
use App\Shared\Domain\Forbidden;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Clock\MockClock;

final class SettingsHandlersTest extends TestCase
{
    private MockClock $clock;
    private ?SiteSettings $stored = null;
    private int $saves = 0;
    /** @var list<DomainEvent> */
    private array $published = [];

    protected function setUp(): void
    {
        $this->clock = new MockClock('2026-12-10 12:00:00', 'UTC');
    }

    public function testGetReturnsFalseWhenNoRowExists(): void
    {
        self::assertFalse(($this->get())()->agentCanPublish);
    }

    public function testFirstChangeCreatesTheRowAndPublishesEvent(): void
    {
        $owner = new Actor('owner-1', ActorRole::Owner);

        $view = $this->change()(new ChangeSettings(true, $owner));

        self::assertTrue($view->agentCanPublish);
        self::assertInstanceOf(SiteSettings::class, $this->stored);
        self::assertTrue($this->stored->agentCanPublish());
        self::assertSame(1, $this->saves);
        self::assertCount(1, $this->published);
        self::assertInstanceOf(SiteSettingsChanged::class, $this->published[0]);
        self::assertSame($owner, $this->published[0]->actor());
        self::assertTrue(($this->get())()->agentCanPublish);
    }

    public function testUnchangedValuePublishesNothing(): void
    {
        $view = $this->change()(new ChangeSettings(false, new Actor('owner-1', ActorRole::Owner)));

        self::assertFalse($view->agentCanPublish);
        self::assertSame([], $this->published);
    }

    public function testAgentChangeIsForbiddenAndNothingIsSavedOrPublished(): void
    {
        try {
            $this->change()(new ChangeSettings(true, new Actor('agent-1', ActorRole::Agent)));
            self::fail('Forbidden attendue.');
        } catch (Forbidden) {
            self::assertSame(0, $this->saves);
            self::assertSame([], $this->published);
        }
    }

    private function get(): GetSettings
    {
        return new GetSettings($this->repository());
    }

    private function change(): ChangeSettingsHandler
    {
        $events = new class ($this->published) implements EventPublisher {
            /** @param list<DomainEvent> $published */
            public function __construct(private array &$published) {}

            #[\Override]
            public function publish(DomainEvent ...$events): void
            {
                foreach ($events as $event) {
                    $this->published[] = $event;
                }
            }
        };

        return new ChangeSettingsHandler($this->repository(), $events, $this->clock);
    }

    private function repository(): SiteSettingsRepository
    {
        return new class ($this->stored, $this->saves) implements SiteSettingsRepository {
            public function __construct(private ?SiteSettings &$stored, private int &$saves) {}

            #[\Override]
            public function find(): ?SiteSettings
            {
                return $this->stored;
            }

            #[\Override]
            public function save(SiteSettings $settings): void
            {
                $this->stored = $settings;
                ++$this->saves;
            }
        };
    }
}
