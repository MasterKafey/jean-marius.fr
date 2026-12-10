<?php

declare(strict_types=1);

namespace App\Tests\Unit\Settings\Domain;

use App\Settings\Domain\SiteSettings;
use App\Settings\Domain\SiteSettingsChanged;
use App\Shared\Domain\Actor;
use App\Shared\Domain\ActorRole;
use App\Shared\Domain\Forbidden;
use PHPUnit\Framework\TestCase;

final class SiteSettingsTest extends TestCase
{
    private \DateTimeImmutable $now;
    private Actor $owner;
    private Actor $agent;

    protected function setUp(): void
    {
        $this->now = new \DateTimeImmutable('2026-12-10 15:00:00', new \DateTimeZone('Europe/Paris'));
        $this->owner = new Actor('owner-1', ActorRole::Owner);
        $this->agent = new Actor('agent-1', ActorRole::Agent);
    }

    public function testDefaultsToAgentCannotPublish(): void
    {
        $settings = SiteSettings::initial($this->now);

        self::assertFalse($settings->agentCanPublish());
        self::assertSame($this->now, $settings->updatedAt());
        self::assertSame([], $settings->pullEvents());
    }

    public function testOwnerCanEnableAgentPublishing(): void
    {
        $settings = SiteSettings::initial($this->now);
        $later = $this->now->modify('+1 hour');

        $settings->change(true, $this->owner, $later);

        self::assertTrue($settings->agentCanPublish());
        self::assertSame($later, $settings->updatedAt());
        $events = $settings->pullEvents();
        self::assertCount(1, $events);
        $event = $events[0];
        self::assertInstanceOf(SiteSettingsChanged::class, $event);
        self::assertSame($this->owner, $event->actor());
        self::assertSame($later, $event->occurredAt());
        self::assertSame('settings.changed', $event->auditAction());
        self::assertSame('settings', $event->auditSubjectType());
        self::assertSame('site', $event->auditSubjectId());
        self::assertSame(['agentCanPublish' => true], $event->auditPayload());
    }

    public function testAgentCannotChangeSettings(): void
    {
        $settings = SiteSettings::initial($this->now);

        try {
            $settings->change(true, $this->agent, $this->now);
            self::fail('Forbidden attendue.');
        } catch (Forbidden) {
            self::assertFalse($settings->agentCanPublish());
            self::assertSame([], $settings->pullEvents());
        }
    }

    public function testAgentIsForbiddenEvenWhenValueIsUnchanged(): void
    {
        $this->expectException(Forbidden::class);

        SiteSettings::initial($this->now)->change(false, $this->agent, $this->now);
    }

    public function testUnchangedValueRecordsNoEventAndKeepsDate(): void
    {
        $settings = SiteSettings::initial($this->now);

        $settings->change(false, $this->owner, $this->now->modify('+1 hour'));

        self::assertSame($this->now, $settings->updatedAt());
        self::assertSame([], $settings->pullEvents());
    }

    public function testOwnerCanDisableAgainWithAuditedEvent(): void
    {
        $settings = SiteSettings::initial($this->now);
        $settings->change(true, $this->owner, $this->now);
        $settings->pullEvents();

        $settings->change(false, $this->owner, $this->now);

        $events = $settings->pullEvents();
        self::assertCount(1, $events);
        self::assertInstanceOf(SiteSettingsChanged::class, $events[0]);
        self::assertSame(['agentCanPublish' => false], $events[0]->auditPayload());
    }
}
