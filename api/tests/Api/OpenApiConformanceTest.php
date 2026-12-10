<?php

declare(strict_types=1);

namespace App\Tests\Api;

use App\Identity\Application\CreateAccount;
use App\Identity\Application\Login;
use App\Identity\Infrastructure\Http\LoginThrottle;
use App\Shared\Domain\ActorRole;
use App\Tests\Support\OpenApiContract;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

/**
 * Les reponses reelles doivent correspondre au contrat commite (api/openapi.json).
 */
final class OpenApiConformanceTest extends WebTestCase
{
    private const string PASSWORD = 'correct horse battery staple';

    private KernelBrowser $client;
    private string $email;

    protected function setUp(): void
    {
        $this->client = self::createClient();
        $this->email = \sprintf('contract-%s@example.test', bin2hex(random_bytes(6)));
        $throttle = self::getContainer()->get(LoginThrottle::class);
        $throttle->reset('127.0.0.1', $this->email);
        $throttle->reset('127.0.0.1', 'unknown-' . $this->email);
    }

    public function testHealthMatchesContract(): void
    {
        $this->client->request('GET', '/api/health');

        $this->assertMatchesContract('/api/health', 'get');
    }

    public function testGetAvailabilityMatchesContract(): void
    {
        $this->client->request('GET', '/api/availability');

        $this->assertMatchesContract('/api/availability', 'get');
    }

    public function testChangeAvailabilitySuccessMatchesContract(): void
    {
        $token = $this->token();

        $this->put(['status' => 'available_from', 'availableFrom' => '2999-01-05', 'message' => 'Dès janvier'], $token);

        $this->assertMatchesContract('/api/admin/availability', 'put');
    }

    public function testChangeAvailabilityWithoutMessageMatchesContract(): void
    {
        $this->put(['status' => 'on_mission'], $this->token());

        $this->assertMatchesContract('/api/admin/availability', 'put');
    }

    public function testChangeAvailabilityViolationsMatchContract(): void
    {
        $this->put(['status' => 'nope', 'availableFrom' => 'hier'], $this->token());

        $this->assertMatchesContract('/api/admin/availability', 'put', 422);
    }

    public function testChangeAvailabilityMalformedBodyMatchesContract(): void
    {
        $this->put([], $this->token(), '{');

        $this->assertMatchesContract('/api/admin/availability', 'put', 400);
    }

    public function testChangeAvailabilityWithoutTokenMatchesContract(): void
    {
        $this->put(['status' => 'available'], null);

        $this->assertMatchesContract('/api/admin/availability', 'put', 401);
    }

    public function testGetSettingsMatchesContract(): void
    {
        $this->client->request('GET', '/api/admin/settings', server: ['HTTP_AUTHORIZATION' => 'Bearer ' . $this->token()]);

        $this->assertMatchesContract('/api/admin/settings', 'get');
    }

    public function testGetSettingsWithoutTokenMatchesContract(): void
    {
        $this->client->request('GET', '/api/admin/settings');

        $this->assertMatchesContract('/api/admin/settings', 'get', 401);
    }

    public function testChangeSettingsSuccessMatchesContract(): void
    {
        $this->putSettings('{"agentCanPublish":true}', $this->token());

        $this->assertMatchesContract('/api/admin/settings', 'put');
    }

    public function testChangeSettingsViolationsMatchContract(): void
    {
        $this->putSettings('{"agentCanPublish":"oui"}', $this->token());

        $this->assertMatchesContract('/api/admin/settings', 'put', 422);
    }

    public function testChangeSettingsMalformedBodyMatchesContract(): void
    {
        $this->putSettings('{', $this->token());

        $this->assertMatchesContract('/api/admin/settings', 'put', 400);
    }

    public function testChangeSettingsWithoutTokenMatchesContract(): void
    {
        $this->putSettings('{"agentCanPublish":true}', null);

        $this->assertMatchesContract('/api/admin/settings', 'put', 401);
    }

