<?php

declare(strict_types=1);

namespace App\Tests\Api;

use App\Identity\Application\CreateAccount;
use App\Identity\Application\Login;
use App\Shared\Domain\ActorRole;
use App\Tests\Support\AltchaSolver;
use App\Tests\Support\OpenApiContract;
use Doctrine\DBAL\Connection;
use Doctrine\DBAL\DriverManager;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\Clock\MockClock;
use Symfony\Component\Uid\Uuid;

/**
 * Les reponses reelles doivent correspondre au contrat commite (api/openapi.json).
 */
final class OpenApiConformanceTest extends WebTestCase
{
    private const string PASSWORD = 'correct horse battery staple';

    private KernelBrowser $client;
    private string $email;
    private ?string $loginIp = null;

    protected function setUp(): void
    {
        $this->client = self::createClient();
        $this->email = \sprintf('contract-%s@example.test', bin2hex(random_bytes(6)));
    }

    public function testHealthMatchesContract(): void
    {
        $this->client->request('GET', '/api/health');

        $this->assertMatchesContract('/api/health', 'get');
    }

    public function testDegradedHealthMatchesContract(): void
    {
        $this->client->getContainer()->set('doctrine.dbal.default_connection', DriverManager::getConnection([
            'driver' => 'pdo_pgsql',
            'host' => '127.0.0.1',
            'port' => 1,
            'serverVersion' => '17',
        ]));
        $this->client->request('GET', '/api/health');

        $this->assertMatchesContract('/api/health', 'get', 503);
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

        $this->blog($agent, 'POST', \sprintf('/api/admin/reviews/%s/select', $id), ['version' => 2]);
        $this->assertMatchesContract('/api/admin/reviews/{id}/select', 'post', 403);
        $this->blog($owner, 'POST', \sprintf('/api/admin/reviews/%s/select', $id), ['version' => 1]);
        $this->assertMatchesContract('/api/admin/reviews/{id}/select', 'post', 409);
        $this->blog($owner, 'POST', \sprintf('/api/admin/reviews/%s/select', $id), []);
        $this->assertMatchesContract('/api/admin/reviews/{id}/select', 'post', 422);
        $this->blog($owner, 'POST', \sprintf('/api/admin/reviews/%s/select', $id), '{');
        $this->assertMatchesContract('/api/admin/reviews/{id}/select', 'post', 400);
        $this->blog($owner, 'POST', \sprintf('/api/admin/reviews/%s/select', $id), ['version' => 2]);
        $this->assertMatchesContract('/api/admin/reviews/{id}/select', 'post');
        $this->blog($agent, 'POST', '/api/admin/reviews/0190aaaa-0000-7000-8000-000000000000/select', ['version' => 1]);
        $this->assertMatchesContract('/api/admin/reviews/{id}/select', 'post', 404);
        $this->blog($agent, 'PUT', '/api/admin/reviews/' . $id, ['version' => 3, 'changes' => ['text' => 'Réécrit.']]);
        $this->assertMatchesContract('/api/admin/reviews/{id}', 'put', 403);
        $this->blog($agent, 'POST', \sprintf('/api/admin/reviews/%s/unselect', $id), ['version' => 2]);
        $this->assertMatchesContract('/api/admin/reviews/{id}/unselect', 'post', 409);
        $this->blog($agent, 'POST', \sprintf('/api/admin/reviews/%s/unselect', $id), ['version' => 3]);
        $this->assertMatchesContract('/api/admin/reviews/{id}/unselect', 'post');
        $this->blog($agent, 'POST', '/api/admin/reviews/0190aaaa-0000-7000-8000-000000000000/unselect', ['version' => 1]);
        $this->assertMatchesContract('/api/admin/reviews/{id}/unselect', 'post', 404);

        $this->blog($agent, 'DELETE', '/api/admin/reviews/' . $id);
        $this->assertMatchesContract('/api/admin/reviews/{id}', 'delete', 403);
        $this->blog($owner, 'DELETE', '/api/admin/reviews/' . $id);
        $this->assertMatchesContract('/api/admin/reviews/{id}', 'delete', 204);
        $this->blog($owner, 'DELETE', '/api/admin/reviews/' . $id);
        $this->assertMatchesContract('/api/admin/reviews/{id}', 'delete', 404);
    }

