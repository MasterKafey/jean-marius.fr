<?php

declare(strict_types=1);

namespace App\Settings\Application;

use App\Settings\Domain\SiteSettingsRepository;

final readonly class GetSettings
{
    public function __construct(private SiteSettingsRepository $repository) {}

    public function __invoke(): SettingsView
    {
        return new SettingsView($this->repository->find()?->agentCanPublish() ?? false);
    }
}
