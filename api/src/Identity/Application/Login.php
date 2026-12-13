<?php

declare(strict_types=1);

namespace App\Identity\Application;

use App\Identity\Domain\Account;
use App\Identity\Domain\AccountRepository;
use App\Identity\Domain\ApiToken;
use App\Identity\Domain\ApiTokenKind;
use App\Identity\Domain\ApiTokenRepository;
use Psr\Clock\ClockInterface;

/**
 * Échange e-mail + mot de passe contre un jeton de session (12 h).
 *
 * Un compte inconnu et un mauvais mot de passe sont indiscernables : même
 * exception, et une vérification de mot de passe a lieu dans les deux cas
 * (contre une empreinte factice si le compte n'existe pas).
 *
 * Après une vérification réussie, une empreinte calculée avec d'anciens
 * paramètres (algorithme, coût) est remplacée par une empreinte actuelle.
 */
final readonly class Login
{
    private const string SESSION_TOKEN_NAME = 'session';

    public function __construct(
        private AccountRepository $accounts,
        private ApiTokenRepository $tokens,
        private PasswordHasher $passwords,
        private ClockInterface $clock,
    ) {}

    /**
     * @throws InvalidCredentials
     */
    public function __invoke(string $email, #[\SensitiveParameter] string $plainPassword): IssuedToken
    {
        $account = $this->accounts->ofEmail(Account::normalizeEmail($email));
        $valid = $this->passwords->verify($account?->passwordHash() ?? $this->passwords->dummyHash(), $plainPassword);
        if (!$account instanceof Account || !$valid) {
            throw InvalidCredentials::create();
        }
        if ($this->passwords->needsRehash($account->passwordHash())) {
            $account->rehashPassword($this->passwords->hash($plainPassword));
            $this->accounts->save($account);
        }

        [$token, $plain] = ApiToken::issue($account->id(), ApiTokenKind::Session, self::SESSION_TOKEN_NAME, $this->clock->now());
        $this->tokens->save($token);

        return IssuedToken::of($token, $plain, $account->role());
    }
}