    public function testPagesMatchContract(): void
    {
        $owner = $this->token();
        $agent = $this->agentToken();
        $caseStudy = $this->blog($agent, 'POST', '/api/admin/case-studies', ['title' => 'Étude']);
        $link = ['label' => 'Voir', 'href' => '/offre'];
        $blocks = [
            ['id' => '00000000-0000-4000-8000-000000000001', 'type' => 'hero', 'eyebrow' => null, 'title' => 'Accroche', 'lead' => 'Texte.', 'primaryCta' => $link, 'secondaryCta' => $link, 'portrait' => null, 'bio' => 'Bio.'],
            ['id' => '00000000-0000-4000-8000-000000000002', 'type' => 'rich_text', 'title' => null, 'body' => 'Texte.'],
            ['id' => '00000000-0000-4000-8000-000000000003', 'type' => 'steps', 'title' => 'Étapes', 'numbered' => true, 'items' => [['label' => null, 'title' => 'Un', 'text' => 'Texte.']]],
            ['id' => '00000000-0000-4000-8000-000000000004', 'type' => 'case_study_highlight', 'eyebrow' => null, 'caseStudyId' => $caseStudy['id'], 'title' => null, 'intro' => null, 'quote' => null, 'checklist' => ['title' => 'Liste', 'items' => ['Un'], 'footnote' => null], 'links' => [$link]],
            ['id' => '00000000-0000-4000-8000-000000000005', 'type' => 'checklist', 'title' => 'Liste', 'items' => ['Un'], 'footnote' => null],
            ['id' => '00000000-0000-4000-8000-000000000006', 'type' => 'references', 'title' => 'Références', 'items' => [['period' => null, 'title' => 'Mission', 'text' => 'Texte.', 'caseStudyId' => null]], 'footnote' => null],
            ['id' => '00000000-0000-4000-8000-000000000007', 'type' => 'reviews', 'title' => 'Avis', 'max' => 3],
            ['id' => '00000000-0000-4000-8000-000000000008', 'type' => 'faq', 'title' => 'Questions', 'items' => [['question' => 'Quoi ?', 'answer' => 'Ceci.']]],
            ['id' => '00000000-0000-4000-8000-000000000009', 'type' => 'cta', 'title' => 'Parlons-en', 'text' => null, 'button' => $link, 'secondary' => null, 'showAvailability' => false],
        ];

        $this->blog($agent, 'GET', '/api/admin/pages');
        $this->assertMatchesContract('/api/admin/pages', 'get');
        $this->client->request('GET', '/api/admin/pages');
        $this->assertMatchesContract('/api/admin/pages', 'get', 401);

        $this->blog($owner, 'PUT', '/api/admin/pages/accueil', ['version' => 1, 'changes' => ['seoTitle' => 'Accueil', 'description' => 'Texte.', 'blocks' => $blocks]]);
        $this->assertMatchesContract('/api/admin/pages/{key}', 'put');
        $this->blog($agent, 'PUT', '/api/admin/pages/accueil', ['version' => 2, 'changes' => ['description' => 'Proposée.']]);
        $this->assertMatchesContract('/api/admin/pages/{key}', 'put');
        $this->blog($agent, 'GET', '/api/admin/pages/accueil');
        $this->assertMatchesContract('/api/admin/pages/{key}', 'get');
        $this->blog($agent, 'GET', '/api/admin/pages/inconnue');
        $this->assertMatchesContract('/api/admin/pages/{key}', 'get', 404);
        $this->blog($agent, 'PUT', '/api/admin/pages/accueil', ['version' => 1, 'changes' => ['description' => 'Périmée.']]);
        $this->assertMatchesContract('/api/admin/pages/{key}', 'put', 409);
        $pending = $this->blog($owner, 'PUT', '/api/admin/pages/accueil', ['version' => 3, 'changes' => ['description' => 'Jean.'], 'asRevision' => true]);
        self::assertSame('revision_pending', $pending['error'] ?? null);
        $this->assertMatchesContract('/api/admin/pages/{key}', 'put', 409);
        $this->blog($agent, 'PUT', '/api/admin/pages/accueil', ['version' => 3, 'changes' => ['blocks' => [['type' => 4]]]]);
        $this->assertMatchesContract('/api/admin/pages/{key}', 'put', 422);
        $this->blog($agent, 'PUT', '/api/admin/pages/accueil', '{');
        $this->assertMatchesContract('/api/admin/pages/{key}', 'put', 400);
        $this->blog($agent, 'PUT', '/api/admin/pages/inconnue', ['version' => 1, 'changes' => ['description' => 'x']]);
        $this->assertMatchesContract('/api/admin/pages/{key}', 'put', 404);

        $this->blog($agent, 'POST', '/api/admin/pages/accueil/revision/approve', ['version' => 3]);
        $this->assertMatchesContract('/api/admin/pages/{key}/revision/approve', 'post', 403);
        $this->blog($owner, 'POST', '/api/admin/pages/accueil/revision/approve', ['version' => 2]);
        $this->assertMatchesContract('/api/admin/pages/{key}/revision/approve', 'post', 409);
        $this->blog($owner, 'POST', '/api/admin/pages/accueil/revision/approve', ['version' => 3]);
        $this->assertMatchesContract('/api/admin/pages/{key}/revision/approve', 'post');
        $this->blog($owner, 'POST', '/api/admin/pages/accueil/revision/reject', ['version' => 4]);
        $this->assertMatchesContract('/api/admin/pages/{key}/revision/reject', 'post', 422);
        $this->blog($agent, 'PUT', '/api/admin/pages/accueil', ['version' => 4, 'changes' => ['description' => 'Autre.']]);
        $this->blog($owner, 'POST', '/api/admin/pages/accueil/revision/reject', ['version' => 5]);
        $this->assertMatchesContract('/api/admin/pages/{key}/revision/reject', 'post');
        $this->blog($owner, 'POST', '/api/admin/pages/inconnue/revision/reject', ['version' => 1]);
        $this->assertMatchesContract('/api/admin/pages/{key}/revision/reject', 'post', 404);
        $this->blog($owner, 'POST', '/api/admin/pages/accueil/revision/reject', '{');
        $this->assertMatchesContract('/api/admin/pages/{key}/revision/reject', 'post', 400);
    }

