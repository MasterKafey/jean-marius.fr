<?php

declare(strict_types=1);

namespace App\Blog\Application;

/**
 * Port : l'agent a-t-il le droit de publier directement un article pas encore en ligne ?
 * Implémenté par le module Settings.
 */
interface AgentPublishingPolicy
{
    public function agentCanPublish(): bool;
}
