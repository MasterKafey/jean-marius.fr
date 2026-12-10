<?php

declare(strict_types=1);

namespace App\Tests\Api\Identity;

use App\Identity\Application\CreateAccount;
use App\Identity\Infrastructure\Http\LoginThrottle;
use App\Shared\Domain\ActorRole;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\Clock\MockClock;

final class LoginTest extends WebTestCase
{
    private const string PASSWORD = 'correct horse battery staple';

    private KernelBrowser $client;
    private string $email;

    protected function setUp(): void
    {
        $this->client = self::createClient();
        // Adresse unique par test : la clé du limiteur (IP + e-mail) ne peut pas
        // être partagée entre tests ni entre workers paratest (cache partagé).
        $this->email = \sprintf('owner-%s@example.test', bin2hex(random_bytes(6)));
        $throttle = self::getContainer()->get(LoginThrottle::class);
        $throttle->reset('127.0.0.1', $this->email);
        $throttle->reset('127.0.0.1', 'unknown-' . $this->email);
    }

    public function testLoginSuccessReturnsTokenAndRole(): void
    {
        $this->createAccount(ActorRole::Owner);
        $clock = self::getContainer()->get(MockClock::class);
        self::assertInstanceOf(MockClock::class, $clock);

        $this->login('  ' . strtoupper($this->email) . ' ', self::PASSWORD);

        self::assertResponseStatusCodeSame(200);
        self::assertResponseHeaderSame('Content-Type', 'application/json');
        self::assertStringContainsString('no-store', (string) $this->client->getResponse()->headers->get('Cache-Control'));
        $data = $this->json();
        self::assertSame(['token', 'expiresAt', 'role'], array_keys($data));
        self::assertIsString($data['token']);
        self::assertMatchesRegularExpression('/^jm_[A-Za-z0-9_-]{43}$/', $data['token']);
        self::assertSame($clock->now()->modify('+12 hours')->format(\DATE_ATOM), $data['expiresAt']);
        self::assertSame('owner', $data['role']);
    }

    public function testAgentLoginReturnsAgentRole(): void
    {
        $this->createAccount(ActorRole::Agent);

        $this->login($this->email, self::PASSWORD);

        self::assertResponseStatusCodeSame(200);
        self::assertSame('agent', $this->json()['role']);
    }

    public function testWrongPassword401(): void
    {
        $this->createAccount(ActorRole::Owner);

        $this->login($this->email, 'wrong password');

        self::assertResponseStatusCodeSame(401);
        self::assertSame(['error' => 'invalid_credentials'], $this->json());
    }

    public function testUnknownEmailIsIndistinguishableFromWrongPassword(): void
    {
        $this->login('unknown-' . $this->email, self::PASSWORD);

        self::assertResponseStatusCodeSame(401);
        self::assertSame(['error' => 'invalid_credentials'], $this->json());
    }

    public function testSixthFailedAttemptInAMinuteIs429(): void
    {
        $this->createAccount(ActorRole::Owner);

        for ($i = 1; $i <= 5; ++$i) {
            $this->login($this->email, 'wrong password');
            self::assertResponseStatusCodeSame(401, \sprintf('attempt %d', $i));
        }
        $this->login(strtoupper($this->email), self::PASSWORD);

        self::assertResponseStatusCodeSame(429);
        self::assertSame(['error' => 'too_many_attempts'], $this->json());
        self::assertGreaterThan(0, (int) $this->client->getResponse()->headers->get('Retry-After'));
    }

    public function testThrottleKeyIncludesTheEmail(): void
    {
        $this->createAccount(ActorRole::Owner);

        for ($i = 1; $i <= 5; ++$i) {
            $this->login('unknown-' . $this->email, 'wrong password');
        }
        $this->login($this->email, self::PASSWORD);

        self::assertResponseStatusCodeSame(200);
    }

    public function testSuccessfulLoginResetsTheFailedAttemptsBudget(): void
    {
        $this->createAccount(ActorRole::Owner);

        for ($i = 1; $i <= 4; ++$i) {
            $this->login($this->email, 'wrong password');
        }
        $this->login($this->email, self::PASSWORD);
        self::assertResponseStatusCodeSame(200);

        for ($i = 1; $i <= 5; ++$i) {
            $this->login($this->email, 'wrong password');
            self::assertResponseStatusCodeSame(401, \sprintf('attempt %d after success', $i));
        }
    }

    public function testMalformedBodyIs400(): void
    {
        $this->client->request('POST', '/api/auth/login', server: ['CONTENT_TYPE' => 'application/json'], content: '{"email": 42}');

        self::assertResponseStatusCodeSame(400);
        self::assertSame(['error' => 'invalid_request'], $this->json());
    }

    public function testInvalidJsonIs400(): void
    {
        $this->client->request('POST', '/api/auth/login', server: ['CONTENT_TYPE' => 'application/json'], content: 'not json');

        self::assertResponseStatusCodeSame(400);
        self::assertSame(['error' => 'invalid_request'], $this->json());
    }

    private function createAccount(ActorRole $role): void
    {
        $createAccount = self::getContainer()->get(CreateAccount::class);
        $createAccount($this->email, self::PASSWORD, $role);
    }

    private function login(string $email, string $password): void
    {
        $this->client->request(
            'POST',
            '/api/auth/login',
            server: ['CONTENT_TYPE' => 'application/json'],
            content: json_encode(['email' => $email, 'password' => $password], \JSON_THROW_ON_ERROR),
        );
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