    public function testCaseStudiesMatchContract(): void
    {
        $owner = $this->token();
        $agent = $this->agentToken();
        $input = [
            'title' => 'Plateforme ArchiLAN',
            'description' => 'Une plateforme.',
            'summary' => 'Un résumé.',
            'body' => 'Texte.',
            'stack' => ['PHP'],
            'figures' => [['value' => 86.8, 'unit' => '%', 'approximate' => true, 'label' => 'Couverture', 'asOf' => '2025-06-30', 'sourceUrl' => null]],
            'links' => [['label' => 'Site', 'href' => 'https://archilan.fr']],
        ];

        $caseStudy = $this->blog($agent, 'POST', '/api/admin/case-studies', $input);
        $this->assertMatchesContract('/api/admin/case-studies', 'post', 201);
        $id = $caseStudy['id'];
        self::assertIsString($id);
        $this->blog($agent, 'POST', '/api/admin/case-studies', ['title' => '']);
        $this->assertMatchesContract('/api/admin/case-studies', 'post', 422);
        $this->blog($agent, 'POST', '/api/admin/case-studies', '{');
        $this->assertMatchesContract('/api/admin/case-studies', 'post', 400);
        $this->client->request('POST', '/api/admin/case-studies', content: '{}');
        $this->assertMatchesContract('/api/admin/case-studies', 'post', 401);

        $this->blog($agent, 'GET', '/api/admin/case-studies');
        $this->assertMatchesContract('/api/admin/case-studies', 'get');
        $this->blog($agent, 'GET', '/api/admin/case-studies?status=nope');
        $this->assertMatchesContract('/api/admin/case-studies', 'get', 422);

        $this->blog($agent, 'PUT', '/api/admin/case-studies/' . $id, ['version' => 1, 'changes' => ['seoTitle' => 'SEO']]);
        $this->assertMatchesContract('/api/admin/case-studies/{id}', 'put');
        $this->blog($agent, 'PUT', '/api/admin/case-studies/' . $id, ['version' => 1, 'changes' => ['seoTitle' => 'SEO']]);
        $this->assertMatchesContract('/api/admin/case-studies/{id}', 'put', 409);
        $this->blog($agent, 'PUT', '/api/admin/case-studies/' . $id, ['version' => 2, 'changes' => ['figures' => [['value' => '1']]]]);
        $this->assertMatchesContract('/api/admin/case-studies/{id}', 'put', 422);
        $this->blog($agent, 'POST', \sprintf('/api/admin/case-studies/%s/submit-for-review', $id), ['version' => 2]);
        $this->assertMatchesContract('/api/admin/case-studies/{id}/submit-for-review', 'post');
        $this->blog($agent, 'POST', \sprintf('/api/admin/case-studies/%s/back-to-draft', $id), ['version' => 3]);
        $this->assertMatchesContract('/api/admin/case-studies/{id}/back-to-draft', 'post');
        $this->blog($agent, 'POST', \sprintf('/api/admin/case-studies/%s/publish', $id), ['version' => 4]);
        $this->assertMatchesContract('/api/admin/case-studies/{id}/publish', 'post', 403);
        $this->blog($owner, 'POST', \sprintf('/api/admin/case-studies/%s/publish', $id), ['version' => 4, 'publishedAt' => '2026-12-01T10:00:00+01:00']);
        $this->assertMatchesContract('/api/admin/case-studies/{id}/publish', 'post');

        $this->blog($agent, 'PUT', '/api/admin/case-studies/' . $id, ['version' => 5, 'changes' => ['body' => 'Révision']]);
        $this->assertMatchesContract('/api/admin/case-studies/{id}', 'put');
        $this->blog($agent, 'GET', '/api/admin/case-studies/' . $id);
        $this->assertMatchesContract('/api/admin/case-studies/{id}', 'get');
        $this->blog($agent, 'POST', \sprintf('/api/admin/case-studies/%s/revision/approve', $id), ['version' => 6]);
        $this->assertMatchesContract('/api/admin/case-studies/{id}/revision/approve', 'post', 403);
        $this->blog($owner, 'POST', \sprintf('/api/admin/case-studies/%s/revision/approve', $id), ['version' => 6]);
        $this->assertMatchesContract('/api/admin/case-studies/{id}/revision/approve', 'post');
        $this->blog($agent, 'PUT', '/api/admin/case-studies/' . $id, ['version' => 7, 'changes' => ['body' => 'Autre']]);
        $this->blog($owner, 'POST', \sprintf('/api/admin/case-studies/%s/revision/reject', $id), ['version' => 8]);
        $this->assertMatchesContract('/api/admin/case-studies/{id}/revision/reject', 'post');

        $this->blog($owner, 'PUT', '/api/admin/pages/realisations', ['version' => 1, 'changes' => ['blocks' => [['id' => '00000000-0000-4000-8000-000000000001', 'type' => 'case_study_highlight', 'caseStudyId' => $id]]]]);
        $this->blog($owner, 'DELETE', '/api/admin/case-studies/' . $id, ['version' => 9]);
        $this->assertMatchesContract('/api/admin/case-studies/{id}', 'delete', 422);
        $this->blog($agent, 'POST', \sprintf('/api/admin/case-studies/%s/unpublish', $id), ['version' => 9]);
        $this->assertMatchesContract('/api/admin/case-studies/{id}/unpublish', 'post', 403);
        $this->blog($owner, 'POST', \sprintf('/api/admin/case-studies/%s/unpublish', $id), ['version' => 9]);
        $this->assertMatchesContract('/api/admin/case-studies/{id}/unpublish', 'post');
        $this->blog($owner, 'PUT', '/api/admin/pages/realisations', ['version' => 2, 'changes' => ['blocks' => []]]);

        $this->blog($owner, 'DELETE', '/api/admin/case-studies/' . $id, ['version' => 1]);
        $this->assertMatchesContract('/api/admin/case-studies/{id}', 'delete', 409);
        $this->blog($agent, 'DELETE', '/api/admin/case-studies/' . $id, ['version' => 10]);
        $this->assertMatchesContract('/api/admin/case-studies/{id}', 'delete', 403);
        $this->blog($owner, 'DELETE', '/api/admin/case-studies/' . $id, ['version' => 10]);
        $this->assertMatchesContract('/api/admin/case-studies/{id}', 'delete', 204);
        $this->blog($owner, 'GET', '/api/admin/case-studies/' . $id);
        $this->assertMatchesContract('/api/admin/case-studies/{id}', 'get', 404);
    }

