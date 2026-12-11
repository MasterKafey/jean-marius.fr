<?php

declare(strict_types=1);

namespace App\Reviews\Application;

use App\Shared\Domain\Actor;

final readonly class EditReview
{
    /**
     * @param array<string, mixed> $changes champs de contenu modifiés (voir ReviewContent::withChanges)
     */
    public function __construct(
        public string $reviewId,
        public int $version,
        public array $changes,
        public Actor $actor,
    ) {}
}
