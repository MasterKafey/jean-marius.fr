<?php

declare(strict_types=1);

namespace App\Identity\Domain;

interface ApiTokenRepository
{
    /**
     * Recherche par empreinte SHA-256 (voir ApiToken::hashOf) : le jeton en
     * clair n'est jamais stocké ni comparé.
     */
    public function ofHash(string $tokenHash): ?ApiToken;

    public function ofId(string $id): ?ApiToken;

    public function save(ApiToken $token): void;
}
