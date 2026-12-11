<?php

declare(strict_types=1);

namespace App\Pages\Application;

use App\Shared\Domain\Actor;

final readonly class ApprovePageRevision
{
    public function __construct(
        public string $key,
        public int $version,
        public Actor $actor,
    ) {}
}
