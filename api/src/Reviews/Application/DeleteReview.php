<?php

declare(strict_types=1);

namespace App\Reviews\Application;

use App\Shared\Domain\Actor;

final readonly class DeleteReview
{
    public function __construct(
        public string $reviewId,
        public Actor $actor,
    ) {}
}
