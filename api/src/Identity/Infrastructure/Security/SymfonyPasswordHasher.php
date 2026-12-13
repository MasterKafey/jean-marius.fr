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

    #[\Override]
    public function needsRehash(string $hash): bool
    {
        return $this->hasher->needsRehash($hash);
    }

    /**
     * Calculée une seule fois puis mise en cache : vérifier contre elle coûte
     * autant que vérifier un vrai mot de passe, sans payer un hachage de plus.
     *
     * Le cache survit aux déploiements : si l'algorithme ou le coût changent,
     * l'empreinte en cache n'a plus le coût des vraies, et la durée de réponse
     * trahirait l'existence d'un compte. Elle est alors recalculée.
     */
    #[\Override]
    public function dummyHash(): string
    {
        $hash = $this->cache->get(self::DUMMY_HASH_CACHE_KEY, $this->freshDummyHash(...));
        if (!$this->hasher->needsRehash($hash)) {
            return $hash;
        }
        $this->cache->delete(self::DUMMY_HASH_CACHE_KEY);

        return $this->cache->get(self::DUMMY_HASH_CACHE_KEY, $this->freshDummyHash(...));
    }

    private function freshDummyHash(): string
    {
        return $this->hasher->hash(bin2hex(random_bytes(32)));
    }
}
