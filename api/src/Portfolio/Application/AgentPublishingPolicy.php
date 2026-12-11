<?php

declare(strict_types=1);

namespace App\Portfolio\Application;

/**
 * Port : l'agent a-t-il le droit de publier directement une étude de cas pas
 * encore en ligne ? Le même réglage que pour les articles ; implémenté par le
 * module Settings.
 */
interface AgentPublishingPolicy
{
    public function agentCanPublish(): bool;
}