    public function testPublicPagesMatchContract(): void
    {
        $owner = $this->token();
        $caseStudy = $this->blog($owner, 'POST', '/api/admin/case-studies', [
            'title' => 'Étude visible',
            'description' => 'Une description.',
            'summary' => 'Un résumé.',
            'body' => 'Texte.',
            'figures' => [['value' => 86.8, 'unit' => '%', 'approximate' => true, 'label' => 'Couverture', 'asOf' => '2025-06-30', 'sourceUrl' => null]],
        ]);
        self::assertIsString($caseStudy['id']);
        $this->blog($owner, 'POST', \sprintf('/api/admin/case-studies/%s/publish', $caseStudy['id']), ['version' => 1, 'publishedAt' => '2026-12-01T10:00:00+01:00']);
        $draft = $this->blog($owner, 'POST', '/api/admin/case-studies', ['title' => 'Brouillon']);
        $review = $this->blog($owner, 'POST', '/api/admin/reviews', ['text' => 'Très bon travail.', 'author' => 'Claire', 'authorRole' => 'CTO', 'source' => 'malt', 'sourceUrl' => 'https://malt.fr/x', 'rating' => 5]);
        self::assertIsString($review['id']);
        $this->blog($owner, 'POST', \sprintf('/api/admin/reviews/%s/select', $review['id']), ['version' => 1]);
        $this->blog($owner, 'POST', '/api/admin/reviews', ['text' => 'Minimal.', 'author' => 'Paul', 'source' => 'linkedin', 'sourceUrl' => 'https://www.linkedin.com/in/paul']);
        $link = ['label' => 'Voir', 'href' => '/offre'];
        $blocks = [
            ['id' => '00000000-0000-4000-8000-000000000001', 'type' => 'hero', 'eyebrow' => null, 'title' => 'Accroche', 'lead' => 'Texte.', 'primaryCta' => $link, 'secondaryCta' => null, 'portrait' => ['mediaId' => $this->mediaId(), 'alt' => 'Portrait'], 'bio' => null],
            ['id' => '00000000-0000-4000-8000-000000000002', 'type' => 'rich_text', 'title' => null, 'body' => 'Texte.'],
            ['id' => '00000000-0000-4000-8000-000000000003', 'type' => 'steps', 'title' => 'Étapes', 'numbered' => true, 'items' => [['label' => null, 'title' => 'Un', 'text' => 'Texte.']]],
            ['id' => '00000000-0000-4000-8000-000000000004', 'type' => 'case_study_highlight', 'eyebrow' => null, 'caseStudyId' => $caseStudy['id'], 'title' => null, 'intro' => null, 'quote' => null, 'checklist' => null, 'links' => [$link]],
            ['id' => '00000000-0000-4000-8000-000000000005', 'type' => 'checklist', 'title' => 'Liste', 'items' => ['Un'], 'footnote' => null],
            ['id' => '00000000-0000-4000-8000-000000000006', 'type' => 'references', 'title' => 'Références', 'items' => [['period' => null, 'title' => 'Mission', 'text' => 'Texte.', 'caseStudyId' => $caseStudy['id']], ['period' => '2024', 'title' => 'Autre', 'text' => 'Texte.', 'caseStudyId' => $draft['id']]], 'footnote' => null],
            ['id' => '00000000-0000-4000-8000-000000000007', 'type' => 'reviews', 'title' => 'Avis', 'max' => 3],
            ['id' => '00000000-0000-4000-8000-000000000008', 'type' => 'faq', 'title' => 'Questions', 'items' => [['question' => 'Quoi ?', 'answer' => 'Ceci.']]],
            ['id' => '00000000-0000-4000-8000-000000000009', 'type' => 'cta', 'title' => 'Parlons-en', 'text' => null, 'button' => $link, 'secondary' => $link, 'showAvailability' => false],
        ];
        $this->blog($owner, 'PUT', '/api/admin/pages/accueil', ['version' => 1, 'changes' => ['blocks' => $blocks]]);
        self::assertResponseStatusCodeSame(200);

        $this->client->request('GET', '/api/pages/accueil');
        $this->assertMatchesContract('/api/pages/{key}', 'get');
        $page = json_decode((string) $this->client->getResponse()->getContent(), true, flags: \JSON_THROW_ON_ERROR);
        self::assertIsArray($page);
        self::assertIsArray($page['blocks']);
        self::assertCount(9, $page['blocks']);
        $this->client->request('GET', '/api/pages/a-propos');
        $this->assertMatchesContract('/api/pages/{key}', 'get');
        $this->client->request('GET', '/api/pages/inconnue');
        $this->assertMatchesContract('/api/pages/{key}', 'get', 404);
    }

