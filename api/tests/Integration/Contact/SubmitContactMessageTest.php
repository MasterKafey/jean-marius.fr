<?php

declare(strict_types=1);

namespace App\Tests\Integration\Contact;

use App\Contact\Domain\ContactMessage;
use App\Contact\Domain\ContactMessageContent;
use App\Contact\Domain\ContactMessageRepository;
use App\Contact\Domain\ContactMessageStatus;
use App\Shared\Domain\UuidV7;
use App\Tests\Support\AltchaSolver;
use App\Tests\Support\RecordingLogger;
use App\Tests\Support\SwitchableMailerTransport;
use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\Clock\MockClock;
use Symfony\Component\Mime\Email;

/**
 * Envoi public d'un message de contact : champ piège, jeton signé, limite de
 * débit par IP cliente, validation, preuve de travail ALTCHA, quarantaine,
 * enregistrement puis notification par e-mail (transport null:// et
 * assertions Mailer de Symfony).
 */
final class SubmitContactMessageTest extends WebTestCase
{
    private const string PROXY_KEY = 'dev-only-secret';
    private const string RECEIVED = '{"status":"received"}';
    private const string TOO_MANY = 'Trop de messages envoyés. Réessayez dans une heure.';

    private KernelBrowser $client;

    /** IP propre au test : le quota (cache partagé) ne fuit pas d'un test ou d'un worker à l'autre. */
    private string $ip;

    /** @var array<string, string|false> */
    private array $savedEnv = [];

    /** @var array<string, string|false> */
    private array $savedProcessEnv = [];

    protected function setUp(): void
    {
        $this->boot();
        RecordingLogger::$records = [];
    }

    protected function tearDown(): void
    {
        SwitchableMailerTransport::$failing = false;
        foreach ($this->savedEnv as $name => $value) {
            if (false === $value) {
                unset($_ENV[$name], $_SERVER[$name]);
            } else {
                $_ENV[$name] = $_SERVER[$name] = $value;
            }
        }
        foreach ($this->savedProcessEnv as $name => $value) {
            putenv(false === $value ? $name : $name . '=' . $value);
        }
        parent::tearDown();
    }

    private function boot(): void
    {
        self::ensureKernelShutdown();
        $this->client = self::createClient();
        // Un seul noyau par test : l'horloge réglée et les e-mails journalisés restent.
        $this->client->disableReboot();
        $this->ip = $this->randomIp();
    }

    private function randomIp(): string
    {
        return \sprintf('10.%d.%d.%d', random_int(0, 255), random_int(0, 255), random_int(1, 254));
    }

    private function withEnv(string $name, string $value): void
    {
        $this->savedEnv[$name] ??= \is_string($_ENV[$name] ?? null) ? $_ENV[$name] : false;
        $_ENV[$name] = $_SERVER[$name] = $value;
    }

    /**
     * Retire aussi la variable de l'environnement du processus : paratest
     * transmet celles de .env.test aux workers, que Symfony lit via getenv().
     */
    private function withoutEnv(string $name): void
    {
        $this->savedEnv[$name] ??= \is_string($_ENV[$name] ?? null) ? $_ENV[$name] : false;
        $this->savedProcessEnv[$name] ??= getenv($name);
        unset($_ENV[$name], $_SERVER[$name]);
        putenv($name);
    }

    /**
     * Défi ALTCHA émis par l'API pour l'IP du test.
     *
     * @return array<mixed>
     */
    private function challenge(): array
    {
        $this->client->request('GET', '/api/contact/challenge', server: ['REMOTE_ADDR' => $this->ip]);
        self::assertResponseStatusCodeSame(200);
        $data = json_decode((string) $this->client->getResponse()->getContent(), true, flags: \JSON_THROW_ON_ERROR);
        self::assertIsArray($data);

        return $data;
    }

    /**
     * Solution d'un défi émis par l'API, résolue par force brute (petit
     * maxnumber de .env.test), comme le ferait le widget.
     */
    private function altcha(): string
    {
        return AltchaSolver::solve($this->challenge());
    }

