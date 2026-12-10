<?php

declare(strict_types=1);

namespace App\Tests\Unit\Media\Domain;

use App\Media\Domain\InvalidMedia;
use App\Media\Domain\Media;
use App\Media\Domain\MediaUploaded;
use App\Shared\Domain\Actor;
use App\Shared\Domain\ActorRole;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class MediaTest extends TestCase
{
    private const string SHA = '0123456789abcdef0123456789abcdef89abcdef0123456789abcdef01234567';

    public function testUploadNamesFileAfterFirst32HexOfHashAndRecordsEvent(): void
    {
        $actor = new Actor('acc-1', ActorRole::Agent);
        $at = new \DateTimeImmutable('2026-12-10 12:00:00');

        $media = Media::upload('m-1', self::SHA, 'png', 'image/png', 640, 480, 1234, $actor, $at);

        self::assertSame('m-1', $media->id());
        self::assertSame('0123456789abcdef0123456789abcdef.png', $media->file());
        self::assertSame('/media/0123456789abcdef0123456789abcdef.png', $media->publicUrl());
        self::assertSame(self::SHA, $media->sha256());
        self::assertSame(640, $media->width());
        self::assertSame(480, $media->height());
        self::assertSame('image/png', $media->mimeType());
        self::assertSame(1234, $media->bytes());

        $events = $media->pullEvents();
        self::assertCount(1, $events);
        $event = $events[0];
        self::assertInstanceOf(MediaUploaded::class, $event);
        self::assertSame($actor, $event->actor());
        self::assertSame($at, $event->occurredAt());
        self::assertSame('media.uploaded', $event->auditAction());
        self::assertSame('media', $event->auditSubjectType());
        self::assertSame('m-1', $event->auditSubjectId());
        self::assertSame(
            ['file' => '0123456789abcdef0123456789abcdef.png', 'mimeType' => 'image/png', 'width' => 640, 'height' => 480, 'bytes' => 1234],
            $event->auditPayload(),
        );
        self::assertSame([], $media->pullEvents());
    }

    public function testJpegMimeTypeGivesJpgExtension(): void
    {
        self::assertSame('0123456789abcdef0123456789abcdef.jpg', $this->make('jpg', 'image/jpeg')->file());
        self::assertSame('jpg', Media::extensionFor('image/jpeg'));
        self::assertSame('png', Media::extensionFor('image/png'));
        self::assertSame('webp', Media::extensionFor('image/webp'));
        self::assertNull(Media::extensionFor('image/gif'));
    }

    #[DataProvider('invalidInputs')]
    public function testRejectsInvalidInputs(string $sha, string $extension, int $width, int $height, int $bytes): void
    {
        $this->expectException(InvalidMedia::class);

        Media::upload('m-1', $sha, $extension, 'image/png', $width, $height, $bytes, new Actor('a', ActorRole::Owner), new \DateTimeImmutable());
    }

    /**
     * @return iterable<string, array{string, string, int, int, int}>
     */
    public static function invalidInputs(): iterable
    {
        yield 'short hash' => ['abc', 'png', 1, 1, 1];
        yield 'uppercase hash' => [strtoupper(self::SHA), 'png', 1, 1, 1];
        yield 'gif' => [self::SHA, 'gif', 1, 1, 1];
        yield 'svg' => [self::SHA, 'svg', 1, 1, 1];
        yield 'zero width' => [self::SHA, 'png', 0, 1, 1];
        yield 'zero height' => [self::SHA, 'png', 1, 0, 1];
        yield 'zero bytes' => [self::SHA, 'png', 1, 1, 0];
    }

    private function make(string $extension, string $mime): Media
    {
        return Media::upload('m-1', self::SHA, $extension, $mime, 1, 1, 1, new Actor('a', ActorRole::Owner), new \DateTimeImmutable());
    }
}
