<?php

declare(strict_types=1);

namespace App\Tests\Api\Availability;

use App\AuditLog\Domain\AuditEntry;
use App\AuditLog\Domain\AuditLogRepository;
use App\Identity\Application\CreateAccount;
use App\Identity\Application\Login;
use App\Shared\Domain\ActorRole;
use Doctrine\DBAL\Connection;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\Messenger\Exception\HandlerFailedException;

final class ChangeAvailabilityTest extends WebTestCase
{
    private const string PASSWORD = 'correct horse battery staple';

    private KernelBrowser $client;
    private string $email = '';

    protected function setUp(): void
    {
        $this->client = self::createClient();
    }

    public function testOwnerChangesToOnMission(): void
    {
        $accountId = $this->account(ActorRole::Owner);
        $token = $this->token();

        $this->put(['status' => 'on_mission', 'message' => 'Chez un client'], $token);

        self::assertResponseStatusCodeSame(200);
        $json = $this->json();
        self::assertSame('on_mission', $json['status']);
        self::assertSame('on_mission', $json['effectiveStatus']);
        self::assertNull($json['availableFrom']);
        self::assertSame('Chez un client', $json['message']);

        $this->client->request('GET', '/api/availability');
        self::assertSame('on_mission', $this->json()['status']);

        $row = $this->connection()->fetchAssociative('SELECT * FROM audit_entries');
        self::assertIsArray($row);
        self::assertSame('owner', $row['actor_role']);
        self::assertSame($accountId, $row['actor_account_id']);
        self::assertSame('availability.changed', $row['action']);
        self::assertSame('availability', $row['subject_type']);
        self::assertSame('site', $row['subject_id']);
        self::assertIsString($row['payload']);
        self::assertSame(
            ['status' => 'on_mission', 'availableFrom' => null, 'message' => 'Chez un client'],
            json_decode($row['payload'], true, flags: \JSON_THROW_ON_ERROR),
        );
    }

    public function testAgentCanChangeImmediately(): void
    {
        $this->account(ActorRole::Agent);
        $token = $this->token();

        $this->put(['status' => 'available_from', 'availableFrom' => '2027-01-05'], $token);

        self::assertResponseStatusCodeSame(200);
        self::assertSame('2027-01-05', $this->json()['availableFrom']);
        self::assertSame('agent', $this->connection()->fetchOne('SELECT actor_role FROM audit_entries'));
    }

    public function testPastDate422LeavesNothingBehind(): void
    {
        $this->account(ActorRole::Owner);

        $this->put(['status' => 'available_from', 'availableFrom' => '2026-12-10'], $this->token());

        $this->assertViolation('availableFrom', 'La date doit être postérieure à aujourd\'hui.');
        $this->assertNothingChanged();
    }

    public function testFailingAuditWriteRollsBackTheAvailabilityChange(): void
    {
        $this->account(ActorRole::Owner);
        $token = $this->token();
        self::getContainer()->set(AuditLogRepository::class, new class implements AuditLogRepository {
            public function save(AuditEntry $entry): void
            {
                throw new \RuntimeException('audit indisponible');
            }
        });

        // Sans catchExceptions, l'exception remonte au lieu d'être journalisée puis convertie en 500.
        $this->client->catchExceptions(false);
        try {
            $this->put(['status' => 'on_mission'], $token);
            self::fail('HandlerFailedException attendue (le noyau la traduit en 500).');
        } catch (HandlerFailedException) {
        }

        $this->assertNothingChanged();
        $this->client->catchExceptions(true);
        $this->client->request('GET', '/api/availability');
        self::assertSame('available', $this->json()['status']);
    }

    public function testMissingDate422(): void
    {
        $this->account(ActorRole::Owner);

        $this->put(['status' => 'available_from'], $this->token());

        $this->assertViolation('availableFrom', 'Indiquez la date de disponibilité.');
    }

    public function testDateNotAllowed422(): void
    {
        $this->account(ActorRole::Owner);

        $this->put(['status' => 'available', 'availableFrom' => '2027-01-05'], $this->token());

        $this->assertViolation('availableFrom', 'La date ne s\'applique qu\'au statut « Disponible à partir du ».');
    }