    private function clock(): MockClock
    {
        $clock = self::getContainer()->get(MockClock::class);
        self::assertInstanceOf(MockClock::class, $clock);

        return $clock;
    }

    /**
     * Jeton émis par l'API, puis l'horloge avance de $age secondes.
     */
    private function formToken(int $age = 10): string
    {
        $this->client->request('GET', '/api/contact/form-token');
        self::assertResponseStatusCodeSame(200);
        $data = json_decode((string) $this->client->getResponse()->getContent(), true, flags: \JSON_THROW_ON_ERROR);
        self::assertIsArray($data);
        self::assertIsString($data['token']);
        $this->clock()->sleep($age);

        return $data['token'];
    }

    /**
     * @param array<string, string> $overrides
     *
     * @return array<string, string>
     */
    private function fields(array $overrides = []): array
    {
        return array_merge([
            'name' => 'Claire Martin',
            'email' => 'claire@example.com',
            'subject' => 'Un projet de refonte',
            'message' => "Bonjour,\nj'ai un projet.",
            'website' => '',
        ], $overrides);
    }

    /**
     * @param array<string, mixed>  $body
     * @param array<string, string> $server en-têtes et paramètres serveur en plus
     */
    private function submit(array $body, array $server = []): void
    {
        $this->client->request(
            'POST',
            '/api/contact',
            server: array_merge(['REMOTE_ADDR' => $this->ip, 'CONTENT_TYPE' => 'application/json'], $server),
            content: json_encode($body, \JSON_THROW_ON_ERROR),
        );
    }

    /**
     * @param array<string, string> $overrides
     * @param array<string, string> $server
     */
    private function submitValid(array $overrides = [], array $server = []): void
    {
        $this->submit([...$this->fields($overrides), 'altcha' => $this->altcha(), 'token' => $this->formToken()], $server);
    }

    /**
     * Messages enregistrés, hors indésirables (liste par défaut de l'admin).
     *
     * @return list<ContactMessage>
     */
    private function stored(): array
    {
        self::getContainer()->get(EntityManagerInterface::class)->clear();

        return self::getContainer()->get(ContactMessageRepository::class)->list();
    }

    /**
     * @return list<ContactMessage>
     */
    private function spam(): array
    {
        self::getContainer()->get(EntityManagerInterface::class)->clear();

        return self::getContainer()->get(ContactMessageRepository::class)->list(ContactMessageStatus::Spam);
    }

    /**
     * Message enregistré directement, reçu à $at.
     */
    private function receivedAt(\DateTimeImmutable $at, string $text, bool $quarantined = false): void
    {
        $content = ContactMessageContent::fromArray(['name' => 'Visiteur', 'email' => 'visiteur@example.com', 'subject' => 'Déjà reçu', 'message' => $text]);
        self::getContainer()->get(ContactMessageRepository::class)->save(ContactMessage::receive(UuidV7::generate($at), $content, $at, $quarantined));
    }

    private function onlyEmail(): Email
    {
        self::assertEmailCount(1);
        $email = self::getMailerMessage();
        self::assertInstanceOf(Email::class, $email);

        return $email;
    }

    private function assertReceived(): void
    {
        self::assertResponseStatusCodeSame(202);
        self::assertSame(self::RECEIVED, $this->client->getResponse()->getContent());
        self::assertTrue($this->client->getResponse()->headers->hasCacheControlDirective('no-store'));
    }

    private function assertTooMany(): void
    {
        self::assertResponseStatusCodeSame(429);
        $data = json_decode((string) $this->client->getResponse()->getContent(), true, flags: \JSON_THROW_ON_ERROR);
        self::assertSame(['error' => 'too_many_messages', 'message' => self::TOO_MANY], $data);
        // Borné par deux intervalles (fenêtre glissante de Symfony) : l'horloge figée
        // des tests, décalée de jours sur l'heure murale du limiteur, ne doit pas
        // entrer dans le calcul.
        $retryAfter = (int) $this->client->getResponse()->headers->get('Retry-After');
        self::assertGreaterThanOrEqual(1, $retryAfter);
        self::assertLessThanOrEqual(2 * 3600, $retryAfter);
    }

