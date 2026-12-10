<?php

declare(strict_types=1);

namespace App\Settings\Application;

use App\Shared\Domain\Actor;

final readonly class ChangeSettings
{
    public function __construct(
        public bool $agentCanPublish,
        public Actor $actor,
    ) {}
}
