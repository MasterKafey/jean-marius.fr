<?php

declare(strict_types=1);

namespace App\Tests\Support;

/**
 * Images de test fabriquées à la main (l'image de l'API n'embarque pas GD).
 */
final class ImageFixtures
{
    private const string JPEG_1X1 = '/9j/4AAQSkZJRgABAQEASABIAAD/2wBDAP//////////////////////////////////////////////////////////////////////////////////////wgALCAABAAEBAREA/8QAFBABAAAAAAAAAAAAAAAAAAAAAP/aAAgBAQABPxA=';
    private const string WEBP_1X1 = 'UklGRiIAAABXRUJQVlA4IBYAAAAwAQCdASoBAAEADsD+JaQAA3AAAAAA';

    private function __construct() {}

    /** PNG RVB valide de $width x $height pixels noirs. */
    public static function png(int $width = 2, int $height = 3): string
    {
        $rows = str_repeat("\x00" . str_repeat("\x00", $width * 3), $height);

        return "\x89PNG\r\n\x1a\n"
            . self::chunk('IHDR', pack('NNCCCCC', $width, $height, 8, 2, 0, 0, 0))
            . self::chunk('IDAT', (string) gzcompress($rows))
            . self::chunk('IEND', '');
    }

    public static function jpeg(): string
    {
        return base64_decode(self::JPEG_1X1, true);
    }

    public static function webp(): string
    {
        return base64_decode(self::WEBP_1X1, true);
    }

    public static function svg(): string
    {
        return '<?xml version="1.0"?><svg xmlns="http://www.w3.org/2000/svg" width="1" height="1"><script>alert(1)</script></svg>';
    }

    public static function pdf(): string
    {
        return "%PDF-1.4\n1 0 obj<<>>endobj\ntrailer<<>>\n%%EOF\n";
    }

    /** Écrit $bytes dans un fichier temporaire et renvoie son chemin. */
    public static function tempFile(string $bytes): string
    {
        $path = (string) tempnam(sys_get_temp_dir(), 'img');
        file_put_contents($path, $bytes);

        return $path;
    }

    private static function chunk(string $type, string $data): string
    {
        return pack('N', \strlen($data)) . $type . $data . pack('N', crc32($type . $data));
    }
}
