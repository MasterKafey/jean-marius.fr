<?php

declare(strict_types=1);

namespace App\Media\Domain;

use App\Shared\Domain\NotFound;

final class MediaNotFound extends NotFound
{
    public static function withId(string $id): self
    {
        return new self(\sprintf('Média introuvable : %s.', $id));
    }
}
