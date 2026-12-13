<?php

declare(strict_types=1);

namespace App\Tests\Integration\Identity\Console;

use App\Identity\Application\PasswordHasher;
use App\Identity\Domain\Account;
use App\Identity\Domain\AccountRepository;
use App\Identity\Domain\ApiToken;
use App\Identity\Domain\ApiTokenKind;
use App\Identity\Domain\ApiTokenRepository;
use App\Shared\Domain\ActorRole;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Console\Application;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Clock\MockClock;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Helper\QuestionHelper;
use Symfony\Component\Console\Tester\CommandTester;

final class IdentityCommandsTest extends KernelTestCase
{
    private string $email;

    protected function setUp(): void
    {
        self::bootKernel();
        // Les réponses masquées sont lues sur le flux de test, sans stty.
        QuestionHelper::disableStty();
        $this->email = \sprintf('cli-%s@example.test', bin2hex(random_bytes(6)));
    }

    public function testCreateAccountAsksTheHiddenPasswordTwice(): void
    {
        $tester = $this->tester('app:account:create');
        $tester->setInputs(['s3cret passphrase long', 's3cret passphrase long']);

        $tester->execute(['email' => strtoupper($this->email), 'role' => 'owner'], ['interactive' => true]);

        $tester->assertCommandIsSuccessful();
        self::assertStringNotContainsString('s3cret passphrase long', $tester->getDisplay());
        $account = $this->accounts()->ofEmail($this->email);
        self::assertInstanceOf(Account::class, $account);
        self::assertSame(ActorRole::Owner, $account->role());
        self::assertNotSame('s3cret passphrase long', $account->passwordHash());
        self::assertTrue($this->passwords()->verify($account->passwordHash(), 's3cret passphrase long'));
        self::assertStringContainsString($account->id(), $tester->getDisplay());
    }

    public function testCreateAccountReadsThePasswordFromStdin(): void
    {
        $tester = $this->tester('app:account:create');
        $tester->setInputs([' with spaces around it ']);

        $tester->execute(['email' => $this->email, 'role' => 'agent', '--password-stdin' => true], ['interactive' => false]);

        $tester->assertCommandIsSuccessful();
        $account = $this->accounts()->ofEmail($this->email);
        self::assertInstanceOf(Account::class, $account);
        self::assertSame(ActorRole::Agent, $account->role());
        self::assertTrue($this->passwords()->verify($account->passwordHash(), ' with spaces around it '));
    }

    public function testCreateAccountRefusesADuplicateEmail(): void
    {
        $this->createAccount();
        $tester = $this->tester('app:account:create');
        $tester->setInputs(['another long password']);

        $status = $tester->execute(['email' => ' ' . strtoupper($this->email), 'role' => 'agent', '--password-stdin' => true], ['interactive' => false]);

        self::assertSame(Command::FAILURE, $status);
        self::assertStringContainsString('Un compte existe déjà', $tester->getDisplay());
    }

    public function testCreateAccountRefusesAPasswordShorterThan16Characters(): void
    {
        $tester = $this->tester('app:account:create');
        $tester->setInputs(['fifteen chars!!']);

        $status = $tester->execute(['email' => $this->email, 'role' => 'owner', '--password-stdin' => true], ['interactive' => false]);

        self::assertSame(Command::FAILURE, $status);
        self::assertStringContainsString('Le mot de passe doit contenir au moins 16 caractères.', $tester->getDisplay());
        self::assertNull($this->accounts()->ofEmail($this->email));
    }

    public function testCreateAccountRefusesMismatchingConfirmation(): void
    {
        $tester = $this->tester('app:account:create');
        $tester->setInputs(['first long password', 'second long password']);

        $status = $tester->execute(['email' => $this->email, 'role' => 'owner'], ['interactive' => true]);

        self::assertSame(Command::FAILURE, $status);
        self::assertStringContainsString('ne correspondent pas', $tester->getDisplay());
        self::assertNull($this->accounts()->ofEmail($this->email));
    }

    public function testCreateAccountRequiresStdinWhenNotInteractive(): void
    {
        $tester = $this->tester('app:account:create');

        $status = $tester->execute(['email' => $this->email, 'role' => 'owner'], ['interactive' => false]);

        self::assertSame(Command::FAILURE, $status);
        self::assertStringContainsString('--password-stdin', $tester->getDisplay());
    }

    public function testCreateAccountRefusesAnUnknownRole(): void
    {
        $tester = $this->tester('app:account:create');

        $status = $tester->execute(['email' => $this->email, 'role' => 'admin'], ['interactive' => false]);

        self::assertSame(Command::INVALID, $status);
        self::assertStringContainsString('Rôle invalide', $tester->getDisplay());
    }

    public function testCreateAccountRefusesAnInvalidEmail(): void
    {
        $tester = $this->tester('app:account:create');
        $tester->setInputs(['long enough password']);

        $status = $tester->execute(['email' => 'not-an-email', 'role' => 'owner', '--password-stdin' => true], ['interactive' => false]);

        self::assertSame(Command::FAILURE, $status);
        self::assertStringContainsString('Adresse e-mail invalide.', $tester->getDisplay());
    }

    public function testIssueTokenPrintsThePlainTokenExactlyOnce(): void
    {
        $this->createAccount(ActorRole::Agent);
        $tester = $this->tester('app:token:issue');

        $tester->execute(['email' => $this->email, 'name' => 'ci']);

        $tester->assertCommandIsSuccessful();
        $display = $tester->getDisplay();
        self::assertSame(1, preg_match_all('/jm_[A-Za-z0-9_-]{43}/', $display, $matches));
        $plain = $matches[0][0];
        $token = $this->tokens()->ofHash(ApiToken::hashOf($plain));
        self::assertInstanceOf(ApiToken::class, $token);
        self::assertSame(ApiTokenKind::Personal, $token->kind());
        self::assertSame('ci', $token->name());
        self::assertStringContainsString($token->id(), $display);
    }

