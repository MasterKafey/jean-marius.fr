<?php

declare(strict_types=1);

namespace App\Identity\Application;

use App\Identity\Domain\Account;
use App\Identity\Domain\AccountRepository;
use App\Shared\Domain\ActorRole;
use Psr\Clock\ClockInterface;

final readonly class CreateAccount
{
    public function __construct(
        private AccountRepository $accounts,
        private PasswordHasher $passwords,
        private ClockInterface $clock,
    ) {}

    /**
     * @return string identifiant du compte créé
     */
    public function __invoke(string $email, #[\SensitiveParameter] string $plainPassword, ActorRole $role): string
    {
        if ('' === $plainPassword) {
            throw IdentityError::emptyPassword();
        }

        $email = Account::normalizeEmail($email);
        if ($this->accounts->ofEmail($email) instanceof Account) {
            throw IdentityError::emailAlreadyUsed($email);
        }

        $account = Account::register($email, $this->passwords->hash($plainPassword), $role, $this->clock->now());
        $this->accounts->save($account);

        return $account->id();
    }
}
