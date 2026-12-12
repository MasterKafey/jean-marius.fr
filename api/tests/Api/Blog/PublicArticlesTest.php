<?php

declare(strict_types=1);

namespace App\Tests\Api\Blog;

use App\Shared\Domain\ActorRole;
use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\Clock\MockClock;

final class PublicArticlesTest extends WebTestCase
{
    use AdminBlogApi;

    public function testScheduledArticleIsInvisibleOneMinuteBeforeAndVisibleAtPublishedAt(): void
    {
        $category = $this->category('Architecture');
        $this->publish($category, 'programme', '2026-12-10T10:00:00+01:00');

        $this->publicGet('/api/articles', '2026-12-10 09:59:00');
        self::assertSame(['items' => [], 'page' => 1, 'pageSize' => 10, 'total' => 0], $this->json());
        $this->publicGet('/api/articles/programme');
        self::assertResponseStatusCodeSame(404);
        self::assertSame(['error' => 'not_found'], $this->json());
        $this->publicGet('/api/categories');
        self::assertSame([], $this->json());

        $this->publicGet('/api/articles', '2026-12-10 10:00:00');
        $list = $this->json();
        self::assertSame(1, $list['total']);
        self::assertSame('programme', $this->at($list, 'items', 0, 'slug'));
        self::assertSame('2026-12-10T10:00:00+01:00', $this->at($list, 'items', 0, 'publishedAt'));
        $this->publicGet('/api/articles/programme');
        self::assertResponseStatusCodeSame(200);
        $this->publicGet('/api/categories');
        self::assertSame([['slug' => 'architecture', 'name' => 'Architecture', 'articleCount' => 1]], $this->json());
    }

    public function testDraftInReviewAndUnpublishedAreInvisible(): void
    {
        $category = $this->category('Architecture');
        $this->create($this->completeInput($category, ['slug' => 'brouillon']));
        $review = $this->create($this->completeInput($category, ['slug' => 'relecture']));
        $this->ok(ActorRole::Agent, 'POST', \sprintf('/articles/%s/submit-for-review', $this->id($review)), ['version' => $review['version']]);
        $online = $this->publish($category, 'depublie', '2026-12-01T10:00:00+01:00');
        $this->ok(ActorRole::Owner, 'POST', \sprintf('/articles/%s/unpublish', $this->id($online)), ['version' => $online['version']]);

        $this->publicGet('/api/articles', '2026-12-10 12:00:00');
        self::assertSame(0, $this->json()['total']);
        foreach (['brouillon', 'relecture', 'depublie'] as $slug) {
            $this->publicGet('/api/articles/' . $slug);
            self::assertResponseStatusCodeSame(404, $slug);
        }
        $this->publicGet('/api/categories');
        self::assertSame([], $this->json());
    }

    public function testFormerSlugReturnsCanonicalSlug(): void
    {
        $article = $this->publish($this->category('Architecture'), 'ancien-slug', '2026-12-01T10:00:00+01:00');
        $this->ok(ActorRole::Owner, 'PUT', '/articles/' . $this->id($article), ['version' => $article['version'], 'changes' => ['slug' => 'nouveau-slug']]);

        $this->publicGet('/api/articles/ancien-slug', '2026-12-10 12:00:00');

        self::assertResponseStatusCodeSame(200);
        self::assertSame('nouveau-slug', $this->json()['slug']);
    }

    public function testPendingRevisionNeverLeaks(): void
    {
        $category = $this->category('Architecture');
        $article = $this->publish($category, 'en-ligne', '2026-12-01T10:00:00+01:00');
        $this->publicGet('/api/articles/en-ligne', '2026-12-10 12:00:00');
        $detailBefore = (string) $this->client->getResponse()->getContent();
        $this->publicGet('/api/articles');
        $listBefore = (string) $this->client->getResponse()->getContent();
        $this->publicGet('/api/categories');
        $categoriesBefore = (string) $this->client->getResponse()->getContent();

        $result = $this->ok(ActorRole::Agent, 'PUT', '/articles/' . $this->id($article), ['version' => $article['version'], 'changes' => ['title' => 'Titre secret', 'slug' => 'slug-secret', 'body' => 'Contenu secret']]);
        self::assertSame('revision_saved', $result['outcome']);

        $this->publicGet('/api/articles/en-ligne', '2026-12-10 12:00:00');
        self::assertSame($detailBefore, (string) $this->client->getResponse()->getContent());
        $this->publicGet('/api/articles');
        self::assertSame($listBefore, (string) $this->client->getResponse()->getContent());
        $this->publicGet('/api/categories');
        self::assertSame($categoriesBefore, (string) $this->client->getResponse()->getContent());
        $this->publicGet('/api/articles/slug-secret');
        self::assertResponseStatusCodeSame(404);
        self::assertStringNotContainsString('secret', $detailBefore . $listBefore);
    }

