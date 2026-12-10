<?php

declare(strict_types=1);

namespace App\Tests\Api\Settings;

use App\Identity\Application\CreateAccount;
use App\Identity\Application\Login;
use App\Shared\Domain\ActorRole;
use Doctrine\DBAL\Connection;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

final class SettingsTest extends WebTestCase
{
    private const string PASSWORD = 'correct horse battery staple';

    private KernelBrowser $client;
    private string $email = '';

    protected function setUp(): void
    {
        $this->client = self::createClient();
    }

    public function testAgentCanReadSettings(): void
    {
        $this->account(ActorRole::Agent);

        $this->request('GET', null);

        self::assertResponseStatusCodeSame(200);
        self::assertSame(['agentCanPublish' => false], $this->json());
    }

    public function testOwnerCanReadSettings(): void
    {
        $this->account(ActorRole::Owner);

        $this->request('GET', null);

        self::assertResponseStatusCodeSame(200);
        self::assertSame(['agentCanPublish' => false], $this->json());
    }

    public function testGetWithoutToken401(): void
    {
        $this->client->request('GET', '/api/admin/settings');

        self::assertResponseStatusCodeSame(401);
    }

    public function testAgentGets403WhenChangingSettings(): void
    {
        $this->account(ActorRole::Agent);

        $this->request('PUT', '{"agentCanPublish":true}');

        self::assertResponseStatusCodeSame(403);
        self::assertSame(['error' => 'forbidden'], $this->json());
        self::assertSame(0, $this->rows('audit_entries'));
        self::assertSame(0, $this->rows('site_settings'));
    }

    public function testOwnerChangeIsAudited(): void
    {
        $accountId = $this->account(ActorRole::Owner);

        $this->request('PUT', '{"agentCanPublish":true}');

        self::assertResponseStatusCodeSame(200);
        self::assertSame(['agentCanPublish' => true], $this->json());
        $this->request('GET', null);
        self::assertSame(['agentCanPublish' => true], $this->json());

        $row = $this->connection()->fetchAssociative('SELECT * FROM audit_entries');
        self::assertIsArray($row);
        self::assertSame('owner', $row['actor_role']);
        self::assertSame($accountId, $row['actor_account_id']);
        self::assertSame('settings.changed', $row['action']);
        self::assertSame('settings', $row['subject_type']);
        self::assertSame('site', $row['subject_id']);
        self::assertIsString($row['payload']);
        self::assertSame(['agentCanPublish' => true], json_decode($row['payload'], true, flags: \JSON_THROW_ON_ERROR));
    }

    public function testUnchangedValueIsNotAuditedAndReturns200(): void
    {
        $this->account(ActorRole::Owner);

        $this->request('PUT', '{"agentCanPublish":false}');

        self::assertResponseStatusCodeSame(200);
        self::assertSame(['agentCanPublish' => false], $this->json());
        self::assertSame(0, $this->rows('audit_entries'));

        $this->request('PUT', '{"agentCanPublish":true}');
        $this->request('PUT', '{"agentCanPublish":true}');
        self::assertResponseStatusCodeSame(200);
        self::assertSame(1, $this->rows('audit_entries'));
    }

    #[DataProvider('invalidBodies')]
    public function testInvalidBody422(string $body): void
    {
        $this->account(ActorRole::Owner);

        $this->request('PUT', $body);

        self::assertResponseStatusCodeSame(422);
        self::assertSame(['violations' => [['field' => 'agentCanPublish', 'message' => 'Valeur invalide.']]], $this->json());
        self::assertSame(0, $this->rows('audit_entries'));
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function invalidBodies(): iterable
    {
        yield 'missing' => ['{}'];
        yield 'empty list' => ['[]'];
        yield 'string' => ['{"agentCanPublish":"true"}'];
        yield 'int' => ['{"agentCanPublish":1}'];
        yield 'null' => ['{"agentCanPublish":null}'];
        yield 'extra key' => ['{"agentCanPublish":true,"other":1}'];
    }

    public function testMalformedJson400(): void
    {
        $this->account(ActorRole::Owner);

        $this->request('PUT', '{not json');

        self::assertResponseStatusCodeSame(400);
        self::assertSame(['error' => 'invalid_request'], $this->json());
    }

    public function testNonObjectBody400(): void
    {
        $this->account(ActorRole::Owner);

        $this->request('PUT', 'true');

        self::assertResponseStatusCodeSame(400);
    }

    public function testPutWithoutToken401(): void
    {
        $this->client->request('PUT', '/api/admin/settings', content: '{"agentCanPublish":true}');

        self::assertResponseStatusCodeSame(401);
    }

    private function account(ActorRole $role): string
    {
        $this->email = \sprintf('user-%s@example.test', bin2hex(random_bytes(6)));
        $create = self::getContainer()->get(CreateAccount::class);

        return $create($this->email, self::PASSWORD, $role);
    }

    private function request(string $method, ?string $body): void
    {
        $login = self::getContainer()->get(Login::class);
        $token = $login($this->email, self::PASSWORD)->token;
        $this->client->request($method, '/api/admin/settings', server: ['HTTP_AUTHORIZATION' => 'Bearer ' . $token], content: $body);
    }

    private function rows(string $table): int
    {
        $count = $this->connection()->fetchOne('SELECT COUNT(*) FROM ' . $table);
        self::assertIsInt($count);

        return $count;
    }

    private function connection(): Connection
    {
        return self::getContainer()->get(Connection::class);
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
