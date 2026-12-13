<?php

declare(strict_types=1);

namespace App\Identity\Infrastructure\Http;

use App\Identity\Domain\Account;
use Symfony\Component\RateLimiter\LimiterInterface;
use Symfony\Component\RateLimiter\RateLimit;
use Symfony\Component\RateLimiter\RateLimiterFactoryInterface;

/**
 * Limitation des tentatives de connexion (voir config/packages/rate_limiter.yaml) :
 * - "login_ip" : 20 tentatives par 15 minutes pour une même IP, tous comptes
 *   confondus ; une IPv6 compte pour son /64 (un abonné en reçoit un entier) ;
 * - "login" : 5 par minute pour un même couple IP + e-mail normalisé.
 *
 * Chaque tentative consomme une unité avant la vérification (des requêtes
 * concurrentes ne peuvent pas dépasser le budget), d'abord sur la limite par
 * IP : une IP déjà bloquée n'entame pas le budget du couple. Une connexion
 * réussie remet les deux compteurs à zéro, si bien qu'un succès ne consomme
 * rien au final.
 */
final readonly class LoginThrottle
{
    public function __construct(
        private RateLimiterFactoryInterface $loginLimiter,
        private RateLimiterFactoryInterface $loginIpLimiter,
    ) {}

    public function consume(?string $ip, string $email): RateLimit
    {
        $perIp = $this->ipLimiter($ip)->consume();
        if (!$perIp->isAccepted()) {
            return $perIp;
        }

        return $this->accountLimiter($ip, $email)->consume();
    }

    public function reset(?string $ip, string $email): void
    {
        $this->ipLimiter($ip)->reset();
        $this->accountLimiter($ip, $email)->reset();
    }

    /**
     * Clé de la limite par IP : une IPv4 telle quelle (une IPv4 encapsulée dans
     * une IPv6 aussi), une IPv6 réduite à son préfixe /64.
     */
    public static function ipKey(?string $ip): string
    {
        if (null === $ip) {
            return 'unknown-ip';
        }
        if (false === filter_var($ip, \FILTER_VALIDATE_IP, \FILTER_FLAG_IPV6)) {
            return $ip;
        }
        $packed = (string) inet_pton($ip);
        if (str_starts_with($packed, str_repeat("\0", 10) . "\xff\xff")) {
            return (string) inet_ntop(substr($packed, 12));
        }

        return inet_ntop(substr($packed, 0, 8) . str_repeat("\0", 8)) . '/64';
    }

    private function ipLimiter(?string $ip): LimiterInterface
    {
        return $this->loginIpLimiter->create(self::ipKey($ip));
    }

    private function accountLimiter(?string $ip, string $email): LimiterInterface
    {
        return $this->loginLimiter->create(($ip ?? 'unknown-ip') . '|' . Account::normalizeEmail($email));
    }
}
