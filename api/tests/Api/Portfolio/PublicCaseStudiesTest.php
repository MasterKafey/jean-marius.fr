<?php

declare(strict_types=1);

namespace App\Tests\Api\Portfolio;

use App\Shared\Domain\ActorRole;
use App\Tests\Api\Blog\AdminBlogApi;
use App\Tests\Api\PublicRequests;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

final class PublicCaseStudiesTest extends WebTestCase
{
    use AdminBlogApi;
    use PublicRequests;

    private const string NOW = '2026-12-10 12:00:00';

    private const array SUMMARY_KEYS = ['slug', 'title', 'summary', 'client', 'period', 'role', 'stack', 'cover', 'publishedAt', 'updatedAt'];

    /**
     * @param array<string, mixed> $overrides
     *
     * @return array<string, mixed>
     */
    private function input(array $overrides = []): array
    {
        return $overrides + [
            'title' => 'Plateforme ArchiLAN',
            'seoTitle' => 'ArchiLAN, une plateforme industrialisée',
            'description' => 'Une plateforme associative industrialisée.',
            'client' => 'ArchiLAN',
            'period' => '2024 – 2026',
            'role' => 'Architecte',
            'summary' => 'Un résumé.',
            'body' => "## Contexte\n\nDu texte.",
            'stack' => ['PHP', 'PostgreSQL'],
            'figures' => [['value' => 86.8, 'unit' => '%', 'approximate' => false, 'label' => 'Couverture de tests', 'asOf' => '2025-06-30', 'sourceUrl' => 'https://archilan.fr/qualite']],
            'links' => [['label' => 'Site', 'href' => 'https://archilan.fr']],
        ];
    }

    /**
     * @param array<string, mixed> $overrides
     *
     * @return array<mixed> CaseStudyAdminView
     */
    private function draft(array $overrides = []): array
    {
        return $this->ok(ActorRole::Agent, 'POST', '/case-studies', $this->input($overrides), 201);
    }

    /**
     * @param array<string, mixed> $overrides
     *
     * @return array<mixed> CaseStudyAdminView
     */
    private function published(string $publishedAt, array $overrides = []): array
    {
        $caseStudy = $this->draft($overrides);

        return $this->ok(ActorRole::Owner, 'POST', \sprintf('/case-studies/%s/publish', $this->id($caseStudy)), ['version' => $caseStudy['version'], 'publishedAt' => $publishedAt]);
    }

    public function testCaseStudyFormerSlugReturnsCanonical(): void
    {
        $caseStudy = $this->published('2026-12-01T10:00:00+01:00', ['slug' => 'ancien-slug']);
        $this->ok(ActorRole::Owner, 'PUT', '/case-studies/' . $this->id($caseStudy), ['version' => $caseStudy['version'], 'changes' => ['slug' => 'nouveau-slug']]);

        $this->publicGet('/api/case-studies/ancien-slug', self::NOW);

        self::assertResponseStatusCodeSame(200);
        self::assertSame('nouveau-slug', $this->json()['slug']);
    }

    public function testDraftCaseStudyIsInvisible(): void
    {
        $this->draft(['slug' => 'brouillon']);
        $review = $this->draft(['slug' => 'relecture']);
        $this->ok(ActorRole::Agent, 'POST', \sprintf('/case-studies/%s/submit-for-review', $this->id($review)), ['version' => $review['version']]);
        $online = $this->published('2026-12-01T10:00:00+01:00', ['slug' => 'retiree']);
        $this->ok(ActorRole::Owner, 'POST', \sprintf('/case-studies/%s/unpublish', $this->id($online)), ['version' => $online['version']]);

        $this->publicGet('/api/case-studies', self::NOW);
        self::assertSame([], $this->json());
        foreach (['brouillon', 'relecture', 'retiree', 'absente'] as $slug) {
            $this->publicGet('/api/case-studies/' . $slug);
            self::assertResponseStatusCodeSame(404, $slug);
            self::assertSame(['error' => 'not_found'], $this->json());
        }
    }

    public function testScheduledCaseStudyAppearsAtPublishedAt(): void
    {
        $this->published('2026-12-11T10:00:00+01:00', ['slug' => 'programmee']);

        $this->publicGet('/api/case-studies', '2026-12-11 09:59:00');
        self::assertSame([], $this->json());
        $this->publicGet('/api/case-studies/programmee');
        self::assertResponseStatusCodeSame(404);

        $this->publicGet('/api/case-studies', '2026-12-11 10:00:00');
        self::assertSame(['programmee'], array_column($this->json(), 'slug'));
        $this->publicGet('/api/case-studies/programmee');
        self::assertResponseStatusCodeSame(200);
        self::assertSame('2026-12-11T10:00:00+01:00', $this->json()['publishedAt']);
    }