    public function testPublicCaseStudiesMatchContract(): void
    {
        $owner = $this->token();
        $visible = $this->blog($owner, 'POST', '/api/admin/case-studies', [
            'title' => 'Plateforme ArchiLAN',
            'description' => 'Une plateforme.',
            'client' => 'ArchiLAN',
            'summary' => 'Un résumé.',
            'body' => 'Texte.',
            'stack' => ['PHP'],
            'figures' => [['value' => 1142, 'unit' => null, 'approximate' => false, 'label' => 'Tests', 'asOf' => '2025-06-30', 'sourceUrl' => 'https://archilan.fr']],
            'coverMediaId' => $this->mediaId(),
            'coverAlt' => 'Capture',
            'links' => [['label' => 'Site', 'href' => 'https://archilan.fr']],
        ]);
        $minimal = $this->blog($owner, 'POST', '/api/admin/case-studies', ['title' => 'Minimale', 'description' => 'D.', 'summary' => 'R.', 'body' => 'T.']);
        foreach ([$visible, $minimal] as $caseStudy) {
            self::assertIsString($caseStudy['id']);
            $this->blog($owner, 'POST', \sprintf('/api/admin/case-studies/%s/publish', $caseStudy['id']), ['version' => 1, 'publishedAt' => '2026-12-01T10:00:00+01:00']);
        }

        $this->client->request('GET', '/api/case-studies');
        $this->assertMatchesContract('/api/case-studies', 'get');
        $this->client->request('GET', '/api/case-studies/plateforme-archilan');
        $this->assertMatchesContract('/api/case-studies/{slug}', 'get');
        $this->client->request('GET', '/api/case-studies/minimale');
        $this->assertMatchesContract('/api/case-studies/{slug}', 'get');
        $this->client->request('GET', '/api/case-studies/absente');
        $this->assertMatchesContract('/api/case-studies/{slug}', 'get', 404);
    }

