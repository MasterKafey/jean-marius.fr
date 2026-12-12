<?php

declare(strict_types=1);

namespace App\Shared\Domain\Revision;

use App\Shared\Domain\Conflict;

/**
 * Jean propose une révision alors qu'une autre attend déjà : l'enregistrer
 * écraserait la révision en attente sans qu'il l'ait relue. Il l'approuve ou
 * la refuse d'abord. L'adaptateur HTTP la traduit en 409 revision_pending.
 */
final class RevisionPending extends Conflict
{
    public const string MESSAGE = 'Une révision est déjà en attente : approuvez-la ou refusez-la d\'abord.';

    public static function create(): self
    {
        return new self(self::MESSAGE);
    }

    public function errorCode(): string
    {
        return 'revision_pending';
    }
}
