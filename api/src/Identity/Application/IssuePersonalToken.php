<?php

declare(strict_types=1);

namespace App\Identity\Application;

use App\Identity\Domain\Account;
use App\Identity\Domain\AccountRepository;
use App\Identity\Domain\ApiToken;
use App\Identity\Domain\ApiTokenKind;
use App\Identity\Domain\ApiTokenRepository;
use App\Shared\Domain\ActorRole;
use Psr\Clock\ClockInterface;

/**
 * Émet un jeton personnel (sans expiration, révocable) pour le compte agent (refusé pour le propriétaire).
 */
final readonly class IssuePersonalToken
{
    public function __construct(
        private AccountRepository $accounts,
        private ApiTokenRepository $tokens,
        private ClockInterface $clock,
    ) {}

    public function __invoke(string $email, string $name): IssuedToken
    {
        $email = Account::normalizeEmail($email);
        $account = $this->accounts->ofEmail($email);
        if (!$account instanceof Account) {
            throw IdentityError::accountNotFound($email);
        }

        if (ActorRole::Agent !== $account->role()) {
            throw IdentityError::personalTokenReservedToAgent();
        }

        [$token, $plain] = ApiToken::issue($account->id(), ApiTokenKind::Personal, $name, $this->clock->now());
        $this->tokens->save($token);

        return IssuedToken::of($token, $plain, $account->role());
    }
}
