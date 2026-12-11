<?php

declare(strict_types=1);

namespace App\Media\Application;

/**
 * Le fichier envoyé est refusé. Le message, en français, est montré tel quel à
 * l'utilisateur ; l'adaptateur HTTP le traduit en 422 sur le champ "file".
 */
final class InvalidUpload extends \DomainException
{
    public static function tooLarge(): self
    {
        return new self('5 Mo maximum.');
    }

    public static function unsupportedFormat(): self
    {
        return new self('Format accepté : JPEG, PNG ou WebP.');
    }

    public static function tooManyPixels(): self
    {
        return new self('24 mégapixels maximum.');
    }

    public static function missing(): self
    {
        return new self('Choisissez une image.');
    }
}