    public function testListIsMostRecentFirstAndExposesOnlyPublicFields(): void
    {
        $mediaId = $this->mediaId();
        $old = $this->published('2026-11-01T10:00:00+01:00', ['slug' => 'ancienne', 'client' => null, 'period' => null, 'role' => null, 'stack' => []]);
        $recent = $this->published('2026-12-01T10:00:00+01:00', ['slug' => 'recente', 'coverMediaId' => $mediaId, 'coverAlt' => 'Capture']);

        $this->publicGet('/api/case-studies', self::NOW);

        self::assertResponseStatusCodeSame(200);
        $this->assertNoStore();
        self::assertSame([
            [
                'slug' => 'recente',
                'title' => 'Plateforme ArchiLAN',
                'summary' => 'Un résumé.',
                'client' => 'ArchiLAN',
                'period' => '2024 – 2026',
                'role' => 'Architecte',
                'stack' => ['PHP', 'PostgreSQL'],
                'cover' => ['url' => '/media/' . substr(hash('sha256', $mediaId), 0, 32) . '.png', 'alt' => 'Capture'],
                'publishedAt' => '2026-12-01T10:00:00+01:00',
                'updatedAt' => $recent['updatedAt'],
            ],
            [
                'slug' => 'ancienne',
                'title' => 'Plateforme ArchiLAN',
                'summary' => 'Un résumé.',
                'client' => null,
                'period' => null,
                'role' => null,
                'stack' => [],
                'cover' => null,
                'publishedAt' => '2026-11-01T10:00:00+01:00',
                'updatedAt' => $old['updatedAt'],
            ],
        ], $this->json());
    }

    public function testPublicListExposesUpdatedAt(): void
    {
        $published = $this->published('2026-12-01T10:00:00+01:00', ['slug' => 'archilan']);

        $this->publicGet('/api/case-studies', self::NOW);

        $item = $this->json()[0];
        self::assertIsArray($item);
        self::assertSame($published['updatedAt'], $item['updatedAt']);
        self::assertArrayNotHasKey('id', $item);
        self::assertArrayNotHasKey('version', $item);
    }

    public function testPublicViewExposesUpdatedAt(): void
    {
        $published = $this->published('2026-12-01T10:00:00+01:00', ['slug' => 'archilan']);

        $this->publicGet('/api/case-studies/archilan', self::NOW);

        $view = $this->json();
        self::assertSame($published['updatedAt'], $view['updatedAt']);
        self::assertArrayNotHasKey('id', $view);
        self::assertArrayNotHasKey('version', $view);
    }

    public function testDetailAddsSeoBodyFiguresAndLinks(): void
    {
        $this->published('2026-12-01T10:00:00+01:00', ['slug' => 'archilan']);
        $this->published('2026-12-02T10:00:00+01:00', ['slug' => 'sans-seo', 'seoTitle' => null]);

        $this->publicGet('/api/case-studies/archilan', self::NOW);

        self::assertResponseStatusCodeSame(200);
        $this->assertNoStore();
        $view = $this->json();
        self::assertSame([...self::SUMMARY_KEYS, 'seoTitle', 'description', 'body', 'figures', 'links'], array_keys($view));
        self::assertSame('ArchiLAN, une plateforme industrialisée', $view['seoTitle']);
        self::assertSame('Une plateforme associative industrialisée.', $view['description']);
        self::assertSame("## Contexte\n\nDu texte.", $view['body']);
        self::assertSame($this->input()['figures'], $view['figures']);
        self::assertSame([['label' => 'Site', 'href' => 'https://archilan.fr']], $view['links']);
        self::assertNull($view['cover']);

        $this->publicGet('/api/case-studies/sans-seo');
        self::assertNull($this->json()['seoTitle']);
    }

    public function testPendingCaseStudyRevisionNeverLeaks(): void
    {
        $caseStudy = $this->published('2026-12-01T10:00:00+01:00', ['slug' => 'en-ligne']);
        $this->publicGet('/api/case-studies/en-ligne', self::NOW);
        $detailBefore = $this->rawContentWithoutUpdatedAt();
        $this->publicGet('/api/case-studies');
        $listBefore = $this->rawContentWithoutUpdatedAt();

        $result = $this->ok(ActorRole::Agent, 'PUT', '/case-studies/' . $this->id($caseStudy), ['version' => $caseStudy['version'], 'changes' => ['title' => 'Titre secret', 'slug' => 'slug-secret', 'body' => 'Corps secret', 'figures' => []]]);
        self::assertSame('revision_saved', $result['outcome']);

        $this->publicGet('/api/case-studies/en-ligne');
        self::assertSame($detailBefore, $this->rawContentWithoutUpdatedAt());
        $this->publicGet('/api/case-studies');
        self::assertSame($listBefore, $this->rawContentWithoutUpdatedAt());
        $this->publicGet('/api/case-studies/slug-secret');
        self::assertResponseStatusCodeSame(404);
        self::assertStringNotContainsString('secret', $detailBefore . $listBefore);
    }

    public function testInvalidSlugPatternGets404(): void
    {
        foreach (['Pas_Valide', 'MAJUSCULE', 'a--b', '-debut', str_repeat('a', 101)] as $slug) {
            $this->publicGet('/api/case-studies/' . $slug, self::NOW);

            self::assertResponseStatusCodeSame(404, $slug);
            self::assertSame(['error' => 'not_found'], $this->json());
        }
    }
}
