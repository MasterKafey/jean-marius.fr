<?php

declare(strict_types=1);

namespace App\Contact\Domain;

use App\Shared\Domain\NotFound;

final class ContactMessageNotFound extends NotFound
{
    public static function withId(string $id): self
    {
        return new self(\sprintf('Message introuvable : %s.', $id));
    }
}
