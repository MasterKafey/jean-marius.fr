<?php

declare(strict_types=1);

namespace App\Media\Domain;

final class MediaNotFound extends \DomainException
{
    public static function withId(string $id): self
    {
        return new self(\sprintf('Média introuvable : %s.', $id));
    }
}