    public function testPaginationAndCategoryFilter(): void
    {
        $architecture = $this->category('Architecture');
        $agents = $this->category('Agents');
        for ($i = 1; $i <= 11; ++$i) {
            $this->publish($architecture, \sprintf('archi-%02d', $i), \sprintf('2026-11-%02dT08:00:00+01:00', $i));
        }
        $this->publish($agents, 'agent-1', '2026-12-09T08:00:00+01:00');
        $this->publish($architecture, 'archi-futur', '2026-12-20T08:00:00+01:00');

        $this->publicGet('/api/articles', '2026-12-10 12:00:00');
        $first = $this->json();
        self::assertSame(1, $first['page']);
        self::assertSame(10, $first['pageSize']);
        self::assertSame(12, $first['total']);
        self::assertIsArray($first['items']);
        self::assertCount(10, $first['items']);
        self::assertSame('agent-1', $this->at($first, 'items', 0, 'slug'));
        self::assertSame('archi-11', $this->at($first, 'items', 1, 'slug'));

        $this->publicGet('/api/articles?page=2');
        $second = $this->json();
        self::assertSame(2, $second['page']);
        self::assertIsArray($second['items']);
        self::assertSame(['archi-02', 'archi-01'], array_column($second['items'], 'slug'));

        $this->publicGet('/api/articles?page=3');
        self::assertResponseStatusCodeSame(200);
        self::assertSame(['items' => [], 'page' => 3, 'pageSize' => 10, 'total' => 12], $this->json());

        $this->publicGet('/api/articles?category=agents');
        $filtered = $this->json();
        self::assertSame(1, $filtered['total']);
        self::assertSame('agent-1', $this->at($filtered, 'items', 0, 'slug'));
        self::assertSame(['slug' => 'agents', 'name' => 'Agents'], $this->at($filtered, 'items', 0, 'category'));

        $this->publicGet('/api/categories');
        self::assertSame([
            ['slug' => 'agents', 'name' => 'Agents', 'articleCount' => 1],
            ['slug' => 'architecture', 'name' => 'Architecture', 'articleCount' => 11],
        ], $this->json());
    }

    public function testUnknownCategoryGets404(): void
    {
        $this->category('Architecture');

        $this->publicGet('/api/articles?category=inconnue', '2026-12-10 12:00:00');

        self::assertResponseStatusCodeSame(404);
        self::assertSame(['error' => 'not_found'], $this->json());
    }

