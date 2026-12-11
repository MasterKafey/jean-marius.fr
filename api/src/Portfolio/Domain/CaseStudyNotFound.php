<?php

declare(strict_types=1);

namespace App\Portfolio\Domain;

use App\Shared\Domain\NotFound;

final class CaseStudyNotFound extends NotFound
{
    public static function withId(string $id): self
    {
        return new self(\sprintf('Étude de cas introuvable : %s.', $id));
    }
}
