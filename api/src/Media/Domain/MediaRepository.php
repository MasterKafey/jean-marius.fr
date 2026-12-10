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

    public function save(Media $media): void;
}
