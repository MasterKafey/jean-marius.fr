<?php

declare(strict_types=1);

namespace App\Blog\Domain;

use App\Shared\Domain\NotFound;

final class CategoryNotFound extends NotFound
{
    public static function withId(string $id): self
    {
        return new self(\sprintf('Catégorie introuvable : %s.', $id));
    }
}