    public function testFormTokenIsTimestampAndSignature(): void
    {
        $token = $this->formToken(0);

        self::assertMatchesRegularExpression('/^\d+\.[A-Za-z0-9_-]{43}$/', $token);
        self::assertSame((string) $this->clock()->now()->getTimestamp(), explode('.', $token)[0]);
        self::assertTrue($this->client->getResponse()->headers->hasCacheControlDirective('no-store'));
    }

    public function testValidSubmissionStoresUnreadMessageAndSendsOneEmail(): void
    {
        $this->submitValid();

        $this->assertReceived();
        $stored = $this->stored();
        self::assertCount(1, $stored);
        self::assertSame(ContactMessageStatus::Unread, $stored[0]->status());
        self::assertSame('Claire Martin', $stored[0]->content()->name);
        self::assertSame($this->clock()->now()->getTimestamp(), $stored[0]->receivedAt()->getTimestamp());

        $email = $this->onlyEmail();
        self::assertSame(['jean@example.com'], array_map(static fn(\Symfony\Component\Mime\Address $a): string => $a->getAddress(), $email->getTo()));
        self::assertSame(['site@example.com'], array_map(static fn(\Symfony\Component\Mime\Address $a): string => $a->getAddress(), $email->getFrom()));
        self::assertSame(['claire@example.com'], array_map(static fn(\Symfony\Component\Mime\Address $a): string => $a->getAddress(), $email->getReplyTo()));
        self::assertSame('[jean-marius.fr] Un projet de refonte', $email->getSubject());
        $body = (string) $email->getTextBody();
        self::assertStringContainsString('http://localhost:3000/admin/messages/' . $stored[0]->id(), $body);
        self::assertStringContainsString('Claire Martin', $body);
        self::assertStringContainsString('claire@example.com', $body);
        self::assertStringContainsString('Un projet de refonte', $body);
        self::assertStringContainsString("Bonjour,\nj'ai un projet.", $body);
    }

    public function testNotificationBodyIsPlainTextAndKeepsLineBreaks(): void
    {
        // Sans balise (un message balisé part en quarantaine, sans e-mail) : chevrons et esperluette restent du texte.
        $message = "Bonjour,\nsi 3 < 4 et a<b alors x>y\n\n« gras » & émojis 🎉";

        $this->submitValid(['message' => $message]);

        $this->assertReceived();
        $email = $this->onlyEmail();
        self::assertNull($email->getHtmlBody());
        self::assertSame('text', $email->getBody()->getMediaType());
        self::assertSame('plain', $email->getBody()->getMediaSubtype());
        self::assertStringContainsString($message, (string) $email->getTextBody());
        self::assertSame($message, $this->stored()[0]->content()->message);
    }

    public function testChallengeIsAltchaJsonValidTwentyMinutes(): void
    {
        $challenge = $this->challenge();

        self::assertSame(['algorithm', 'challenge', 'maxnumber', 'salt', 'signature'], array_keys($challenge));
        self::assertSame('SHA-256', $challenge['algorithm']);
        // CONTACT_ALTCHA_MAX_NUMBER de .env.test : petit, pour résoudre vite.
        self::assertSame(1000, $challenge['maxnumber']);
        self::assertIsString($challenge['salt']);
        self::assertStringEndsWith('?expires=' . ($this->clock()->now()->getTimestamp() + 20 * 60) . '&', $challenge['salt']);
        self::assertTrue($this->client->getResponse()->headers->hasCacheControlDirective('no-store'));
    }

    public function testChallengeMaxNumberDefaultsTo50000(): void
    {
        $this->withoutEnv('CONTACT_ALTCHA_MAX_NUMBER');
        $this->boot();

        self::assertSame(50000, $this->challenge()['maxnumber']);
    }

