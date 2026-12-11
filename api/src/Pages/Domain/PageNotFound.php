<?php

declare(strict_types=1);

namespace App\Pages\Domain;

use App\Shared\Domain\NotFound;

final class PageNotFound extends NotFound
{
    public static function withKey(PageKey $key): self
    {
        return new self(\sprintf('Page introuvable : %s.', $key->value));
    }
}
