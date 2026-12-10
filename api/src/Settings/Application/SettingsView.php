<?php

declare(strict_types=1);

namespace App\Settings\Application;

final readonly class SettingsView
{
    public function __construct(public bool $agentCanPublish) {}
}
