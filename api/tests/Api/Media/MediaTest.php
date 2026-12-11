<?php

declare(strict_types=1);

namespace App\Tests\Api\Media;

use App\Identity\Application\CreateAccount;
use App\Identity\Application\Login;
use App\Shared\Domain\ActorRole;
use App\Tests\Support\ImageFixtures;
use App\Tests\Support\RacingMediaRepository;
use App\Tests\Support\RecordingLogger;
use Doctrine\DBAL\Connection;
use Doctrine\DBAL\DriverManager;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\HttpFoundation\File\UploadedFile;
use Symfony\Component\Uid\Uuid;

final class MediaTest extends WebTestCase
{
    private const string PASSWORD = 'correct horse battery staple';
    private const string FORMAT_MESSAGE = 'Format accepté : JPEG, PNG ou WebP.';

    private KernelBrowser $client;
    private string $dir;
    private string $token = '';
    /** @var list<string> */
    private array $sources = [];
    private ?\Closure $winnerCleanup = null;

    protected function setUp(): void
    {
        // Un dossier par test : l'API n'écrit jamais dans var/media pendant les tests.
        $this->dir = sys_get_temp_dir() . '/jm-media-' . bin2hex(random_bytes(6));
        $_ENV['MEDIA_DIR'] = $_SERVER['MEDIA_DIR'] = $this->dir;
        putenv('MEDIA_DIR=' . $this->dir);
        $this->client = self::createClient();
    }

    protected function tearDown(): void
    {
        // La ligne du gagnant est validée sur une autre connexion : d'abord la retirer, quoi qu'il arrive ensuite.
        try {
            if ($this->winnerCleanup instanceof \Closure) {
                ($this->winnerCleanup)();
            }
        } finally {
            RacingMediaRepository::$beforeSave = null;
            RecordingLogger::$records = [];
            foreach ($this->sources as $source) {
                if (is_file($source)) {
                    unlink($source);
                }
            }
            foreach ($this->files() as $file) {
                unlink($this->dir . '/' . $file);
            }
            if (is_dir($this->dir)) {
                rmdir($this->dir);
            }
            unset($_ENV['MEDIA_DIR'], $_SERVER['MEDIA_DIR']);
            putenv('MEDIA_DIR');
        }
        parent::tearDown();
    }

    public function testUploadsPngAndServesItImmutable(): void
    {
        $bytes = ImageFixtures::png(6, 4);
        $this->signIn(ActorRole::Owner);

        $this->upload($bytes, 'couverture.png');

        self::assertResponseStatusCodeSame(201);
        $body = $this->json();
        $served = ImageFixtures::sanitized($bytes, 'image/png');
        $file = substr(hash('sha256', $served), 0, 32) . '.png';
        self::assertSame(['height', 'id', 'url', 'width'], $this->sorted($body));
        self::assertSame('/media/' . $file, $body['url']);
        self::assertSame(6, $body['width']);
        self::assertSame(4, $body['height']);
        self::assertSame([$file], $this->files());

        $this->client->request('GET', '/api/media/' . $file);

        self::assertResponseStatusCodeSame(200);
        $response = $this->client->getResponse();
        self::assertSame('image/png', $response->headers->get('Content-Type'));
        $cache = (string) $response->headers->get('Cache-Control');
        foreach (['public', 'max-age=31536000', 'immutable'] as $directive) {
            self::assertStringContainsString($directive, $cache);
        }
        self::assertSame('nosniff', $response->headers->get('X-Content-Type-Options'));
        self::assertSame("default-src 'none'; sandbox", $response->headers->get('Content-Security-Policy'));
        self::assertNotEmpty($response->headers->get('ETag'));
        self::assertSame($served, $this->downloaded());
    }

    public function testGeotaggedJpegIsServedWithoutItsMetadata(): void
    {
        $this->signIn(ActorRole::Agent);

        $this->upload(ImageFixtures::jpegWithExif(16, 8, 6), 'telephone.jpg', 'image/jpeg');

        self::assertResponseStatusCodeSame(201);
        self::assertSame([8, 16], [$this->json()['width'], $this->json()['height']]);
        $this->client->request('GET', '/api/media/' . basename($this->url()));
        self::assertResponseStatusCodeSame(200);
        $served = $this->downloaded();
        self::assertStringStartsWith("\xFF\xD8", $served);
        self::assertStringNotContainsString("\xFF\xE1", $served, 'Aucun segment APP1 (EXIF, XMP).');
        self::assertStringNotContainsString('Exif', $served);
        self::assertStringNotContainsString('GPS', $served);
    }