    public function testIssueTokenRefusesTheOwnerAccount(): void
    {
        $this->createAccount(ActorRole::Owner);
        $tester = $this->tester('app:token:issue');

        $status = $tester->execute(['email' => $this->email, 'name' => 'ci']);

        self::assertSame(Command::FAILURE, $status);
        self::assertStringContainsString('Les jetons personnels sont réservés au compte agent.', $tester->getDisplay());
        self::assertDoesNotMatchRegularExpression('/jm_[A-Za-z0-9_-]{43}/', $tester->getDisplay());
    }

    public function testIssueTokenFailsForAnUnknownAccount(): void
    {
        $tester = $this->tester('app:token:issue');

        $status = $tester->execute(['email' => $this->email, 'name' => 'ci']);

        self::assertSame(Command::FAILURE, $status);
        self::assertStringContainsString('Aucun compte', $tester->getDisplay());
    }

    public function testIssueTokenRefusesABlankName(): void
    {
        $this->createAccount(ActorRole::Agent);
        $tester = $this->tester('app:token:issue');

        $status = $tester->execute(['email' => $this->email, 'name' => ' ']);

        self::assertSame(Command::FAILURE, $status);
        self::assertStringContainsString('Le nom du jeton est obligatoire.', $tester->getDisplay());
    }

    public function testRevokeTokenRevokesById(): void
    {
        $accountId = $this->createAccount();
        [$token] = ApiToken::issue($accountId, ApiTokenKind::Personal, 'ci', $this->clock()->now());
        $this->tokens()->save($token);
        $tester = $this->tester('app:token:revoke');

        $tester->execute(['tokenId' => $token->id()]);

        $tester->assertCommandIsSuccessful();
        $reloaded = $this->tokens()->ofId($token->id());
        self::assertInstanceOf(ApiToken::class, $reloaded);
        self::assertFalse($reloaded->isUsable($this->clock()->now()));
    }

    public function testRevokeTokenFailsForAnUnknownId(): void
    {
        $tester = $this->tester('app:token:revoke');

        $status = $tester->execute(['tokenId' => 'not-a-uuid']);

        self::assertSame(Command::FAILURE, $status);
        self::assertStringContainsString('Aucun jeton', $tester->getDisplay());
    }

    public function testPurgeTokenDeletesExpiredTokensAndKeepsTheOthers(): void
    {
        $accountId = $this->createAccount(ActorRole::Agent);
        $now = $this->clock()->now();
        [$expired] = ApiToken::issue($accountId, ApiTokenKind::Session, 'session', $now->modify('-13 hours'));
        [$expiringNow] = ApiToken::issue($accountId, ApiTokenKind::Session, 'session', $now->modify('-12 hours'));
        [$valid] = ApiToken::issue($accountId, ApiTokenKind::Session, 'session', $now->modify('-11 hours'));
        [$personal] = ApiToken::issue($accountId, ApiTokenKind::Personal, 'ci', $now->modify('-1 year'));
        foreach ([$expired, $expiringNow, $valid, $personal] as $token) {
            $this->tokens()->save($token);
        }
        $tester = $this->tester('app:token:purge');

        $status = $tester->execute([]);

        self::assertSame(Command::SUCCESS, $status);
        self::assertSame("2 jetons supprimés.\n", $tester->getDisplay(true));
        self::getContainer()->get(EntityManagerInterface::class)->clear();
        self::assertNull($this->tokens()->ofId($expired->id()));
        self::assertNull($this->tokens()->ofId($expiringNow->id()));
        self::assertInstanceOf(ApiToken::class, $this->tokens()->ofId($valid->id()));
        self::assertInstanceOf(ApiToken::class, $this->tokens()->ofId($personal->id()));
    }

    public function testPurgeTokenFollowsTheClock(): void
    {
        $accountId = $this->createAccount(ActorRole::Agent);
        [$token] = ApiToken::issue($accountId, ApiTokenKind::Session, 'session', $this->clock()->now());
        $this->tokens()->save($token);

        $this->tester('app:token:purge')->execute([]);
        self::getContainer()->get(EntityManagerInterface::class)->clear();
        self::assertInstanceOf(ApiToken::class, $this->tokens()->ofId($token->id()));

        $this->clock()->modify('+12 hours');
        $tester = $this->tester('app:token:purge');
        $tester->execute([]);

        self::assertSame("1 jetons supprimés.\n", $tester->getDisplay(true));
        self::getContainer()->get(EntityManagerInterface::class)->clear();
        self::assertNull($this->tokens()->ofId($token->id()));
    }

    private function createAccount(ActorRole $role = ActorRole::Owner): string
    {
        $account = Account::register($this->email, $this->passwords()->hash('long enough password'), $role, $this->clock()->now());
        $this->accounts()->save($account);

        return $account->id();
    }

    private function tester(string $name): CommandTester
    {
        $kernel = self::$kernel;
        self::assertNotNull($kernel);

        return new CommandTester(new Application($kernel)->find($name));
    }

    private function accounts(): AccountRepository
    {
        return self::getContainer()->get(AccountRepository::class);
    }

    private function tokens(): ApiTokenRepository
    {
        return self::getContainer()->get(ApiTokenRepository::class);
    }

    private function passwords(): PasswordHasher
    {
        return self::getContainer()->get(PasswordHasher::class);
    }

    private function clock(): MockClock
    {
        $service = self::getContainer()->get(MockClock::class);
        self::assertInstanceOf(MockClock::class, $service);

        return $service;
    }
}
