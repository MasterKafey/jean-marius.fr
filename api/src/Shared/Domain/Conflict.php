<?php

declare(strict_types=1);

namespace App\Shared\Domain;

/**
 * L'état a changé depuis que le client l'a lu (verrou optimiste), ou la
 * demande écraserait un état que personne n'a relu. L'adaptateur HTTP la
 * traduit en 409, avec le code errorCode().
 */
abstract class Conflict extends \DomainException
{
    public function errorCode(): string
    {
        return 'conflict';
    }
}