    public function testChallengeMaxNumberIsSetByContactAltchaMaxNumber(): void
    {
        $this->withEnv('CONTACT_ALTCHA_MAX_NUMBER', '10');
        $this->boot();

        self::assertSame(10, $this->challenge()['maxnumber']);
    }

    public function testSixtyFirstChallengeInAnHourGives429(): void
    {
        for ($i = 0; $i < 60; ++$i) {
            $this->client->request('GET', '/api/contact/challenge', server: ['REMOTE_ADDR' => $this->ip]);
            self::assertResponseStatusCodeSame(200);
        }

        $this->client->request('GET', '/api/contact/challenge', server: ['REMOTE_ADDR' => $this->ip]);

        self::assertResponseStatusCodeSame(429);
        $data = json_decode((string) $this->client->getResponse()->getContent(), true, flags: \JSON_THROW_ON_ERROR);
        self::assertSame(['error' => 'too_many_challenges', 'message' => 'Trop de demandes. Réessayez dans une heure.'], $data);
        $retryAfter = (int) $this->client->getResponse()->headers->get('Retry-After');
        self::assertGreaterThanOrEqual(1, $retryAfter);
        self::assertLessThanOrEqual(2 * 3600, $retryAfter);
        self::assertTrue($this->client->getResponse()->headers->hasCacheControlDirective('no-store'));

        // Une autre IP garde son propre quota, et l'envoi d'un message n'est pas concerné.
        $this->client->request('GET', '/api/contact/challenge', server: ['REMOTE_ADDR' => $this->randomIp()]);
        self::assertResponseStatusCodeSame(200);
        $this->submit([...$this->fields(), 'token' => $this->formToken()]);
        $this->assertReceived();
    }

    public function testValidProofAndCleanMessageIsUnread(): void
    {
        $this->submit([...$this->fields(), 'altcha' => $this->altcha(), 'token' => $this->formToken()]);

        $this->assertReceived();
        $stored = $this->stored();
        self::assertCount(1, $stored);
        self::assertSame('non_lu', $stored[0]->status()->value);
        self::assertSame([], $this->spam());
        self::assertEmailCount(1);
    }

    public function testMissingProofIsQuarantinedWithoutEmail(): void
    {
        $this->submit([...$this->fields(), 'token' => $this->formToken()]);

        $this->assertReceived();
        self::assertSame([], $this->stored());
        $spam = $this->spam();
        self::assertCount(1, $spam);
        self::assertSame('indesirable', $spam[0]->status()->value);
        self::assertEmailCount(0);
    }

    /**
     * @return iterable<string, array{mixed}>
     */
    public static function malformedProofs(): iterable
    {
        yield 'nombre' => [12345];
        yield 'objet' => [['algorithm' => 'SHA-256']];
        yield 'nul' => [null];
        yield 'chaîne vide' => [''];
        yield 'pas du base64' => ['%%%'];
        yield 'base64 sans JSON' => [base64_encode('pas du JSON')];
        yield 'mauvais algorithme' => [AltchaSolver::payload(['algorithm' => 'SHA-1', 'challenge' => 'a', 'number' => 1, 'salt' => 'b', 'signature' => 'c'])];
        yield 'nombre négatif' => [AltchaSolver::payload(['algorithm' => 'SHA-256', 'challenge' => 'a', 'number' => -1, 'salt' => 'b', 'signature' => 'c'])];
        yield 'trop long' => [str_repeat('A', 100_000)];
    }

    #[DataProvider('malformedProofs')]
    public function testMalformedProofIsQuarantinedWithoutError(mixed $altcha): void
    {
        $this->submit([...$this->fields(), 'altcha' => $altcha, 'token' => $this->formToken()]);

        $this->assertReceived();
        self::assertSame([], $this->stored());
        self::assertCount(1, $this->spam());
        self::assertEmailCount(0);
    }

