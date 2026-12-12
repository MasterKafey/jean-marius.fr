<?php

declare(strict_types=1);

namespace App\Tests\Integration\Contact;

use App\Contact\Domain\ContactMessage;
use App\Contact\Domain\ContactMessageContent;
use App\Contact\Domain\ContactMessageNotFound;
use App\Contact\Domain\ContactMessageRepository;
use App\Contact\Domain\ContactMessageStatus;
use App\Shared\Domain\Actor;
use App\Shared\Domain\ActorRole;
use App\Shared\Domain\UuidV7;
use Doctrine\DBAL\Connection;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Console\Application;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Clock\MockClock;
use Symfony\Component\Console\Tester\CommandTester;

final class ContactMessageRepositoryTest extends KernelTestCase
{
    #[\Override]
    protected function setUp(): void
    {
        self::bootKernel();
        // Les tests partagent la base : chaque test part d'une table vide (transaction annulée ensuite).
        $this->connection()->executeStatement('DELETE FROM contact_messages');
    }

    private function messages(): ContactMessageRepository
    {
        return self::getContainer()->get(ContactMessageRepository::class);
    }

    private function connection(): Connection
    {
        return self::getContainer()->get(Connection::class);
    }

    private function clock(): MockClock
    {
        $clock = self::getContainer()->get(MockClock::class);
        self::assertInstanceOf(MockClock::class, $clock);

        return $clock;
    }

    private function receive(string $subject, \DateTimeImmutable $at, bool $quarantined = false, string $text = "Ligne 1\nLigne 2 <script>"): ContactMessage
    {
        $content = ContactMessageContent::fromArray(['name' => 'Claire', 'email' => 'claire@example.com', 'subject' => $subject, 'message' => $text]);
        $message = ContactMessage::receive(UuidV7::generate($at), $content, $at, $quarantined);
        $this->messages()->save($message);

        return $message;
    }

    /**
     * @param list<ContactMessage> $messages
     *
     * @return list<string>
     */
    private function ids(array $messages): array
    {
        return array_map(static fn(ContactMessage $m): string => $m->id(), $messages);
    }

    public function testSavedMessageIsReadBack(): void
    {
        $at = new \DateTimeImmutable('2026-12-01 09:00:00.123456', new \DateTimeZone('Europe/Paris'));
        $message = $this->receive('Un projet', $at);
        self::getContainer()->get(EntityManagerInterface::class)->clear();

        $read = $this->messages()->get($message->id());

        self::assertNotSame($message, $read);
        self::assertSame($message->id(), $read->id());
        self::assertEquals($message->content(), $read->content());
        self::assertSame(ContactMessageStatus::Unread, $read->status());
        self::assertSame($at->getTimestamp(), $read->receivedAt()->getTimestamp());
    }

    public function testStatusIsPersisted(): void
    {
        $message = $this->receive('Un projet', new \DateTimeImmutable('2026-12-01 09:00:00'));
        $message->changeStatus(new Actor('owner', ActorRole::Owner), ContactMessageStatus::Handled, new \DateTimeImmutable());
        $this->messages()->save($message);
        self::getContainer()->get(EntityManagerInterface::class)->clear();

        self::assertSame(ContactMessageStatus::Handled, $this->messages()->get($message->id())->status());
        self::assertSame('traite', $this->connection()->fetchOne('SELECT status FROM contact_messages WHERE id = ?', [$message->id()]));
    }

    public function testListPutsUnreadFirstThenNewest(): void
    {
        $owner = new Actor('owner', ActorRole::Owner);
        $this->receive('A', new \DateTimeImmutable('2026-10-01 09:00:00'));
        $b = $this->receive('B', new \DateTimeImmutable('2026-12-05 09:00:00'));
        $this->receive('C', new \DateTimeImmutable('2026-12-04 09:00:00'));
        $d = $this->receive('D', new \DateTimeImmutable('2026-11-01 09:00:00'));
        $b->changeStatus($owner, ContactMessageStatus::Read, new \DateTimeImmutable());
        $d->changeStatus($owner, ContactMessageStatus::Handled, new \DateTimeImmutable());
        $this->messages()->save($b);
        $this->messages()->save($d);

        $subjects = array_map(static fn(ContactMessage $m): string => $m->content()->subject, $this->messages()->list());

        self::assertSame(['C', 'A', 'B', 'D'], $subjects);
        self::assertSame(2, $this->messages()->countUnread());
    }