    public function testTwentyFiveMegapixelsIsRefusedWithMessage(): void
    {
        $this->signIn(ActorRole::Owner);

        $this->upload(ImageFixtures::pngHeaderOnly(5000, 5000), 'bombe.png');

        $this->assertViolation('24 mégapixels maximum.');
        self::assertSame([], $this->files());
    }

    public function testTwentyFourMegapixelsIsAccepted(): void
    {
        $this->signIn(ActorRole::Owner);

        $this->upload(ImageFixtures::png(6000, 4000), 'grande.png');

        self::assertResponseStatusCodeSame(201);
        self::assertSame([6000, 4000], [$this->json()['width'], $this->json()['height']]);
    }

    public function testAgentUploadIsAuditedAndStoresRow(): void
    {
        $accountId = $this->signIn(ActorRole::Agent);

        $this->upload(ImageFixtures::jpeg(), 'photo.JPG');

        self::assertResponseStatusCodeSame(201);
        $media = $this->connection()->fetchAssociative('SELECT * FROM media');
        self::assertIsArray($media);
        self::assertSame('image/jpeg', $media['mime_type']);
        self::assertIsString($media['file']);
        self::assertStringEndsWith('.jpg', $media['file']);
        $audit = $this->connection()->fetchAssociative('SELECT * FROM audit_entries');
        self::assertIsArray($audit);
        self::assertSame('media.uploaded', $audit['action']);
        self::assertSame('media', $audit['subject_type']);
        self::assertSame($body = $this->json()['id'], $audit['subject_id']);
        self::assertSame($media['id'], $body);
        self::assertSame($accountId, $audit['actor_account_id']);
        self::assertSame('agent', $audit['actor_role']);
        self::assertIsString($audit['payload']);
        $payload = json_decode($audit['payload'], true, flags: \JSON_THROW_ON_ERROR);
        self::assertIsArray($payload);
        self::assertSame(['bytes', 'file', 'height', 'mimeType', 'width'], $this->sorted($payload));
    }

    public function testWebpIsAccepted(): void
    {
        $this->signIn(ActorRole::Owner);

        $this->upload(ImageFixtures::webp(), 'a.webp');

        self::assertResponseStatusCodeSame(201);
        self::assertStringEndsWith('.webp', $this->url());
    }

    public function testClientContentTypeAndNameAreIgnored(): void
    {
        $this->signIn(ActorRole::Owner);

        $this->upload(ImageFixtures::png(), 'image.jpg', 'image/jpeg');

        self::assertResponseStatusCodeSame(201);
        self::assertStringEndsWith('.png', $this->url());
    }

    public function testSvgRenamedPngIsRefused(): void
    {
        $this->signIn(ActorRole::Owner);

        $this->upload(ImageFixtures::svg(), 'logo.png', 'image/png');

        $this->assertViolation(self::FORMAT_MESSAGE);
        self::assertSame([], $this->files());
        self::assertSame(0, $this->rows('media'));
        self::assertSame(0, $this->rows('audit_entries'));
    }

    public function testPdfIsRefused(): void
    {
        $this->signIn(ActorRole::Owner);

        $this->upload(ImageFixtures::pdf(), 'doc.pdf', 'application/pdf');

        $this->assertViolation(self::FORMAT_MESSAGE);
        self::assertSame([], $this->files());
    }

    public function testHugeDimensionsAreRefused(): void
    {
        $this->signIn(ActorRole::Owner);

        $this->upload(ImageFixtures::png(8001, 1), 'bombe.png');

        $this->assertViolation(self::FORMAT_MESSAGE);
        self::assertSame([], $this->files());
    }

    public function testSixMegabytesIsRefused(): void
    {
        $this->signIn(ActorRole::Owner);

        $this->upload(ImageFixtures::png() . random_bytes(6 * 1024 * 1024), 'lourde.png');

        $this->assertViolation('5 Mo maximum.');
        self::assertSame([], $this->files());
    }

    public function testRequestBodyOverPostMaxSizeGivesTheSizeMessage(): void
    {
        $this->signIn(ActorRole::Owner);

        // PHP vide $_FILES quand le corps dépasse post_max_size : seule l'en-tête le trahit.
        $this->client->request('POST', '/api/admin/media', server: [
            'HTTP_AUTHORIZATION' => 'Bearer ' . $this->token,
            'CONTENT_TYPE' => 'multipart/form-data; boundary=x',
            'CONTENT_LENGTH' => (string) (20 * 1024 * 1024),
        ]);

        $this->assertViolation('5 Mo maximum.');
    }

