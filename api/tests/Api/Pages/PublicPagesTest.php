<?php

declare(strict_types=1);

namespace App\Tests\Api\Pages;

use App\Shared\Domain\ActorRole;
use App\Tests\Api\Blog\AdminBlogApi;
use App\Tests\Api\PublicRequests;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

final class PublicPagesTest extends WebTestCase
{
    use AdminBlogApi;
    use PublicRequests;

    private const string NOW = '2026-12-10 12:00:00';

    private function blockId(int $n): string
    {
        return \sprintf('00000000-0000-4000-8000-%012d', $n);
    }

    /**
     * @param array<string, mixed> $overrides
     *
     * @return array<string, mixed>
     */
    private function hero(array $overrides = []): array
    {
        return array_replace([
            'id' => $this->blockId(1),
            'type' => 'hero',
            'eyebrow' => 'Architecte',
            'title' => 'Industrialiser le code assisté',
            'lead' => 'Une accroche.',
            'primaryCta' => ['label' => "Voir l'offre", 'href' => '/offre'],
            'secondaryCta' => null,
            'portrait' => null,
            'bio' => null,
        ], $overrides);
    }

    /**
     * @return array<string, mixed>
     */
    private function richText(int $n, string $body = 'Du **texte**.'): array
    {
        return ['id' => $this->blockId($n), 'type' => 'rich_text', 'title' => null, 'body' => $body];
    }

    /**
     * @return array<string, mixed>
     */
    private function highlight(int $n, string $caseStudyId): array
    {
        return [
            'id' => $this->blockId($n),
            'type' => 'case_study_highlight',
            'eyebrow' => 'Preuve',
            'caseStudyId' => $caseStudyId,
            'title' => null,
            'intro' => null,
            'quote' => 'Une citation.',
            'checklist' => ['title' => 'Contrôles', 'items' => ['Tests'], 'footnote' => null],
            'links' => [['label' => 'Code', 'href' => 'https://github.com/ArchiLAN-dev']],
        ];
    }

    /**
     * @param list<array<string, mixed>> $blocks
     */
    private function livePage(array $blocks, string $key = 'accueil', string $description = 'Une description.'): void
    {
        $page = $this->ok(ActorRole::Owner, 'GET', '/pages/' . $key);
        $this->ok(ActorRole::Owner, 'PUT', '/pages/' . $key, ['version' => $page['version'], 'changes' => ['seoTitle' => 'Accueil SEO', 'description' => $description, 'blocks' => $blocks]]);
    }

    /**
     * Étude de cas complète, créée par l'agent ; publiée par Jean si $publishedAt est donné.
     *
     * @param array<string, mixed> $overrides
     *
     * @return array<mixed> CaseStudyAdminView
     */
    private function caseStudy(string $title, ?string $publishedAt = null, array $overrides = []): array
    {
        $caseStudy = $this->ok(ActorRole::Agent, 'POST', '/case-studies', $overrides + [
            'title' => $title,
            'description' => 'Une description.',
            'summary' => 'Le résumé de ' . $title . '.',
            'body' => 'Du texte.',
            'figures' => [],
        ], 201);
        if (null === $publishedAt) {
            return $caseStudy;
        }

        return $this->ok(ActorRole::Owner, 'POST', \sprintf('/case-studies/%s/publish', $this->id($caseStudy)), ['version' => $caseStudy['version'], 'publishedAt' => $publishedAt]);
    }

    /**
     * Avis enregistré par l'agent, non sélectionné.
     *
     * @param array<string, mixed> $overrides
     *
     * @return array<mixed> ReviewView
     */
    private function review(string $author, string $receivedOn, array $overrides = []): array
    {
        return $this->ok(ActorRole::Agent, 'POST', '/reviews', $overrides + [
            'text' => 'Avis de ' . $author . '.',
            'author' => $author,
            'source' => 'malt',
            'sourceUrl' => 'https://www.malt.fr/profile/' . strtolower($author),
            'receivedOn' => $receivedOn,
        ], 201);
    }

    /**
     * @return list<array<mixed>>
     */
    private function blocks(): array
    {
        $blocks = $this->json()['blocks'];
        self::assertIsList($blocks);
        $arrays = [];
        foreach ($blocks as $block) {
            self::assertIsArray($block);
            $arrays[] = $block;
        }

        return $arrays;
    }