    public function testTamperedProofIsQuarantined(): void
    {
        $fields = AltchaSolver::decode($this->altcha());
        $signature = $fields['signature'];
        self::assertIsString($signature);
        $fields['signature'] = strrev($signature);

        $this->submit([...$this->fields(), 'altcha' => AltchaSolver::payload($fields), 'token' => $this->formToken()]);

        $this->assertReceived();
        self::assertSame([], $this->stored());
        self::assertCount(1, $this->spam());
        self::assertEmailCount(0);
    }

    public function testProofExpiredAfterTwentyOneMinutesIsQuarantined(): void
    {
        $altcha = $this->altcha();
        $token = $this->formToken(21 * 60);

        $this->submit([...$this->fields(), 'altcha' => $altcha, 'token' => $token]);

        $this->assertReceived();
        self::assertSame([], $this->stored());
        self::assertCount(1, $this->spam());
        self::assertEmailCount(0);
    }

    public function testSameProofTwiceIsQuarantinedTheSecondTime(): void
    {
        $altcha = $this->altcha();

        $this->submit([...$this->fields(['message' => 'Premier message']), 'altcha' => $altcha, 'token' => $this->formToken()]);
        $this->assertReceived();
        self::assertEmailCount(1);
        $this->submit([...$this->fields(['message' => 'Second message']), 'altcha' => $altcha, 'token' => $this->formToken()]);
        $this->assertReceived();
        self::assertEmailCount(0);

        $kept = $this->stored();
        self::assertCount(1, $kept);
        self::assertSame('Premier message', $kept[0]->content()->message);
        $spam = $this->spam();
        self::assertCount(1, $spam);
        self::assertSame('Second message', $spam[0]->content()->message);
    }

    public function testRefusedSubmissionDoesNotConsumeProof(): void
    {
        // Le visiteur corrige un champ et renvoie la même solution : elle reste valable.
        $altcha = $this->altcha();

        $this->submit([...$this->fields(['email' => 'pas-une-adresse']), 'altcha' => $altcha, 'token' => $this->formToken()]);
        self::assertResponseStatusCodeSame(422);
        $this->submit([...$this->fields(), 'altcha' => $altcha, 'token' => $this->formToken()]);

        $this->assertReceived();
        self::assertCount(1, $this->stored());
        self::assertSame([], $this->spam());
        self::assertEmailCount(1);
    }

    public function testThrottledSubmissionDoesNotConsumeProof(): void
    {
        $this->withEnv('CONTACT_RATE_LIMIT', '1');
        $this->boot();
        $this->submitValid(['message' => 'Premier message']);
        $this->assertReceived();
        $altcha = $this->altcha();

        $this->submit([...$this->fields(), 'altcha' => $altcha, 'token' => $this->formToken()]);
        $this->assertTooMany();
        $this->ip = $this->randomIp();
        $this->submit([...$this->fields(), 'altcha' => $altcha, 'token' => $this->formToken()]);

        $this->assertReceived();
        self::assertCount(2, $this->stored());
        self::assertSame([], $this->spam());
    }

    public function testHoneypotFilledGives202AndStoresNothing(): void
    {
        // Les envois piégés ne consomment pas le quota : le 7e, légitime, passe.
        for ($i = 0; $i < 6; ++$i) {
            $this->submitValid(['website' => 'https://spam.example.com']);
            $this->assertReceived();
        }
        self::assertSame([], $this->stored());
        self::assertEmailCount(0);

        $this->submitValid();

        $this->assertReceived();
        self::assertCount(1, $this->stored());
    }

