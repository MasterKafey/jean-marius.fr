<?php

declare(strict_types=1);

namespace App\Identity\Domain;

interface AccountRepository
{
    /**
     * @param string $email adresse déjà normalisée (voir Account::normalizeEmail)
     */
    public function ofEmail(string $email): ?Account;

    public function ofId(string $id): ?Account;

    public function save(Account $account): void;
}