    public function testPendingPageRevisionNeverLeaks(): void
    {
        $this->livePage([$this->hero(), $this->richText(2)]);
        $this->publicGet('/api/pages/accueil', self::NOW);
        $before = $this->rawContent();

        $result = $this->ok(ActorRole::Agent, 'PUT', '/pages/accueil', [
            'version' => 2,
            'changes' => ['seoTitle' => 'Titre secret', 'description' => 'Description secrète', 'blocks' => [$this->hero(['title' => 'Accroche secrète']), $this->richText(2, 'Texte secret'), $this->richText(3, 'Bloc secret')]],
        ]);
        self::assertSame('revision_saved', $result['outcome']);

        $this->publicGet('/api/pages/accueil');
        self::assertResponseStatusCodeSame(200);
        self::assertSame($before, $this->rawContent());
        self::assertStringNotContainsString('secr', $before);
    }

    public function testHighlightOfScheduledCaseStudyIsOmittedThenAppearsAtPublishedAt(): void
    {
        $caseStudy = $this->caseStudy('Plateforme ArchiLAN', '2026-12-11T10:00:00+01:00', ['figures' => [
            ['value' => 86.8, 'unit' => '%', 'approximate' => false, 'label' => 'Couverture', 'asOf' => '2025-06-30', 'sourceUrl' => 'https://archilan.fr/qualite'],
            ['value' => 1142, 'unit' => null, 'approximate' => true, 'label' => 'Tests', 'asOf' => '2024-01-15', 'sourceUrl' => null],
        ]]);
        $this->livePage([$this->richText(1), $this->highlight(2, $this->id($caseStudy))]);

        $this->publicGet('/api/pages/accueil', '2026-12-11 09:59:00');
        self::assertResponseStatusCodeSame(200);
        self::assertSame(['rich_text'], array_column($this->blocks(), 'type'));

        $this->publicGet('/api/pages/accueil', '2026-12-11 10:00:00');
        $blocks = $this->blocks();
        self::assertSame(['rich_text', 'case_study_highlight'], array_column($blocks, 'type'));
        self::assertSame([
            'id' => $this->blockId(2),
            'type' => 'case_study_highlight',
            'eyebrow' => 'Preuve',
            'title' => null,
            'intro' => null,
            'quote' => 'Une citation.',
            'checklist' => ['title' => 'Contrôles', 'items' => ['Tests'], 'footnote' => null],
            'links' => [['label' => 'Code', 'href' => 'https://github.com/ArchiLAN-dev']],
            'caseStudy' => [
                'slug' => 'plateforme-archilan',
                'title' => 'Plateforme ArchiLAN',
                'summary' => 'Le résumé de Plateforme ArchiLAN.',
                'figures' => [
                    ['value' => 86.8, 'unit' => '%', 'approximate' => false, 'label' => 'Couverture', 'asOf' => '2025-06-30', 'sourceUrl' => 'https://archilan.fr/qualite'],
                    ['value' => 1142, 'unit' => null, 'approximate' => true, 'label' => 'Tests', 'asOf' => '2024-01-15', 'sourceUrl' => null],
                ],
                'asOf' => '2024-01-15',
                'cover' => null,
            ],
        ], $blocks[1]);
    }

    public function testHighlightExposesCaseStudyCover(): void
    {
        $mediaId = $this->mediaId();
        $caseStudy = $this->caseStudy('Avec couverture', '2026-12-01T10:00:00+01:00', ['coverMediaId' => $mediaId, 'coverAlt' => 'Capture de la plateforme']);
        $this->livePage([$this->highlight(1, $this->id($caseStudy))]);

        $this->publicGet('/api/pages/accueil', self::NOW);

        self::assertSame(
            ['url' => '/media/' . substr(hash('sha256', $mediaId), 0, 32) . '.png', 'alt' => 'Capture de la plateforme'],
            $this->at($this->blocks(), 0, 'caseStudy', 'cover'),
        );
    }

    public function testHighlightOfCaseStudyWithoutFiguresHasNullAsOf(): void
    {
        $caseStudy = $this->caseStudy('Sans chiffres', '2026-12-01T10:00:00+01:00');
        $this->livePage([$this->highlight(1, $this->id($caseStudy))]);

        $this->publicGet('/api/pages/accueil', self::NOW);

        self::assertSame([], $this->at($this->blocks(), 0, 'caseStudy', 'figures'));
        self::assertNull($this->at($this->blocks(), 0, 'caseStudy', 'asOf'));
    }