    public function testMissingTooFreshOrExpiredTokenGives202AndStoresNothing(): void
    {
        $fields = $this->fields();
        $valid = $this->formToken();
        [$issuedAt, $signature] = explode('.', $valid);
        $bodies = [
            'absent' => $fields,
            'pas une chaîne' => [...$fields, 'token' => 12345],
            'mal formé' => [...$fields, 'token' => 'abc'],
            'signature falsifiée' => [...$fields, 'token' => ((int) $issuedAt - 60) . '.' . $signature],
            'trop frais (1 s)' => [...$fields, 'token' => $this->formToken(1)],
            'expiré (2 h 1 min)' => [...$fields, 'token' => $this->formToken(2 * 3600 + 60)],
        ];

        // Plus de soumissions que le quota : aucune ne le consomme.
        foreach ($bodies as $case => $body) {
            $this->submit($body);
            self::assertSame(202, $this->client->getResponse()->getStatusCode(), $case);
            self::assertSame(self::RECEIVED, $this->client->getResponse()->getContent(), $case);
        }

        self::assertSame([], $this->stored());
        self::assertEmailCount(0);
    }

    public function testInvalidFieldsGive422WithFrenchMessages(): void
    {
        $this->submitValid([
            'name' => '   ',
            'email' => 'pas-une-adresse',
            'subject' => str_repeat('a', 151),
            'message' => '',
        ]);

        self::assertResponseStatusCodeSame(422);
        $data = json_decode((string) $this->client->getResponse()->getContent(), true, flags: \JSON_THROW_ON_ERROR);
        self::assertSame(['violations' => [
            ['field' => 'name', 'message' => 'Ce champ est obligatoire.'],
            ['field' => 'email', 'message' => 'Adresse e-mail invalide.'],
            ['field' => 'subject', 'message' => '150 caractères maximum.'],
            ['field' => 'message', 'message' => 'Ce champ est obligatoire.'],
        ]], $data);
        self::assertSame([], $this->stored());
        self::assertEmailCount(0);
    }

    public function testSixthSubmissionInAnHourGives429(): void
    {
        // Un envoi refusé (422) consomme aussi le quota.
        $this->submitValid(['email' => 'invalide']);
        self::assertResponseStatusCodeSame(422);
        for ($i = 0; $i < 4; ++$i) {
            $this->submitValid(['message' => 'Message numéro ' . $i]);
            $this->assertReceived();
        }

        $this->submitValid(['message' => 'Message numéro 4']);

        $this->assertTooMany();
        self::assertCount(4, $this->stored());
    }

    public function testOneLinkIsAcceptedAndNotified(): void
    {
        $this->submitValid(['message' => "Bonjour,\nmon site : https://entreprise.example"]);

        $this->assertReceived();
        $stored = $this->stored();
        self::assertCount(1, $stored);
        self::assertSame(ContactMessageStatus::Unread, $stored[0]->status());
        self::assertSame([], $this->spam());
        self::assertEmailCount(1);
    }

    public function testTwoLinksAreQuarantinedWithoutEmail(): void
    {
        $this->submitValid(['message' => 'Offre : https://a.example et www.b.example']);

        $this->assertReceived();
        self::assertSame([], $this->stored());
        $spam = $this->spam();
        self::assertCount(1, $spam);
        self::assertSame('indesirable', $spam[0]->status()->value);
        self::assertSame('Offre : https://a.example et www.b.example', $spam[0]->content()->message);
        self::assertEmailCount(0);
    }

    public function testMarkupIsQuarantinedWithoutEmail(): void
    {
        $this->submitValid(['subject' => 'Promo <a href="x">ici</a>']);

        $this->assertReceived();
        self::assertSame([], $this->stored());
        self::assertCount(1, $this->spam());
        self::assertEmailCount(0);
    }

    public function testAddressInAngleBracketsIsAcceptedAndNotified(): void
    {
        $this->submitValid(['subject' => 'Contact <contact@societe.example>', 'message' => "Bonjour,\nJean <jean@example.com>"]);

        $this->assertReceived();
        self::assertCount(1, $this->stored());
        self::assertSame([], $this->spam());
        self::assertEmailCount(1);
    }

    public function testOneUrlInAngleBracketsIsUnreadAndNotified(): void
    {
        $this->submitValid(['message' => "Bonjour,\nmon site : <https://societe.example/projet>"]);

        $this->assertReceived();
        $stored = $this->stored();
        self::assertCount(1, $stored);
        self::assertSame('non_lu', $stored[0]->status()->value);
        self::assertSame([], $this->spam());
        self::assertEmailCount(1);
    }

