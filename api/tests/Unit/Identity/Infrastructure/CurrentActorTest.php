<?php

declare(strict_types=1);

namespace App\Tests\Unit\Identity\Infrastructure;

use App\Identity\Infrastructure\Security\CurrentActor;
use App\Identity\Infrastructure\Security\SecurityUser;
use App\Shared\Domain\ActorRole;
use PHPUnit\Framework\TestCase;
use Symfony\Bundle\SecurityBundle\Security;
use Symfony\Component\DependencyInjection\ServiceLocator;
use Symfony\Component\Security\Core\Authentication\Token\Storage\TokenStorage;
use Symfony\Component\Security\Http\Authenticator\Token\PostAuthenticationToken;

final class CurrentActorTest extends TestCase
{
    private TokenStorage $tokenStorage;
    private CurrentActor $currentActor;

    protected function setUp(): void
    {
        $this->tokenStorage = new TokenStorage();
        $this->currentActor = new CurrentActor(new Security(new ServiceLocator([
            'security.token_storage' => fn(): TokenStorage => $this->tokenStorage,
        ])));
    }

    public function testReturnsTheActorOfTheAuthenticatedUser(): void
    {
        $user = new SecurityUser('0193b8a0-0000-7000-8000-000000000001', 'agent@example.test', ActorRole::Agent, 'token-id');
        $this->tokenStorage->setToken(new PostAuthenticationToken($user, 'api_admin', $user->getRoles()));

        $actor = $this->currentActor->get();

        self::assertSame('0193b8a0-0000-7000-8000-000000000001', $actor->accountId);
        self::assertSame(ActorRole::Agent, $actor->role);
    }

    public function testFailsWithoutAuthenticatedUser(): void
    {
        $this->expectException(\LogicException::class);

        $this->currentActor->get();
    }
}
