<?php

declare(strict_types=1);

namespace App\Settings\Infrastructure;

use App\Blog\Application\AgentPublishingPolicy;
use App\Portfolio\Application\AgentPublishingPolicy as CaseStudyPublishingPolicy;
use App\Settings\Domain\SiteSettingsRepository;

/**
 * Un seul réglage agentCanPublish pour les articles et les études de cas.
 */
final readonly class SettingsAgentPublishingPolicy implements AgentPublishingPolicy, CaseStudyPublishingPolicy
{
    public function __construct(private SiteSettingsRepository $repository) {}

    #[\Override]
    public function agentCanPublish(): bool
    {
        return $this->repository->find()?->agentCanPublish() ?? false;
    }
}