    public function testSameTextResentIsQuarantined(): void
    {
        $this->submitValid(['message' => 'Bonjour Jean, un projet de site.']);
        $this->assertReceived();
        self::assertEmailCount(1);
        $this->submitValid(['message' => "  BONJOUR jean,\n\nun projet  de site. ", 'email' => 'autre@example.com']);
        $this->assertReceived();
        // Assertions Mailer : les e-mails de la dernière requête seulement.
        self::assertEmailCount(0);

        $kept = $this->stored();
        self::assertCount(1, $kept);
        self::assertSame(ContactMessageStatus::Unread, $kept[0]->status());
        self::assertSame('Bonjour Jean, un projet de site.', $kept[0]->content()->message);
        $spam = $this->spam();
        self::assertCount(1, $spam);
        self::assertSame('autre@example.com', $spam[0]->content()->email);
    }

    public function testDuplicateOfAMessageOlderThan30DaysIsAccepted(): void
    {
        $this->receivedAt($this->clock()->now()->modify('-31 days'), 'Bonjour Jean, un projet de site.');

        $this->submitValid(['message' => 'Bonjour Jean, un projet de site.']);

        $this->assertReceived();
        self::assertCount(2, $this->stored());
        self::assertSame([], $this->spam());
    }

    public function testDuplicateOfASpamIsQuarantined(): void
    {
        $this->receivedAt($this->clock()->now()->modify('-29 days'), 'Bonjour Jean, un projet de site.', quarantined: true);

        $this->submitValid(['message' => 'Bonjour Jean, un projet de site.']);

        $this->assertReceived();
        self::assertSame([], $this->stored());
        self::assertCount(2, $this->spam());
        self::assertEmailCount(0);
    }

    public function testTwentyFirstMessageIn24HoursIsQuarantined(): void
    {
        $now = $this->clock()->now();
        // 19 messages acceptés dans les 24 h ; les indésirables et les plus anciens ne comptent pas.
        for ($i = 0; $i < 19; ++$i) {
            $this->receivedAt($now->modify(\sprintf('-%d minutes', 10 + $i * 60)), 'Message accepté ' . $i);
        }
        for ($i = 0; $i < 3; ++$i) {
            $this->receivedAt($now->modify('-1 hour'), 'Indésirable ' . $i, quarantined: true);
        }
        $this->receivedAt($now->modify('-24 hours -1 second'), 'Message trop ancien pour compter');

        $this->submitValid(['message' => 'Le vingtième']);
        $this->assertReceived();
        self::assertCount(3, $this->spam());
        self::assertEmailCount(1);

        $this->submitValid(['message' => 'Le vingt et unième']);
        $this->assertReceived();
        self::assertEmailCount(0);

        $spam = array_map(static fn(ContactMessage $m): string => $m->content()->message, $this->spam());
        self::assertContains('Le vingt et unième', $spam);
        self::assertCount(4, $spam);
        self::assertCount(21, $this->stored());
    }

    public function testDailyLimitIsSetByContactDailyLimit(): void
    {
        $this->withEnv('CONTACT_DAILY_LIMIT', '1');
        $this->boot();
        $this->receivedAt($this->clock()->now()->modify('-1 hour'), 'Déjà un message aujourd\'hui');

        $this->submitValid();

        $this->assertReceived();
        self::assertCount(1, $this->spam());
        self::assertEmailCount(0);
    }

    public function testRateLimitIsSetByContactRateLimit(): void
    {
        $this->withEnv('CONTACT_RATE_LIMIT', '2');
        $this->boot();

        $this->submitValid();
        $this->assertReceived();
        $this->submitValid();
        $this->assertReceived();
        $this->submitValid();

        $this->assertTooMany();
    }

