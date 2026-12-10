<?php

declare(strict_types=1);

namespace App\Identity\Application;

use App\Identity\Domain\ApiToken;
use App\Identity\Domain\ApiTokenRepository;
use Psr\Clock\ClockInterface;

final readonly class RevokeToken
{
    public function __construct(
        private ApiTokenRepository $tokens,
        private ClockInterface $clock,
    ) {}

    public function __invoke(string $tokenId): void
    {
        $token = $this->tokens->ofId($tokenId);
        if (!$token instanceof ApiToken) {
            throw IdentityError::tokenNotFound($tokenId);
        }

        $token->revoke($this->clock->now());
        $this->tokens->save($token);
    }
}
