<?php

declare(strict_types=1);

namespace App\Blog\Domain;

final class CategoryNotFound extends \DomainException
{
    public static function withId(string $id): self
    {
        return new self(\sprintf('Catégorie introuvable : %s.', $id));
    }
}
