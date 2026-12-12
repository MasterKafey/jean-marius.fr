<?php

declare(strict_types=1);

namespace App\Contact\Infrastructure\Http\PublicApi;

use Symfony\Component\RateLimiter\RateLimit;
use Symfony\Component\RateLimiter\RateLimiterFactoryInterface;

/**
 * Limites par IP cliente (voir config/packages/rate_limiter.yaml et ClientIp) :
 * - envois : CONTACT_RATE_LIMIT par heure. Seuls les envois qui passent le
 *   champ piège et le jeton consomment une unité, y compris ceux que la
 *   validation refuse ensuite ;
 * - défis ALTCHA : 60 par heure, une limite légère contre la génération de
 *   défis en masse.
 */
final readonly class ContactThrottle
{
    public function __construct(
        private RateLimiterFactoryInterface $contactLimiter,
        private RateLimiterFactoryInterface $contactChallengeLimiter,
    ) {}

    public function consume(?string $ip): RateLimit
    {
        return $this->contactLimiter->create($ip ?? 'unknown-ip')->consume();
    }

    public function consumeChallenge(?string $ip): RateLimit
    {
        return $this->contactChallengeLimiter->create($ip ?? 'unknown-ip')->consume();
    }
}