    public function testPhpUploadErrorForOversizedFileGivesTheSizeMessage(): void
    {
        $this->signIn(ActorRole::Owner);
        $file = new UploadedFile($this->source(''), 'enorme.png', 'image/png', \UPLOAD_ERR_INI_SIZE, true);

        $this->client->request('POST', '/api/admin/media', files: ['file' => $file], server: ['HTTP_AUTHORIZATION' => 'Bearer ' . $this->token]);

        $this->assertViolation('5 Mo maximum.');
    }

    public function testMissingFileIsRefused(): void
    {
        $this->signIn(ActorRole::Owner);

        $this->client->request('POST', '/api/admin/media', server: ['HTTP_AUTHORIZATION' => 'Bearer ' . $this->token]);

        $this->assertViolation('Choisissez une image.');
    }

    public function testFailedUploadWithoutSizeCauseIsRefusedAsMissingFile(): void
    {
        $this->signIn(ActorRole::Owner);
        $file = new UploadedFile($this->source(''), 'x.png', 'image/png', \UPLOAD_ERR_PARTIAL, true);

        $this->client->request('POST', '/api/admin/media', files: ['file' => $file], server: ['HTTP_AUTHORIZATION' => 'Bearer ' . $this->token]);

        $this->assertViolation('Choisissez une image.');
    }

    public function testSameFileTwiceReturnsSameMedia(): void
    {
        $bytes = ImageFixtures::png(3, 3);
        $this->signIn(ActorRole::Owner);

        $this->upload($bytes, 'a.png');
        $first = $this->json();
        $this->upload($bytes, 'b.png');

        self::assertResponseStatusCodeSame(200);
        self::assertSame($first, $this->json());
        self::assertSame(1, $this->rows('media'));
        self::assertSame(1, $this->rows('audit_entries'));
        self::assertCount(1, $this->files());
    }

    public function testConcurrentUploadOfTheSameFileReturnsTheWinnerWith200(): void
    {
        $bytes = ImageFixtures::png(5, 5);
        $sha = hash('sha256', ImageFixtures::sanitized($bytes, 'image/png'));
        $winner = Uuid::v7()->toRfc4122();
        // La « seconde requête » enregistre le même fichier après la recherche par empreinte, avant
        // l'insertion. Elle a sa propre connexion et sa propre transaction validée : sur la connexion
        // du test, la ligne disparaîtrait avec le retour en arrière de la requête perdante.
        $other = DriverManager::getConnection($this->connection()->getParams()); // @phpstan-ignore argument.type
        $this->winnerCleanup = static function () use ($other, $winner): void {
            try {
                $other->delete('media', ['id' => $winner]);
            } finally {
                $other->close();
            }
        };
        RacingMediaRepository::$beforeSave = static function () use ($other, $winner, $sha): void {
            $other->insert('media', [
                'id' => $winner, 'sha256' => $sha, 'file' => substr($sha, 0, 32) . '.png', 'mime_type' => 'image/png',
                'width' => 5, 'height' => 5, 'bytes' => 1, 'uploaded_at' => '2026-12-10 12:00:00+00',
            ]);
        };
        $this->signIn(ActorRole::Owner);

        $this->upload($bytes, 'a.png');

        self::assertResponseStatusCodeSame(200);
        self::assertSame(['id' => $winner, 'url' => '/media/' . substr($sha, 0, 32) . '.png', 'width' => 5, 'height' => 5], $this->json());
        self::assertSame(1, $this->rows('media'));
        self::assertSame(0, $this->rows('audit_entries'));
    }

    #[DataProvider('serverFaults')]
    public function testServerSideUploadFaultsAreA500NotAUserError(int $error): void
    {
        $this->signIn(ActorRole::Owner);
        $file = new UploadedFile($this->source(''), 'x.png', 'image/png', $error, true);

        $this->client->request('POST', '/api/admin/media', files: ['file' => $file], server: ['HTTP_AUTHORIZATION' => 'Bearer ' . $this->token]);

        self::assertResponseStatusCodeSame(500);
        self::assertSame(0, $this->rows('media'));
        $logged = array_filter(RecordingLogger::$records, static fn(array $r): bool => 'critical' === $r['level'] && str_starts_with($r['message'], \sprintf('Envoi impossible côté serveur (erreur PHP %d)', $error)));
        self::assertCount(1, $logged, 'La panne serveur est journalisée au niveau critical.');
        self::assertStringNotContainsString('Choisissez une image.', (string) $this->client->getResponse()->getContent());
    }