    public function testFingerprintIsPersisted(): void
    {
        $message = $this->receive('Un projet', new \DateTimeImmutable('2026-12-01 09:00:00'), text: "  Bonjour\n\nJEAN ");
        self::getContainer()->get(EntityManagerInterface::class)->clear();

        self::assertSame(hash('sha256', 'bonjour jean'), $this->messages()->get($message->id())->messageHash());
        self::assertSame(hash('sha256', 'bonjour jean'), $this->connection()->fetchOne('SELECT message_hash FROM contact_messages WHERE id = ?', [$message->id()]));
    }

    /**
     * Même calcul que la reprise des lignes existantes de la migration
     * Version20261212000004 : le SQL et MessageFingerprint s'accordent.
     */
    public function testMigrationBackfillMatchesTheFingerprint(): void
    {
        $text = "  Bonjour\n\n\tÉLAN  à Paris ";
        $message = $this->receive('Un projet', new \DateTimeImmutable('2026-12-01 09:00:00'), text: $text);

        $sql = $this->connection()->fetchOne(<<<'SQL'
            SELECT encode(sha256(convert_to(btrim(regexp_replace(lower(message), '\s+', ' ', 'g')), 'UTF8')), 'hex')
            FROM contact_messages WHERE id = ?
            SQL, [$message->id()]);

        self::assertSame($message->messageHash(), $sql);
    }

    public function testListExcludesSpamUnlessAsked(): void
    {
        $unread = $this->receive('Non lu', new \DateTimeImmutable('2026-12-01 09:00:00'));
        $spam = $this->receive('Indésirable', new \DateTimeImmutable('2026-12-02 09:00:00'), quarantined: true);
        $read = $this->receive('Lu', new \DateTimeImmutable('2026-12-03 09:00:00'));
        $read->changeStatus(new Actor('owner', ActorRole::Owner), ContactMessageStatus::Read, new \DateTimeImmutable());
        $this->messages()->save($read);

        self::assertSame([$unread->id(), $read->id()], $this->ids($this->messages()->list()));
        self::assertSame([$spam->id()], $this->ids($this->messages()->list(ContactMessageStatus::Spam)));
        self::assertSame([$read->id()], $this->ids($this->messages()->list(ContactMessageStatus::Read)));
        self::assertSame(1, $this->messages()->countUnread());
    }

    public function testFingerprintLookupCoversEveryStatusSinceTheBound(): void
    {
        $since = new \DateTimeImmutable('2026-11-10 12:00:00');
        $spam = $this->receive('Indésirable', $since, quarantined: true, text: 'Texte indésirable');
        $this->receive('Ancien', $since->modify('-1 second'), text: 'Texte ancien');

        self::assertTrue($this->messages()->existsWithFingerprintSince($spam->messageHash(), $since));
        self::assertFalse($this->messages()->existsWithFingerprintSince(hash('sha256', 'texte ancien'), $since));
        self::assertTrue($this->messages()->existsWithFingerprintSince(hash('sha256', 'texte ancien'), $since->modify('-1 second')));
        self::assertFalse($this->messages()->existsWithFingerprintSince(hash('sha256', 'autre texte'), $since->modify('-1 year')));
    }

    public function testCountNotSpamSinceIgnoresSpamAndOlderMessages(): void
    {
        $since = new \DateTimeImmutable('2026-12-09 12:00:00');
        $owner = new Actor('owner', ActorRole::Owner);
        $this->receive('Pile à la borne', $since, text: 'A');
        $handled = $this->receive('Traité', $since->modify('+1 hour'), text: 'B');
        $handled->changeStatus($owner, ContactMessageStatus::Handled, new \DateTimeImmutable());
        $this->messages()->save($handled);
        $this->receive('Indésirable', $since->modify('+2 hours'), quarantined: true, text: 'C');
        $this->receive('Avant la borne', $since->modify('-1 second'), text: 'D');

        self::assertSame(2, $this->messages()->countNotSpamSince($since));
    }

    public function testPurgeDeletesSpamAfter30Days(): void
    {
        $now = $this->clock()->now();
        $owner = new Actor('owner', ActorRole::Owner);
        $oldSpam = $this->receive('Indésirable ancien', $now->modify('-31 days'), quarantined: true);
        $unread = $this->receive('Non lu de même date', $now->modify('-31 days'));
        $rescued = $this->receive('Indésirable remis en non lu', $now->modify('-31 days'), quarantined: true);
        $rescued->changeStatus($owner, ContactMessageStatus::Unread, new \DateTimeImmutable());
        $this->messages()->save($rescued);
        $recentSpam = $this->receive('Indésirable récent', $now->modify('-29 days'), quarantined: true);
        self::getContainer()->get(EntityManagerInterface::class)->clear();

        $tester = new CommandTester(new Application(self::$kernel ?? throw new \LogicException())->find('app:contact:purge'));
        $tester->execute([]);

        $tester->assertCommandIsSuccessful();
        self::assertStringContainsString('1 message(s) supprimé(s).', $tester->getDisplay());
        $ids = array_map(static fn(ContactMessage $m): string => $m->id(), [...$this->messages()->list(), ...$this->messages()->list(ContactMessageStatus::Spam)]);
        self::assertEqualsCanonicalizing([$unread->id(), $rescued->id(), $recentSpam->id()], $ids);
        self::assertNotContains($oldSpam->id(), $ids);
    }

