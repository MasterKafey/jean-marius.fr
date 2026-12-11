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

    public function testBlogArticleLifecycleMatchesContract(): void
    {
        $owner = $this->token();
        $agent = $this->agentToken();
        $category = $this->blog($owner, 'POST', '/api/admin/categories', ['name' => 'Architecture']);
        $this->assertMatchesContract('/api/admin/categories', 'post', 201);

        $article = $this->blog($agent, 'POST', '/api/admin/articles', ['title' => 'Un article', 'description' => 'Résumé.', 'body' => 'Texte', 'categoryId' => $category['id']]);
        $this->assertMatchesContract('/api/admin/articles', 'post', 201);
        $id = $article['id'];
        self::assertIsString($id);

        $this->blog($agent, 'PUT', '/api/admin/articles/' . $id, ['version' => 1, 'changes' => ['title' => 'Titre']]);
        $this->assertMatchesContract('/api/admin/articles/{id}', 'put');
        $this->blog($agent, 'POST', \sprintf('/api/admin/articles/%s/submit-for-review', $id), ['version' => 2]);
        $this->assertMatchesContract('/api/admin/articles/{id}/submit-for-review', 'post');
        $this->blog($agent, 'POST', \sprintf('/api/admin/articles/%s/back-to-draft', $id), ['version' => 3]);
        $this->assertMatchesContract('/api/admin/articles/{id}/back-to-draft', 'post');
        $this->blog($agent, 'POST', \sprintf('/api/admin/articles/%s/publish', $id), ['version' => 4]);
        $this->assertMatchesContract('/api/admin/articles/{id}/publish', 'post', 403);
        $this->blog($owner, 'POST', \sprintf('/api/admin/articles/%s/publish', $id), ['version' => 4, 'publishedAt' => '2026-12-01T10:00:00+01:00']);
        $this->assertMatchesContract('/api/admin/articles/{id}/publish', 'post');

        $this->blog($agent, 'PUT', '/api/admin/articles/' . $id, ['version' => 5, 'changes' => ['body' => 'Révision']]);
        $this->assertMatchesContract('/api/admin/articles/{id}', 'put');
        $this->blog($agent, 'GET', '/api/admin/articles/' . $id);
        $this->assertMatchesContract('/api/admin/articles/{id}', 'get');
        $this->blog($agent, 'GET', '/api/admin/articles');
        $this->assertMatchesContract('/api/admin/articles', 'get');
        $this->blog($agent, 'POST', \sprintf('/api/admin/articles/%s/revision/approve', $id), ['version' => 6]);
        $this->assertMatchesContract('/api/admin/articles/{id}/revision/approve', 'post', 403);
        $this->blog($owner, 'POST', \sprintf('/api/admin/articles/%s/revision/approve', $id), ['version' => 6]);
        $this->assertMatchesContract('/api/admin/articles/{id}/revision/approve', 'post');

        $this->blog($agent, 'PUT', '/api/admin/articles/' . $id, ['version' => 7, 'changes' => ['body' => 'Autre']]);
        $this->blog($owner, 'POST', \sprintf('/api/admin/articles/%s/revision/reject', $id), ['version' => 8]);
        $this->assertMatchesContract('/api/admin/articles/{id}/revision/reject', 'post');
        $this->blog($agent, 'POST', \sprintf('/api/admin/articles/%s/unpublish', $id), ['version' => 9]);
        $this->assertMatchesContract('/api/admin/articles/{id}/unpublish', 'post', 403);
        $this->blog($owner, 'POST', \sprintf('/api/admin/articles/%s/unpublish', $id), ['version' => 9]);
        $this->assertMatchesContract('/api/admin/articles/{id}/unpublish', 'post');

        $this->blog($owner, 'DELETE', '/api/admin/articles/' . $id, ['version' => 1]);
        $this->assertMatchesContract('/api/admin/articles/{id}', 'delete', 409);
        $this->blog($agent, 'DELETE', '/api/admin/articles/' . $id, ['version' => 10]);
        $this->assertMatchesContract('/api/admin/articles/{id}', 'delete', 403);
        $this->blog($owner, 'DELETE', '/api/admin/articles/' . $id, ['version' => 10]);
        $this->assertMatchesContract('/api/admin/articles/{id}', 'delete', 204);
        $this->blog($owner, 'GET', '/api/admin/articles/' . $id);
        $this->assertMatchesContract('/api/admin/articles/{id}', 'get', 404);
    }

    public function testBlogArticleErrorsMatchContract(): void
    {
        $owner = $this->token();

        $this->blog($owner, 'GET', '/api/admin/articles?status=nope');
        $this->assertMatchesContract('/api/admin/articles', 'get', 422);
        $this->client->request('GET', '/api/admin/articles');
        $this->assertMatchesContract('/api/admin/articles', 'get', 401);
        $this->blog($owner, 'POST', '/api/admin/articles', '{');
        $this->assertMatchesContract('/api/admin/articles', 'post', 400);
        $this->blog($owner, 'POST', '/api/admin/articles', ['title' => '']);
        $this->assertMatchesContract('/api/admin/articles', 'post', 422);

        $article = $this->blog($owner, 'POST', '/api/admin/articles', ['title' => 'Brouillon']);
        $id = $article['id'];
        self::assertIsString($id);
        $this->blog($owner, 'GET', '/api/admin/articles/' . $id);
        $this->assertMatchesContract('/api/admin/articles/{id}', 'get');
        $this->blog($owner, 'PUT', '/api/admin/articles/' . $id, ['version' => 9, 'changes' => []]);
        $this->assertMatchesContract('/api/admin/articles/{id}', 'put', 409);
        $this->blog($owner, 'PUT', '/api/admin/articles/' . $id, ['changes' => []]);
        $this->assertMatchesContract('/api/admin/articles/{id}', 'put', 422);
        $this->blog($owner, 'POST', \sprintf('/api/admin/articles/%s/publish', $id), ['version' => 1]);
        $this->assertMatchesContract('/api/admin/articles/{id}/publish', 'post', 422);
        $this->blog($owner, 'POST', '/api/admin/articles/0190aaaa-0000-7000-8000-000000000000/publish', ['version' => 1]);
        $this->assertMatchesContract('/api/admin/articles/{id}/publish', 'post', 404);
    }

    public function testBlogCategoriesMatchContract(): void
    {
        $owner = $this->token();
        $agent = $this->agentToken();
        $category = $this->blog($agent, 'POST', '/api/admin/categories', ['name' => 'Agents']);
        $id = $category['id'];
        self::assertIsString($id);

        $this->blog($agent, 'POST', '/api/admin/categories', ['name' => 'agents']);
        $this->assertMatchesContract('/api/admin/categories', 'post', 422);
        $this->blog($agent, 'GET', '/api/admin/categories');
        $this->assertMatchesContract('/api/admin/categories', 'get');
        $this->blog($owner, 'PUT', '/api/admin/categories/' . $id, ['name' => 'Agents IA']);
        $this->assertMatchesContract('/api/admin/categories/{id}', 'put');
        $this->blog($agent, 'PUT', '/api/admin/categories/' . $id, ['name' => 'Autre nom']);
        $this->assertMatchesContract('/api/admin/categories/{id}', 'put', 403);
        $this->blog($owner, 'PUT', '/api/admin/categories/0190aaaa-0000-7000-8000-000000000000', ['name' => 'X']);
        $this->assertMatchesContract('/api/admin/categories/{id}', 'put', 404);

        $this->blog($agent, 'POST', '/api/admin/articles', ['title' => 'Classé', 'categoryId' => $id]);
        $this->blog($agent, 'DELETE', '/api/admin/categories/' . $id);
        $this->assertMatchesContract('/api/admin/categories/{id}', 'delete', 403);
        $this->blog($owner, 'DELETE', '/api/admin/categories/' . $id);
        $this->assertMatchesContract('/api/admin/categories/{id}', 'delete', 422);

        $empty = $this->blog($owner, 'POST', '/api/admin/categories', ['name' => 'Vide']);
        self::assertIsString($empty['id']);
        $this->blog($owner, 'DELETE', '/api/admin/categories/' . $empty['id']);
        $this->assertMatchesContract('/api/admin/categories/{id}', 'delete', 204);
    }

    public function testPublicBlogMatchesContract(): void
    {
        $owner = $this->token();
        $category = $this->blog($owner, 'POST', '/api/admin/categories', ['name' => 'Public']);
        $article = $this->blog($owner, 'POST', '/api/admin/articles', ['title' => 'Visible', 'seoTitle' => 'SEO', 'description' => 'Résumé.', 'body' => 'Texte', 'categoryId' => $category['id']]);
        self::assertIsString($article['id']);
        $this->blog($owner, 'POST', \sprintf('/api/admin/articles/%s/publish', $article['id']), ['version' => 1, 'publishedAt' => '2026-12-01T10:00:00+01:00']);

        $this->client->request('GET', '/api/articles');
        $this->assertMatchesContract('/api/articles', 'get');
        $this->client->request('GET', '/api/articles?page=2&category=public');
        $this->assertMatchesContract('/api/articles', 'get');
        $this->client->request('GET', '/api/articles?category=inconnue');
        $this->assertMatchesContract('/api/articles', 'get', 404);
        $this->client->request('GET', '/api/articles?page=0');
        $this->assertMatchesContract('/api/articles', 'get', 422);
        $this->client->request('GET', '/api/articles/visible');
        $this->assertMatchesContract('/api/articles/{slug}', 'get');
        $this->client->request('GET', '/api/articles/absent');
        $this->assertMatchesContract('/api/articles/{slug}', 'get', 404);
        $this->client->request('GET', '/api/categories');
        $this->assertMatchesContract('/api/categories', 'get');
    }

    public function testReviewsMatchContract(): void
    {
        $owner = $this->token();
        $agent = $this->agentToken();

        $review = $this->blog($agent, 'POST', '/api/admin/reviews', ['text' => 'Très bon travail.', 'author' => 'Claire', 'authorRole' => 'CTO', 'source' => 'malt', 'sourceUrl' => 'https://malt.fr/x', 'rating' => 5, 'receivedOn' => '2026-11-02']);
        $this->assertMatchesContract('/api/admin/reviews', 'post', 201);
        $id = $review['id'];
        self::assertIsString($id);
        $this->blog($agent, 'POST', '/api/admin/reviews', ['text' => 'Minimal.', 'author' => 'Paul', 'source' => 'linkedin', 'sourceUrl' => 'https://www.linkedin.com/in/paul']);
        $this->assertMatchesContract('/api/admin/reviews', 'post', 201);
        $this->blog($agent, 'POST', '/api/admin/reviews', ['text' => '', 'author' => 'Paul', 'source' => 'malt', 'rating' => 6]);
        $this->assertMatchesContract('/api/admin/reviews', 'post', 422);
        $this->blog($agent, 'POST', '/api/admin/reviews', '{');
        $this->assertMatchesContract('/api/admin/reviews', 'post', 400);
        $this->client->request('POST', '/api/admin/reviews', content: '{}');
        $this->assertMatchesContract('/api/admin/reviews', 'post', 401);

        $this->blog($agent, 'GET', '/api/admin/reviews');
        $this->assertMatchesContract('/api/admin/reviews', 'get');
        $this->client->request('GET', '/api/admin/reviews');
        $this->assertMatchesContract('/api/admin/reviews', 'get', 401);

        $this->blog($agent, 'PUT', '/api/admin/reviews/' . $id, ['version' => 1, 'changes' => ['rating' => 4]]);
        $this->assertMatchesContract('/api/admin/reviews/{id}', 'put');
        $this->blog($agent, 'PUT', '/api/admin/reviews/' . $id, ['version' => 1, 'changes' => ['rating' => 3]]);
        $this->assertMatchesContract('/api/admin/reviews/{id}', 'put', 409);
        $this->blog($agent, 'PUT', '/api/admin/reviews/' . $id, ['version' => 2, 'changes' => ['rating' => '3']]);
        $this->assertMatchesContract('/api/admin/reviews/{id}', 'put', 422);
        $this->blog($agent, 'PUT', '/api/admin/reviews/0190aaaa-0000-7000-8000-000000000000', ['version' => 1, 'changes' => []]);
        $this->assertMatchesContract('/api/admin/reviews/{id}', 'put', 404);
        $this->blog($agent, 'PUT', '/api/admin/reviews/' . $id, '{');
        $this->assertMatchesContract('/api/admin/reviews/{id}', 'put', 400);

        $this->blog($agent, 'POST', \sprintf('/api/admin/reviews/%s/select', $id));
        $this->assertMatchesContract('/api/admin/reviews/{id}/select', 'post', 403);
        $this->blog($owner, 'POST', \sprintf('/api/admin/reviews/%s/select', $id));
        $this->assertMatchesContract('/api/admin/reviews/{id}/select', 'post');
        $this->blog($agent, 'POST', '/api/admin/reviews/0190aaaa-0000-7000-8000-000000000000/select');
        $this->assertMatchesContract('/api/admin/reviews/{id}/select', 'post', 404);
        $this->blog($agent, 'PUT', '/api/admin/reviews/' . $id, ['version' => 3, 'changes' => ['text' => 'Réécrit.']]);
        $this->assertMatchesContract('/api/admin/reviews/{id}', 'put', 403);
        $this->blog($agent, 'POST', \sprintf('/api/admin/reviews/%s/unselect', $id));
        $this->assertMatchesContract('/api/admin/reviews/{id}/unselect', 'post');
        $this->blog($agent, 'POST', '/api/admin/reviews/0190aaaa-0000-7000-8000-000000000000/unselect');
        $this->assertMatchesContract('/api/admin/reviews/{id}/unselect', 'post', 404);

        $this->blog($agent, 'DELETE', '/api/admin/reviews/' . $id);
        $this->assertMatchesContract('/api/admin/reviews/{id}', 'delete', 403);
        $this->blog($owner, 'DELETE', '/api/admin/reviews/' . $id);
        $this->assertMatchesContract('/api/admin/reviews/{id}', 'delete', 204);
        $this->blog($owner, 'DELETE', '/api/admin/reviews/' . $id);
        $this->assertMatchesContract('/api/admin/reviews/{id}', 'delete', 404);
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

    private function agentToken(): string
    {
        $email = 'agent-' . $this->email;
        self::getContainer()->get(CreateAccount::class)($email, self::PASSWORD, ActorRole::Agent);

        return self::getContainer()->get(Login::class)($email, self::PASSWORD)->token;
    }

    /**
     * @param array<string, mixed>|string|null $body
     *
     * @return array<array-key, mixed>
     */
    private function blog(string $token, string $method, string $path, array|string|null $body = null): array
    {
        $content = \is_array($body) ? json_encode($body, \JSON_THROW_ON_ERROR) : $body;
        $this->client->request($method, $path, server: ['HTTP_AUTHORIZATION' => 'Bearer ' . $token], content: $content);
        $raw = (string) $this->client->getResponse()->getContent();

        $data = '' === $raw ? [] : json_decode($raw, true, flags: \JSON_THROW_ON_ERROR);
        self::assertIsArray($data);

        return $data;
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
