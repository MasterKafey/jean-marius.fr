<?php

declare(strict_types=1);

namespace App\Media\Application;

/**
 * Port : réencode une image déjà contrôlée (type réel, poids, dimensions) pour
 * qu'aucune métadonnée (EXIF, GPS, XMP, commentaires) ne soit publiée. Le format
 * est conservé ; l'orientation EXIF d'un JPEG est appliquée aux pixels avant
 * d'être perdue.
 */
interface ImageSanitizer
{
    /**
     * @param string $mimeType image/jpeg, image/png ou image/webp
     *
     * @throws InvalidUpload si l'image ne se décode pas
     */
    public function sanitize(string $path, string $mimeType): SanitizedImage;
}
