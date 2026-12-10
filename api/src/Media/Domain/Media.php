<?php

declare(strict_types=1);

namespace App\Media\Domain;

use App\Shared\Domain\Actor;
use App\Shared\Domain\RecordsEvents;

/**
 * Une image téléversée. Le fichier est nommé d'après son empreinte : la même
 * image envoyée deux fois est le même média, et le nom ne change jamais, ce qui
 * autorise un cache immuable.
 */
final class Media
{
    use RecordsEvents;

    private const array EXTENSIONS_BY_MIME_TYPE = [
        'image/jpeg' => 'jpg',
        'image/png' => 'png',
        'image/webp' => 'webp',
    ];

    /** Forme d'un nom de fichier de média (\z : pas de saut de ligne final toléré). */
    public const string FILE_PATTERN = '/^[a-f0-9]{32}\.(jpg|png|webp)\z/';

    private string $file;

    private function __construct(
        private readonly string $id,
        private readonly string $sha256,
        string $extension,
        private readonly string $mimeType,
        private readonly int $width,
        private readonly int $height,
        private readonly int $bytes,
        private readonly \DateTimeImmutable $uploadedAt,
    ) {
        $this->file = substr($sha256, 0, 32) . '.' . $extension;
    }

    /**
     * @throws InvalidMedia
     */
    public static function upload(
        string $id,
        string $sha256,
        string $extension,
        string $mimeType,
        int $width,
        int $height,
        int $bytes,
        Actor $actor,
        \DateTimeImmutable $at,
    ): self {
        if (1 !== preg_match('/^[a-f0-9]{64}$/D', $sha256)) {
            throw InvalidMedia::because('L\'empreinte doit être un SHA-256 en hexadécimal minuscule.');
        }
        if (!\in_array($extension, self::EXTENSIONS_BY_MIME_TYPE, true)) {
            throw InvalidMedia::because(\sprintf('Extension non acceptée : %s.', $extension));
        }
        if ($width < 1 || $height < 1 || $bytes < 1) {
            throw InvalidMedia::because('Les dimensions et le poids doivent être positifs.');
        }

        $media = new self($id, $sha256, $extension, $mimeType, $width, $height, $bytes, $at);
        $media->record(new MediaUploaded($actor, $id, $media->file, $mimeType, $width, $height, $bytes, $at));

        return $media;
    }

    /** Extension du fichier pour un type MIME accepté, null sinon. */
    public static function extensionFor(string $mimeType): ?string
    {
        return self::EXTENSIONS_BY_MIME_TYPE[$mimeType] ?? null;
    }

    /** Type MIME d'un nom de fichier de média valide, null si le nom n'a pas la bonne forme. */
    public static function mimeTypeOfFile(string $file): ?string
    {
        if (1 !== preg_match(self::FILE_PATTERN, $file)) {
            return null;
        }
        $mimeType = array_search(pathinfo($file, \PATHINFO_EXTENSION), self::EXTENSIONS_BY_MIME_TYPE, true);

        return \is_string($mimeType) ? $mimeType : null;
    }

    public function id(): string
    {
        return $this->id;
    }

    public function sha256(): string
    {
        return $this->sha256;
    }

    /** Nom du fichier : 32 premiers caractères de l'empreinte et extension. */
    public function file(): string
    {
        return $this->file;
    }

    /** Chemin public de l'image, relayé par le front. */
    public function publicUrl(): string
    {
        return '/media/' . $this->file;
    }

    public function mimeType(): string
    {
        return $this->mimeType;
    }

    public function width(): int
    {
        return $this->width;
    }

    public function height(): int
    {
        return $this->height;
    }

    public function bytes(): int
    {
        return $this->bytes;
    }

    public function uploadedAt(): \DateTimeImmutable
    {
        return $this->uploadedAt;
    }
}