    #[DataProvider('invalidPages')]
    public function testInvalidPageGets422(string $query): void
    {
        $this->publicGet('/api/articles?' . $query, '2026-12-10 12:00:00');

        self::assertResponseStatusCodeSame(422);
        self::assertSame(['violations' => [['field' => 'page', 'message' => 'Valeur invalide.']]], $this->json());
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function invalidPages(): iterable
    {
        yield 'zéro' => ['page=0'];
        yield 'négatif' => ['page=-1'];
        yield 'texte' => ['page=abc'];
        yield 'décimal' => ['page=1.5'];
        yield 'vide' => ['page='];
        yield 'tableau' => ['page[]=1'];
        yield 'énorme' => ['page=99999999999999999999'];
    }

    public function testInvalidSlugPatternGets404(): void
    {
        $this->category('Architecture');

        foreach (['Pas_Valide', 'MAJUSCULE', 'a--b', '-debut', str_repeat('a', 101)] as $slug) {
            $this->publicGet('/api/articles/' . $slug, '2026-12-10 12:00:00');
            self::assertResponseStatusCodeSame(404, $slug);
            self::assertSame(['error' => 'not_found'], $this->json());
        }
    }

    public function testCoverIsNullWithoutMediaAndRelativeUrlWithMedia(): void
    {
        $category = $this->category('Architecture');
        $this->publish($category, 'sans-image', '2026-12-02T10:00:00+01:00');
        $mediaId = $this->mediaId();
        $this->publish($category, 'avec-image', '2026-12-03T10:00:00+01:00', ['coverMediaId' => $mediaId, 'coverAlt' => 'Un schéma']);

        $this->publicGet('/api/articles', '2026-12-10 12:00:00');
        $list = $this->json();
        self::assertSame(['url' => '/media/' . substr(hash('sha256', $mediaId), 0, 32) . '.png', 'alt' => 'Un schéma'], $this->at($list, 'items', 0, 'cover'));
        self::assertNull($this->at($list, 'items', 1, 'cover'));

        $this->publicGet('/api/articles/sans-image');
        self::assertNull($this->json()['cover']);
    }

    public function testViewsExposeOnlyPublicFields(): void
    {
        $category = $this->category('Architecture');
        $this->publish($category, 'article', '2026-12-02T10:00:00+01:00', ['seoTitle' => 'Titre SEO']);
        $this->publish($category, 'sans-seo', '2026-12-01T10:00:00+01:00', ['seoTitle' => null]);

        $this->publicGet('/api/articles', '2026-12-10 12:00:00');
        self::assertStringContainsString('no-store', (string) $this->client->getResponse()->headers->get('Cache-Control'));
        $first = $this->at($this->json(), 'items', 0);
        self::assertIsArray($first);
        $summaryKeys = ['slug', 'title', 'description', 'category', 'cover', 'publishedAt', 'updatedAt'];
        self::assertSame($summaryKeys, array_keys($first));

        $this->publicGet('/api/articles/article');
        self::assertStringContainsString('no-store', (string) $this->client->getResponse()->headers->get('Cache-Control'));
        $view = $this->json();
        self::assertSame([...$summaryKeys, 'seoTitle', 'body'], array_keys($view));
        self::assertSame('Titre SEO', $view['seoTitle']);
        self::assertSame("# Titre\n\nDu texte.", $view['body']);

        $this->publicGet('/api/articles/sans-seo');
        self::assertNull($this->json()['seoTitle']);

        $this->publicGet('/api/categories');
        self::assertStringContainsString('no-store', (string) $this->client->getResponse()->headers->get('Cache-Control'));
    }

    public function testPublicListExposesUpdatedAt(): void
    {
        $category = $this->category('Architecture');
        $published = $this->publish($category, 'article', '2026-12-02T10:00:00+01:00');

        $this->publicGet('/api/articles', '2026-12-10 12:00:00');

        $item = $this->at($this->json(), 'items', 0);
        self::assertIsArray($item);
        self::assertSame($published['updatedAt'], $item['updatedAt']);
        self::assertIsString($item['updatedAt']);
        self::assertMatchesRegularExpression('/^\d{4}-\d{2}-\d{2}T\d{2}:\d{2}:\d{2}[+-]\d{2}:\d{2}$/', $item['updatedAt']);
        self::assertArrayNotHasKey('id', $item);
        self::assertArrayNotHasKey('version', $item);
    }

    public function testPublicViewExposesUpdatedAt(): void
    {
        $category = $this->category('Architecture');
        $published = $this->publish($category, 'article', '2026-12-02T10:00:00+01:00');

        $this->publicGet('/api/articles/article', '2026-12-10 12:00:00');

        $view = $this->json();
        self::assertSame($published['updatedAt'], $view['updatedAt']);
        self::assertArrayNotHasKey('id', $view);
        self::assertArrayNotHasKey('version', $view);
    }

    public function testProposingARevisionKeepsPublicUpdatedAtAndApprovingMovesIt(): void
    {
        $article = $this->publish($this->category('Architecture'), 'en-ligne', '2026-12-01T10:00:00+01:00');
        $this->publicGet('/api/articles/en-ligne', '2026-12-10 12:00:00');
        $before = $this->json()['updatedAt'];

        $saved = $this->ok(ActorRole::Agent, 'PUT', '/articles/' . $this->id($article), ['version' => $article['version'], 'changes' => ['title' => 'Titre révisé']]);
        $this->publicGet('/api/articles/en-ligne', '2026-12-10 14:00:00');
        self::assertSame($before, $this->json()['updatedAt']);

        $this->ok(ActorRole::Owner, 'POST', \sprintf('/articles/%s/revision/approve', $this->id($article)), ['version' => $this->at($saved, 'article', 'version')]);
        $this->publicGet('/api/articles/en-ligne');
        self::assertSame('2026-12-10T14:00:00+01:00', $this->json()['updatedAt']);
    }

    public function testCategoryWithOnlyScheduledArticlesAppearsOnlyAtPublicationTime(): void
    {
        $this->publish($this->category('Visible'), 'visible', '2026-12-01T10:00:00+01:00');
        $this->publish($this->category('Programmée'), 'bientot', '2026-12-11T09:00:00+01:00');

        $this->publicGet('/api/categories', '2026-12-11 08:59:00');
        self::assertSame([['slug' => 'visible', 'name' => 'Visible', 'articleCount' => 1]], $this->json());

        $this->publicGet('/api/categories', '2026-12-11 09:00:00');
        self::assertSame(
            [['slug' => 'programmee', 'name' => 'Programmée', 'articleCount' => 1], ['slug' => 'visible', 'name' => 'Visible', 'articleCount' => 1]],
            $this->json(),
        );
    }

    /**
     * Crée un article complet puis le publie (Jean) à la date donnée.
     *
     * @param array<string, mixed> $overrides
     *
     * @return array<mixed> la vue d'administration publiée
     */
    private function publish(string $categoryId, string $slug, string $publishedAt, array $overrides = []): array
    {
        $article = $this->create($this->completeInput($categoryId, ['slug' => $slug] + $overrides));

        return $this->ok(ActorRole::Owner, 'POST', \sprintf('/articles/%s/publish', $this->id($article)), ['version' => $article['version'], 'publishedAt' => $publishedAt]);
    }

    /**
     * Appel public. Le noyau n'est pas réamorcé, pour garder l'horloge réglée ;
     * la mémoire de l'ORM est vidée pour relire la base.
     */
    private function publicGet(string $path, ?string $parisNow = null): void
    {
        $this->client->disableReboot();
        if (null !== $parisNow) {
            $clock = self::getContainer()->get(MockClock::class);
            self::assertInstanceOf(MockClock::class, $clock);
            $clock->modify('@' . new \DateTimeImmutable($parisNow, new \DateTimeZone('Europe/Paris'))->getTimestamp());
        }
        self::getContainer()->get(EntityManagerInterface::class)->clear();
        $this->client->request('GET', $path);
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
