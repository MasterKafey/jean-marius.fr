<?php

declare(strict_types=1);

namespace App\Shared\Domain;

/**
 * La ressource demandée n'existe pas. L'adaptateur HTTP la traduit en 404
 * not_found, sans dépendre du module qui la lève.
 */
abstract class NotFound extends \DomainException {}
