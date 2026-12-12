<?php

declare(strict_types=1);

namespace App\Tests\Api\Contact;

use App\Contact\Domain\ContactMessage;
use App\Contact\Domain\ContactMessageContent;
use App\Contact\Domain\ContactMessageRepository;
use App\Shared\Domain\ActorRole;
use App\Shared\Domain\UuidV7;
use App\Tests\Api\Blog\AdminBlogApi;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

final class AdminContactMessagesTest extends WebTestCase
{
    use AdminBlogApi;

    private const string UNKNOWN = '0190aaaa-0000-7000-8000-000000000000';

    /**
     * Message enregistré directement (la route publique arrive avec la tâche 2).
     */
    private function received(string $subject, string $receivedAt = '2026-12-01 09:00:00', bool $quarantined = false): string
    {
        $at = new \DateTimeImmutable($receivedAt, new \DateTimeZone('UTC'));
        $id = UuidV7::generate($at);
        $content = ContactMessageContent::fromArray([
            'name' => 'Claire Martin',
            'email' => 'claire@example.com',
            'subject' => $subject,
            'message' => "Bonjour,\nun projet.",
        ]);
        self::getContainer()->get(ContactMessageRepository::class)->save(ContactMessage::receive($id, $content, $at, $quarantined));

        return $id;
    }

    /**
     * @return list<mixed>
     */
    private function listed(): array
    {
        return array_values($this->ok(ActorRole::Owner, 'GET', '/contact-messages'));
    }

    public function testAgentGets403OnEveryRoute(): void
    {
        $id = $this->received('Un projet');
        $this->newAuditEntries();

        $routes = [
            ['GET', '/contact-messages', null],
            ['GET', '/contact-messages?statut=indesirable', null],
            ['GET', '/contact-messages?statut=inconnu', null],
            ['GET', '/contact-messages/unread-count', null],
            ['GET', '/contact-messages/' . $id, null],
            ['POST', \sprintf('/contact-messages/%s/status', $id), ['status' => 'lu']],
            ['DELETE', '/contact-messages/' . $id, null],
        ];
        foreach ($routes as [$method, $path, $body]) {
            $refused = $this->call(ActorRole::Agent, $method, $path, $body);
            self::assertResponseStatusCodeSame(403, $method . ' ' . $path);
            self::assertSame(['error' => 'forbidden'], $refused, $method . ' ' . $path);
        }

        // Même un id inconnu ou un statut invalide : 403 avant tout.
        $this->call(ActorRole::Agent, 'GET', '/contact-messages/' . self::UNKNOWN);
        self::assertResponseStatusCodeSame(403);
        $this->call(ActorRole::Agent, 'POST', \sprintf('/contact-messages/%s/status', $id), ['status' => 'archive']);
        self::assertResponseStatusCodeSame(403);

        self::assertSame([], $this->newAuditEntries());
        $view = $this->ok(ActorRole::Owner, 'GET', '/contact-messages/' . $id);
        self::assertSame('non_lu', $view['status']);
    }

    public function testOwnerReadsTheMessageWithoutChangingItsStatus(): void
    {
        $id = $this->received('Un projet', '2026-12-01 09:00:00');

        $view = $this->ok(ActorRole::Owner, 'GET', '/contact-messages/' . $id);

        self::assertTrue($this->client->getResponse()->headers->hasCacheControlDirective('no-store'));
        self::assertSame([
            'id' => $id,
            'name' => 'Claire Martin',
            'email' => 'claire@example.com',
            'subject' => 'Un projet',
            'message' => "Bonjour,\nun projet.",
            'status' => 'non_lu',
            'receivedAt' => '2026-12-01T10:00:00+01:00',
        ], $view);
        self::assertSame('non_lu', $this->ok(ActorRole::Owner, 'GET', '/contact-messages/' . $id)['status']);
    }

