<?php

declare(strict_types=1);

namespace App\Tests\Support;

use App\Media\Infrastructure\GdImageSanitizer;

/**
 * Images de test. Le PNG simple est écrit à la main (octets stables) ; JPEG et
 * WebP sont produits par GD ; les métadonnées (EXIF, tEXt) sont insérées à la
 * main, comme un téléphone ou un logiciel les écrirait.
 */
final class ImageFixtures
{
    private function __construct() {}

    /**
     * PNG RVB valide de $width x $height pixels noirs. Les lignes sont compressées une à une : même
     * une image de 24 mégapixels ne tient jamais plus d'une ligne en mémoire (Infection tourne à 256M).
     */
    public static function png(int $width = 2, int $height = 3): string
    {
        $row = "\x00" . str_repeat("\x00", $width * 3);
        $deflate = deflate_init(\ZLIB_ENCODING_DEFLATE);
        if (false === $deflate) {
            throw new \RuntimeException('Compression zlib indisponible.');
        }
        $data = '';
        for ($y = 0; $y < $height; ++$y) {
            $data .= (string) deflate_add($deflate, $row, \ZLIB_NO_FLUSH);
        }
        $data .= (string) deflate_add($deflate, '', \ZLIB_FINISH);

        return "\x89PNG\r\n\x1a\n"
            . self::chunk('IHDR', pack('NNCCCCC', $width, $height, 8, 2, 0, 0, 0))
            . self::chunk('IDAT', $data)
            . self::chunk('IEND', '');
    }

    /**
     * PNG dont l'en-tête annonce $width x $height pixels mais dont les données ne se décodent pas :
     * getimagesize() le lit, GD le refuse. Sert aussi à annoncer une très grande image sans la fabriquer.
     */
    public static function pngHeaderOnly(int $width, int $height): string
    {
        return "\x89PNG\r\n\x1a\n"
            . self::chunk('IHDR', pack('NNCCCCC', $width, $height, 8, 2, 0, 0, 0))
            . self::chunk('IDAT', 'pas des données zlib')
            . self::chunk('IEND', '');
    }

    /**
     * PNG en couleurs vraies avec transparence : pixel (0,0) rouge opaque, le reste transparent.
     *
     * @param positive-int $width
     * @param positive-int $height
     */
    public static function transparentPng(int $width = 4, int $height = 4): string
    {
        $image = self::transparentImage($width, $height);

        return self::capture(static fn($stream): bool => imagepng($image, $stream));
    }

    /** Ajoute un bloc tEXt (texte libre, souvent des coordonnées ou un auteur) juste après l'en-tête IHDR. */
    public static function withPngText(string $png, string $keyword, string $text): string
    {
        // Signature (8 octets) puis IHDR (4 + 4 + 13 + 4 = 25 octets).
        return substr($png, 0, 33) . self::chunk('tEXt', $keyword . "\x00" . $text) . substr($png, 33);
    }

    /**
     * JPEG en couleurs vraies : moitié gauche rouge, moitié droite bleue (sens lisible après rotation).
     *
     * @param positive-int $width
     * @param positive-int $height
     */
    public static function jpeg(int $width = 1, int $height = 1): string
    {
        $image = imagecreatetruecolor($width, $height);
        $half = intdiv($width, 2);
        imagefilledrectangle($image, 0, 0, max(0, $half - 1), $height - 1, (int) imagecolorallocate($image, 255, 0, 0));
        if ($half > 0) {
            imagefilledrectangle($image, $half, 0, $width - 1, $height - 1, (int) imagecolorallocate($image, 0, 0, 255));
        }

        return self::capture(static fn($stream): bool => imagejpeg($image, $stream, 95));
    }

    /**
     * JPEG avec un bloc EXIF (APP1) placé juste après SOI, comme un téléphone : orientation et,
     * si demandé, latitude GPS (48° 51' 30" N).
     *
     * @param positive-int $width
     * @param positive-int $height
     */
    public static function jpegWithExif(int $width, int $height, int $orientation = 1, bool $gps = true): string
    {
        $jpeg = self::jpeg($width, $height);

        return substr($jpeg, 0, 2) . self::exifSegment($orientation, $gps) . substr($jpeg, 2);
    }