    public function testContactRoutesMatchContract(): void
    {
        $this->client->disableReboot();
        $this->client->request('GET', '/api/contact/form-token');
        $this->assertMatchesContract('/api/contact/form-token', 'get');
        $issued = json_decode((string) $this->client->getResponse()->getContent(), true, flags: \JSON_THROW_ON_ERROR);
        self::assertIsArray($issued);
        $token = $issued['token'];
        $clock = self::getContainer()->get(MockClock::class);
        self::assertInstanceOf(MockClock::class, $clock);
        $clock->sleep(10);
        // IP propre au test : le quota (cache partagé) ne fuit pas d'un worker à l'autre.
        $server = ['REMOTE_ADDR' => \sprintf('10.%d.%d.%d', random_int(0, 255), random_int(0, 255), random_int(1, 254))];
        $this->client->request('GET', '/api/contact/challenge', server: $server);
        $this->assertMatchesContract('/api/contact/challenge', 'get');
        $challenge = json_decode((string) $this->client->getResponse()->getContent(), true, flags: \JSON_THROW_ON_ERROR);
        self::assertIsArray($challenge);
        $fields = ['name' => 'Claire Martin', 'email' => 'claire@example.com', 'subject' => 'Un projet', 'message' => 'Bonjour', 'website' => '', 'token' => $token, 'altcha' => AltchaSolver::solve($challenge)];

        $this->client->request('POST', '/api/contact', server: $server, content: json_encode($fields, \JSON_THROW_ON_ERROR));
        $this->assertMatchesContract('/api/contact', 'post', 202);
        $this->client->request('POST', '/api/contact', server: $server, content: json_encode(['email' => 'x'] + $fields, \JSON_THROW_ON_ERROR));
        $this->assertMatchesContract('/api/contact', 'post', 422);
        for ($i = 0; $i < 3; ++$i) {
            $this->client->request('POST', '/api/contact', server: $server, content: json_encode($fields, \JSON_THROW_ON_ERROR));
        }
        $this->client->request('POST', '/api/contact', server: $server, content: json_encode($fields, \JSON_THROW_ON_ERROR));
        $this->assertMatchesContract('/api/contact', 'post', 429);
        $this->client->request('POST', '/api/contact', server: $server, content: '{');
        $this->assertMatchesContract('/api/contact', 'post', 400);

        for ($i = 0; $i < 59; ++$i) {
            $this->client->request('GET', '/api/contact/challenge', server: $server);
        }
        $this->client->request('GET', '/api/contact/challenge', server: $server);
        $this->assertMatchesContract('/api/contact/challenge', 'get', 429);
    }

