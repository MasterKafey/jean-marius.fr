<?php

declare(strict_types=1);

namespace App\Contact\Infrastructure\Http\PublicApi;

use Psr\Clock\ClockInterface;
use Symfony\Component\DependencyInjection\Attribute\Autowire;

/**
 * Jeton du formulaire de contact : « <émission>.<signature> », l'instant
 * d'émission (secondes Unix) signé en HMAC-SHA256 avec kernel.secret, en
 * base64url sans remplissage. Il est accepté de 3 secondes (un robot remplit
 * le formulaire plus vite) à 2 heures après son émission.
 */
final readonly class FormToken
{
    public const int MIN_AGE = 3;
    public const int MAX_AGE = 2 * 3600;

    private const string PURPOSE = 'contact-form-token|';

    public function __construct(
        #[Autowire(param: 'kernel.secret')]
        private string $secret,
        private ClockInterface $clock,
    ) {}

    public function issue(): string
    {
        $issuedAt = $this->clock->now()->getTimestamp();

        return $issuedAt . '.' . $this->sign($issuedAt);
    }

    public function isValid(string $token): bool
    {
        if (1 !== preg_match('/^(0|[1-9]\d{0,11})\.([A-Za-z0-9_-]{43})$/D', $token, $parts)) {
            return false;
        }
        $issuedAt = (int) $parts[1];
        if (!hash_equals($this->sign($issuedAt), $parts[2])) {
            return false;
        }
        $age = $this->clock->now()->getTimestamp() - $issuedAt;

        return $age >= self::MIN_AGE && $age <= self::MAX_AGE;
    }

    private function sign(int $issuedAt): string
    {
        $mac = hash_hmac('sha256', self::PURPOSE . $issuedAt, $this->secret, true);

        return rtrim(strtr(base64_encode($mac), '+/', '-_'), '=');
    }
}
