<?php

declare(strict_types=1);

namespace App\Media\Infrastructure;

use App\Media\Domain\Media;
use App\Media\Domain\MediaStorage;

/**
 * Fichiers sur le disque local (un volume en production). L'écriture passe par
 * un fichier temporaire du même dossier puis rename() : un lecteur ne voit
 * jamais un fichier à moitié écrit.
 */
final readonly class LocalMediaStorage implements MediaStorage
{
    public function __construct(private string $directory) {}

    #[\Override]
    public function store(string $file, string $sourcePath): void
    {
        if (1 !== preg_match(Media::FILE_PATTERN, $file)) {
            throw new \InvalidArgumentException(\sprintf('Nom de média invalide : %s.', $file));
        }

        $target = $this->directory . '/' . $file;
        if (is_file($target)) {
            return;
        }
        if (!is_dir($this->directory) && !@mkdir($this->directory, 0o755, true) && !is_dir($this->directory)) {
            throw new \RuntimeException(\sprintf('Dossier des médias impossible à créer : %s.', $this->directory));
        }

        $temporary = tempnam($this->directory, '.upload-');
        if (false === $temporary) {
            throw new \RuntimeException('Fichier temporaire impossible à créer.');
        }
        try {
            if (!copy($sourcePath, $temporary) || !chmod($temporary, 0o644) || !rename($temporary, $target)) {
                throw new \RuntimeException(\sprintf('Écriture impossible : %s.', $file));
            }
        } finally {
            if (is_file($temporary)) {
                unlink($temporary);
            }
        }
    }

    #[\Override]
    public function pathOf(string $file): ?string
    {
        if (1 !== preg_match(Media::FILE_PATTERN, $file)) {
            return null;
        }
        $path = $this->directory . '/' . $file;

        return is_file($path) ? $path : null;
    }
}
