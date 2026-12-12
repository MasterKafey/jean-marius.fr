<?php

declare(strict_types=1);

namespace App\Tests\Unit\Contact;

use App\Contact\Domain\ContactMessage;
use App\Contact\Domain\ContactMessageContent;
use App\Contact\Domain\ContactMessageNotFound;
use App\Contact\Domain\ContactMessageStatus;
use App\Contact\Domain\InvalidContactMessage;
use App\Shared\Domain\Actor;
use App\Shared\Domain\ActorRole;
use App\Shared\Domain\AuditableEvent;
use App\Shared\Domain\Forbidden;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class ContactMessageTest extends TestCase
{
    private const string ID = '0190aaaa-0000-7000-8000-000000000001';

    private \DateTimeImmutable $receivedAt;
    private \DateTimeImmutable $later;

    protected function setUp(): void
    {
        $this->receivedAt = new \DateTimeImmutable('2026-12-10 09:00:00+01:00');
        $this->later = new \DateTimeImmutable('2026-12-10 10:00:00+01:00');
    }

    private function owner(): Actor
    {
        return new Actor('owner-id', ActorRole::Owner);
    }

    private function agent(): Actor
    {
        return new Actor('agent-id', ActorRole::Agent);
    }

    /**
     * @param array<string, mixed> $overrides
     */
    private function content(array $overrides = []): ContactMessageContent
    {
        return ContactMessageContent::fromArray($overrides + [
            'name' => 'Claire Martin',
            'email' => 'claire@example.com',
            'subject' => 'Un projet',
            'message' => 'Bonjour Jean.',
        ]);
    }

    private function message(): ContactMessage
    {
        return ContactMessage::receive(self::ID, $this->content(), $this->receivedAt);
    }

    /**
     * @param array<string, mixed>                        $data
     * @param list<array{field: string, message: string}> $expected
     */
    private function assertViolations(array $data, array $expected): void
    {
        try {
            ContactMessageContent::fromArray($data);
            self::fail('Contenu invalide accepté.');
        } catch (InvalidContactMessage $e) {
            self::assertSame($expected, $e->violations);
        }
    }

    public function testReceiveNormalisesAndValidatesFields(): void
    {
        $content = $this->content([
            'name' => "  Claire\r\nMartin ",
            'email' => ' claire@example.com ',
            'subject' => "\tUn projet\r",
            'message' => "Bonjour,\r\nune ligne\rpuis une autre.\n",
        ]);
        self::assertSame("Claire\nMartin", $content->name);
        self::assertSame('claire@example.com', $content->email);
        self::assertSame('Un projet', $content->subject);
        self::assertSame("Bonjour,\nune ligne\npuis une autre.", $content->message);
        self::assertSame([
            'name' => "Claire\nMartin",
            'email' => 'claire@example.com',
            'subject' => 'Un projet',
            'message' => "Bonjour,\nune ligne\npuis une autre.",
        ], $content->toArray());

        $this->assertViolations(['name' => ' ', 'email' => '', 'subject' => 3, 'message' => null], [
            ['field' => 'name', 'message' => 'Ce champ est obligatoire.'],
            ['field' => 'email', 'message' => 'Ce champ est obligatoire.'],
            ['field' => 'subject', 'message' => 'Ce champ est obligatoire.'],
            ['field' => 'message', 'message' => 'Ce champ est obligatoire.'],
        ]);
        $this->assertViolations([], [
            ['field' => 'name', 'message' => 'Ce champ est obligatoire.'],
            ['field' => 'email', 'message' => 'Ce champ est obligatoire.'],
            ['field' => 'subject', 'message' => 'Ce champ est obligatoire.'],
            ['field' => 'message', 'message' => 'Ce champ est obligatoire.'],
        ]);

        $this->assertViolations([
            'name' => str_repeat('é', 101),
            'email' => 'pas-une-adresse',
            'subject' => str_repeat('s', 151),
            'message' => str_repeat('m', 5001),
        ], [
            ['field' => 'name', 'message' => '100 caractères maximum.'],
            ['field' => 'email', 'message' => 'Adresse e-mail invalide.'],
            ['field' => 'subject', 'message' => '150 caractères maximum.'],
            ['field' => 'message', 'message' => "5\u{00A0}000 caractères maximum."],
        ]);

        // Aux limites exactes : accepté.
        $max = $this->content(['name' => str_repeat('é', 100), 'subject' => str_repeat('s', 150), 'message' => str_repeat('m', 5000)]);
        self::assertSame(100, mb_strlen($max->name));
        self::assertSame(150, mb_strlen($max->subject));
        self::assertSame(5000, mb_strlen($max->message));
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function invalidEmails(): iterable
    {
        yield 'sans arobase' => ['claire.example.com'];
        yield 'sans domaine' => ['claire@'];
        yield 'espace' => ['claire martin@example.com'];
        yield 'trop longue' => [str_repeat('a', 170) . '@example.com'];
    }

    #[DataProvider('invalidEmails')]
    public function testInvalidEmailIsRefused(string $email): void
    {
        $data = $this->content()->toArray();
        $this->assertViolations(['email' => $email] + $data, [['field' => 'email', 'message' => 'Adresse e-mail invalide.']]);
    }

    public function testInvalidContactMessageCarriesAGenericMessage(): void
    {
        self::assertSame('Message invalide.', InvalidContactMessage::withViolations([])->getMessage());
        $because = InvalidContactMessage::because('status', 'Valeur invalide.');
        self::assertSame('Valeur invalide.', $because->getMessage());
        self::assertSame([['field' => 'status', 'message' => 'Valeur invalide.']], $because->violations);
    }

    public function testNewMessageIsUnread(): void
    {
        $message = $this->message();

        self::assertSame(self::ID, $message->id());
        self::assertSame(ContactMessageStatus::Unread, $message->status());
        self::assertEquals($this->content(), $message->content());
        self::assertSame($this->receivedAt, $message->receivedAt());
        // La réception n'est pas auditée.
        self::assertSame([], $message->pullEvents());
    }

    public function testQuarantinedMessageIsSpam(): void
    {
        $message = ContactMessage::receive(self::ID, $this->content(), $this->receivedAt, quarantined: true);

        self::assertSame(ContactMessageStatus::Spam, $message->status());
        // La mise en quarantaine à la réception n'est pas auditée.
        self::assertSame([], $message->pullEvents());
    }

    public function testMessageKeepsTheFingerprintOfItsText(): void
    {
        $message = ContactMessage::receive(self::ID, $this->content(['message' => "  Bonjour\n\nJEAN "]), $this->receivedAt);

        self::assertSame(hash('sha256', 'bonjour jean'), $message->messageHash());
    }

    public function testSpamBackToUnreadIsAuditedWithIdAndStatus(): void
    {
        $message = ContactMessage::receive(self::ID, $this->content(), $this->receivedAt, quarantined: true);

        $message->changeStatus($this->owner(), ContactMessageStatus::Unread, $this->later);

        self::assertSame(ContactMessageStatus::Unread, $message->status());
        $events = $message->pullEvents();
        self::assertCount(1, $events);
        self::assertInstanceOf(AuditableEvent::class, $events[0]);
        self::assertSame('contact_message.status_changed', $events[0]->auditAction());
        self::assertSame(['id' => self::ID, 'status' => 'non_lu'], $events[0]->auditPayload());

        $message->changeStatus($this->owner(), ContactMessageStatus::Spam, $this->later);
        $events = $message->pullEvents();
        self::assertCount(1, $events);
        self::assertInstanceOf(AuditableEvent::class, $events[0]);
        self::assertSame(['id' => self::ID, 'status' => 'indesirable'], $events[0]->auditPayload());
    }

    public function testOnlyOwnerChangesStatus(): void
    {
        $message = $this->message();

        try {
            $message->changeStatus($this->agent(), ContactMessageStatus::Read, $this->later);
            self::fail('L\'agent a changé le statut.');
        } catch (Forbidden $e) {
            self::assertSame('Action réservée au compte de Jean.', $e->getMessage());
        }
        self::assertSame(ContactMessageStatus::Unread, $message->status());
        self::assertSame([], $message->pullEvents());

        $this->expectException(Forbidden::class);
        $message->markDeleted($this->agent(), $this->later);
    }

    public function testStatusCanGoBackAndForth(): void
    {
        $message = $this->message();

        $message->changeStatus($this->owner(), ContactMessageStatus::Read, $this->later);
        self::assertSame(ContactMessageStatus::Read, $message->status());
        $message->changeStatus($this->owner(), ContactMessageStatus::Handled, $this->later);
        self::assertSame(ContactMessageStatus::Handled, $message->status());
        $message->changeStatus($this->owner(), ContactMessageStatus::Unread, $this->later);
        self::assertSame(ContactMessageStatus::Unread, $message->status());
        self::assertCount(3, $message->pullEvents());

        // Même statut : sans effet, sans événement.
        $message->changeStatus($this->owner(), ContactMessageStatus::Unread, $this->later);
        self::assertSame([], $message->pullEvents());
    }

    public function testAuditEventCarriesIdAndStatusOnly(): void
    {
        $message = $this->message();
        $message->changeStatus($this->owner(), ContactMessageStatus::Handled, $this->later);
        $message->markDeleted($this->owner(), $this->later);

        $events = $message->pullEvents();
        self::assertCount(2, $events);
        [$changed, $deleted] = $events;
        self::assertInstanceOf(AuditableEvent::class, $changed);
        self::assertInstanceOf(AuditableEvent::class, $deleted);

        self::assertSame('contact_message.status_changed', $changed->auditAction());
        self::assertSame(['id' => self::ID, 'status' => 'traite'], $changed->auditPayload());
        self::assertSame('contact_message.deleted', $deleted->auditAction());
        self::assertSame(['id' => self::ID, 'status' => 'traite'], $deleted->auditPayload());

        foreach ($events as $event) {
            self::assertInstanceOf(AuditableEvent::class, $event);
            self::assertSame('contact_message', $event->auditSubjectType());
            self::assertSame(self::ID, $event->auditSubjectId());
            self::assertSame(ActorRole::Owner, $event->actor()->role);
            self::assertSame($this->later, $event->occurredAt());
        }
    }

    public function testStatusLabels(): void
    {
        self::assertSame('Non lu', ContactMessageStatus::Unread->label());
        self::assertSame('Lu', ContactMessageStatus::Read->label());
        self::assertSame('Traité', ContactMessageStatus::Handled->label());
        self::assertSame('Indésirable', ContactMessageStatus::Spam->label());
    }

    public function testNotFoundNamesTheId(): void
    {
        self::assertSame('Message introuvable : abc.', ContactMessageNotFound::withId('abc')->getMessage());
    }
}
