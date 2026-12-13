<?php

declare(strict_types=1);

namespace App\Tests\Unit\Identity\Application;

use App\Identity\Domain\Account;
use App\Identity\Domain\AccountRepository;

final class InMemoryAccounts implements AccountRepository
{
    public ?Account $account = null;
    public int $saves = 0;

    #[\Override]
    public function ofEmail(string $email): ?Account
    {
        return $this->account?->email() === $email ? $this->account : null;
    }

    #[\Override]
    public function ofId(string $id): ?Account
    {
        return $this->account?->id() === $id ? $this->account : null;
    }

    #[\Override]
    public function save(Account $account): void
    {
        $this->account = $account;
        ++$this->saves;
    }
}
