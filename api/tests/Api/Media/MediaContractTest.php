<?php

declare(strict_types=1);

namespace App\Tests\Api\Media;

use App\Identity\Application\CreateAccount;
use App\Identity\Application\Login;
use App\Shared\Domain\ActorRole;
use App\Tests\Support\ImageFixtures;
use App\Tests\Support\OpenApiContract;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\HttpFoundation\File\UploadedFile;

/**
 * Les réponses JSON des routes de médias doivent correspondre à api/openapi.json.
 */
final class MediaContractTest extends WebTestCase
{
    private const string PASSWORD = 'correct horse battery staple';

    private KernelBrowser $client;
    private string $dir;
    private string $source = '';

    protected function setUp(): void
    {
        $this->dir = sys_get_temp_dir() . '/jm-media-contract-' . bin2hex(random_bytes(6));
        $_ENV['MEDIA_DIR'] = $_SERVER['MEDIA_DIR'] = $this->dir;
        putenv('MEDIA_DIR=' . $this->dir);
        $this->client = self::createClient();
    }

    protected function tearDown(): void
    {
        if ('' !== $this->source && is_file($this->source)) {
            unlink($this->source);
        }
        foreach (is_dir($this->dir) ? array_keys(iterator_to_array(new \FilesystemIterator($this->dir, \FilesystemIterator::KEY_AS_FILENAME | \FilesystemIterator::SKIP_DOTS))) : [] as $entry) {
            if (is_file($this->dir . '/' . $entry)) {
                unlink($this->dir . '/' . $entry);
            }
        }
        if (is_dir($this->dir)) {
            rmdir($this->dir);
        }
        unset($_ENV['MEDIA_DIR'], $_SERVER['MEDIA_DIR']);
        putenv('MEDIA_DIR');
        parent::tearDown();
    }

    public function testUploadCreatedMatchesContract(): void
    {
        $this->upload(ImageFixtures::png(), $this->token());

        $this->assertMatchesContract('/api/admin/media', 'post', 201);
    }

    public function testUploadOfSameFileMatchesContract(): void
    {
        $token = $this->token();
        $this->upload(ImageFixtures::png(), $token);
        $this->upload(ImageFixtures::png(), $token);

        $this->assertMatchesContract('/api/admin/media', 'post', 200);
    }

    public function testUploadViolationsMatchContract(): void
    {
        $this->upload(ImageFixtures::pdf(), $this->token());

        $this->assertMatchesContract('/api/admin/media', 'post', 422);
    }

    public function testUploadWithoutTokenMatchesContract(): void
    {
        $this->upload(ImageFixtures::png(), null);

        $this->assertMatchesContract('/api/admin/media', 'post', 401);
    }

    public function testUnknownFileMatchesContract(): void
    {
        $this->client->request('GET', '/api/media/' . str_repeat('a', 32) . '.png');

        $this->assertMatchesContract('/api/media/{file}', 'get', 404);
    }

    public function testServedImageDeclaresItsBinaryContentTypeInContract(): void
    {
        $this->upload(ImageFixtures::webp(), $this->token());
        $body = json_decode((string) $this->client->getResponse()->getContent(), true, flags: \JSON_THROW_ON_ERROR);
        self::assertIsArray($body);
        self::assertIsString($body['url']);

        $this->client->request('GET', '/api/media/' . basename($body['url']));

        self::assertResponseStatusCodeSame(200);
        $contract = json_decode((string) file_get_contents(\dirname(__DIR__, 3) . '/openapi.json'), true, flags: \JSON_THROW_ON_ERROR);
        self::assertIsArray($contract);
        $declared = $this->declaredContentTypes($contract);
        self::assertContains($this->client->getResponse()->headers->get('Content-Type'), $declared);
    }

    /**
     * @param array<mixed> $contract
     *
     * @return list<array-key>
     */
    private function declaredContentTypes(array $contract): array
    {
        $node = $contract;
        foreach (['paths', '/api/media/{file}', 'get', 'responses', '200', 'content'] as $key) {
            self::assertIsArray($node[$key] ?? null);
            $node = $node[$key];
        }

        return array_keys($node);
    }

    private function assertMatchesContract(string $path, string $method, int $status): void
    {
        self::assertResponseStatusCodeSame($status);
        OpenApiContract::assertResponse($path, $method, $status, (string) $this->client->getResponse()->getContent());
    }

    private function upload(string $bytes, ?string $token): void
    {
        $this->source = ImageFixtures::tempFile($bytes);
        $server = null === $token ? [] : ['HTTP_AUTHORIZATION' => 'Bearer ' . $token];
        $this->client->request('POST', '/api/admin/media', files: ['file' => new UploadedFile($this->source, 'a.png', 'image/png', null, true)], server: $server);
    }

    private function token(): string
    {
        $email = \sprintf('contract-%s@example.test', bin2hex(random_bytes(6)));
        (self::getContainer()->get(CreateAccount::class))($email, self::PASSWORD, ActorRole::Owner);

        return (self::getContainer()->get(Login::class))($email, self::PASSWORD)->token;
    }
}
