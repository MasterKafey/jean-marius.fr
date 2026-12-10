<?php

declare(strict_types=1);

namespace App\Blog\Domain;

use App\Shared\Domain\NotFound;

final class ArticleNotFound extends NotFound
{
    public static function withId(string $id): self
    {
        return new self(\sprintf('Article introuvable : %s.', $id));
    }
}