    /**
     * @return iterable<string, array{int}>
     */
    public static function serverFaults(): iterable
    {
        yield 'no tmp dir' => [\UPLOAD_ERR_NO_TMP_DIR];
        yield 'cannot write' => [\UPLOAD_ERR_CANT_WRITE];
        yield 'extension' => [\UPLOAD_ERR_EXTENSION];
    }

    public function testAnonymousUploadGets401(): void
    {
        $this->client->request('POST', '/api/admin/media', files: ['file' => new UploadedFile($this->source(ImageFixtures::png()), 'a.png', 'image/png', null, true)]);

        self::assertResponseStatusCodeSame(401);
        self::assertSame([], $this->files());
    }

    public function testUploadWithWrongMethod405(): void
    {
        $this->signIn(ActorRole::Owner);

        $this->client->request('GET', '/api/admin/media', server: ['HTTP_AUTHORIZATION' => 'Bearer ' . $this->token]);

        self::assertResponseStatusCodeSame(405);
    }

    public function testUnknownFileGetsJson404(): void
    {
        $this->client->request('GET', '/api/media/' . str_repeat('a', 32) . '.png');

        self::assertResponseStatusCodeSame(404);
        self::assertSame(['error' => 'not_found'], $this->json());
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function badNames(): iterable
    {
        yield 'traversal' => ['..%2F..%2Fetc%2Fpasswd'];
        yield 'dotdot' => ['..'];
        yield 'too short' => ['abc.png'];
        yield 'uppercase' => [str_repeat('A', 32) . '.png'];
        yield 'svg' => [str_repeat('a', 32) . '.svg'];
        yield 'no extension' => [str_repeat('a', 32)];
        yield 'trailing newline' => [str_repeat('a', 32) . '.png%0A'];
        yield 'long' => [str_repeat('a', 33) . '.png'];
    }

    #[DataProvider('badNames')]
    public function testMalformedNameGets404(string $name): void
    {
        $this->client->request('GET', '/api/media/' . $name);

        self::assertResponseStatusCodeSame(404);
    }

    public function testConditionalRequestGets304(): void
    {
        $this->signIn(ActorRole::Owner);
        $this->upload(ImageFixtures::png(), 'a.png');
        $url = '/api/media/' . basename($this->url());
        $this->client->request('GET', $url);
        $etag = (string) $this->client->getResponse()->headers->get('ETag');

        $this->client->request('GET', $url, server: ['HTTP_IF_NONE_MATCH' => $etag]);

        self::assertResponseStatusCodeSame(304);
        self::assertEmpty($this->client->getResponse()->getContent());
    }

    private function upload(string $bytes, string $name, string $clientType = 'image/png'): void
    {
        $file = new UploadedFile($this->source($bytes), $name, $clientType, null, true);
        $this->client->request('POST', '/api/admin/media', files: ['file' => $file], server: ['HTTP_AUTHORIZATION' => 'Bearer ' . $this->token]);
    }

    private function assertViolation(string $message): void
    {
        self::assertResponseStatusCodeSame(422);
        self::assertSame(['violations' => [['field' => 'file', 'message' => $message]]], $this->json());
    }

    private function signIn(ActorRole $role): string
    {
        $email = \sprintf('media-%s@example.test', bin2hex(random_bytes(6)));
        $accountId = (self::getContainer()->get(CreateAccount::class))($email, self::PASSWORD, $role);
        $this->token = (self::getContainer()->get(Login::class))($email, self::PASSWORD)->token;

        return $accountId;
    }

    private function source(string $bytes): string
    {
        return $this->sources[] = ImageFixtures::tempFile($bytes);
    }

    /**
     * @return list<string>
     */
    private function files(): array
    {
        return is_dir($this->dir) ? array_keys(iterator_to_array(new \FilesystemIterator($this->dir, \FilesystemIterator::KEY_AS_FILENAME | \FilesystemIterator::SKIP_DOTS))) : [];
    }

    private function downloaded(): string
    {
        $response = $this->client->getResponse();
        self::assertInstanceOf(\Symfony\Component\HttpFoundation\BinaryFileResponse::class, $response);

        return (string) file_get_contents($response->getFile()->getPathname());
    }

    private function url(): string
    {
        $url = $this->json()['url'] ?? null;
        self::assertIsString($url);

        return $url;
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
     * @param array<mixed> $data
     *
     * @return list<array-key>
     */
    private function sorted(array $data): array
    {
        $keys = array_keys($data);
        sort($keys);

        return $keys;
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
