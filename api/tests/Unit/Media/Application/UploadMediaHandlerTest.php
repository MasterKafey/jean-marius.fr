<?php

declare(strict_types=1);

namespace App\Tests\Unit\Media\Application;

use App\Media\Application\InvalidUpload;
use App\Media\Application\UploadMedia;
use App\Media\Application\UploadMediaHandler;
use App\Media\Domain\Media;
use App\Media\Domain\MediaNotFound;
use App\Media\Domain\MediaRepository;
use App\Media\Domain\MediaStorage;
use App\Media\Domain\MediaUploaded;
use App\Media\Infrastructure\GdImageSanitizer;
use App\Shared\Application\EventPublisher;
use App\Shared\Domain\Actor;
use App\Shared\Domain\ActorRole;
use App\Shared\Domain\DomainEvent;
use App\Tests\Support\ImageFixtures;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Clock\MockClock;

final class UploadMediaHandlerTest extends TestCase
{
    /** @var array<string, Media> */
    private array $medias = [];
    /** @var list<string> */
    private array $stored = [];
    /** @var array<string, string> contenu écrit, par nom de fichier */
    private array $contents = [];
    /** @var list<DomainEvent> */
    private array $published = [];
    /** @var list<string> */
    private array $tempFiles = [];

    protected function tearDown(): void
    {
        array_map(unlink(...), array_filter($this->tempFiles, is_file(...)));
    }

    public function testStoresNewPngAndPublishesEvent(): void
    {
        $bytes = ImageFixtures::png(4, 3);
        $actor = new Actor('acc-1', ActorRole::Agent);

        $view = $this->handler()(new UploadMedia($this->file($bytes), $actor));

        $stored = ImageFixtures::sanitized($bytes, 'image/png');
        $sha = hash('sha256', $stored);
        self::assertTrue($view->created);
        self::assertSame(substr($sha, 0, 32) . '.png', $view->file);
        self::assertSame('/media/' . substr($sha, 0, 32) . '.png', $view->url);
        self::assertSame(4, $view->width);
        self::assertSame(3, $view->height);
        self::assertSame([$view->file], $this->stored);
        self::assertSame($stored, $this->contents[$view->file], 'Le fichier écrit est le réencodage, nommé selon son empreinte.');
        self::assertCount(1, $this->medias);
        $media = $this->medias[$view->id];
        self::assertSame($sha, $media->sha256());
        self::assertSame(\strlen($stored), $media->bytes());
        self::assertSame('image/png', $media->mimeType());
        self::assertCount(1, $this->published);
        self::assertInstanceOf(MediaUploaded::class, $this->published[0]);
        self::assertSame($actor, $this->published[0]->actor());
        self::assertEquals(new \DateTimeImmutable('2026-12-10 12:00:00'), $this->published[0]->occurredAt());
    }

    public function testAcceptsJpegAndWebp(): void
    {
        $jpeg = $this->handler()(new UploadMedia($this->file(ImageFixtures::jpeg()), $this->actor()));
        $webp = $this->handler()(new UploadMedia($this->file(ImageFixtures::webp()), $this->actor()));

        self::assertStringEndsWith('.jpg', $jpeg->file);
        self::assertStringEndsWith('.webp', $webp->file);
        self::assertSame([1, 1], [$jpeg->width, $jpeg->height]);
        self::assertSame([1, 1], [$webp->width, $webp->height]);
    }

    public function testJpegIsStoredWithoutItsExifAndGpsBlock(): void
    {
        $view = $this->handler()(new UploadMedia($this->file(ImageFixtures::jpegWithExif(8, 8)), $this->actor()));

        $stored = $this->contents[$view->file];
        self::assertStringStartsWith("\xFF\xD8", $stored);
        self::assertStringNotContainsString("\xFF\xE1", $stored);
        self::assertStringNotContainsString('Exif', $stored);
        self::assertStringNotContainsString('GPS', $stored);
        self::assertSame(substr(hash('sha256', $stored), 0, 32) . '.jpg', $view->file);
    }

    public function testPortraitPhotoGetsItsDimensionsAfterExifRotation(): void
    {
        $view = $this->handler()(new UploadMedia($this->file(ImageFixtures::jpegWithExif(16, 8, 6, false)), $this->actor()));

        self::assertSame([8, 16], [$view->width, $view->height]);
        $media = $this->medias[$view->id];
        self::assertSame([8, 16], [$media->width(), $media->height()]);
    }

    public function testSameImageWithDifferentMetadataIsOneMedia(): void
    {
        $png = ImageFixtures::transparentPng();
        $handler = $this->handler();
        $first = $handler(new UploadMedia($this->file($png), $this->actor()));

        $second = $handler(new UploadMedia($this->file(ImageFixtures::withPngText($png, 'Comment', 'Lieu : 48.8583 N')), $this->actor()));

        self::assertFalse($second->created);
        self::assertSame($first->id, $second->id);
        self::assertCount(1, $this->stored);
        self::assertStringNotContainsString('tEXt', $this->contents[$first->file]);
    }

    public function testSameFileTwiceReturnsExistingMediaWithoutNewEventOrWrite(): void
    {
        $bytes = ImageFixtures::png();
        $handler = $this->handler();
        $first = $handler(new UploadMedia($this->file($bytes), $this->actor()));

        $second = $handler(new UploadMedia($this->file($bytes), $this->actor()));

        self::assertFalse($second->created);
        self::assertSame($first->id, $second->id);
        self::assertSame($first->file, $second->file);
        self::assertCount(1, $this->medias);
        self::assertCount(1, $this->published);
        self::assertCount(1, $this->stored);
    }

