<?php

declare(strict_types=1);

namespace App\Media\Application;

/** Image réencodée, sans métadonnées : ce qui sera servi, et ce dont on calcule l'empreinte. */
final readonly class SanitizedImage
{
    public function __construct(
        public string $bytes,
        public int $width,
        public int $height,
    ) {}
}