    public function testChangeSettingsAsAgentMatchesContract(): void
    {
        $create = self::getContainer()->get(CreateAccount::class);
        $create($this->email, self::PASSWORD, ActorRole::Agent);
        $login = self::getContainer()->get(Login::class);

        $this->putSettings('{"agentCanPublish":true}', $login($this->email, self::PASSWORD)->token);

        $this->assertMatchesContract('/api/admin/settings', 'put', 403);
    }

    public function testLoginSuccessMatchesContract(): void
    {
        $this->createAccount();

        $this->login($this->email, self::PASSWORD);

        $this->assertMatchesContract('/api/auth/login', 'post');
    }

    public function testLoginInvalidCredentialsMatchesContract(): void
    {
        $this->createAccount();

        $this->login($this->email, 'wrong password');

        $this->assertMatchesContract('/api/auth/login', 'post', 401);
    }

    public function testLoginMalformedBodyMatchesContract(): void
    {
        $this->client->request('POST', '/api/auth/login', content: '{');

        $this->assertMatchesContract('/api/auth/login', 'post', 400);
    }

    public function testLoginThrottledMatchesContract(): void
    {
        $this->createAccount();
        for ($attempt = 0; $attempt < 6; ++$attempt) {
            $this->login($this->email, 'wrong password');
        }

        $this->assertMatchesContract('/api/auth/login', 'post', 429);
    }

    public function testMeMatchesContract(): void
    {
        $token = $this->token();

        $this->client->request('GET', '/api/admin/me', server: ['HTTP_AUTHORIZATION' => 'Bearer ' . $token]);

        $this->assertMatchesContract('/api/admin/me', 'get');
    }

    public function testMeWithoutTokenMatchesContract(): void
    {
        $this->client->request('GET', '/api/admin/me');

        $this->assertMatchesContract('/api/admin/me', 'get', 401);
    }

    public function testLogoutMatchesContract(): void
    {
        $token = $this->token();

        $this->client->request('POST', '/api/auth/logout', server: ['HTTP_AUTHORIZATION' => 'Bearer ' . $token]);

        $this->assertMatchesContract('/api/auth/logout', 'post', 204);
    }

    public function testLogoutWithoutTokenMatchesContract(): void
    {
        $this->client->request('POST', '/api/auth/logout');

        $this->assertMatchesContract('/api/auth/logout', 'post', 401);
    }

    private function assertMatchesContract(string $path, string $method, int $status = 200): void
    {
        self::assertResponseStatusCodeSame($status);
        OpenApiContract::assertResponse($path, $method, $status, (string) $this->client->getResponse()->getContent());
    }

    private function createAccount(): void
    {
        $create = self::getContainer()->get(CreateAccount::class);
        $create($this->email, self::PASSWORD, ActorRole::Owner);
    }

    private function token(): string
    {
        $this->createAccount();
        $login = self::getContainer()->get(Login::class);

        return $login($this->email, self::PASSWORD)->token;
    }

    private function login(string $email, string $password): void
    {
        $this->client->request('POST', '/api/auth/login', content: json_encode(['email' => $email, 'password' => $password], \JSON_THROW_ON_ERROR));
    }

    private function putSettings(string $raw, ?string $token): void
    {
        $server = null === $token ? [] : ['HTTP_AUTHORIZATION' => 'Bearer ' . $token];
        $this->client->request('PUT', '/api/admin/settings', server: $server, content: $raw);
    }

    /**
     * @param array<string, mixed> $body
     */
    private function put(array $body, ?string $token, ?string $raw = null): void
    {
        $server = null === $token ? [] : ['HTTP_AUTHORIZATION' => 'Bearer ' . $token];
        $this->client->request('PUT', '/api/admin/availability', server: $server, content: $raw ?? json_encode($body, \JSON_THROW_ON_ERROR));
    }
}
