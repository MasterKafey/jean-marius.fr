<?php

declare(strict_types=1);

namespace App\Blog\Application;

use App\Shared\Domain\Actor;

final readonly class DeleteCategory
{
    public function __construct(
        public string $categoryId,
        public Actor $actor,
    ) {}
}