    public function testListPutsUnreadFirstThenNewest(): void
    {
        $oldUnread = $this->received('Ancien non lu', '2026-10-01 09:00:00');
        $newRead = $this->received('Récent lu', '2026-12-05 09:00:00');
        $newUnread = $this->received('Récent non lu', '2026-12-04 09:00:00');
        $oldHandled = $this->received('Ancien traité', '2026-09-01 09:00:00');
        $this->ok(ActorRole::Owner, 'POST', \sprintf('/contact-messages/%s/status', $newRead), ['status' => 'lu']);
        $this->ok(ActorRole::Owner, 'POST', \sprintf('/contact-messages/%s/status', $oldHandled), ['status' => 'traite']);

        $ours = array_values(array_filter($this->listed(), static fn(mixed $m): bool => \is_array($m) && \in_array($m['id'], [$oldUnread, $newRead, $newUnread, $oldHandled], true)));

        self::assertSame([$newUnread, $oldUnread, $newRead, $oldHandled], array_column($ours, 'id'));
        self::assertSame(['non_lu', 'non_lu', 'lu', 'traite'], array_column($ours, 'status'));
    }

    public function testDefaultListExcludesSpamAndFilterShowsOnlySpam(): void
    {
        $unread = $this->received('Non lu');
        $spam = $this->received('Indésirable', '2026-12-02 09:00:00', quarantined: true);
        $rescued = $this->received('Remis en non lu', '2026-12-03 09:00:00', quarantined: true);
        $this->ok(ActorRole::Owner, 'POST', \sprintf('/contact-messages/%s/status', $rescued), ['status' => 'non_lu']);
        $marked = $this->received('Marqué indésirable', '2026-12-04 09:00:00');
        $view = $this->ok(ActorRole::Owner, 'POST', \sprintf('/contact-messages/%s/status', $marked), ['status' => 'indesirable']);
        self::assertSame('indesirable', $view['status']);

        $default = array_column($this->listed(), 'status', 'id');
        self::assertArrayHasKey($unread, $default);
        self::assertArrayHasKey($rescued, $default);
        self::assertArrayNotHasKey($spam, $default);
        self::assertArrayNotHasKey($marked, $default);
        self::assertNotContains('indesirable', $default);

        $filtered = array_values($this->ok(ActorRole::Owner, 'GET', '/contact-messages?statut=indesirable'));
        self::assertSame([$marked, $spam], array_values(array_filter(array_column($filtered, 'id'), static fn(mixed $id): bool => \in_array($id, [$unread, $spam, $rescued, $marked], true))));
        foreach (array_column($filtered, 'status') as $status) {
            self::assertSame('indesirable', $status);
        }

        // Filtre vide : comme sans filtre.
        self::assertSame(array_column($this->listed(), 'id'), array_column(array_values($this->ok(ActorRole::Owner, 'GET', '/contact-messages?statut=')), 'id'));
    }

    public function testUnknownStatusFilterGets422(): void
    {
        foreach (['/contact-messages?statut=inconnu', '/contact-messages?statut[]=indesirable'] as $path) {
            $this->call(ActorRole::Owner, 'GET', $path);
            $this->assertViolations([['field' => 'statut', 'message' => 'Valeur invalide.']]);
        }
    }

    public function testUnreadCountIgnoresSpam(): void
    {
        $before = $this->ok(ActorRole::Owner, 'GET', '/contact-messages/unread-count');
        self::assertIsInt($before['count']);

        $this->received('Indésirable', quarantined: true);

        self::assertSame(['count' => $before['count']], $this->ok(ActorRole::Owner, 'GET', '/contact-messages/unread-count'));
    }

    public function testUnreadCount(): void
    {
        $before = $this->ok(ActorRole::Owner, 'GET', '/contact-messages/unread-count');
        self::assertIsInt($before['count']);
        self::assertSame(['count'], array_keys($before));

        $first = $this->received('Premier');
        $this->received('Second');
        self::assertSame(['count' => $before['count'] + 2], $this->ok(ActorRole::Owner, 'GET', '/contact-messages/unread-count'));

        $this->ok(ActorRole::Owner, 'POST', \sprintf('/contact-messages/%s/status', $first), ['status' => 'lu']);
        self::assertSame(['count' => $before['count'] + 1], $this->ok(ActorRole::Owner, 'GET', '/contact-messages/unread-count'));

        $this->ok(ActorRole::Owner, 'POST', \sprintf('/contact-messages/%s/status', $first), ['status' => 'non_lu']);
        self::assertSame(['count' => $before['count'] + 2], $this->ok(ActorRole::Owner, 'GET', '/contact-messages/unread-count'));
    }