    /**
     * WebP avec transparence : pixel (0,0) rouge opaque, le reste transparent.
     *
     * @param positive-int $width
     * @param positive-int $height
     */
    public static function webp(int $width = 1, int $height = 1): string
    {
        $image = self::transparentImage($width, $height);

        return self::capture(static fn($stream): bool => imagewebp($image, $stream, 90));
    }

    public static function svg(): string
    {
        return '<?xml version="1.0"?><svg xmlns="http://www.w3.org/2000/svg" width="1" height="1"><script>alert(1)</script></svg>';
    }

    public static function pdf(): string
    {
        return "%PDF-1.4\n1 0 obj<<>>endobj\ntrailer<<>>\n%%EOF\n";
    }

    /** Octets que l'API stockera pour $bytes : ceux du réencodage, dont le nom de fichier est l'empreinte. */
    public static function sanitized(string $bytes, string $mimeType): string
    {
        $path = self::tempFile($bytes);
        try {
            return new GdImageSanitizer(sys_get_temp_dir() . '/media-sanitize-fixtures.lock')->sanitize($path, $mimeType)->bytes;
        } finally {
            unlink($path);
        }
    }

    /** Écrit $bytes dans un fichier temporaire et renvoie son chemin. */
    public static function tempFile(string $bytes): string
    {
        $path = (string) tempnam(sys_get_temp_dir(), 'img');
        file_put_contents($path, $bytes);

        return $path;
    }

    /**
     * @param positive-int $width
     * @param positive-int $height
     */
    private static function transparentImage(int $width, int $height): \GdImage
    {
        $image = imagecreatetruecolor($width, $height);
        imagealphablending($image, false);
        imagesavealpha($image, true);
        imagefill($image, 0, 0, (int) imagecolorallocatealpha($image, 0, 0, 0, 127));
        imagesetpixel($image, 0, 0, (int) imagecolorallocatealpha($image, 255, 0, 0, 0));

        return $image;
    }

    /** Segment APP1 « Exif » : TIFF petit-boutiste, IFD0 (orientation, pointeur GPS) puis IFD GPS. */
    private static function exifSegment(int $orientation, bool $gps): string
    {
        $ifd0Count = $gps ? 2 : 1;
        $gpsOffset = 8 + 2 + 12 * $ifd0Count + 4;
        $ifd0 = pack('v', $ifd0Count)
            . pack('vvVvv', 0x0112, 3, 1, $orientation, 0)
            . ($gps ? pack('vvVV', 0x8825, 4, 1, $gpsOffset) : '')
            . pack('V', 0);
        $gpsIfd = '';
        if ($gps) {
            $rationalsOffset = $gpsOffset + 2 + 12 * 2 + 4;
            $gpsIfd = pack('v', 2)
                . pack('vvV', 0x0001, 2, 2) . "N\x00\x00\x00"
                . pack('vvVV', 0x0002, 5, 3, $rationalsOffset)
                . pack('V', 0)
                . pack('V6', 48, 1, 51, 1, 30, 1);
        }
        $payload = "Exif\x00\x00II*\x00" . pack('V', 8) . $ifd0 . $gpsIfd;

        return "\xFF\xE1" . pack('n', \strlen($payload) + 2) . $payload;
    }

    /** @param \Closure(resource): bool $write */
    private static function capture(\Closure $write): string
    {
        $stream = fopen('php://memory', 'w+b');
        \assert(false !== $stream);
        $write($stream);
        rewind($stream);
        $bytes = (string) stream_get_contents($stream);
        fclose($stream);

        return $bytes;
    }

    private static function chunk(string $type, string $data): string
    {
        return pack('N', \strlen($data)) . $type . $data . pack('N', crc32($type . $data));
    }
}
