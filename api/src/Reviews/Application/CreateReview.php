<?php

declare(strict_types=1);

namespace App\Reviews\Application;

use App\Shared\Domain\Actor;

final readonly class CreateReview
{
    /**
     * @param array<string, mixed> $fields contenu de l'avis (voir ReviewContent::fromArray)
     */
    public function __construct(
        public array $fields,
        public Actor $actor,
    ) {}
}
