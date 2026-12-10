<?php

declare(strict_types=1);

namespace App\Blog\Application;

use App\Shared\Domain\Actor;

final readonly class RenameCategory
{
    public function __construct(
        public string $categoryId,
        public string $name,
        public Actor $actor,
    ) {}
}
