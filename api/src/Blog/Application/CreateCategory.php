<?php

declare(strict_types=1);

namespace App\Blog\Application;

use App\Shared\Domain\Actor;

final readonly class CreateCategory
{
    public function __construct(
        public string $name,
        public Actor $actor,
    ) {}
}
