<?php

declare(strict_types=1);

namespace App\Shared\Infrastructure\Http;

/**
 * Le corps de la requête n'est pas un objet JSON exploitable. JsonErrorListener
 * la traduit en 400 invalid_request.
 */
final class InvalidJsonBody extends \RuntimeException {}