    public function testStatusChangeIsAuditedWithoutPersonalData(): void
    {
        $id = $this->received('Un projet confidentiel');
        $this->newAuditEntries();

        $view = $this->ok(ActorRole::Owner, 'POST', \sprintf('/contact-messages/%s/status', $id), ['status' => 'traite']);

        self::assertSame('traite', $view['status']);
        self::assertSame('Un projet confidentiel', $view['subject']);
        self::assertSame([['action' => 'contact_message.status_changed', 'role' => 'owner']], $this->newAuditEntries());

        // Même statut : sans effet, sans ligne d'audit.
        $this->ok(ActorRole::Owner, 'POST', \sprintf('/contact-messages/%s/status', $id), ['status' => 'traite']);
        self::assertSame([], $this->newAuditEntries());

        $payloads = $this->connection()->fetchFirstColumn('SELECT payload FROM audit_entries WHERE subject_id = ?', [$id]);
        self::assertCount(1, $payloads);
        self::assertIsString($payloads[0]);
        self::assertSame(['id' => $id, 'status' => 'traite'], json_decode($payloads[0], true, flags: \JSON_THROW_ON_ERROR));
    }

    public function testInvalidStatusGets422(): void
    {
        $id = $this->received('Un projet');

        foreach ([['status' => 'archive'], ['status' => 3], [], ['status' => 'lu', 'note' => 'x']] as $body) {
            $this->call(ActorRole::Owner, 'POST', \sprintf('/contact-messages/%s/status', $id), $body);
            $this->assertViolations([['field' => 'status', 'message' => 'Valeur invalide.']]);
        }

        $this->call(ActorRole::Owner, 'POST', \sprintf('/contact-messages/%s/status', $id), '{');
        self::assertResponseStatusCodeSame(400);
    }

    public function testDeleteRemovesAndReturns204(): void
    {
        $id = $this->received('À supprimer');
        $this->ok(ActorRole::Owner, 'POST', \sprintf('/contact-messages/%s/status', $id), ['status' => 'lu']);
        $this->newAuditEntries();

        $response = $this->call(ActorRole::Owner, 'DELETE', '/contact-messages/' . $id);

        self::assertResponseStatusCodeSame(204);
        self::assertNull($response);
        self::assertSame([['action' => 'contact_message.deleted', 'role' => 'owner']], $this->newAuditEntries());
        $payload = $this->connection()->fetchOne("SELECT payload FROM audit_entries WHERE subject_id = ? AND action = 'contact_message.deleted'", [$id]);
        self::assertIsString($payload);
        self::assertSame(['id' => $id, 'status' => 'lu'], json_decode($payload, true, flags: \JSON_THROW_ON_ERROR));
        self::assertNotContains($id, array_column($this->listed(), 'id'));
        $this->call(ActorRole::Owner, 'GET', '/contact-messages/' . $id);
        self::assertResponseStatusCodeSame(404);
    }

    public function testUnknownIdGives404(): void
    {
        foreach ([self::UNKNOWN, 'pas-un-uuid'] as $id) {
            foreach ([['GET', '', null], ['POST', '/status', ['status' => 'lu']], ['DELETE', '', null]] as [$method, $suffix, $body]) {
                $refused = $this->call(ActorRole::Owner, $method, \sprintf('/contact-messages/%s%s', $id, $suffix), $body);
                self::assertResponseStatusCodeSame(404, $method . $suffix);
                self::assertSame(['error' => 'not_found'], $refused);
            }
        }
    }
}
