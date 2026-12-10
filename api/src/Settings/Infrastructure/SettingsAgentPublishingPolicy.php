<?php

declare(strict_types=1);

namespace App\Settings\Infrastructure;

use App\Blog\Application\AgentPublishingPolicy;
use App\Settings\Domain\SiteSettingsRepository;

final readonly class SettingsAgentPublishingPolicy implements AgentPublishingPolicy
{
    public function __construct(private SiteSettingsRepository $repository) {}

    #[\Override]
    public function agentCanPublish(): bool
    {
        return $this->repository->find()?->agentCanPublish() ?? false;
    }
}
