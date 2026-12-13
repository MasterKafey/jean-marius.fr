<?php

declare(strict_types=1);

namespace App\Identity\Application;

use App\Identity\Domain\ApiTokenRepository;
use Psr\Clock\ClockInterface;

/**
 * Supprime les jetons expirés : les jetons de session (12 h) s'accumulent à
 * chaque connexion. Les jetons personnels, sans expiration, restent.
 */
final readonly class PurgeExpiredTokens
{
    public function __construct(
        private ApiTokenRepository $tokens,
        private ClockInterface $clock,
    ) {}

    /**
     * @return int nombre de jetons supprimés
     */
    public function __invoke(): int
    {
        return $this->tokens->deleteExpired($this->clock->now());
    }
}
