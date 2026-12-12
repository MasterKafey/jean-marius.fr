<?php

declare(strict_types=1);

namespace App\Contact\Application;

use App\Shared\Domain\Actor;

final readonly class DeleteContactMessage
{
    public function __construct(
        public string $messageId,
        public Actor $actor,
    ) {}
}
