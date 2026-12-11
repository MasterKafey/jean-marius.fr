<?php

declare(strict_types=1);

namespace App\Pages\Application;

use App\Shared\Domain\Actor;

final readonly class EditPage
{
    /**
     * @param string               $key        clé de la page, telle que reçue dans l'URL
     * @param array<string, mixed> $changes    champs de contenu modifiés, déjà bien typés (voir PageContent::withChanges)
     * @param bool                 $asRevision Jean propose sa modification comme révision
     */
    public function __construct(
        public string $key,
        public int $version,
        public array $changes,
        public bool $asRevision,
        public Actor $actor,
    ) {}
}
