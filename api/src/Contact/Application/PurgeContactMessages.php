<?php

declare(strict_types=1);

namespace App\Contact\Application;

/**
 * Efface les messages reçus il y a plus de 12 mois (durée de conservation
 * annoncée au visiteur). Lancée chaque jour par un cron, sans acteur : la
 * purge n'est pas une action de Jean et n'est pas auditée.
 */
final readonly class PurgeContactMessages
{
    /** Durée de conservation annoncée sous le formulaire de contact. */
    public const string RETENTION = '-12 months';

    /**
     * @param string $retention décalage relatif (DateTimeImmutable::modify) : un message reçu avant now + $retention est effacé
     */
    public function __construct(public string $retention = self::RETENTION) {}
}
