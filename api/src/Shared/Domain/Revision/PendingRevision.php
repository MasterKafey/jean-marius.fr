<?php

declare(strict_types=1);

namespace App\Shared\Domain\Revision;

use App\Shared\Domain\ActorRole;

/**
 * L'unique modification en attente d'un contenu publié : contenu complet
 * proposé, auteur et date. Seul Jean la valide ou la rejette.
 *
 * @template C of RevisableContent
 */
final readonly class PendingRevision
{
    /**
     * @param C $content
     */
    public function __construct(
        public RevisableContent $content,
        public string $authorId,
        public ActorRole $authorRole,
        public \DateTimeImmutable $createdAt,
    ) {}
}
