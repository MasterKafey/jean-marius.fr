<?php

declare(strict_types=1);

namespace App\Media\Domain;

interface MediaRepository
{
    /**
     * @throws MediaNotFound
     */
    public function get(string $id): Media;

    public function find(string $id): ?Media;

    /** Le média déjà enregistré pour cette empreinte (le même fichier envoyé deux fois). */
    public function findBySha256(string $sha256): ?Media;

    /** Le média enregistré sous ce nom de fichier ({32 hex}.{extension}). */
    public function findByFile(string $file): ?Media;

    public function save(Media $media): void;
}
