<?php

declare(strict_types=1);

namespace App\Tests\Unit\Identity\Application;

use App\Identity\Domain\ApiToken;
use App\Identity\Domain\ApiTokenRepository;

final class InMemoryTokens implements ApiTokenRepository
{
    /** @var list<ApiToken> */
    public array $saved = [];

    /** @var list<\DateTimeImmutable> */
    public array $purgedAt = [];

    #[\Override]
    public function ofHash(string $tokenHash): ?ApiToken
    {
        return null;
    }

    #[\Override]
    public function ofId(string $id): ?ApiToken
    {
        return null;
    }

    #[\Override]
    public function save(ApiToken $token): void
    {
        $this->saved[] = $token;
    }

    #[\Override]
    public function deleteExpired(\DateTimeImmutable $now): int
    {
        $this->purgedAt[] = $now;
        $kept = array_values(array_filter(
            $this->saved,
            static fn(ApiToken $token): bool => !$token->expiresAt() instanceof \DateTimeImmutable || $now < $token->expiresAt(),
        ));
        $deleted = \count($this->saved) - \count($kept);
        $this->saved = $kept;

        return $deleted;
    }
}
