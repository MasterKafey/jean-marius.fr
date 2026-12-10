<?php

declare(strict_types=1);

namespace App\Tests\Api\Identity;

use App\Identity\Application\CreateAccount;
use App\Identity\Application\IssuePersonalToken;
use App\Identity\Application\IssuedToken;
use App\Identity\Application\Login;
use App\Identity\Application\RevokeToken;
use App\Shared\Domain\ActorRole;
use Doctrine\DBAL\Connection;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\Clock\MockClock;

final class TokenAccessTest extends WebTestCase
{
    private const string PASSWORD = 'correct horse battery staple';

    private KernelBrowser $client;
    private string $email;

    protected function setUp(): void
    {
        $this->client = self::createClient();
        $this->email = \sprintf('user-%s@example.test', bin2hex(random_bytes(6)));
    }

    public function testMeWithoutToken401(): void
    {
        $this->client->request('GET', '/api/admin/me');

        $this->assertUnauthorized();
    }

    public function testMeWithUnknownToken401(): void
    {
        $this->me('jm_' . str_repeat('A', 43));

        $this->assertUnauthorized();
    }

    public function testMeWithSessionToken200(): void
    {
        $accountId = $this->createAccount(ActorRole::Owner);
        $issued = $this->sessionToken();

        $this->me($issued->token);

        self::assertResponseStatusCodeSame(200);
        self::assertSame(['id' => $accountId, 'email' => $this->email, 'role' => 'owner'], $this->json());
        self::assertStringContainsString('no-store', (string) $this->client->getResponse()->headers->get('Cache-Control'));
    }

    public function testTokenOfADeletedAccount401(): void
    {
        $accountId = $this->createAccount(ActorRole::Owner);
        $issued = $this->sessionToken();
        $connection = self::getContainer()->get(Connection::class);
        // La clé étrangère interdit désormais ce cas ; on la lève le temps du
        // test (DDL transactionnel de PostgreSQL : annulé avec la transaction du test)
        // pour garder la défense du TokenHandler couverte.
        $connection->executeStatement('ALTER TABLE api_tokens DROP CONSTRAINT fk_api_tokens_account_id');
        $connection->delete('accounts', ['id' => $accountId]);
        // Le compte ne doit pas rester servi par la carte d'identité de l'ORM.
        self::getContainer()->get(EntityManagerInterface::class)->clear();

        $this->me($issued->token);

        $this->assertUnauthorized();
    }

    public function testAgentReachesAdminArea(): void
    {
        $accountId = $this->createAccount(ActorRole::Agent);
        $issued = $this->sessionToken();

        $this->me($issued->token);

        self::assertResponseStatusCodeSame(200);
        self::assertSame(['id' => $accountId, 'email' => $this->email, 'role' => 'agent'], $this->json());
    }

    public function testExpiredSessionToken401(): void
    {
        $this->createAccount(ActorRole::Owner);
        $issued = $this->sessionToken();
        $clock = self::getContainer()->get(MockClock::class);
        self::assertInstanceOf(MockClock::class, $clock);

        $clock->modify('+12 hours +1 second');
        $this->me($issued->token);

        $this->assertUnauthorized();
    }

    public function testRevokedPersonalToken401(): void
    {
        $this->createAccount(ActorRole::Agent);
        $issue = self::getContainer()->get(IssuePersonalToken::class);
        $revoke = self::getContainer()->get(RevokeToken::class);
        $issued = $issue($this->email, 'ci');
        self::assertNull($issued->expiresAt);

        $revoke($issued->id);
        $this->me($issued->token);

        $this->assertUnauthorized();
    }

    public function testPersonalTokenStillWorksFarInTheFuture(): void
    {
        $this->createAccount(ActorRole::Agent);
        $issue = self::getContainer()->get(IssuePersonalToken::class);
        $clock = self::getContainer()->get(MockClock::class);
        self::assertInstanceOf(MockClock::class, $clock);
        $issued = $issue($this->email, 'ci');

        $clock->modify('+10 years');
        $this->me($issued->token);

        self::assertResponseStatusCodeSame(200);
    }

    public function testLogoutRevokesToken(): void
    {
        $this->createAccount(ActorRole::Owner);
        $issued = $this->sessionToken();

        $this->client->request('POST', '/api/auth/logout', server: ['HTTP_AUTHORIZATION' => 'Bearer ' . $issued->token]);
        self::assertResponseStatusCodeSame(204);

        $this->me($issued->token);
        $this->assertUnauthorized();
    }

    public function testLogoutWithoutToken401(): void
    {
        $this->client->request('POST', '/api/auth/logout');

        $this->assertUnauthorized();
    }

    private function createAccount(ActorRole $role): string
    {
        $createAccount = self::getContainer()->get(CreateAccount::class);

        return $createAccount($this->email, self::PASSWORD, $role);
    }

    private function sessionToken(): IssuedToken
    {
        $login = self::getContainer()->get(Login::class);

        return $login($this->email, self::PASSWORD);
    }

    private function me(string $token): void
    {
        $this->client->request('GET', '/api/admin/me', server: ['HTTP_AUTHORIZATION' => 'Bearer ' . $token]);
    }

    private function assertUnauthorized(): void
    {
        self::assertResponseStatusCodeSame(401);
        self::assertResponseHeaderSame('Content-Type', 'application/json');
        self::assertSame(['error' => 'unauthorized'], $this->json());
    }

    /**
     * @return array<mixed>
     */
    private function json(): array
    {
        $data = json_decode((string) $this->client->getResponse()->getContent(), true, flags: \JSON_THROW_ON_ERROR);
        self::assertIsArray($data);

        return $data;
    }
}
