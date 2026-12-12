<?php

declare(strict_types=1);

namespace App\Tests\Unit\Media\Infrastructure;

use App\Media\Application\InvalidUpload;
use App\Media\Application\SanitizedImage;
use App\Media\Infrastructure\GdImageSanitizer;
use App\Tests\Support\ImageFixtures;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class GdImageSanitizerTest extends TestCase
{
    /** @var list<string> */
    private array $tempFiles = [];

    /** Un verrou par test : sous paratest, un autre processus ne peut ni le tenir ni l'effacer. */
    private string $lockFile = '';

    protected function setUp(): void
    {
        $lockFile = tempnam(sys_get_temp_dir(), 'media-lock-');
        self::assertIsString($lockFile);
        $this->lockFile = $lockFile;
    }

    protected function tearDown(): void
    {
        array_map(unlink(...), array_filter($this->tempFiles, is_file(...)));
        if (is_file($this->lockFile)) {
            unlink($this->lockFile);
        }
        if (\in_array(MemoryLimitProbe::SCHEME, stream_get_wrappers(), true)) {
            stream_wrapper_unregister(MemoryLimitProbe::SCHEME);
        }
    }

    /**
     * @return iterable<string, array{string, string}>
     */
    public static function memoryLimits(): iterable
    {
        yield 'limite basse : relevée' => ['256M', '512M'];
        yield 'sans limite : jamais abaissée' => ['-1', '-1'];
        yield 'limite plus haute : gardée' => ['2G', '2G'];
        yield 'limite égale : gardée' => ['512M', '512M'];
    }

    #[DataProvider('memoryLimits')]
    public function testMemoryLimitDuringReencodeIsOnlyEverRaised(string $current, string $during): void
    {
        $before = ini_get('memory_limit');
        $source = $this->tempFiles[] = ImageFixtures::tempFile(ImageFixtures::png());
        stream_wrapper_register(MemoryLimitProbe::SCHEME, MemoryLimitProbe::class);
        MemoryLimitProbe::$observed = null;
        ini_set('memory_limit', $current);

        try {
            // GD lit l'image par la sonde : elle note la limite en vigueur pendant le décodage.
            new GdImageSanitizer($this->lockFile, '512M')->sanitize(MemoryLimitProbe::SCHEME . '://' . $source, 'image/png');
            self::assertSame($current, ini_get('memory_limit'), 'Limite rétablie après le réencodage.');
        } finally {
            ini_set('memory_limit', $before);
        }

        self::assertSame($during, MemoryLimitProbe::$observed);
    }

    public function testMemoryLimitIsRestoredAfterSanitize(): void
    {
        $before = ini_get('memory_limit');

        $this->sanitize(ImageFixtures::png(), 'image/png');

        self::assertSame($before, ini_get('memory_limit'));
    }

    public function testMemoryLimitIsRaisedOnlyWhileSanitizing(): void
    {
        $sanitizer = new GdImageSanitizer($this->lockFile, '1G');
        $before = ini_get('memory_limit');
        $sanitizer->sanitize($this->tempFiles[] = ImageFixtures::tempFile(ImageFixtures::png()), 'image/png');

        self::assertSame($before, ini_get('memory_limit'));
    }

    public function testMemoryLimitIsRestoredWhenDecodingFails(): void
    {
        $before = ini_get('memory_limit');

        try {
            $this->sanitize('pas une image', 'image/jpeg');
            self::fail('Une image illisible aurait dû être refusée.');
        } catch (InvalidUpload) {
        }

        self::assertSame($before, ini_get('memory_limit'));
    }

    public function testLockIsReleased(): void
    {
        $this->sanitize(ImageFixtures::png(), 'image/png');
        $handle = fopen($this->lockFile, 'c');
        self::assertIsResource($handle);

        try {
            self::assertTrue(flock($handle, \LOCK_EX | \LOCK_NB));
        } finally {
            fclose($handle);
        }
    }

    public function testLockIsReleasedWhenDecodingFails(): void
    {
        try {
            $this->sanitize('pas une image', 'image/jpeg');
        } catch (InvalidUpload) {
        }
        $handle = fopen($this->lockFile, 'c');
        self::assertIsResource($handle);

        try {
            self::assertTrue(flock($handle, \LOCK_EX | \LOCK_NB));
        } finally {
            fclose($handle);
        }
    }

    public function testLockDirectoryIsCreatedWhenMissing(): void
    {
        $dir = sys_get_temp_dir() . '/gd-sanitizer-' . bin2hex(random_bytes(4));
        $sanitizer = new GdImageSanitizer($dir . '/locks/media.lock');

        try {
            $sanitizer->sanitize($this->tempFiles[] = ImageFixtures::tempFile(ImageFixtures::png()), 'image/png');
            self::assertFileExists($dir . '/locks/media.lock');
        } finally {
            @unlink($dir . '/locks/media.lock');
            @rmdir($dir . '/locks');
            @rmdir($dir);
        }
    }

    public function testJpegLosesItsExifAndGpsBlock(): void
    {
        $source = ImageFixtures::jpegWithExif(8, 8);
        $exif = $this->exifOf($source);
        self::assertSame('N', $exif['GPSLatitudeRef'] ?? null, 'La fixture porte bien des coordonnées GPS.');

        $image = $this->sanitize($source, 'image/jpeg');

        self::assertStringStartsWith("\xFF\xD8", $image->bytes);
        self::assertStringNotContainsString("\xFF\xE1", $image->bytes, 'Aucun segment APP1 (EXIF, XMP).');
        self::assertStringNotContainsString('Exif', $image->bytes);
        self::assertStringNotContainsString('GPS', $image->bytes);
        $after = $this->exifOf($image->bytes);
        self::assertArrayNotHasKey('GPSLatitudeRef', $after);
        self::assertArrayNotHasKey('GPSLatitude', $after);
        self::assertArrayNotHasKey('Orientation', $after);
        self::assertSame([8, 8], [$image->width, $image->height]);
    }

    public function testJpegWithOrientation6IsRotatedClockwiseIntoThePixels(): void
    {
        // Capteur : 16 x 8, moitié gauche rouge, moitié droite bleue. Orientation 6 : tourner de 90° horaire.
        $image = $this->sanitize(ImageFixtures::jpegWithExif(16, 8, 6, false), 'image/jpeg');

        self::assertSame([8, 16], [$image->width, $image->height]);
        $decoded = $this->decode($image->bytes);
        self::assertSame([8, 16], [imagesx($decoded), imagesy($decoded)]);
        // Le bord gauche passe en haut : rouge en haut, bleu en bas.
        $this->assertColorNear([255, 0, 0], $decoded, 4, 3);
        $this->assertColorNear([0, 0, 255], $decoded, 4, 12);
    }

    /**
     * @return iterable<string, array{int, array{int, int}, array{int, int}, array{int, int}}>
     */
    public static function orientations(): iterable
    {
        // Image 16 x 8, rouge à gauche ; [dimensions], [point rouge], [point bleu] attendus après correction.
        yield '1 (normal)' => [1, [16, 8], [3, 4], [12, 4]];
        yield '2 (miroir horizontal)' => [2, [16, 8], [12, 4], [3, 4]];
        yield '3 (180°)' => [3, [16, 8], [12, 4], [3, 4]];
        yield '4 (miroir vertical)' => [4, [16, 8], [3, 4], [12, 4]];
        yield '5 (transposition)' => [5, [8, 16], [4, 3], [4, 12]];
        yield '7 (transversale)' => [7, [8, 16], [4, 12], [4, 3]];
        yield '8 (90° antihoraire)' => [8, [8, 16], [4, 12], [4, 3]];
        yield 'valeur inconnue' => [9, [16, 8], [3, 4], [12, 4]];
    }

    /**
     * @param array{int, int} $size
     * @param array{int, int} $red
     * @param array{int, int} $blue
     */
    #[DataProvider('orientations')]
    public function testEveryExifOrientationIsApplied(int $orientation, array $size, array $red, array $blue): void
    {
        $image = $this->sanitize(ImageFixtures::jpegWithExif(16, 8, $orientation, false), 'image/jpeg');

        self::assertSame($size, [$image->width, $image->height]);
        $decoded = $this->decode($image->bytes);
        $this->assertColorNear([255, 0, 0], $decoded, ...$red);
        $this->assertColorNear([0, 0, 255], $decoded, ...$blue);
    }

    public function testJpegWithoutExifKeepsItsSize(): void
    {
        $image = $this->sanitize(ImageFixtures::jpeg(16, 8), 'image/jpeg');

        self::assertSame([16, 8], [$image->width, $image->height]);
    }

    public function testPngLosesItsTextChunkAndKeepsAlpha(): void
    {
        $source = ImageFixtures::withPngText(ImageFixtures::transparentPng(), 'Comment', 'Lieu : 48.8583 N, 2.2945 E');
        self::assertStringContainsString('tEXt', $source);

        $image = $this->sanitize($source, 'image/png');

        self::assertStringStartsWith("\x89PNG", $image->bytes);
        self::assertStringNotContainsString('tEXt', $image->bytes);
        self::assertStringNotContainsString('48.8583', $image->bytes);
        self::assertSame([4, 4], [$image->width, $image->height]);
        $decoded = $this->decode($image->bytes);
        self::assertSame(['red' => 255, 'green' => 0, 'blue' => 0, 'alpha' => 0], $this->rgba($decoded, 0, 0));
        self::assertSame(127, $this->rgba($decoded, 3, 3)['alpha'], 'Transparence conservée.');
    }

    public function testPngIsLossless(): void
    {
        $source = ImageFixtures::transparentPng();

        $image = $this->sanitize($source, 'image/png');

        $before = $this->decode($source);
        $after = $this->decode($image->bytes);
        for ($y = 0; $y < 4; ++$y) {
            for ($x = 0; $x < 4; ++$x) {
                self::assertSame($this->rgba($before, $x, $y), $this->rgba($after, $x, $y));
            }
        }
    }

    public function testWebpRoundTripsWithAlpha(): void
    {
        $image = $this->sanitize(ImageFixtures::webp(4, 4), 'image/webp');

        self::assertStringStartsWith('RIFF', $image->bytes);
        self::assertSame('WEBP', substr($image->bytes, 8, 4));
        self::assertSame([4, 4], [$image->width, $image->height]);
        $decoded = $this->decode($image->bytes);
        self::assertSame(127, $this->rgba($decoded, 3, 3)['alpha'], 'Transparence conservée.');
        self::assertLessThan(10, $this->rgba($decoded, 0, 0)['alpha']);
    }

    public function testSameImageGivesSameBytes(): void
    {
        $png = ImageFixtures::transparentPng();

        self::assertSame(
            $this->sanitize($png, 'image/png')->bytes,
            $this->sanitize(ImageFixtures::withPngText($png, 'Author', 'Jean'), 'image/png')->bytes,
        );
    }

    /**
     * @return iterable<string, array{string, string}>
     */
    public static function undecodable(): iterable
    {
        yield 'png with broken data' => [ImageFixtures::pngHeaderOnly(4, 4), 'image/png'];
        yield 'jpeg announced, text given' => ['pas une image', 'image/jpeg'];
        yield 'webp announced, garbage given' => ['RIFF0000WEBPVP8 ', 'image/webp'];
        yield 'unsupported type' => [ImageFixtures::png(), 'image/gif'];
    }

    #[DataProvider('undecodable')]
    public function testUndecodableImageIsRefused(string $bytes, string $mimeType): void
    {
        $this->expectException(InvalidUpload::class);
        $this->expectExceptionMessageIsOrContains('Format accepté : JPEG, PNG ou WebP.');

        $this->sanitize($bytes, $mimeType);
    }

    private function sanitize(string $bytes, string $mimeType): SanitizedImage
    {
        return new GdImageSanitizer($this->lockFile)->sanitize($this->tempFiles[] = ImageFixtures::tempFile($bytes), $mimeType);
    }

    private function decode(string $bytes): \GdImage
    {
        $image = imagecreatefromstring($bytes);
        self::assertInstanceOf(\GdImage::class, $image);

        return $image;
    }

    /**
     * @return array<array-key, mixed>
     */
    private function exifOf(string $jpeg): array
    {
        $data = @exif_read_data($this->tempFiles[] = ImageFixtures::tempFile($jpeg));

        return \is_array($data) ? $data : [];
    }

    /** @param array{int, int, int} $rgb */
    private function assertColorNear(array $rgb, \GdImage $image, int $x, int $y): void
    {
        $color = $this->rgba($image, $x, $y);
        foreach (['red', 'green', 'blue'] as $i => $channel) {
            self::assertEqualsWithDelta($rgb[$i], $color[$channel], 40, \sprintf('Canal %s en (%d, %d).', $channel, $x, $y));
        }
    }

    /**
     * @return array{red: int, green: int, blue: int, alpha: int}
     */
    private function rgba(\GdImage $image, int $x, int $y): array
    {
        $index = imagecolorat($image, $x, $y);
        self::assertIsInt($index);

        return imagecolorsforindex($image, $index);
    }
}
