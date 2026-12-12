<?php

declare(strict_types=1);

namespace App\Contact\Infrastructure\Http\PublicApi;

use Symfony\Component\RateLimiter\RateLimit;
use Symfony\Component\RateLimiter\RateLimiterFactoryInterface;

/**
 * Limite des envois de contact : CONTACT_RATE_LIMIT par heure et par IP
 * cliente (voir config/packages/rate_limiter.yaml et ClientIp). Seuls les
 * envois qui passent le champ piège et le jeton consomment une unité, y
 * compris ceux que la validation refuse ensuite.
 */
final readonly class ContactThrottle
{
    public function __construct(private RateLimiterFactoryInterface $contactLimiter) {}

    public function consume(?string $ip): RateLimit
    {
        return $this->contactLimiter->create($ip ?? 'unknown-ip')->consume();
    }
}
