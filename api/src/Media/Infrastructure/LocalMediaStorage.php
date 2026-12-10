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
    /**
     * @throws \InvalidArgumentException si $directory est vide ou relatif (MEDIA_DIR mal renseigné :
     *                                   un dossier relatif dépendrait du dossier courant du processus)
     */
    public function __construct(private string $directory)
    {
        if (1 !== preg_match('~^(/|[A-Za-z]:[\\\\/])~', $directory)) {
            throw new \InvalidArgumentException('MEDIA_DIR doit être un chemin absolu non vide.');
        }
    }

    #[\Override]
    public function store(string $file, string $contents): void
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

        // tempnam() se rabat en silence sur le dossier temporaire du système si le dossier n'est pas
        // accessible en écriture : le rename final traverserait alors deux systèmes de fichiers.
        if (!is_writable($this->directory)) {
            throw new \RuntimeException(\sprintf('Dossier des médias inaccessible en écriture : %s.', $this->directory));
        }
        $temporary = tempnam($this->directory, '.upload-');
        if (false === $temporary) {
            throw new \RuntimeException('Fichier temporaire impossible à créer.');
        }
        if (realpath(\dirname($temporary)) !== realpath($this->directory)) {
            unlink($temporary);

            throw new \RuntimeException(\sprintf('Fichier temporaire créé hors du dossier des médias : %s.', $this->directory));
        }
        try {
            if (\strlen($contents) !== file_put_contents($temporary, $contents) || !chmod($temporary, 0o644) || !rename($temporary, $target)) {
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
