<?php

declare(strict_types=1);

namespace App\Identity\Application;

use App\Identity\Domain\Account;
use App\Identity\Domain\AccountRepository;
use App\Shared\Domain\Actor;

/**
 * Acteur (identifiant et rôle) du compte qui porte cet e-mail, pour les
 * outils qui agissent au nom d'un compte existant (ex. le jeu de données e2e).
 */
final readonly class ActorOfEmail
{
    public function __construct(
        private AccountRepository $accounts,
    ) {}

    public function __invoke(string $email): ?Actor
    {
        $account = $this->accounts->ofEmail(Account::normalizeEmail($email));

        return $account instanceof Account ? $account->actor() : null;
    }
}
