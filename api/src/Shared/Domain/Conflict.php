<?php

declare(strict_types=1);

namespace App\Shared\Domain;

/**
 * L'état a changé depuis que le client l'a lu (verrou optimiste). L'adaptateur
 * HTTP la traduit en 409 conflict.
 */
abstract class Conflict extends \DomainException {}