    public function testClientIpHeaderIgnoredWithoutValidProxyKey(): void
    {
        // Sans clé, ou avec une mauvaise : l'IP de la requête, donc un seul quota.
        for ($i = 0; $i < 5; ++$i) {
            $this->submitValid(server: ['HTTP_X_CLIENT_IP' => $this->randomIp(), 'HTTP_X_CONTACT_PROXY_KEY' => 0 === $i % 2 ? 'mauvaise-cle' : '']);
            $this->assertReceived();
        }
        $this->submitValid(server: ['HTTP_X_CLIENT_IP' => $this->randomIp()]);
        $this->assertTooMany();

        // Avec la clé : chaque IP cliente a son propre quota.
        $first = $this->randomIp();
        for ($i = 0; $i < 5; ++$i) {
            $this->submitValid(server: ['HTTP_X_CLIENT_IP' => $first, 'HTTP_X_CONTACT_PROXY_KEY' => self::PROXY_KEY]);
            $this->assertReceived();
        }
        $this->submitValid(server: ['HTTP_X_CLIENT_IP' => $first, 'HTTP_X_CONTACT_PROXY_KEY' => self::PROXY_KEY]);
        $this->assertTooMany();

        $this->submitValid(server: ['HTTP_X_CLIENT_IP' => $this->randomIp(), 'HTTP_X_CONTACT_PROXY_KEY' => self::PROXY_KEY]);
        $this->assertReceived();
    }

    public function testMailerFailureStillGives202AndKeepsMessage(): void
    {
        SwitchableMailerTransport::$failing = true;

        $this->submitValid();

        $this->assertReceived();
        $stored = $this->stored();
        self::assertCount(1, $stored);
        $errors = array_values(array_filter(RecordingLogger::$records, static fn(array $r): bool => 'error' === $r['level']));
        self::assertCount(1, $errors);
        self::assertStringContainsString($stored[0]->id(), $errors[0]['message']);
        // Hors traces de débogage : la trace SQL de Doctrine (niveau debug) n'existe qu'en mode debug.
        $journal = array_filter(RecordingLogger::$records, static fn(array $r): bool => 'debug' !== $r['level']);
        self::assertNotSame([], $journal);
        foreach ($journal as $record) {
            foreach (['Claire', 'Martin', 'claire@example.com', 'Un projet de refonte', 'Bonjour', 'jean@example.com'] as $personal) {
                self::assertStringNotContainsString($personal, $record['message'] . $record['context']);
            }
        }
    }

    /**
     * Adresses réelles que filter_var (EmailAddress::isValid) accepte et que Mime
     * refuse : barre oblique inverse échappée dans une partie locale entre
     * guillemets (RfcComplianceException), caractère de contrôle entre guillemets
     * (InvalidArgumentException).
     *
     * @return iterable<string, array{string}>
     */
    public static function addressesRefusedByMime(): iterable
    {
        yield 'barre oblique inverse échappée' => ['"\\\\"@bizarre.example.org'];
        yield 'caractère de contrôle' => ["\"\x01\"@bizarre.example.org"];
    }

    #[DataProvider('addressesRefusedByMime')]
    public function testAddressRefusedByMimeStillGives202AndLogsNoPersonalData(string $address): void
    {
        $this->submitValid(['email' => $address]);

        $this->assertReceived();
        $stored = $this->stored();
        self::assertCount(1, $stored);
        self::assertSame($address, $stored[0]->content()->email);
        self::assertEmailCount(0);
        $errors = array_values(array_filter(RecordingLogger::$records, static fn(array $r): bool => 'error' === $r['level']));
        self::assertCount(1, $errors);
        self::assertStringContainsString($stored[0]->id(), $errors[0]['message']);
        foreach (RecordingLogger::$records as $record) {
            if ('debug' === $record['level']) {
                continue; // trace SQL de Doctrine, seulement en mode debug
            }
            self::assertStringNotContainsString('bizarre.example.org', $record['message'] . $record['context']);
        }
    }
}
