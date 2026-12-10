<?php

declare(strict_types=1);

namespace App\Blog\Application;

use App\Shared\Domain\Actor;

final readonly class SendArticleBackToDraft
{
    public function __construct(
        public string $articleId,
        public int $version,
        public Actor $actor,
    ) {}
}
