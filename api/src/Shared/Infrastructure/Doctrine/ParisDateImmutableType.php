<?php

declare(strict_types=1);

namespace App\Shared\Infrastructure\Doctrine;

use Doctrine\DBAL\Platforms\AbstractPlatform;
use Doctrine\DBAL\Types\DateImmutableType;

/**
 * Colonne DATE relue a minuit Europe/Paris (le type natif relit a minuit dans le fuseau PHP, UTC ici).
 */
final class ParisDateImmutableType extends DateImmutableType
{
    public const string NAME = 'paris_date_immutable';

    #[\Override]
    public function convertToPHPValue(mixed $value, AbstractPlatform $platform): ?\DateTimeImmutable
    {
        $date = parent::convertToPHPValue($value, $platform);
        if (!$date instanceof \DateTimeImmutable) {
            return null;
        }

        return new \DateTimeImmutable($date->format('Y-m-d'), new \DateTimeZone('Europe/Paris'));
    }
}