    public function testFileOverFiveMegabytesIsRefusedBeforeAnyWrite(): void
    {
        $path = $this->file(ImageFixtures::png() . str_repeat("\x00", 5 * 1024 * 1024));

        $this->assertRefused($path, '5 Mo maximum.');
    }

    public function testExactlyFiveMegabytesIsNotTooLarge(): void
    {
        $png = ImageFixtures::png();
        $path = $this->file($png . str_repeat("\x00", 5 * 1024 * 1024 - \strlen($png)));
        self::assertSame(5 * 1024 * 1024, filesize($path));

        $view = $this->handler()(new UploadMedia($path, $this->actor()));

        self::assertTrue($view->created);
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function notImages(): iterable
    {
        yield 'svg renamed' => [ImageFixtures::svg()];
        yield 'pdf' => [ImageFixtures::pdf()];
        yield 'empty' => [''];
        yield 'text' => ['bonjour'];
        yield 'gif' => [base64_decode('R0lGODlhAQABAIAAAAAAAP///yH5BAEAAAAALAAAAAABAAEAAAIBRAA7', true)];
        yield 'truncated png' => [substr(ImageFixtures::png(), 0, 12)];
    }

    #[DataProvider('notImages')]
    public function testNonImageContentIsRefused(string $bytes): void
    {
        $this->assertRefused($this->file($bytes), 'Format accepté : JPEG, PNG ou WebP.');
    }

    public function testImageLargerThan8000PixelsIsRefused(): void
    {
        $this->assertRefused($this->file(ImageFixtures::png(8001, 1)), 'Format accepté : JPEG, PNG ou WebP.');
        $this->assertRefused($this->file(ImageFixtures::png(1, 8001)), 'Format accepté : JPEG, PNG ou WebP.');
    }

    public function testImageOverTwentyFourMegapixelsIsRefusedBeforeDecoding(): void
    {
        // 5000 x 5000 : aucun côté ne dépasse 8000, mais la surface dépasse 24 mégapixels.
        $this->assertRefused($this->file(ImageFixtures::pngHeaderOnly(5000, 5000)), '24 mégapixels maximum.');
        $this->assertRefused($this->file(ImageFixtures::pngHeaderOnly(8000, 3001)), '24 mégapixels maximum.');
    }

    public function testImageThatDoesNotDecodeIsRefused(): void
    {
        $this->assertRefused($this->file(ImageFixtures::pngHeaderOnly(4, 4)), 'Format accepté : JPEG, PNG ou WebP.');
    }

    public function testImageWithAZeroSideIsRefused(): void
    {
        $this->assertRefused($this->file(ImageFixtures::png(0, 1)), 'Format accepté : JPEG, PNG ou WebP.');
        $this->assertRefused($this->file(ImageFixtures::png(1, 0)), 'Format accepté : JPEG, PNG ou WebP.');
    }

    public function testImage8000PixelsWideIsAccepted(): void
    {
        $view = $this->handler()(new UploadMedia($this->file(ImageFixtures::png(8000, 1)), $this->actor()));

        self::assertSame(8000, $view->width);
    }

    public function testMissingFileIsRefusedAsNotAnImage(): void
    {
        $this->assertRefused('/nonexistent/file', 'Format accepté : JPEG, PNG ou WebP.');
    }

    private function assertRefused(string $path, string $message): void
    {
        try {
            $this->handler()(new UploadMedia($path, $this->actor()));
            self::fail('Un envoi refusé aurait dû lever InvalidUpload.');
        } catch (InvalidUpload $e) {
            self::assertSame($message, $e->getMessage());
        }
        self::assertSame([], $this->stored);
        self::assertSame([], $this->medias);
        self::assertSame([], $this->published);
    }

    private function actor(): Actor
    {
        return new Actor('acc-1', ActorRole::Owner);
    }

    private function file(string $bytes): string
    {
        return $this->tempFiles[] = ImageFixtures::tempFile($bytes);
    }

    private ?UploadMediaHandler $handler = null;

    private function handler(): UploadMediaHandler
    {
        if ($this->handler instanceof UploadMediaHandler) {
            return $this->handler;
        }

        $repository = new class ($this->medias) implements MediaRepository {
            /** @param array<string, Media> $medias */
            public function __construct(private array &$medias) {}

            public function get(string $id): Media
            {
                return $this->medias[$id] ?? throw MediaNotFound::withId($id);
            }

            public function find(string $id): ?Media
            {
                return $this->medias[$id] ?? null;
            }

            public function findBySha256(string $sha256): ?Media
            {
                foreach ($this->medias as $media) {
                    if ($media->sha256() === $sha256) {
                        return $media;
                    }
                }

                return null;
            }

            public function findByFile(string $file): ?Media
            {
                foreach ($this->medias as $media) {
                    if ($media->file() === $file) {
                        return $media;
                    }
                }

                return null;
            }

            public function save(Media $media): void
            {
                $this->medias[$media->id()] = $media;
            }
        };
        $storage = new class ($this->stored, $this->contents) implements MediaStorage {
            /**
             * @param list<string>          $stored
             * @param array<string, string> $contents
             */
            public function __construct(private array &$stored, private array &$contents) {}

            public function store(string $file, string $contents): void
            {
                $this->stored[] = $file;
                $this->contents[$file] = $contents;
            }

            public function pathOf(string $file): ?string
            {
                return null;
            }
        };
        $events = new class ($this->published) implements EventPublisher {
            /** @param list<DomainEvent> $published */
            public function __construct(private array &$published) {}

            public function publish(DomainEvent ...$events): void
            {
                array_push($this->published, ...$events);
            }
        };

        return $this->handler = new UploadMediaHandler($repository, $storage, new GdImageSanitizer(sys_get_temp_dir() . '/media-sanitize-test.lock'), $events, new MockClock('2026-12-10 12:00:00', 'UTC'));
    }
}
