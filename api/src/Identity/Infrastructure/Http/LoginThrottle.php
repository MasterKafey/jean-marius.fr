<?php

declare(strict_types=1);

namespace App\Identity\Infrastructure\Http;

use App\Identity\Domain\Account;
use Symfony\Component\RateLimiter\LimiterInterface;
use Symfony\Component\RateLimiter\RateLimit;
use Symfony\Component\RateLimiter\RateLimiterFactoryInterface;

/**
 * Limitation des tentatives de connexion : 5 par minute pour un même couple
 * IP + e-mail normalisé (voir config/packages/rate_limiter.yaml).
 *
 * Chaque tentative consomme une unité avant la vérification (des requêtes
 * concurrentes ne peuvent pas dépasser le budget) ; une connexion réussie
 * remet le compteur à zéro, si bien qu'un succès ne consomme rien au final.
 */
final readonly class LoginThrottle
{
    public function __construct(private RateLimiterFactoryInterface $loginLimiter) {}

    public function consume(?string $ip, string $email): RateLimit
    {
        return $this->limiter($ip, $email)->consume();
    }

    public function reset(?string $ip, string $email): void
    {
        $this->limiter($ip, $email)->reset();
    }

    private function limiter(?string $ip, string $email): LimiterInterface
    {
        return $this->loginLimiter->create(($ip ?? 'unknown-ip') . '|' . Account::normalizeEmail($email));
    }
}
