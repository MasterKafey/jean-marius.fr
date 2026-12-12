<?php

declare(strict_types=1);

namespace App\Tests\Integration\Media;

use App\Media\Domain\Media;
use App\Media\Domain\MediaNotFound;
use App\Media\Infrastructure\Doctrine\DoctrineMediaRepository;
use App\Media\Infrastructure\MediaCatalogAdapter;
use App\Shared\Domain\Actor;
use App\Shared\Domain\ActorRole;
use Doctrine\DBAL\Connection;
use Doctrine\DBAL\Exception\ForeignKeyConstraintViolationException;
use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Uid\Uuid;

final class MediaPersistenceTest extends KernelTestCase
{
    protected function setUp(): void
    {
        self::bootKernel();
    }

    public function testRoundTripAndLookupBySha256(): void
    {
        $media = $this->saved();
        $this->entityManager()->clear();

        $reloaded = $this->repository()->get($media->id());

        self::assertNotSame($media, $reloaded);
        self::assertSame($media->file(), $reloaded->file());
        self::assertSame('image/webp', $reloaded->mimeType());
        self::assertSame([320, 200, 4096], [$reloaded->width(), $reloaded->height(), $reloaded->bytes()]);
        self::assertSame($media->sha256(), $this->repository()->findBySha256($media->sha256())?->sha256());
        self::assertNull($this->repository()->findBySha256(str_repeat('0', 64)));
    }

    public function testGetThrowsWhenMissing(): void
    {
        $this->expectException(MediaNotFound::class);

        $this->repository()->get(Uuid::v7()->toRfc4122());
    }

    public function testCatalogAnswersForBlog(): void
    {
        $media = $this->saved();
        $catalog = new MediaCatalogAdapter($this->repository());

        self::assertTrue($catalog->exists($media->id()));
        self::assertSame('/media/' . $media->file(), $catalog->publicUrl($media->id()));
        $unknown = Uuid::v7()->toRfc4122();
        self::assertFalse($catalog->exists($unknown));
        self::assertNull($catalog->publicUrl($unknown));
    }

    public function testCatalogKnowsTheMediaAtAPublicUrl(): void
    {
        $media = $this->saved();
        $catalog = new MediaCatalogAdapter($this->repository());
        $url = '/media/' . $media->file();

        self::assertTrue($catalog->existsAtPublicUrl($url));
        foreach ([
            str_replace('.webp', '.png', $url),
            '/media/' . str_repeat('0', 32) . '.webp',
            'https://jean-marius.fr' . $url,
            $url . "\n",
            ' ' . $url,
            strtoupper($url),
            '/media/../' . $media->file(),
            $media->file(),
            '',
        ] as $other) {
            self::assertFalse($catalog->existsAtPublicUrl($other), $other);
        }
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function notUuids(): iterable
    {
        yield 'empty' => [''];
        yield 'word' => ['abc'];
        yield 'file name' => [str_repeat('a', 32) . '.png'];
        yield 'injection' => ["' OR 1=1 --"];
        yield 'uuid with trailing newline' => ["0190a000-0000-7000-8000-000000000000\n"];
        yield 'too long' => ['0190a000-0000-7000-8000-0000000000000'];
    }

    #[DataProvider('notUuids')]
    public function testCatalogAnswersNoForIdsThatAreNotUuids(string $id): void
    {
        $catalog = new MediaCatalogAdapter($this->repository());

        self::assertFalse($catalog->exists($id));
        self::assertNull($catalog->publicUrl($id));
        self::assertNull($this->repository()->find($id));
        $this->expectException(MediaNotFound::class);
        $this->repository()->get($id);
    }

    public function testUuidInUpperCaseIsFound(): void
    {
        $media = $this->saved();

        self::assertTrue(new MediaCatalogAdapter($this->repository())->exists(strtoupper($media->id())));
    }

    public function testArticleCoverMustReferenceAnExistingMedia(): void
    {
        $connection = $this->connection();
        $category = Uuid::v7()->toRfc4122();
        $connection->insert('categories', ['id' => $category, 'name' => 'Technique', 'slug' => 'technique']);

        $this->expectException(ForeignKeyConstraintViolationException::class);

        $connection->insert('articles', [
            'id' => Uuid::v7()->toRfc4122(), 'status' => 'draft', 'title' => 'T', 'slug' => 's', 'description' => 'd', 'body' => 'b',
            'category_id' => $category, 'cover_media_id' => Uuid::v7()->toRfc4122(),
            'created_at' => '2026-12-01 09:00:00+00', 'updated_at' => '2026-12-01 09:00:00+00', 'content_updated_at' => '2026-12-01 09:00:00+00',
        ]);
    }

    /**
     * La violation d'une clé étrangère abandonne la transaction PostgreSQL : un test par contrainte.
     */
    public function testUsedMediaCannotBeDeletedFromArticles(): void
    {
        $this->assertDeletionRestricted('articles');
    }

    public function testUsedMediaCannotBeDeletedFromRevisions(): void
    {
        $this->assertDeletionRestricted('article_revisions');
    }

    private function assertDeletionRestricted(string $table): void
    {
        $media = $this->saved();
        $connection = $this->connection();
        $category = Uuid::v7()->toRfc4122();
        $connection->insert('categories', ['id' => $category, 'name' => 'Technique', 'slug' => 'technique']);
        $article = Uuid::v7()->toRfc4122();
        $content = ['title' => 'T', 'slug' => 's', 'description' => 'd', 'body' => 'b', 'category_id' => $category, 'cover_media_id' => $media->id()];
        $connection->insert('articles', ['id' => $article, 'status' => 'draft', ...$content, 'created_at' => '2026-12-01 09:00:00+00', 'updated_at' => '2026-12-01 09:00:00+00', 'content_updated_at' => '2026-12-01 09:00:00+00']);
        if ('article_revisions' === $table) {
            $connection->insert('article_revisions', ['article_id' => $article, ...$content, 'slug' => 's-rev', 'author_id' => Uuid::v7()->toRfc4122(), 'author_role' => 'agent', 'created_at' => '2026-12-01 09:00:00+00']);
            $connection->update('articles', ['cover_media_id' => null], ['id' => $article]);
        }

        $this->expectException(ForeignKeyConstraintViolationException::class);

        $connection->delete('media', ['id' => $media->id()]);
    }

    private function saved(): Media
    {
        $sha = hash('sha256', random_bytes(16));
        $media = Media::upload(Uuid::v7()->toRfc4122(), $sha, 'webp', 'image/webp', 320, 200, 4096, new Actor(Uuid::v7()->toRfc4122(), ActorRole::Owner), new \DateTimeImmutable('2026-12-10 12:00:00'));
        $this->repository()->save($media);

        return $media;
    }

    private function repository(): DoctrineMediaRepository
    {
        return new DoctrineMediaRepository($this->entityManager());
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
