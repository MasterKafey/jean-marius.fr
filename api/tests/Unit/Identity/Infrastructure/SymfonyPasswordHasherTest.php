<?php

declare(strict_types=1);

namespace App\Tests\Unit\Identity\Infrastructure;

use App\Identity\Infrastructure\Security\SymfonyPasswordHasher;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Cache\Adapter\ArrayAdapter;
use Symfony\Component\PasswordHasher\Hasher\PasswordHasherFactory;

final class SymfonyPasswordHasherTest extends TestCase
{
    private ArrayAdapter $cache;

    protected function setUp(): void
    {
        $this->cache = new ArrayAdapter(storeSerialized: false);
    }

    public function testTheDummyHashIsComputedOnceAndCached(): void
    {
        $hasher = $this->hasher(cost: 4);

        $first = $hasher->dummyHash();

        self::assertSame($first, $hasher->dummyHash());
        self::assertFalse($hasher->needsRehash($first));
        self::assertStringStartsWith('$2y$04$', $first);
    }

    /**
     * Après un changement de coût (ou d'algorithme), une empreinte factice
     * restée en cache ne coûterait plus autant à vérifier qu'une vraie : la
     * durée de réponse trahirait l'existence d'un compte. Elle est recalculée.
     */
    public function testACachedDummyHashWithOutdatedParametersIsRecomputed(): void
    {
        $stale = $this->hasher(cost: 4)->dummyHash();

        $hasher = $this->hasher(cost: 5);
        $fresh = $hasher->dummyHash();

        self::assertNotSame($stale, $fresh);
        self::assertStringStartsWith('$2y$05$', $fresh);
        self::assertSame($fresh, $hasher->dummyHash(), 'the recomputed hash replaces the cached one');
        self::assertSame($fresh, $this->hasher(cost: 5)->dummyHash());
    }

    public function testNeedsRehashFollowsTheConfiguredCost(): void
    {
        $hasher = $this->hasher(cost: 5);

        self::assertTrue($hasher->needsRehash(password_hash('x', \PASSWORD_BCRYPT, ['cost' => 4])));
        self::assertFalse($hasher->needsRehash($hasher->hash('x')));
        self::assertTrue($hasher->verify($hasher->hash('x'), 'x'));
    }

    private function hasher(int $cost): SymfonyPasswordHasher
    {
        $factory = new PasswordHasherFactory(['identity' => ['algorithm' => 'bcrypt', 'cost' => $cost]]);

        return new SymfonyPasswordHasher($factory, $this->cache);
    }
}
