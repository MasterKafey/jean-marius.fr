<?php

declare(strict_types=1);

namespace App\Tests\Unit\Identity\Infrastructure;

use App\Identity\Application\CreateAccount;
use App\Identity\Domain\Account;
use App\Identity\Domain\AccountRepository;
use App\Identity\Infrastructure\Console\SeedE2eCommand;
use App\Shared\Domain\ActorRole;
use App\Tests\Unit\Identity\Application\RecordingHasher;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Clock\MockClock;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Tester\CommandTester;

final class SeedE2eCommandTest extends TestCase
{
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
        $accounts = new ArrayAccounts();
        $tester = new CommandTester($this->command($accounts, $environment));

        $status = $tester->execute([]);

        self::assertSame(Command::FAILURE, $status);
        self::assertStringContainsString('APP_ENV=test', $tester->getDisplay());
        self::assertSame([], $accounts->all());
    }

    public function testSeedsAnOwnerAndAnAgentInTheTestEnvironment(): void
    {
        $accounts = new ArrayAccounts();
        $tester = new CommandTester($this->command($accounts, 'test'));

        $tester->execute([]);

        $tester->assertCommandIsSuccessful();
        self::assertSame(ActorRole::Owner, $accounts->ofEmail('owner@e2e.test')?->role());
        self::assertSame(ActorRole::Agent, $accounts->ofEmail('agent@e2e.test')?->role());
    }

    public function testIsIdempotent(): void
    {
        $accounts = new ArrayAccounts();
        $tester = new CommandTester($this->command($accounts, 'test'));

        $tester->execute([]);
        $tester->execute([]);

        $tester->assertCommandIsSuccessful();
        self::assertCount(2, $accounts->all());
    }

    private function command(AccountRepository $accounts, string $environment): SeedE2eCommand
    {
        $createAccount = new CreateAccount($accounts, new RecordingHasher(), new MockClock('2026-12-10 12:00:00'));

        return new SeedE2eCommand($createAccount, $accounts, $environment);
    }
}

final class ArrayAccounts implements AccountRepository
{
    /** @var array<string, Account> */
    private array $byEmail = [];

    #[\Override]
    public function ofEmail(string $email): ?Account
    {
        return $this->byEmail[$email] ?? null;
    }

    #[\Override]
    public function ofId(string $id): ?Account
    {
        foreach ($this->byEmail as $account) {
            if ($account->id() === $id) {
                return $account;
            }
        }

        return null;
    }

    #[\Override]
    public function save(Account $account): void
    {
        $this->byEmail[$account->email()] = $account;
    }

    /**
     * @return array<string, Account>
     */
    public function all(): array
    {
        return $this->byEmail;
    }
}
