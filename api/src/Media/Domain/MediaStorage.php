<?php

declare(strict_types=1);

namespace App\Media\Domain;

/**
 * Port : stockage des fichiers d'images. Un fichier est identifié par son nom
 * (32 caractères hexadécimaux et extension jpg, png ou webp).
 */
interface MediaStorage
{
    /**
     * Copie le fichier $sourcePath sous le nom $file. Sans effet si $file existe déjà.
     *
     * @throws \InvalidArgumentException si $file n'est pas un nom de média valide
     * @throws \RuntimeException         si l'écriture échoue
     */
    public function store(string $file, string $sourcePath): void;

    /** Chemin local du fichier, ou null s'il est absent ou si le nom n'est pas valide. */
    public function pathOf(string $file): ?string;
}
