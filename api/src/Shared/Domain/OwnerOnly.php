<?php

declare(strict_types=1);

namespace App\Shared\Domain;

/**
 * Règle commune des actions réservées au compte de Jean (rôle owner),
 * utilisable par tout module, révisable ou non.
 */
final class OwnerOnly
{
    private function __construct() {}

    /**
     * @throws Forbidden l'acteur n'est pas Jean
     */
    public static function assert(Actor $actor): void
    {
        if (ActorRole::Owner !== $actor->role) {
            throw Forbidden::ownerOnly();
        }
    }
}
