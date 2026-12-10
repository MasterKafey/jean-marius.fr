<?php

declare(strict_types=1);

namespace App\Blog\Domain;

final class ArticleNotFound extends \DomainException
{
    public static function withId(string $id): self
    {
        return new self(\sprintf('Article introuvable : %s.', $id));
    }
}