    public function testPurgeCountsBothRules(): void
    {
        $now = $this->clock()->now();
        $this->receive('Trop ancien', $now->modify('-13 months'));
        $this->receive('Indésirable trop ancien', $now->modify('-13 months'), quarantined: true);
        $this->receive('Indésirable de 31 jours', $now->modify('-31 days'), quarantined: true);

        $tester = new CommandTester(new Application(self::$kernel ?? throw new \LogicException())->find('app:contact:purge'));
        $tester->execute([]);

        self::assertStringContainsString('3 message(s) supprimé(s).', $tester->getDisplay());
        self::assertSame(0, $this->connection()->fetchOne('SELECT COUNT(*) FROM contact_messages'));
    }

    public function testDeleteSpamReceivedBeforeIsStrict(): void
    {
        $before = new \DateTimeImmutable('2026-11-10 12:00:00');
        $this->receive('Pile à la limite', $before, quarantined: true);
        $this->receive('Juste avant', $before->modify('-1 second'), quarantined: true);
        $this->receive('Non lu juste avant', $before->modify('-1 second'));

        self::assertSame(1, $this->messages()->deleteSpamReceivedBefore($before));
        self::assertSame(['Pile à la limite'], array_map(static fn(ContactMessage $m): string => $m->content()->subject, $this->messages()->list(ContactMessageStatus::Spam)));
        self::assertSame(['Non lu juste avant'], array_map(static fn(ContactMessage $m): string => $m->content()->subject, $this->messages()->list()));
    }

    public function testDeleteRemovesTheMessage(): void
    {
        $message = $this->receive('Un projet', new \DateTimeImmutable('2026-12-01 09:00:00'));

        $this->messages()->delete($message);

        $this->expectException(ContactMessageNotFound::class);
        $this->messages()->get($message->id());
    }

    public function testUnknownOrMalformedIdIsNotFound(): void
    {
        foreach (['0190aaaa-0000-7000-8000-000000000000', 'pas-un-uuid'] as $id) {
            try {
                $this->messages()->get($id);
                self::fail($id);
            } catch (ContactMessageNotFound $e) {
                self::assertSame(\sprintf('Message introuvable : %s.', $id), $e->getMessage());
            }
        }
    }

    public function testPurgeDeletesOnlyMessagesOlderThan12Months(): void
    {
        $now = $this->clock()->now();
        $old = $this->receive('Trop ancien', $now->modify('-12 months -1 day'));
        $kept = $this->receive('Encore gardé', $now->modify('-11 months -29 days'));
        $recent = $this->receive('Récent', $now->modify('-1 hour'));
        self::getContainer()->get(EntityManagerInterface::class)->clear();

        $tester = new CommandTester(new Application(self::$kernel ?? throw new \LogicException())->find('app:contact:purge'));
        $tester->execute([]);

        $tester->assertCommandIsSuccessful();
        self::assertStringContainsString('1 message(s) supprimé(s).', $tester->getDisplay());
        $ids = array_map(static fn(ContactMessage $m): string => $m->id(), $this->messages()->list());
        self::assertEqualsCanonicalizing([$kept->id(), $recent->id()], $ids);
        self::assertNotContains($old->id(), $ids);

        // Rien de plus à purger.
        $tester->execute([]);
        self::assertStringContainsString('0 message(s) supprimé(s).', $tester->getDisplay());
    }

    public function testDeleteReceivedBeforeIsStrict(): void
    {
        $cutoff = new \DateTimeImmutable('2025-12-10 12:00:00');
        $this->receive('Pile à la limite', $cutoff);
        $this->receive('Juste avant', $cutoff->modify('-1 second'));

        self::assertSame(1, $this->messages()->deleteReceivedBefore($cutoff));
        self::assertSame(['Pile à la limite'], array_map(static fn(ContactMessage $m): string => $m->content()->subject, $this->messages()->list()));
    }
}