    public function testReferenceToUnpublishedCaseStudyHasNoSlug(): void
    {
        $visible = $this->caseStudy('Visible', '2026-12-01T10:00:00+01:00');
        $draft = $this->caseStudy('Brouillon');
        $unpublished = $this->caseStudy('Retirée', '2026-12-01T10:00:00+01:00');
        $this->ok(ActorRole::Owner, 'POST', \sprintf('/case-studies/%s/unpublish', $this->id($unpublished)), ['version' => $unpublished['version']]);
        $scheduled = $this->caseStudy('Programmée', '2026-12-20T10:00:00+01:00');
        $item = static fn(string $title, ?string $caseStudyId): array => ['period' => '2024', 'title' => $title, 'text' => 'Un texte.', 'caseStudyId' => $caseStudyId];
        $this->livePage([[
            'id' => $this->blockId(1),
            'type' => 'references',
            'title' => 'Références',
            'items' => [$item('Visible', $this->id($visible)), $item('Brouillon', $this->id($draft)), $item('Retirée', $this->id($unpublished)), $item('Programmée', $this->id($scheduled))],
            'footnote' => 'Une note.',
        ], $this->highlight(2, $this->id($unpublished))]);

        $this->publicGet('/api/pages/accueil', self::NOW);

        $blocks = $this->blocks();
        self::assertCount(1, $blocks, 'La mise en avant d\'une étude retirée est omise.');
        self::assertSame([
            'id' => $this->blockId(1),
            'type' => 'references',
            'title' => 'Références',
            'items' => [
                ['period' => '2024', 'title' => 'Visible', 'text' => 'Un texte.', 'caseStudySlug' => 'visible'],
                ['period' => '2024', 'title' => 'Brouillon', 'text' => 'Un texte.', 'caseStudySlug' => null],
                ['period' => '2024', 'title' => 'Retirée', 'text' => 'Un texte.', 'caseStudySlug' => null],
                ['period' => '2024', 'title' => 'Programmée', 'text' => 'Un texte.', 'caseStudySlug' => null],
            ],
            'footnote' => 'Une note.',
        ], $blocks[0]);
    }

    public function testReviewsBlockListsSelectedOnlyAndOmitsWhenNone(): void
    {
        $this->livePage([$this->richText(1), ['id' => $this->blockId(2), 'type' => 'reviews', 'title' => 'Avis', 'max' => 2]]);

        $this->publicGet('/api/pages/accueil', self::NOW);
        self::assertSame(['rich_text'], array_column($this->blocks(), 'type'));

        $old = $this->review('Ancien', '2025-03-01');
        $this->review('Ignoré', '2026-12-01');
        $recent = $this->review('Récent', '2026-11-30', ['authorRole' => 'CTO', 'rating' => 5, 'source' => 'linkedin', 'sourceUrl' => 'https://www.linkedin.com/in/recent']);
        $middle = $this->review('Moyen', '2026-06-15');
        foreach ([$old, $recent, $middle] as $selected) {
            $this->ok(ActorRole::Owner, 'POST', \sprintf('/reviews/%s/select', $this->id($selected)), ['version' => $selected['version']]);
        }

        $this->publicGet('/api/pages/accueil');
        $blocks = $this->blocks();
        self::assertSame(['rich_text', 'reviews'], array_column($blocks, 'type'));
        self::assertSame([
            'id' => $this->blockId(2),
            'type' => 'reviews',
            'title' => 'Avis',
            'max' => 2,
            'reviews' => [
                ['text' => 'Avis de Récent.', 'author' => 'Récent', 'authorRole' => 'CTO', 'source' => 'linkedin', 'sourceUrl' => 'https://www.linkedin.com/in/recent', 'rating' => 5],
                ['text' => 'Avis de Moyen.', 'author' => 'Moyen', 'authorRole' => null, 'source' => 'malt', 'sourceUrl' => 'https://www.malt.fr/profile/moyen', 'rating' => null],
            ],
        ], $blocks[1]);
    }

