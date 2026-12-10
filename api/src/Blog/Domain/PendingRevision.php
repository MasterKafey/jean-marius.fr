<?php

declare(strict_types=1);

namespace App\Blog\Domain;

use App\Shared\Domain\ActorRole;

/**
 * L'unique modification en attente d'un article publié : contenu complet
 * proposé, auteur et date. Seul Jean la valide ou la rejette.
 */
final readonly class PendingRevision
{
    public function __construct(
        public ArticleContent $content,
        public string $authorId,
        public ActorRole $authorRole,
        public \DateTimeImmutable $createdAt,
    ) {}
}
