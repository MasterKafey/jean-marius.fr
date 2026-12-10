<?php

declare(strict_types=1);

namespace App\Settings\Application;

use App\Settings\Domain\SiteSettings;
use App\Settings\Domain\SiteSettingsRepository;
use App\Shared\Application\EventPublisher;
use App\Shared\Domain\Forbidden;
use Psr\Clock\ClockInterface;

final readonly class ChangeSettingsHandler
{
    public function __construct(
        private SiteSettingsRepository $repository,
        private EventPublisher $events,
        private ClockInterface $clock,
    ) {}

    /**
     * @throws Forbidden
     */
    public function __invoke(ChangeSettings $command): SettingsView
    {
        $now = $this->clock->now();
        $settings = $this->repository->find() ?? SiteSettings::initial($now);

        $settings->change($command->agentCanPublish, $command->actor, $now);
        $this->repository->save($settings);
        $this->events->publish(...$settings->pullEvents());

        return new SettingsView($settings->agentCanPublish());
    }
}
