<?php

declare(strict_types=1);

namespace App\Media\Application;

use App\Shared\Domain\Actor;

final readonly class UploadMedia
{
    /**
     * @param string $path chemin du fichier envoyé (temporaire de la requête)
     */
    public function __construct(
        public string $path,
        public Actor $actor,
    ) {}
}
