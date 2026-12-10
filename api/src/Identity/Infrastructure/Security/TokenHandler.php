<?php

declare(strict_types=1);

namespace App\Identity\Infrastructure\Security;

use App\Identity\Domain\Account;
use App\Identity\Domain\AccountRepository;
use App\Identity\Domain\ApiToken;
use App\Identity\Domain\ApiTokenRepository;
use Psr\Clock\ClockInterface;
use Symfony\Component\Security\Core\Exception\BadCredentialsException;
use Symfony\Component\Security\Http\AccessToken\AccessTokenHandlerInterface;
use Symfony\Component\Security\Http\Authenticator\Passport\Badge\UserBadge;

/**
 * Résout un jeton « Authorization: Bearer jm_… » : recherche par empreinte
 * SHA-256, puis contrôle révocation et expiration sur l'horloge injectée.
 */
final readonly class TokenHandler implements AccessTokenHandlerInterface
{
    public function __construct(
        private ApiTokenRepository $tokens,
        private AccountRepository $accounts,
        private ClockInterface $clock,
    ) {}

    #[\Override]
    public function getUserBadgeFrom(#[\SensitiveParameter] string $accessToken): UserBadge
    {
        $token = $this->tokens->ofHash(ApiToken::hashOf($accessToken));
        if (!$token instanceof ApiToken || !$token->isUsable($this->clock->now())) {
            throw new BadCredentialsException('Invalid access token.');
        }

        $account = $this->accounts->ofId($token->accountId());
        if (!$account instanceof Account) {
            throw new BadCredentialsException('Invalid access token.');
        }

        $user = new SecurityUser($account->id(), $account->email(), $account->role(), $token->id());

        return new UserBadge($user->getUserIdentifier(), static fn(): SecurityUser => $user);
    }
}
