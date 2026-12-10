<?php

declare(strict_types=1);

namespace App\Shared\Domain;

final readonly class Actor
{
    public function __construct(
        public string $accountId,
        public ActorRole $role,
    ) {}
}
