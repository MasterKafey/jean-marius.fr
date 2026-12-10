<?php

declare(strict_types=1);

namespace App\Tests\Unit\Identity\Application;

use App\Identity\Domain\ApiToken;
use App\Identity\Domain\ApiTokenRepository;

final class InMemoryTokens implements ApiTokenRepository
{
    /** @var list<ApiToken> */
    public array $saved = [];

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
}
