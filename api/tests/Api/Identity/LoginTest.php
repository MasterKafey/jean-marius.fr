<?php

declare(strict_types=1);

namespace App\Tests\Api\Identity;

use App\Identity\Application\CreateAccount;
use App\Identity\Application\PasswordHasher;
use App\Identity\Domain\Account;
use App\Identity\Domain\AccountRepository;
use App\Shared\Domain\ActorRole;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\Clock\MockClock;

final class LoginTest extends WebTestCase
{
    private const string PASSWORD = 'correct horse battery staple';
    private const string PROXY_KEY = 'dev-only-secret';

    private KernelBrowser $client;
    private string $email;
    private string $ip;

    protected function setUp(): void
    {
        $this->client = self::createClient();
        // Adresse et IP uniques par test : les clés des limiteurs (IP + e-mail,
        // IP seule) ne peuvent pas être partagées entre tests ni entre workers
        // paratest (cache partagé). L'IP passe par X-Client-Ip, comme en prod.
        $this->email = \sprintf('owner-%s@example.test', bin2hex(random_bytes(6)));
        $this->ip = $this->randomIpv6Prefix() . '::1';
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

    /**
     * Limite du couple IP + e-mail : 5 tentatives par minute. Les 5 échecs de
     * l'IP A épuisent le budget du couple (A, compte), pas celui de (B, compte).
     */
    public function testFailuresFromOneIpDoNotBlockASuccessfulLoginFromAnother(): void
    {
        $this->createAccount(ActorRole::Owner);

        for ($i = 1; $i <= 5; ++$i) {
            $this->login($this->email, 'wrong password');
            self::assertResponseStatusCodeSame(401, \sprintf('attempt %d from A', $i));
        }
        $this->login($this->email, self::PASSWORD);
        self::assertResponseStatusCodeSame(429, 'A is throttled for this account');

        $this->login($this->email, self::PASSWORD, $this->randomIpv6Prefix() . '::1');

        self::assertResponseStatusCodeSame(200);
    }

    public function testTheForwardedIpIsIgnoredWithoutTheProxyKey(): void
    {
        $this->createAccount(ActorRole::Owner);
        $server = ['CONTENT_TYPE' => 'application/json', 'REMOTE_ADDR' => $this->randomIpv6Prefix() . '::1'];
        $body = json_encode(['email' => $this->email, 'password' => 'wrong password'], \JSON_THROW_ON_ERROR);

        // Une IP forgée différente à chaque tentative : sans la clé, seule
        // l'IP de la requête compte, et le budget du couple s'épuise.
        for ($i = 1; $i <= 5; ++$i) {
            $this->client->request('POST', '/api/auth/login', server: $server + ['HTTP_X_CLIENT_IP' => $this->randomIpv6Prefix() . '::1'], content: $body);
            self::assertResponseStatusCodeSame(401, \sprintf('attempt %d', $i));
        }
        $this->client->request('POST', '/api/auth/login', server: $server + ['HTTP_X_CLIENT_IP' => $this->randomIpv6Prefix() . '::1'], content: $body);

        self::assertResponseStatusCodeSame(429);
    }

    /**
     * Limite par IP : 20 tentatives par 15 minutes, tous comptes confondus.
     */
    public function testAnIpIsLimitedToTwentyAttemptsAcrossAccounts(): void
    {
        $this->createAccount(ActorRole::Owner);

        for ($i = 1; $i <= 20; ++$i) {
            $this->login(\sprintf('unknown-%d-%s', $i, $this->email), 'wrong password');
            self::assertResponseStatusCodeSame(401, \sprintf('attempt %d', $i));
        }
        $this->login($this->email, self::PASSWORD);

        self::assertResponseStatusCodeSame(429);
        self::assertSame(['error' => 'too_many_attempts'], $this->json());
        $retryAfter = (int) $this->client->getResponse()->headers->get('Retry-After');
        self::assertGreaterThan(60, $retryAfter);
        // 15 min, plus une seconde au plus : l'échéance du limiteur est arrondie à la
        // seconde supérieure, alors que time() tronque.
        self::assertLessThanOrEqual(901, $retryAfter);
    }

    public function testIpv6AddressesOfTheSameSlash64ShareTheIpQuota(): void
    {
        $this->createAccount(ActorRole::Owner);
        $prefix = $this->randomIpv6Prefix();

        // Une adresse différente du même /64 à chaque tentative.
        for ($i = 1; $i <= 20; ++$i) {
            $this->login(\sprintf('unknown-%d-%s', $i, $this->email), 'wrong password', \sprintf('%s::%x', $prefix, $i));
            self::assertResponseStatusCodeSame(401, \sprintf('attempt %d', $i));
        }
        $this->login($this->email, self::PASSWORD, $prefix . ':ffff:ffff:ffff:ffff');
        self::assertResponseStatusCodeSame(429, 'same /64');

        $this->login($this->email, self::PASSWORD, $this->randomIpv6Prefix() . '::1');

        self::assertResponseStatusCodeSame(200, 'another /64');
    }

    public function testSuccessfulLoginResetsTheIpBudget(): void
    {
        $this->createAccount(ActorRole::Owner);

        for ($i = 1; $i <= 19; ++$i) {
            $this->login(\sprintf('unknown-%d-%s', $i, $this->email), 'wrong password');
        }
        $this->login($this->email, self::PASSWORD);
        self::assertResponseStatusCodeSame(200);

        for ($i = 1; $i <= 5; ++$i) {
            $this->login(\sprintf('other-%d-%s', $i, $this->email), 'wrong password');
            self::assertResponseStatusCodeSame(401, \sprintf('attempt %d after success', $i));
        }
    }

    public function testLoginRehashesAPasswordHashedWithOutdatedParameters(): void
    {
        $outdated = password_hash(self::PASSWORD, \PASSWORD_BCRYPT, ['cost' => 5]);
        $this->accounts()->save(Account::register($this->email, $outdated, ActorRole::Owner, new \DateTimeImmutable()));
        $passwords = self::getContainer()->get(PasswordHasher::class);
        self::assertTrue($passwords->needsRehash($outdated));

        $this->login($this->email, self::PASSWORD);

        self::assertResponseStatusCodeSame(200);
        self::getContainer()->get(EntityManagerInterface::class)->clear();
        $stored = $this->account()->passwordHash();
        self::assertNotSame($outdated, $stored);
        self::assertFalse($passwords->needsRehash($stored));
        self::assertTrue($passwords->verify($stored, self::PASSWORD));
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

    private function login(string $email, string $password, ?string $ip = null): void
    {
        $this->client->request(
            'POST',
            '/api/auth/login',
            server: [
                'CONTENT_TYPE' => 'application/json',
                'HTTP_X_CLIENT_IP' => $ip ?? $this->ip,
                'HTTP_X_CONTACT_PROXY_KEY' => self::PROXY_KEY,
            ],
            content: json_encode(['email' => $email, 'password' => $password], \JSON_THROW_ON_ERROR),
        );
    }

    /**
     * Un /64 aléatoire du préfixe de documentation 2001:db8::/32 : un quota par
     * IP neuf à chaque appel.
     */
    private function randomIpv6Prefix(): string
    {
        return \sprintf('2001:db8:%x:%x', random_int(0, 0xFFFF), random_int(0, 0xFFFF));
    }

    private function accounts(): AccountRepository
    {
        return self::getContainer()->get(AccountRepository::class);
    }

    private function account(): Account
    {
        $account = $this->accounts()->ofEmail($this->email);
        self::assertInstanceOf(Account::class, $account);

        return $account;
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
