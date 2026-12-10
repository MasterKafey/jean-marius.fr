<?php

declare(strict_types=1);

namespace App\Media\Domain;

use App\Shared\Domain\Actor;
use App\Shared\Domain\AuditableEvent;

final readonly class MediaUploaded implements AuditableEvent
{
    public function __construct(
        private Actor $actor,
        private string $mediaId,
        private string $file,
        private string $mimeType,
        private int $width,
        private int $height,
        private int $bytes,
        private \DateTimeImmutable $occurredAt,
    ) {}

    #[\Override]
    public function occurredAt(): \DateTimeImmutable
    {
        return $this->occurredAt;
    }

    #[\Override]
    public function actor(): Actor
    {
        return $this->actor;
    }

    #[\Override]
    public function auditAction(): string
    {
        return 'media.uploaded';
    }

    #[\Override]
    public function auditSubjectType(): string
    {
        return 'media';
    }

    #[\Override]
    public function auditSubjectId(): string
    {
        return $this->mediaId;
    }

    #[\Override]
    public function auditPayload(): array
    {
        return [
            'file' => $this->file,
            'mimeType' => $this->mimeType,
            'width' => $this->width,
            'height' => $this->height,
            'bytes' => $this->bytes,
        ];
    }
}