    public function testAdminContactListMatchesContract(): void
    {
        $owner = $this->token();

        $this->blog($owner, 'GET', '/api/admin/contact-messages');
        $this->assertMatchesContract('/api/admin/contact-messages', 'get');
        $this->blog($owner, 'GET', '/api/admin/contact-messages?statut=indesirable');
        $this->assertMatchesContract('/api/admin/contact-messages', 'get');
        $this->blog($owner, 'GET', '/api/admin/contact-messages?statut=nope');
        $this->assertMatchesContract('/api/admin/contact-messages', 'get', 422);
        $this->blog($this->agentToken(), 'GET', '/api/admin/contact-messages?statut=indesirable');
        $this->assertMatchesContract('/api/admin/contact-messages', 'get', 403);
    }

    /** Une image enregistrée (portrait, couverture). */
    private function mediaId(): string
    {
        $id = Uuid::v7()->toRfc4122();
        $sha256 = hash('sha256', $id);
        self::getContainer()->get(Connection::class)->insert('media', [
            'id' => $id,
            'sha256' => $sha256,
            'file' => substr($sha256, 0, 32) . '.png',
            'mime_type' => 'image/png',
            'width' => 1,
            'height' => 1,
            'bytes' => 1,
            'uploaded_at' => '2026-12-01 09:00:00+00',
        ]);

        return $id;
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

    /**
     * Une IP neuve par appel (X-Client-Ip avec la clé du proxy) : les limiteurs
     * de connexion, dont le cache est partagé entre workers, ne débordent pas
     * d'un test à l'autre. Les tentatives d'un même test gardent la même IP.
     */
    private function login(string $email, string $password): void
    {
        $this->loginIp ??= \sprintf('2001:db8:%x:%x::1', random_int(0, 0xFFFF), random_int(0, 0xFFFF));
        $this->client->request(
            'POST',
            '/api/auth/login',
            server: ['HTTP_X_CLIENT_IP' => $this->loginIp, 'HTTP_X_CONTACT_PROXY_KEY' => 'dev-only-secret'],
            content: json_encode(['email' => $email, 'password' => $password], \JSON_THROW_ON_ERROR),
        );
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