    public function testMessage141Chars422(): void
    {
        $this->account(ActorRole::Owner);

        $this->put(['status' => 'available', 'message' => str_repeat('é', 141)], $this->token());

        $this->assertViolation('message', '140 caractères maximum.');
        $this->assertNothingChanged();
    }

    public function testUnknownStatus422(): void
    {
        $this->account(ActorRole::Owner);

        $this->put(['status' => 'retired'], $this->token());

        $this->assertViolation('status', 'Statut inconnu.');
        $this->assertNothingChanged();
    }

    public function testMissingOrNonStringStatus422(): void
    {
        $this->account(ActorRole::Owner);
        $token = $this->token();

        $this->put([], $token);
        $this->assertViolation('status', 'Statut inconnu.');

        $this->put(['status' => 3], $token);
        $this->assertViolation('status', 'Statut inconnu.');
    }

    /**
     * @param array<string, mixed> $body
     */
    #[DataProvider('malformedFields')]
    public function testMalformedFields422(array $body, string $field): void
    {
        $this->account(ActorRole::Owner);

        $this->put($body, $this->token());

        self::assertResponseStatusCodeSame(422);
        self::assertStringContainsString(\sprintf('"field":"%s"', $field), (string) $this->client->getResponse()->getContent());
        $this->assertNothingChanged();
    }

    /**
     * @return iterable<string, array{array<string, mixed>, string}>
     */
    public static function malformedFields(): iterable
    {
        yield 'date not Y-m-d' => [['status' => 'available_from', 'availableFrom' => '05/01/2027'], 'availableFrom'];
        yield 'impossible date' => [['status' => 'available_from', 'availableFrom' => '2027-02-30'], 'availableFrom'];
        yield 'date not a string' => [['status' => 'available_from', 'availableFrom' => 20270105], 'availableFrom'];
        yield 'message not a string' => [['status' => 'available', 'message' => 12], 'message'];
    }

    public function testMalformedJson400(): void
    {
        $this->account(ActorRole::Owner);

        $this->client->request('PUT', '/api/admin/availability', server: ['HTTP_AUTHORIZATION' => 'Bearer ' . $this->token()], content: '{not json');

        self::assertResponseStatusCodeSame(400);
        self::assertResponseHeaderSame('Content-Type', 'application/json');
        self::assertSame(['error' => 'invalid_request'], $this->json());
    }

    public function testNonObjectBody400(): void
    {
        $this->account(ActorRole::Owner);

        $this->client->request('PUT', '/api/admin/availability', server: ['HTTP_AUTHORIZATION' => 'Bearer ' . $this->token()], content: '"text"');

        self::assertResponseStatusCodeSame(400);
    }

    public function testWithoutToken401(): void
    {
        $this->client->request('PUT', '/api/admin/availability', content: '{"status":"available"}');

        self::assertResponseStatusCodeSame(401);
        self::assertResponseHeaderSame('Content-Type', 'application/json');
        self::assertSame(['error' => 'unauthorized'], $this->json());
        $this->assertNothingChanged();
    }

    private function account(ActorRole $role): string
    {
        $this->email = \sprintf('user-%s@example.test', bin2hex(random_bytes(6)));
        $create = self::getContainer()->get(CreateAccount::class);

        return $create($this->email, self::PASSWORD, $role);
    }

    private function token(): string
    {
        // Jeton de session : valable pour tout rôle (les jetons personnels sont réservés à l'agent).
        $login = self::getContainer()->get(Login::class);

        return $login($this->email, self::PASSWORD)->token;
    }

    /**
     * @param array<string, mixed> $body
     */
    private function put(array $body, string $token): void
    {
        $this->client->request('PUT', '/api/admin/availability', server: ['HTTP_AUTHORIZATION' => 'Bearer ' . $token], content: json_encode($body, \JSON_THROW_ON_ERROR));
    }

    private function assertViolation(string $field, string $message): void
    {
        self::assertResponseStatusCodeSame(422);
        self::assertSame(['violations' => [['field' => $field, 'message' => $message]]], $this->json());
    }

    private function assertNothingChanged(): void
    {
        self::assertSame(0, $this->connection()->fetchOne('SELECT COUNT(*) FROM audit_entries'));
        self::assertSame('available', $this->connection()->fetchOne('SELECT status FROM availability'));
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
