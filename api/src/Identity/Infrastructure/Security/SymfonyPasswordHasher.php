<?php

declare(strict_types=1);

namespace App\Identity\Infrastructure\Security;

use App\Identity\Application\PasswordHasher;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\PasswordHasher\Hasher\PasswordHasherFactoryInterface;
use Symfony\Component\PasswordHasher\PasswordHasherInterface;
use Symfony\Contracts\Cache\CacheInterface;

/**
 * Hacheur "identity" (algorithme "auto", voir security.yaml).
 */
final readonly class SymfonyPasswordHasher implements PasswordHasher
{
    private const string HASHER = 'identity';
    private const string DUMMY_HASH_CACHE_KEY = 'identity.dummy_password_hash';

    private PasswordHasherInterface $hasher;

    public function __construct(
        PasswordHasherFactoryInterface $factory,
        #[Autowire(service: 'cache.app')]
        private CacheInterface $cache,
    ) {
        $this->hasher = $factory->getPasswordHasher(self::HASHER);
    }

    #[\Override]
    public function hash(#[\SensitiveParameter] string $plainPassword): string
    {
        return $this->hasher->hash($plainPassword);
    }

    #[\Override]
    public function verify(string $hash, #[\SensitiveParameter] string $plainPassword): bool
    {
        return $this->hasher->verify($hash, $plainPassword);
    }

    /**
     * Calculée une seule fois puis mise en cache : vérifier contre elle coûte
     * autant que vérifier un vrai mot de passe, sans payer un hachage de plus.
     */
    #[\Override]
    public function dummyHash(): string
    {
        return $this->cache->get(self::DUMMY_HASH_CACHE_KEY, fn(): string => $this->hasher->hash(bin2hex(random_bytes(32))));
    }
}
