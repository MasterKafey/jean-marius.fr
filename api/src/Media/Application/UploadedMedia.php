<?php

declare(strict_types=1);

namespace App\Media\Application;

use App\Media\Domain\Media;

final readonly class UploadedMedia
{
    public function __construct(
        public string $id,
        public string $file,
        public string $url,
        public int $width,
        public int $height,
        /** Faux quand le même fichier avait déjà été envoyé. */
        public bool $created,
    ) {}

    public static function from(Media $media, bool $created): self
    {
        return new self($media->id(), $media->file(), $media->publicUrl(), $media->width(), $media->height(), $created);
    }
}
