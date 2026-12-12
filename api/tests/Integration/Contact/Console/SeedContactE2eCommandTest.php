<?php

declare(strict_types=1);

namespace App\Tests\Integration\Contact\Console;

use App\Contact\Application\ChangeContactMessageStatusHandler;
use App\Contact\Domain\ContactMessage;
use App\Contact\Domain\ContactMessageRepository;
use App\Contact\Infrastructure\Console\SeedContactE2eCommand;
use App\Identity\Application\ActorOfEmail;
use Doctrine\DBAL\Connection;
use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Bundle\FrameworkBundle\Console\Application;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Tester\CommandTester;

final class SeedContactE2eCommandTest extends KernelTestCase
{
    #[\Override]
    protected function setUp(): void
    {
        self::bootKernel();
        // Les tests partagent la base : chaque test part d'une table vide (transaction annulée ensuite).
        $this->connection()->executeStatement('DELETE FROM contact_messages');
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function nonTestEnvironments(): iterable
    {
        yield 'dev' => ['dev'];
        yield 'prod' => ['prod'];
        yield 'empty' => [''];
        yield 'near miss' => ['testing'];
    }

    #[DataProvider('nonTestEnvironments')]
    public function testRefusesToRunOutsideTheTestEnvironment(string $environment): void
    {
        $this->seedAccounts();
        $tester = new CommandTester($this->command($environment));

        $status = $tester->execute([]);

        self::assertSame(Command::FAILURE, $status);
        self::assertStringContainsString('APP_ENV=test', $tester->getDisplay());
        self::assertSame([], $this->messages()->list());
    }

    public function testRequiresTheE2eAccountsFirst(): void
    {
        $tester = $this->tester();

        $status = $tester->execute([]);

        self::assertSame(Command::FAILURE, $status);
        self::assertStringContainsString('app:e2e:seed', $tester->getDisplay());
        self::assertSame([], $this->messages()->list());
    }

    public function testSeedsOneUnreadAndOneReadFictitiousMessage(): void
    {
        $this->seedAccounts();
        $tester = $this->tester();

        $tester->execute([]);

        $tester->assertCommandIsSuccessful();
        $messages = $this->messages()->list();
        self::assertSame([SeedContactE2eCommand::UNREAD_ID, SeedContactE2eCommand::READ_ID], array_map(
            static fn(ContactMessage $message): string => $message->id(),
            $messages,
        ));
        [$unread, $read] = $messages;
        self::assertSame('non_lu', $unread->status()->value);
        self::assertSame('lu', $read->status()->value);
        self::assertSame(1, $this->messages()->countUnread());
        self::assertEquals(new \DateTimeImmutable(SeedContactE2eCommand::UNREAD_RECEIVED_AT), $unread->receivedAt());
        self::assertEquals(new \DateTimeImmutable(SeedContactE2eCommand::READ_RECEIVED_AT), $read->receivedAt());
        self::assertSame([
            'name' => 'Visiteur Exemple',
            'email' => 'visiteur@e2e.test',
            'subject' => 'Exemple de message non lu',
            'message' => "Bonjour,\nCeci est un message d'exemple, encore non lu.",
        ], $unread->content()->toArray());
        self::assertSame([
            'name' => 'Lectrice Exemple',
            'email' => 'lectrice@e2e.test',
            'subject' => 'Exemple de message lu',
            'message' => "Bonjour,\nCeci est un message d'exemple, déjà lu.",
        ], $read->content()->toArray());
        // Lu au nom de Jean, et audité comme dans l'admin (sans donnée personnelle).
        self::assertSame(1, $this->auditEntries('contact_message.status_changed', SeedContactE2eCommand::READ_ID));
        self::assertSame(0, $this->auditEntries('contact_message.status_changed', SeedContactE2eCommand::UNREAD_ID));
    }

    public function testIsIdempotentAndKeepsExistingMessagesAsTheyAre(): void
    {
        $this->seedAccounts();
        $this->tester()->execute([]);
        // Jean a marqué le message lu comme non lu entre deux passages : le seed n'y touche pas.
        $this->connection()->executeStatement(
            'UPDATE contact_messages SET status = :status WHERE id = :id',
            ['status' => 'non_lu', 'id' => SeedContactE2eCommand::READ_ID],
        );
        $this->entityManager()->clear();
        $tester = $this->tester();

        $tester->execute([]);

        $tester->assertCommandIsSuccessful();
        self::assertCount(2, $this->messages()->list());
        self::assertSame(2, $this->messages()->countUnread());
        self::assertSame(1, $this->auditEntries('contact_message.status_changed', SeedContactE2eCommand::READ_ID));
    }

    private function seedAccounts(): void
    {
        $kernel = self::$kernel;
        self::assertNotNull($kernel);
        new CommandTester(new Application($kernel)->find('app:e2e:seed'))->execute([]);
    }

    private function tester(): CommandTester
    {
        $kernel = self::$kernel;
        self::assertNotNull($kernel);

        return new CommandTester(new Application($kernel)->find('app:e2e:seed-contact'));
    }

    private function command(string $environment): SeedContactE2eCommand
    {
        $container = self::getContainer();

        return new SeedContactE2eCommand(
            $container->get(ActorOfEmail::class),
            $this->messages(),
            $container->get(ChangeContactMessageStatusHandler::class),
            $this->entityManager(),
            $environment,
        );
    }

    private function auditEntries(string $action, string $targetId): int
    {
        $count = $this->connection()->fetchOne(
            'SELECT COUNT(*) FROM audit_entries WHERE action = :action AND subject_id = :target',
            ['action' => $action, 'target' => $targetId],
        );
        self::assertIsNumeric($count);

        return (int) $count;
    }

    private function messages(): ContactMessageRepository
    {
        return self::getContainer()->get(ContactMessageRepository::class);
    }

    private function entityManager(): EntityManagerInterface
    {
        return self::getContainer()->get(EntityManagerInterface::class);
    }

    private function connection(): Connection
    {
        return self::getContainer()->get(Connection::class);
    }
}