    public function testHeroPortraitIsResolvedAndOmittedWhenMediaIsMissing(): void
    {
        $mediaId = $this->mediaId();
        $this->livePage([$this->hero(['portrait' => ['mediaId' => $mediaId, 'alt' => 'Portrait de Jean'], 'bio' => 'Une *bio*.'])]);

        $this->publicGet('/api/pages/accueil', self::NOW);
        self::assertSame([
            'id' => $this->blockId(1),
            'type' => 'hero',
            'eyebrow' => 'Architecte',
            'title' => 'Industrialiser le code assisté',
            'lead' => 'Une accroche.',
            'primaryCta' => ['label' => "Voir l'offre", 'href' => '/offre'],
            'secondaryCta' => null,
            'portrait' => ['url' => '/media/' . substr(hash('sha256', $mediaId), 0, 32) . '.png', 'alt' => 'Portrait de Jean'],
            'bio' => 'Une *bio*.',
        ], $this->blocks()[0]);

        $this->connection()->delete('media', ['id' => $mediaId]);
        $this->publicGet('/api/pages/accueil');
        self::assertResponseStatusCodeSame(200);
        self::assertSame(['hero'], array_column($this->blocks(), 'type'));
        self::assertNull($this->at($this->blocks(), 0, 'portrait'));
    }

    public function testPageExposesOnlyPublicFieldsAndPlainBlocksAsStored(): void
    {
        $blocks = [
            $this->hero(['secondaryCta' => ['label' => 'La preuve', 'href' => '#preuve']]),
            ['id' => $this->blockId(2), 'type' => 'rich_text', 'title' => 'Pourquoi', 'body' => "Du **texte** et [un lien](https://archilan.fr).\n\n<b>brut</b>"],
            ['id' => $this->blockId(3), 'type' => 'steps', 'title' => 'Méthode', 'numbered' => true, 'items' => [['label' => 'Étape 1', 'title' => 'Cadrer', 'text' => 'Un texte.']]],
            ['id' => $this->blockId(4), 'type' => 'checklist', 'title' => 'Livrables', 'items' => ['Un', 'Deux'], 'footnote' => 'Une note.'],
            ['id' => $this->blockId(5), 'type' => 'faq', 'title' => 'Questions', 'items' => [['question' => 'Quoi ?', 'answer' => 'Ceci.']]],
            ['id' => $this->blockId(6), 'type' => 'cta', 'title' => 'Parlons-en', 'text' => 'Un *texte*.', 'button' => ['label' => 'Écrire', 'href' => 'mailto:jean.marius@dyosis.com'], 'secondary' => null, 'showAvailability' => true],
            [
                'id' => $this->blockId(7),
                'type' => 'key_figures',
                'eyebrow' => null,
                'title' => 'Quelques repères',
                'items' => [
                    ['value' => 12, 'unit' => null, 'label' => 'Modules', 'approximate' => false],
                    ['value' => 86.5, 'unit' => '%', 'label' => 'Couverture', 'approximate' => true],
                ],
                'footnote' => null,
            ],
        ];
        $this->livePage($blocks);

        $this->publicGet('/api/pages/accueil', self::NOW);

        self::assertResponseStatusCodeSame(200);
        $this->assertNoStore();
        $page = $this->json();
        self::assertSame(['key', 'seoTitle', 'description', 'blocks'], array_keys($page));
        self::assertSame('accueil', $page['key']);
        self::assertSame('Accueil SEO', $page['seoTitle']);
        self::assertSame('Une description.', $page['description']);
        self::assertSame($blocks, $page['blocks']);
    }

    public function testEmptyPageHasNoBlocks(): void
    {
        $this->publicGet('/api/pages/a-propos', self::NOW);

        self::assertResponseStatusCodeSame(200);
        self::assertSame(['key' => 'a-propos', 'seoTitle' => null, 'description' => '', 'blocks' => []], $this->json());
    }

    public function testContactAndLegalPagesAreEmptyPublicPages(): void
    {
        foreach (['contact', 'mentions-legales'] as $key) {
            $this->publicGet('/api/pages/' . $key, self::NOW);

            self::assertResponseStatusCodeSame(200, $key);
            self::assertSame(['key' => $key, 'seoTitle' => null, 'description' => '', 'blocks' => []], $this->json());
        }
    }

    public function testUnknownPageKeyGets404(): void
    {
        foreach (['inconnue', 'ACCUEIL', 'accueil-2'] as $key) {
            $this->publicGet('/api/pages/' . $key, self::NOW);

            self::assertResponseStatusCodeSame(404, $key);
            self::assertSame(['error' => 'not_found'], $this->json());
            $this->assertNoStore();
        }
    }
}
