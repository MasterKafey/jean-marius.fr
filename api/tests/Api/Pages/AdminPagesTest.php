<?php

declare(strict_types=1);

namespace App\Tests\Api\Pages;

use App\Shared\Domain\ActorRole;
use App\Tests\Api\Blog\AdminBlogApi;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

final class AdminPagesTest extends WebTestCase
{
    use AdminBlogApi;

    private const string FOREIGN_IMAGE = 'Seules les images du site sont acceptées : envoyez l\'image dans l\'admin.';

    private static function blockId(int $n): string
    {
        return \sprintf('00000000-0000-4000-8000-%012d', $n);
    }

    /**
     * @param array<string, mixed> $overrides
     *
     * @return array<string, mixed>
     */
    private static function hero(int $n = 1, array $overrides = []): array
    {
        return array_replace([
            'id' => self::blockId($n),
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
        return ['id' => self::blockId($n), 'type' => 'rich_text', 'title' => null, 'body' => $body];
    }

    /**
     * Un bloc complet de chaque type, dans la forme canonique renvoyée par l'API.
     *
     * @return list<array<string, mixed>>
     */
    private function everyBlock(string $caseStudyId, string $mediaId): array
    {
        return [
            self::hero(1, [
                'secondaryCta' => ['label' => 'La preuve', 'href' => '#preuve'],
                'portrait' => ['mediaId' => $mediaId, 'alt' => 'Portrait de Jean'],
                'bio' => "Président d'[ArchiLAN](https://archilan.fr).",
            ]),
            ['id' => self::blockId(2), 'type' => 'rich_text', 'title' => 'Pourquoi', 'body' => 'Du **texte**.'],
            ['id' => self::blockId(3), 'type' => 'steps', 'title' => 'Méthode', 'numbered' => true, 'items' => [['label' => 'Étape 1', 'title' => 'Cadrer', 'text' => 'Un texte.']]],
            [
                'id' => self::blockId(4),
                'type' => 'case_study_highlight',
                'eyebrow' => 'Preuve',
                'caseStudyId' => $caseStudyId,
                'title' => 'ArchiLAN',
                'intro' => 'Une *intro*.',
                'quote' => 'Une citation.',
                'checklist' => ['title' => 'Contrôles', 'items' => ['Tests'], 'footnote' => null],
                'links' => [['label' => 'Code', 'href' => 'https://github.com/ArchiLAN-dev']],
            ],
            ['id' => self::blockId(5), 'type' => 'checklist', 'title' => 'Livrables', 'items' => ['Un', 'Deux'], 'footnote' => 'Une note.'],
            [
                'id' => self::blockId(6),
                'type' => 'references',
                'title' => 'Références',
                'items' => [['period' => '2024', 'title' => 'Mission', 'text' => 'Un texte.', 'caseStudyId' => $caseStudyId], ['period' => null, 'title' => 'Autre', 'text' => 'Texte.', 'caseStudyId' => null]],
                'footnote' => null,
            ],
            ['id' => self::blockId(7), 'type' => 'reviews', 'title' => 'Avis', 'max' => 3],
            ['id' => self::blockId(8), 'type' => 'faq', 'title' => 'Questions', 'items' => [['question' => 'Quoi ?', 'answer' => 'Ceci.']]],
            [
                'id' => self::blockId(9),
                'type' => 'cta',
                'title' => 'Parlons-en',
                'text' => 'Un *texte*.',
                'button' => ['label' => 'Écrire', 'href' => 'mailto:jean.marius@dyosis.com'],
                'secondary' => null,
                'showAvailability' => true,
            ],
            self::keyFigures(10),
        ];
    }

    /**
     * @param list<array<string, mixed>> $items
     *
     * @return array<string, mixed>
     */
    private static function keyFigures(int $n, ?array $items = null): array
    {
        return [
            'id' => self::blockId($n),
            'type' => 'key_figures',
            'eyebrow' => 'En chiffres',
            'title' => 'Quelques repères',
            'items' => $items ?? [
                ['value' => 12, 'unit' => null, 'label' => 'Modules', 'approximate' => false],
                ['value' => 86.5, 'unit' => '%', 'label' => 'Couverture', 'approximate' => true],
            ],
            'footnote' => 'Une note.',
        ];
    }

    /** Une étude de cas en brouillon (l'existence suffit, quel que soit le statut). */
    private function caseStudyId(): string
    {
        $caseStudy = $this->ok(ActorRole::Agent, 'POST', '/case-studies', ['title' => \sprintf('Étude %s', bin2hex(random_bytes(3)))], 201);

        return $this->id($caseStudy);
    }

    /**
     * @param array<string, mixed> $changes
     *
     * @return array<mixed> {outcome, page}
     */
    private function edit(ActorRole $role, array $changes, int $version = 1, bool $asRevision = false, string $key = 'accueil'): array
    {
        return $this->ok($role, 'PUT', '/pages/' . $key, ['version' => $version, 'changes' => $changes, 'asRevision' => $asRevision]);
    }

    public function testListFollowsPageKeyOrder(): void
    {
        $pages = $this->ok(ActorRole::Agent, 'GET', '/pages');

        self::assertSame(['accueil', 'offre', 'a-propos', 'realisations', 'contact', 'mentions-legales'], array_column($pages, 'key'));
        self::assertSame(['Accueil', 'Offre', 'À propos', 'Réalisations', 'Contact', 'Mentions légales'], array_column($pages, 'label'));
        self::assertFalse($this->at($pages, 0, 'hasPendingRevision'));
        self::assertIsString($this->at($pages, 0, 'updatedAt'));
        $first = $this->at($pages, 0);
        self::assertIsArray($first);
        self::assertSame(['key', 'label', 'updatedAt', 'hasPendingRevision'], array_keys($first));
    }

    public function testGetReturnsTheAdminView(): void
    {
        $page = $this->ok(ActorRole::Agent, 'GET', '/pages/a-propos');

        self::assertTrue($this->client->getResponse()->headers->hasCacheControlDirective('no-store'));
        self::assertSame('a-propos', $page['key']);
        self::assertSame('À propos', $page['label']);
        self::assertSame(1, $page['version']);
        self::assertSame(['seoTitle' => null, 'description' => '', 'blocks' => []], $page['content']);
        self::assertNull($page['pendingRevision']);
        self::assertIsString($page['updatedAt']);
        self::assertMatchesRegularExpression('/^\d{4}-\d{2}-\d{2}T\d{2}:\d{2}:\d{2}\+0[12]:00$/', $page['updatedAt']);
    }

    public function testUnknownPageKeyGets404(): void
    {
        foreach ([['GET', '/pages/inconnue', null], ['PUT', '/pages/inconnue', ['version' => 1, 'changes' => new \stdClass()]], ['POST', '/pages/inconnue/revision/approve', ['version' => 1]]] as [$method, $path, $body]) {
            $result = $this->call(ActorRole::Owner, $method, $path, $body);

            self::assertResponseStatusCodeSame(404);
            self::assertSame(['error' => 'not_found'], $result);
        }
    }

    public function testOwnerEditAppliesDirectlyAndRoundTripsEveryBlockType(): void
    {
        $blocks = $this->everyBlock($this->caseStudyId(), $this->mediaId());

        $result = $this->edit(ActorRole::Owner, ['seoTitle' => 'Accueil', 'description' => 'Une description.', 'blocks' => $blocks]);

        self::assertSame('applied', $result['outcome']);
        self::assertSame(['seoTitle' => 'Accueil', 'description' => 'Une description.', 'blocks' => $blocks], $this->at($result, 'page', 'content'));
        self::assertSame(2, $this->at($result, 'page', 'version'));
        self::assertNull($this->at($result, 'page', 'pendingRevision'));

        // Ce que GET renvoie se renvoie tel quel : la forme stricte accepte la forme canonique.
        $page = $this->ok(ActorRole::Owner, 'GET', '/pages/accueil');
        $content = $this->at($page, 'content');
        self::assertIsArray($content);
        /** @var array<string, mixed> $content */
        $again = $this->edit(ActorRole::Owner, $content, 2);
        self::assertSame('unchanged', $again['outcome']);
        self::assertSame(2, $this->at($again, 'page', 'version'));
    }

    public function testAgentEditOfPageReturnsRevisionSavedAndLiveUnchanged(): void
    {
        $live = $this->edit(ActorRole::Owner, ['blocks' => [self::hero()]]);
        $before = $this->at($live, 'page', 'content');

        $result = $this->edit(ActorRole::Agent, ['description' => 'Proposée.', 'blocks' => [self::hero(), $this->richText(2)]], 2);

        self::assertSame('revision_saved', $result['outcome']);
        $page = $this->ok(ActorRole::Owner, 'GET', '/pages/accueil');
        self::assertSame($result['page'], $page);
        self::assertSame($before, $page['content']);
        self::assertSame('agent', $this->at($page, 'pendingRevision', 'authorRole'));
        self::assertSame('Proposée.', $this->at($page, 'pendingRevision', 'content', 'description'));
        self::assertSame([self::hero(), $this->richText(2)], $this->at($page, 'pendingRevision', 'content', 'blocks'));
        self::assertSame([\sprintf('blocks[%s]', self::blockId(2)), 'description'], $this->at($page, 'pendingRevision', 'changedFields'));
        self::assertIsString($this->at($page, 'pendingRevision', 'createdAt'));

        $list = $this->ok(ActorRole::Owner, 'GET', '/pages');
        self::assertTrue($this->at($list, 0, 'hasPendingRevision'));
        self::assertFalse($this->at($list, 1, 'hasPendingRevision'));
    }

    public function testContactAndLegalPagesExistEmptyAfterMigration(): void
    {
        foreach (['contact' => 'Contact', 'mentions-legales' => 'Mentions légales'] as $key => $label) {
            $page = $this->ok(ActorRole::Agent, 'GET', '/pages/' . $key);

            self::assertSame($key, $page['key']);
            self::assertSame($label, $page['label']);
            self::assertSame(1, $page['version']);
            self::assertSame(['seoTitle' => null, 'description' => '', 'blocks' => []], $page['content']);
            self::assertNull($page['pendingRevision']);
        }
    }

    public function testAgentEditOfLegalPageBecomesRevision(): void
    {
        $result = $this->edit(ActorRole::Agent, ['blocks' => [self::hero(), $this->richText(2)]], 1, false, 'mentions-legales');

        self::assertSame('revision_saved', $result['outcome']);
        $page = $this->ok(ActorRole::Owner, 'GET', '/pages/mentions-legales');
        self::assertSame([], $this->at($page, 'content', 'blocks'));
        self::assertSame('agent', $this->at($page, 'pendingRevision', 'authorRole'));
        self::assertSame([self::hero(), $this->richText(2)], $this->at($page, 'pendingRevision', 'content', 'blocks'));
    }

    public function testOwnerCanProposeARevision(): void
    {
        $result = $this->edit(ActorRole::Owner, ['description' => 'Proposée par Jean.'], 1, true);

        self::assertSame('revision_saved', $result['outcome']);
        self::assertSame('owner', $this->at($result, 'page', 'pendingRevision', 'authorRole'));
        self::assertSame('', $this->at($result, 'page', 'content', 'description'));
    }

    public function testOwnerCannotProposeARevisionOverAPendingOne(): void
    {
        $saved = $this->edit(ActorRole::Agent, ['description' => 'Proposée par l\'agent.']);
        $version = $this->at($saved, 'page', 'version');
        self::assertIsInt($version);
        $before = $this->auditCount();

        $refused = $this->call(ActorRole::Owner, 'PUT', '/pages/accueil', ['version' => $version, 'changes' => ['description' => 'Proposée par Jean.'], 'asRevision' => true]);

        self::assertResponseStatusCodeSame(409);
        self::assertSame(['error' => 'revision_pending', 'message' => 'Une révision est déjà en attente : approuvez-la ou refusez-la d\'abord.'], $refused);
        self::assertSame($before, $this->auditCount());
        $page = $this->ok(ActorRole::Owner, 'GET', '/pages/accueil');
        self::assertSame('Proposée par l\'agent.', $this->at($page, 'pendingRevision', 'content', 'description'));
        self::assertSame($version, $page['version']);

        // Une modification directe reste possible : elle ne touche pas la révision.
        $direct = $this->edit(ActorRole::Owner, ['seoTitle' => 'Accueil'], $version);
        self::assertSame('applied', $direct['outcome']);
    }

    public function testCrlfResubmitOfUnchangedContentIsUnchanged(): void
    {
        $live = $this->edit(ActorRole::Owner, ['description' => 'Une description.', 'blocks' => [self::hero(), $this->richText(2, "Ligne un.\nLigne deux.")]]);
        $version = $this->at($live, 'page', 'version');
        self::assertIsInt($version);
        $before = $this->auditCount();

        $result = $this->edit(ActorRole::Agent, ['description' => "Une description.\r\n", 'blocks' => [self::hero(), $this->richText(2, "Ligne un.\r\nLigne deux.\r")]], $version);

        self::assertSame('unchanged', $result['outcome']);
        self::assertNull($this->at($result, 'page', 'pendingRevision'));
        self::assertSame($before, $this->auditCount());
    }

    public function testForeignImagesInHighlightIntroAndCtaTextGet422(): void
    {
        $caseStudyId = $this->caseStudyId();
        $blocks = [
            ['id' => self::blockId(1), 'type' => 'case_study_highlight', 'caseStudyId' => $caseStudyId, 'intro' => '![x](https://example.com/a.png)'],
            ['id' => self::blockId(2), 'type' => 'cta', 'title' => 'Parlons-en', 'text' => '![y](https://example.com/b.png)', 'button' => ['label' => 'Écrire', 'href' => '/offre']],
        ];

        $this->call(ActorRole::Owner, 'PUT', '/pages/realisations', ['version' => 1, 'changes' => ['blocks' => $blocks]]);

        $this->assertViolations([
            ['field' => 'blocks[0].intro', 'message' => self::FOREIGN_IMAGE],
            ['field' => 'blocks[1].text', 'message' => self::FOREIGN_IMAGE],
        ]);
    }

    public function testRejectWithAStaleVersionGets409(): void
    {
        $saved = $this->edit(ActorRole::Agent, ['description' => 'Proposée.']);
        $version = $this->at($saved, 'page', 'version');
        self::assertIsInt($version);
        $this->edit(ActorRole::Agent, ['description' => 'Proposée encore.'], $version);

        $result = $this->call(ActorRole::Owner, 'POST', '/pages/accueil/revision/reject', ['version' => $version]);

        self::assertResponseStatusCodeSame(409);
        self::assertSame(['error' => 'conflict'], $result);
        self::assertSame('Proposée encore.', $this->at($this->ok(ActorRole::Owner, 'GET', '/pages/accueil'), 'pendingRevision', 'content', 'description'));
    }

    public function testOwnerApprovesPageRevision(): void
    {
        $saved = $this->edit(ActorRole::Agent, ['description' => 'Proposée.', 'blocks' => [self::hero()]]);

        $approved = $this->ok(ActorRole::Owner, 'POST', '/pages/accueil/revision/approve', ['version' => $this->at($saved, 'page', 'version')]);

        self::assertSame('Proposée.', $this->at($approved, 'content', 'description'));
        self::assertSame([self::hero()], $this->at($approved, 'content', 'blocks'));
        self::assertNull($approved['pendingRevision']);
    }

    public function testOwnerRejectsPageRevision(): void
    {
        $saved = $this->edit(ActorRole::Agent, ['description' => 'Proposée.']);

        $rejected = $this->ok(ActorRole::Owner, 'POST', '/pages/accueil/revision/reject', ['version' => $this->at($saved, 'page', 'version')]);

        self::assertSame('', $this->at($rejected, 'content', 'description'));
        self::assertNull($rejected['pendingRevision']);
    }

    public function testAgentApproveGets403(): void
    {
        $saved = $this->edit(ActorRole::Agent, ['description' => 'Proposée.']);
        $version = $this->at($saved, 'page', 'version');

        foreach (['approve', 'reject'] as $decision) {
            $result = $this->call(ActorRole::Agent, 'POST', '/pages/accueil/revision/' . $decision, ['version' => $version]);

            self::assertResponseStatusCodeSame(403);
            self::assertSame(['error' => 'forbidden'], $result);
        }
        self::assertIsArray($this->at($this->ok(ActorRole::Owner, 'GET', '/pages/accueil'), 'pendingRevision'));
    }

    public function testApprovingWithoutPendingRevisionGets422(): void
    {
        $this->call(ActorRole::Owner, 'POST', '/pages/accueil/revision/approve', ['version' => 1]);

        $this->assertViolations([['field' => 'revision', 'message' => 'Aucune révision en attente.']]);
    }

    public function testStalePageVersionGets409(): void
    {
        $this->edit(ActorRole::Owner, ['description' => 'Première.']);
        $before = $this->auditCount();

        foreach ([['PUT', '/pages/accueil', ['version' => 1, 'changes' => ['description' => 'Seconde.']]], ['POST', '/pages/accueil/revision/approve', ['version' => 1]]] as [$method, $path, $body]) {
            $result = $this->call(ActorRole::Owner, $method, $path, $body);

            self::assertResponseStatusCodeSame(409);
            self::assertSame(['error' => 'conflict'], $result);
        }
        self::assertSame($before, $this->auditCount());
        self::assertSame('Première.', $this->at($this->ok(ActorRole::Owner, 'GET', '/pages/accueil'), 'content', 'description'));
    }

    public function testBlockWithJavascriptHrefGets422(): void
    {
        $this->call(ActorRole::Owner, 'PUT', '/pages/accueil', ['version' => 1, 'changes' => ['blocks' => [self::hero(1, ['primaryCta' => ['label' => 'Clic', 'href' => 'javascript:alert(1)']])]]]);

        $this->assertViolations([['field' => 'blocks[0].primaryCta.href', 'message' => 'Lien invalide : utilisez un chemin du site (/…), une adresse https:// ou mailto:.']]);
    }

    public function testRichTextWithForeignImageGets422(): void
    {
        $blocks = [$this->richText(1, '![Logo](https://example.com/logo.png)'), ['id' => self::blockId(2), 'type' => 'faq', 'title' => 'FAQ', 'items' => [['question' => 'Q ?', 'answer' => '![x](/media/0123456789abcdef0123456789abcdef.png)']]]];

        $this->call(ActorRole::Owner, 'PUT', '/pages/offre', ['version' => 1, 'changes' => ['blocks' => $blocks]]);

        $this->assertViolations([
            ['field' => 'blocks[0].body', 'message' => self::FOREIGN_IMAGE],
            ['field' => 'blocks[1].items[0].answer', 'message' => self::FOREIGN_IMAGE],
        ]);
    }

    public function testRichTextWithOwnMediaIsAccepted(): void
    {
        $mediaId = $this->mediaId();
        $file = $this->connection()->fetchOne('SELECT file FROM media WHERE id = ?', [$mediaId]);
        self::assertIsString($file);

        $result = $this->edit(ActorRole::Owner, ['blocks' => [$this->richText(1, \sprintf('![Schéma](/media/%s)', $file))]], key: 'offre');

        self::assertSame('applied', $result['outcome']);
    }

    public function testUnknownCaseStudyInHighlightGets422(): void
    {
        $unknown = '0190aaaa-0000-7000-8000-000000000000';
        $highlight = ['id' => self::blockId(1), 'type' => 'case_study_highlight', 'caseStudyId' => $unknown];
        $references = ['id' => self::blockId(2), 'type' => 'references', 'title' => 'Références', 'items' => [['title' => 'Mission', 'text' => 'Texte.', 'caseStudyId' => 'pas-un-uuid']]];

        $this->call(ActorRole::Agent, 'PUT', '/pages/realisations', ['version' => 1, 'changes' => ['blocks' => [$highlight, $references]]]);

        $this->assertViolations([
            ['field' => 'blocks[0].caseStudyId', 'message' => 'Étude de cas introuvable.'],
            ['field' => 'blocks[1].items[0].caseStudyId', 'message' => 'Étude de cas introuvable.'],
        ]);
    }

    public function testUnknownPortraitMediaGets422(): void
    {
        $this->call(ActorRole::Owner, 'PUT', '/pages/a-propos', ['version' => 1, 'changes' => ['blocks' => [self::hero(1, ['portrait' => ['mediaId' => '0190aaaa-0000-7000-8000-000000000000', 'alt' => 'Portrait'], 'bio' => '![x](https://example.com/x.png)'])]]]);

        $this->assertViolations([
            ['field' => 'blocks[0].portrait.mediaId', 'message' => 'Image introuvable.'],
            ['field' => 'blocks[0].bio', 'message' => self::FOREIGN_IMAGE],
        ]);
    }

    public function testReferenceViolationsAreReportedWithDomainViolations(): void
    {
        $highlight = ['id' => self::blockId(2), 'type' => 'case_study_highlight', 'caseStudyId' => '0190aaaa-0000-7000-8000-000000000000'];

        $this->call(ActorRole::Owner, 'PUT', '/pages/accueil', ['version' => 1, 'changes' => ['blocks' => [$this->richText(1), self::hero(3), $highlight]]]);

        $this->assertViolations([
            ['field' => 'blocks[1].type', 'message' => "L'accroche doit être le premier bloc."],
            ['field' => 'blocks[2].caseStudyId', 'message' => 'Étude de cas introuvable.'],
        ]);
    }

    public function testKeyFiguresWithASingleItemGets422(): void
    {
        $single = [['value' => 12, 'unit' => null, 'label' => 'Modules', 'approximate' => false]];

        $this->call(ActorRole::Owner, 'PUT', '/pages/accueil', ['version' => 1, 'changes' => ['blocks' => [self::hero(), self::keyFigures(2, $single)]]]);

        $this->assertViolations([['field' => 'blocks[1].items', 'message' => 'Au moins 2 éléments.']]);
    }

    public function testHeroNotFirstGets422(): void
    {
        $this->call(ActorRole::Owner, 'PUT', '/pages/accueil', ['version' => 1, 'changes' => ['blocks' => [$this->richText(1), self::hero(2)]]]);

        $this->assertViolations([['field' => 'blocks[1].type', 'message' => "L'accroche doit être le premier bloc."]]);
    }

    public function testUnknownBlockTypeGets422(): void
    {
        $this->call(ActorRole::Owner, 'PUT', '/pages/accueil', ['version' => 1, 'changes' => ['blocks' => [['id' => self::blockId(1), 'type' => 'carousel']]]]);

        $this->assertViolations([['field' => 'blocks[0].type', 'message' => 'Type de bloc inconnu.']]);
    }

    public function testNullClearsOptionalFields(): void
    {
        $this->edit(ActorRole::Owner, ['seoTitle' => 'Titre', 'blocks' => [self::hero(1, ['eyebrow' => 'Sur-titre', 'secondaryCta' => ['label' => 'Plus', 'href' => '#plus']])]]);

        $result = $this->edit(ActorRole::Owner, ['seoTitle' => null, 'blocks' => [self::hero(1, ['eyebrow' => null, 'secondaryCta' => null])]], 2);

        self::assertSame('applied', $result['outcome']);
        self::assertNull($this->at($result, 'page', 'content', 'seoTitle'));
        self::assertNull($this->at($result, 'page', 'content', 'blocks', 0, 'eyebrow'));
        self::assertNull($this->at($result, 'page', 'content', 'blocks', 0, 'secondaryCta'));
    }

    /**
     * @return iterable<string, array{array<string, mixed>|string, string}>
     */
    public static function wronglyTypedBodies(): iterable
    {
        $hero = self::hero();
        $steps = ['id' => self::blockId(2), 'type' => 'steps', 'title' => 'Étapes', 'numbered' => false, 'items' => [['label' => null, 'title' => 'Un', 'text' => 'Texte.']]];

        yield 'version absente' => [['changes' => new \stdClass()], 'version'];
        yield 'version en texte' => [['version' => '1', 'changes' => new \stdClass()], 'version'];
        yield 'changes absent' => [['version' => 1], 'changes'];
        yield 'changes en liste' => ['{"version":1,"changes":["a"]}', 'changes'];
        yield 'asRevision en texte' => [['version' => 1, 'changes' => new \stdClass(), 'asRevision' => 'oui'], 'asRevision'];
        yield 'champ de page inconnu' => [['version' => 1, 'changes' => ['title' => 'x']], 'title'];
        yield 'seoTitle en nombre' => [['version' => 1, 'changes' => ['seoTitle' => 3]], 'seoTitle'];
        yield 'description nulle' => [['version' => 1, 'changes' => ['description' => null]], 'description'];
        yield 'blocks en objet vide' => ['{"version":1,"changes":{"blocks":{}}}', 'blocks'];
        yield 'blocks nul' => [['version' => 1, 'changes' => ['blocks' => null]], 'blocks'];
        yield 'bloc en texte' => [['version' => 1, 'changes' => ['blocks' => ['hero']]], 'blocks[0]'];
        yield 'type en nombre' => [['version' => 1, 'changes' => ['blocks' => [['type' => 4]]]], 'blocks[0].type'];
        yield 'champ de bloc inconnu' => [['version' => 1, 'changes' => ['blocks' => [['titel' => 'x'] + $hero]]], 'blocks[0].titel'];
        yield 'titre de bloc en nombre' => [['version' => 1, 'changes' => ['blocks' => [['title' => 12] + $hero]]], 'blocks[0].title'];
        yield 'lien en texte' => [['version' => 1, 'changes' => ['blocks' => [['primaryCta' => '/offre'] + $hero]]], 'blocks[0].primaryCta'];
        yield 'libellé de lien en nombre' => [['version' => 1, 'changes' => ['blocks' => [['primaryCta' => ['label' => 1, 'href' => '/']] + $hero]]], 'blocks[0].primaryCta.label'];
        yield 'portrait en liste' => ['{"version":1,"changes":{"blocks":[{"type":"hero","portrait":["x"]}]}}', 'blocks[0].portrait'];
        yield 'titre d\'étape en nombre' => [['version' => 1, 'changes' => ['blocks' => [$hero, ['items' => [['title' => 'Un'], ['title' => 2]]] + $steps]]], 'blocks[1].items[1].title'];
        yield 'numbered en texte' => [['version' => 1, 'changes' => ['blocks' => [$hero, ['numbered' => 'oui'] + $steps]]], 'blocks[1].numbered'];
        yield 'max en texte' => [['version' => 1, 'changes' => ['blocks' => [['id' => self::blockId(1), 'type' => 'reviews', 'title' => 'Avis', 'max' => '3']]]], 'blocks[0].max'];
        yield 'point de liste en nombre' => [['version' => 1, 'changes' => ['blocks' => [['id' => self::blockId(1), 'type' => 'checklist', 'title' => 'L', 'items' => ['a', 2]]]]], 'blocks[0].items[1]'];
        yield 'liste d\'une étude mise en avant en texte' => [['version' => 1, 'changes' => ['blocks' => [['id' => self::blockId(1), 'type' => 'case_study_highlight', 'caseStudyId' => 'x', 'checklist' => 'non']]]], 'blocks[0].checklist'];
        yield 'valeur de chiffre clé en texte' => [['version' => 1, 'changes' => ['blocks' => [self::keyFigures(1, [['value' => 'beaucoup', 'unit' => null, 'label' => 'L', 'approximate' => false]])]]], 'blocks[0].items[0].value'];
        yield 'étude de cas d\'une référence en nombre' => [['version' => 1, 'changes' => ['blocks' => [['id' => self::blockId(1), 'type' => 'references', 'title' => 'R', 'items' => [['title' => 'M', 'text' => 'T', 'caseStudyId' => 7]]]]]], 'blocks[0].items[0].caseStudyId'];
    }

    /**
     * @param array<string, mixed>|string $body
     */
    #[DataProvider('wronglyTypedBodies')]
    public function testWronglyTypedValueGets422AtItsPath(array|string $body, string $field): void
    {
        $before = $this->auditCount();

        $this->call(ActorRole::Owner, 'PUT', '/pages/accueil', $body);

        $this->assertViolations([['field' => $field, 'message' => 'Valeur invalide.']]);
        self::assertSame($before, $this->auditCount());
    }

    public function testMalformedJsonGets400(): void
    {
        foreach (['{', '[]'] as $body) {
            $result = $this->call(ActorRole::Owner, 'PUT', '/pages/accueil', $body);

            self::assertResponseStatusCodeSame(400);
            self::assertSame(['error' => 'invalid_request'], $result);
        }
    }

    public function testRequestsWithoutTokenGet401(): void
    {
        $this->client->request('GET', '/api/admin/pages');

        self::assertResponseStatusCodeSame(401);
    }

    public function testEveryPageWriteIsAuditedWithActorRole(): void
    {
        $steps = [
            [ActorRole::Owner, 'PUT', '', ['changes' => ['description' => 'Une.']], 'page.edited'],
            [ActorRole::Agent, 'PUT', '', ['changes' => ['description' => 'Deux.']], 'page.revision_saved'],
            [ActorRole::Owner, 'POST', '/revision/reject', [], 'page.revision_rejected'],
            [ActorRole::Agent, 'PUT', '', ['changes' => ['description' => 'Trois.']], 'page.revision_saved'],
            [ActorRole::Owner, 'POST', '/revision/approve', [], 'page.revision_approved'],
            [ActorRole::Agent, 'PUT', '', ['changes' => ['description' => 'Quatre.']], 'page.revision_saved'],
            [ActorRole::Agent, 'PUT', '', ['changes' => ['description' => 'Trois.']], 'page.revision_withdrawn'],
        ];
        $this->newAuditEntries();
        foreach ($steps as $version => [$role, $method, $suffix, $body, $action]) {
            $this->call($role, $method, '/pages/offre' . $suffix, $body + ['version' => $version + 1]);
            self::assertResponseIsSuccessful((string) $this->client->getResponse()->getContent());
            self::assertSame([['action' => $action, 'role' => $role->value]], $this->newAuditEntries());
        }
        $subject = $this->connection()->fetchAssociative('SELECT subject_type, subject_id FROM audit_entries ORDER BY occurred_at DESC, id DESC LIMIT 1');
        self::assertSame(['subject_type' => 'page', 'subject_id' => 'offre'], $subject);
    }
}
