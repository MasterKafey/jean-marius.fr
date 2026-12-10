<?php

declare(strict_types=1);

namespace App\Blog\Application;

use App\Shared\Domain\Actor;

final readonly class SubmitArticleForReview
{
    public function __construct(
        public string $articleId,
        public int $version,
        public Actor $actor,
    ) {}
}
