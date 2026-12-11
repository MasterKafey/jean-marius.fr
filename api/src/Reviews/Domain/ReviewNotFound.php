<?php

declare(strict_types=1);

namespace App\Reviews\Domain;

use App\Shared\Domain\NotFound;

final class ReviewNotFound extends NotFound
{
    public static function withId(string $id): self
    {
        return new self(\sprintf('Avis introuvable : %s.', $id));
    }
}
