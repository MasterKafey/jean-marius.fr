<?php

declare(strict_types=1);

namespace App\Tests\Unit\Settings\Infrastructure;

use App\Settings\Domain\SiteSettings;
use App\Settings\Domain\SiteSettingsRepository;
use App\Settings\Infrastructure\SettingsAgentPublishingPolicy;
use App\Shared\Domain\Actor;
use App\Shared\Domain\ActorRole;
use PHPUnit\Framework\TestCase;

final class SettingsAgentPublishingPolicyTest extends TestCase
{
    public function testAgentCannotPublishWhenNoRowExists(): void
    {
        $policy = new SettingsAgentPublishingPolicy($this->repository(null));

        self::assertFalse($policy->agentCanPublish());
    }

    public function testAgentCanPublishReflectsStoredSetting(): void
    {
        $now = new \DateTimeImmutable('2026-12-10 10:00:00');
        $settings = SiteSettings::initial($now);
        self::assertFalse(new SettingsAgentPublishingPolicy($this->repository($settings))->agentCanPublish());

        $settings->change(true, new Actor('owner-1', ActorRole::Owner), $now);

        self::assertTrue(new SettingsAgentPublishingPolicy($this->repository($settings))->agentCanPublish());
    }

    private function repository(?SiteSettings $settings): SiteSettingsRepository
    {
        return new readonly class ($settings) implements SiteSettingsRepository {
            public function __construct(private ?SiteSettings $settings) {}

            #[\Override]
            public function find(): ?SiteSettings
            {
                return $this->settings;
            }

            #[\Override]
            public function save(SiteSettings $settings): void {}
        };
    }
}
