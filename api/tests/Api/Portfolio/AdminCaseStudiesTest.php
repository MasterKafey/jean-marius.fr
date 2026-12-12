<?php

declare(strict_types=1);

namespace App\Tests\Api\Portfolio;

use App\Shared\Domain\ActorRole;
use App\Tests\Api\Blog\AdminBlogApi;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

final class AdminCaseStudiesTest extends WebTestCase
{
    use AdminBlogApi;

    private const string UNKNOWN_ID = '0190aaaa-0000-7000-8000-000000000000';

    /**
     * @param array<string, mixed> $overrides
     *
     * @return array<string, mixed>
     */
    private function caseStudyInput(array $overrides = []): array
    {
        return $overrides + [
            'title' => 'Plateforme ArchiLAN',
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
     * @param array<string, mixed> $input
     *
     * @return array<mixed> CaseStudyAdminView
     */
    private function newCaseStudy(array $input = [], ActorRole $role = ActorRole::Agent): array
    {
        return $this->ok($role, 'POST', '/case-studies', $this->caseStudyInput($input), 201);
    }

    /**
     * @param array<string, mixed> $input
     *
     * @return array<mixed>
     */
    private function publishedCaseStudy(array $input = []): array
    {
        $caseStudy = $this->newCaseStudy($input);

        return $this->ok(ActorRole::Owner, 'POST', \sprintf('/case-studies/%s/publish', $this->id($caseStudy)), ['version' => $caseStudy['version']]);
    }

    /**
     * @param list<array<string, mixed>> $blocks
     */
    private function pageUsing(array $blocks, ActorRole $role = ActorRole::Owner): void
    {
        $this->ok($role, 'PUT', '/pages/realisations', ['version' => 1, 'changes' => ['blocks' => $blocks]]);
    }

    public function testCreateReturnsTheAdminView(): void
    {
        $mediaId = $this->mediaId();

        $caseStudy = $this->newCaseStudy(['coverMediaId' => $mediaId, 'coverAlt' => 'Capture']);

        self::assertTrue($this->client->getResponse()->headers->hasCacheControlDirective('no-store'));
        self::assertSame('draft', $caseStudy['status']);
        self::assertFalse($caseStudy['scheduled']);
        self::assertSame(1, $caseStudy['version']);
        self::assertNull($caseStudy['pendingRevision']);
        self::assertNull($caseStudy['publishedAt']);
        self::assertSame([], $caseStudy['formerSlugs']);
        $content = $caseStudy['content'];
        self::assertIsArray($content);
        self::assertSame('plateforme-archilan', $content['slug']);
        self::assertSame(['PHP', 'PostgreSQL'], $content['stack']);
        self::assertSame($this->caseStudyInput()['figures'], $content['figures']);
        self::assertSame([['label' => 'Site', 'href' => 'https://archilan.fr']], $content['links']);
        self::assertSame($mediaId, $content['coverMediaId']);
        self::assertIsString($content['coverUrl']);
        self::assertStringStartsWith('/media/', $content['coverUrl']);
        self::assertNull($content['seoTitle']);

        $again = $this->newCaseStudy();
        self::assertSame('plateforme-archilan-2', $this->at($again, 'content', 'slug'));
    }

    public function testListAndGet(): void
    {
        $first = $this->newCaseStudy(['title' => 'Première']);
        $second = $this->publishedCaseStudy(['title' => 'Seconde']);

        $all = $this->ok(ActorRole::Agent, 'GET', '/case-studies');
        // Ordre (id UUIDv7 décroissant) couvert par CaseStudyRepositoryTest : l'horloge de test est figée.
        self::assertEqualsCanonicalizing([$this->id($second), $this->id($first)], array_column($all, 'id'));
        $row = $this->at($all, 0);
        self::assertIsArray($row);
        self::assertSame(['id', 'status', 'scheduled', 'title', 'slug', 'publishedAt', 'updatedAt', 'hasPendingRevision'], array_keys($row));

        $published = $this->ok(ActorRole::Agent, 'GET', '/case-studies?status=published');
        self::assertSame([$this->id($second)], array_column($published, 'id'));

        $this->call(ActorRole::Agent, 'GET', '/case-studies?status=archived');
        $this->assertViolations([['field' => 'status', 'message' => 'Valeur invalide.']]);

        self::assertSame($second, $this->ok(ActorRole::Agent, 'GET', '/case-studies/' . $this->id($second)));
    }

    public function testUnknownCaseStudyGets404(): void
    {
        foreach ([['GET', '', null], ['PUT', '', ['version' => 1, 'changes' => new \stdClass()]], ['POST', '/publish', ['version' => 1]], ['DELETE', '', ['version' => 1]]] as [$method, $suffix, $body]) {
            $result = $this->call(ActorRole::Owner, $method, '/case-studies/' . self::UNKNOWN_ID . $suffix, $body);

            self::assertResponseStatusCodeSame(404);
            self::assertSame(['error' => 'not_found'], $result);
        }
    }

    public function testAgentCreatesSubmitsAndCannotPublishUntilSettingEnabled(): void
    {
        $caseStudy = $this->newCaseStudy();
        $id = $this->id($caseStudy);

        $submitted = $this->ok(ActorRole::Agent, 'POST', \sprintf('/case-studies/%s/submit-for-review', $id), ['version' => 1]);
        self::assertSame('in_review', $submitted['status']);

        $result = $this->call(ActorRole::Agent, 'POST', \sprintf('/case-studies/%s/publish', $id), ['version' => 2]);
        self::assertResponseStatusCodeSame(403);
        self::assertSame(['error' => 'forbidden'], $result);

        $this->enableAgentPublishing();
        $published = $this->ok(ActorRole::Agent, 'POST', \sprintf('/case-studies/%s/publish', $id), ['version' => 2]);
        self::assertSame('published', $published['status']);
        self::assertIsString($published['publishedAt']);
    }

    public function testSubmitIncompleteGets422WithFieldViolations(): void
    {
        $caseStudy = $this->newCaseStudy(['summary' => '', 'body' => '']);

        $this->call(ActorRole::Agent, 'POST', \sprintf('/case-studies/%s/submit-for-review', $this->id($caseStudy)), ['version' => 1]);

        $this->assertViolations([
            ['field' => 'summary', 'message' => 'Le résumé est obligatoire pour publier.'],
            ['field' => 'body', 'message' => 'Le contenu est obligatoire pour publier.'],
        ]);
    }

    public function testPublishWithFutureDateIsScheduled(): void
    {
        $caseStudy = $this->newCaseStudy();

        $published = $this->ok(ActorRole::Owner, 'POST', \sprintf('/case-studies/%s/publish', $this->id($caseStudy)), ['version' => 1, 'publishedAt' => '2999-01-05T09:00:00Z']);

        self::assertTrue($published['scheduled']);
        self::assertSame('2999-01-05T10:00:00+01:00', $published['publishedAt']);

        $this->call(ActorRole::Owner, 'POST', \sprintf('/case-studies/%s/unpublish', $this->id($caseStudy)), ['version' => 2]);
        self::assertResponseIsSuccessful();
        $this->call(ActorRole::Owner, 'POST', \sprintf('/case-studies/%s/publish', $this->id($caseStudy)), ['version' => 3, 'publishedAt' => 'demain']);
        $this->assertViolations([['field' => 'publishedAt', 'message' => 'Date invalide.']]);
    }

    public function testBackToDraftAndUnpublishRules(): void
    {
        $caseStudy = $this->newCaseStudy();
        $id = $this->id($caseStudy);
        $this->ok(ActorRole::Agent, 'POST', \sprintf('/case-studies/%s/submit-for-review', $id), ['version' => 1]);

        $draft = $this->ok(ActorRole::Owner, 'POST', \sprintf('/case-studies/%s/back-to-draft', $id), ['version' => 2]);
        self::assertSame('draft', $draft['status']);

        $published = $this->ok(ActorRole::Owner, 'POST', \sprintf('/case-studies/%s/publish', $id), ['version' => 3]);
        $this->call(ActorRole::Agent, 'POST', \sprintf('/case-studies/%s/unpublish', $id), ['version' => $published['version']]);
        self::assertResponseStatusCodeSame(403);
    }

    public function testAgentEditOfPublishedCaseStudyIsRevision(): void
    {
        $caseStudy = $this->publishedCaseStudy();
        $id = $this->id($caseStudy);

        $result = $this->ok(ActorRole::Agent, 'PUT', '/case-studies/' . $id, ['version' => $caseStudy['version'], 'changes' => ['title' => 'Titre révisé', 'figures' => []]]);

        self::assertSame('revision_saved', $result['outcome']);
        $current = $this->ok(ActorRole::Owner, 'GET', '/case-studies/' . $id);
        self::assertSame($result['caseStudy'], $current);
        self::assertSame($caseStudy['content'], $current['content']);
        self::assertSame('agent', $this->at($current, 'pendingRevision', 'authorRole'));
        self::assertSame(['figures', 'title'], $this->at($current, 'pendingRevision', 'changedFields'));
        self::assertSame([], $this->at($current, 'pendingRevision', 'content', 'figures'));

        $approved = $this->ok(ActorRole::Owner, 'POST', \sprintf('/case-studies/%s/revision/approve', $id), ['version' => $current['version']]);
        self::assertSame('Titre révisé', $this->at($approved, 'content', 'title'));
        self::assertNull($approved['pendingRevision']);
    }

    public function testAgentCannotDecideRevision(): void
    {
        $caseStudy = $this->publishedCaseStudy();
        $id = $this->id($caseStudy);
        $saved = $this->ok(ActorRole::Agent, 'PUT', '/case-studies/' . $id, ['version' => $caseStudy['version'], 'changes' => ['summary' => 'Autre résumé.']]);
        $version = $this->at($saved, 'caseStudy', 'version');

        foreach (['approve', 'reject'] as $decision) {
            $this->call(ActorRole::Agent, 'POST', \sprintf('/case-studies/%s/revision/%s', $id, $decision), ['version' => $version]);
            self::assertResponseStatusCodeSame(403);
        }

        $rejected = $this->ok(ActorRole::Owner, 'POST', \sprintf('/case-studies/%s/revision/reject', $id), ['version' => $version]);
        self::assertNull($rejected['pendingRevision']);
        self::assertSame('Un résumé.', $this->at($rejected, 'content', 'summary'));
    }

    public function testOwnerCannotProposeARevisionOverAPendingOne(): void
    {
        $caseStudy = $this->publishedCaseStudy();
        $id = $this->id($caseStudy);
        $saved = $this->ok(ActorRole::Agent, 'PUT', '/case-studies/' . $id, ['version' => $caseStudy['version'], 'changes' => ['summary' => 'Résumé de l\'agent.']]);
        $version = $this->at($saved, 'caseStudy', 'version');

        $refused = $this->call(ActorRole::Owner, 'PUT', '/case-studies/' . $id, ['version' => $version, 'changes' => ['title' => 'Titre de Jean'], 'asRevision' => true]);

        self::assertResponseStatusCodeSame(409);
        self::assertSame(['error' => 'revision_pending', 'message' => 'Une révision est déjà en attente : approuvez-la ou refusez-la d\'abord.'], $refused);
        $current = $this->ok(ActorRole::Owner, 'GET', '/case-studies/' . $id);
        self::assertSame('Résumé de l\'agent.', $this->at($current, 'pendingRevision', 'content', 'summary'));
        self::assertSame('Plateforme ArchiLAN', $this->at($current, 'pendingRevision', 'content', 'title'));
        self::assertSame($version, $current['version']);
    }

    public function testCrlfResubmitOfAPublishedCaseStudyIsUnchanged(): void
    {
        $caseStudy = $this->publishedCaseStudy(['summary' => "Un résumé\nsur deux lignes."]);

        $result = $this->ok(ActorRole::Agent, 'PUT', '/case-studies/' . $this->id($caseStudy), ['version' => $caseStudy['version'], 'changes' => [
            'summary' => "Un résumé\r\nsur deux lignes.",
            'body' => "## Contexte\r\n\r\nDu texte.\r\n",
            'description' => "Une plateforme associative industrialisée.\r\n",
        ]]);

        self::assertSame('unchanged', $result['outcome']);
        self::assertNull($this->at($result, 'caseStudy', 'pendingRevision'));
        self::assertSame($caseStudy['version'], $this->at($result, 'caseStudy', 'version'));
    }

    public function testStaleVersionGets409(): void
    {
        $caseStudy = $this->newCaseStudy();
        $this->ok(ActorRole::Agent, 'PUT', '/case-studies/' . $this->id($caseStudy), ['version' => 1, 'changes' => ['title' => 'Un']]);

        $this->call(ActorRole::Agent, 'PUT', '/case-studies/' . $this->id($caseStudy), ['version' => 1, 'changes' => ['title' => 'Deux']]);

        self::assertResponseStatusCodeSame(409);
    }

    public function testReferencesAreChecked(): void
    {
        $this->newCaseStudy(['slug' => 'deja-pris']);
        $caseStudy = $this->newCaseStudy(['title' => 'Autre']);

        $this->call(ActorRole::Agent, 'PUT', '/case-studies/' . $this->id($caseStudy), ['version' => 1, 'changes' => [
            'slug' => 'deja-pris',
            'coverMediaId' => self::UNKNOWN_ID,
            'body' => '![Logo](https://example.com/logo.png)',
            'figures' => [['value' => 12, 'label' => 'Chiffre', 'asOf' => '2999-01-01']],
        ]]);

        $this->assertViolations([
            ['field' => 'slug', 'message' => 'Ce slug est déjà utilisé.'],
            ['field' => 'coverMediaId', 'message' => 'Image introuvable.'],
            ['field' => 'body', 'message' => 'Seules les images du site sont acceptées : envoyez l\'image dans l\'admin.'],
            ['field' => 'figures[0].asOf', 'message' => 'La date ne peut pas être dans le futur.'],
        ]);
    }

    public function testCreateRefusesForeignImageAndInvalidLink(): void
    {
        $this->call(ActorRole::Agent, 'POST', '/case-studies', $this->caseStudyInput([
            'body' => '![Logo](https://example.com/logo.png)',
            'links' => [['label' => 'Code', 'href' => 'javascript:alert(1)']],
        ]));

        $this->assertViolations([
            ['field' => 'body', 'message' => 'Seules les images du site sont acceptées : envoyez l\'image dans l\'admin.'],
            ['field' => 'links[0].href', 'message' => 'Lien invalide : utilisez un chemin du site (/…), une adresse https:// ou mailto:.'],
        ]);
    }

    public function testNullClearsOptionalFieldsAndLists(): void
    {
        $caseStudy = $this->newCaseStudy(['seoTitle' => 'Titre SEO']);

        $result = $this->ok(ActorRole::Agent, 'PUT', '/case-studies/' . $this->id($caseStudy), ['version' => 1, 'changes' => ['seoTitle' => null, 'client' => null, 'stack' => null, 'figures' => null, 'links' => null]]);

        $content = $this->at($result, 'caseStudy', 'content');
        self::assertIsArray($content);
        self::assertNull($content['seoTitle']);
        self::assertNull($content['client']);
        self::assertSame([], $content['stack']);
        self::assertSame([], $content['figures']);
        self::assertSame([], $content['links']);
    }

    /**
     * @return iterable<string, array{array<string, mixed>|string, string}>
     */
    public static function wronglyTypedChanges(): iterable
    {
        yield 'version absente' => [['changes' => new \stdClass()], 'version'];
        yield 'changes en liste' => ['{"version":1,"changes":[]}', 'changes'];
        yield 'asRevision en texte' => [['version' => 1, 'changes' => new \stdClass(), 'asRevision' => 'oui'], 'asRevision'];
        yield 'champ inconnu' => [['version' => 1, 'changes' => ['categoryId' => 'x']], 'categoryId'];
        yield 'titre nul' => [['version' => 1, 'changes' => ['title' => null]], 'title'];
        yield 'résumé en nombre' => [['version' => 1, 'changes' => ['summary' => 3]], 'summary'];
        yield 'stack en objet vide' => ['{"version":1,"changes":{"stack":{}}}', 'stack'];
        yield 'élément de stack en nombre' => [['version' => 1, 'changes' => ['stack' => ['PHP', 8]]], 'stack[1]'];
        yield 'figures en objet' => [['version' => 1, 'changes' => ['figures' => ['value' => 1]]], 'figures'];
        yield 'valeur de chiffre en texte' => [['version' => 1, 'changes' => ['figures' => [['value' => '86,8', 'label' => 'x', 'asOf' => '2025-01-01']]]], 'figures[0].value'];
        yield 'valeur approchée en texte' => [['version' => 1, 'changes' => ['figures' => [['value' => 1, 'approximate' => 'oui']]]], 'figures[0].approximate'];
        yield 'champ de chiffre inconnu' => [['version' => 1, 'changes' => ['figures' => [['value' => 1, 'source' => 'x']]]], 'figures[0].source'];
        yield 'lien en texte' => [['version' => 1, 'changes' => ['links' => ['https://archilan.fr']]], 'links[0]'];
        yield 'cible de lien en nombre' => [['version' => 1, 'changes' => ['links' => [['label' => 'Site', 'href' => 1]]]], 'links[0].href'];
    }

    /**
     * @param array<string, mixed>|string $body
     */
    #[DataProvider('wronglyTypedChanges')]
    public function testWronglyTypedValueGets422AtItsPath(array|string $body, string $field): void
    {
        $caseStudy = $this->newCaseStudy();

        $this->call(ActorRole::Agent, 'PUT', '/case-studies/' . $this->id($caseStudy), $body);

        $this->assertViolations([['field' => $field, 'message' => 'Valeur invalide.']]);
    }

    public function testCreateWithWronglyTypedValueGets422(): void
    {
        foreach (['{"title":"Étude","figures":{}}' => 'figures', '{"title":4}' => 'title', '[]' => null] as $body => $field) {
            $result = $this->call(ActorRole::Agent, 'POST', '/case-studies', $body);

            if (null === $field) {
                self::assertResponseStatusCodeSame(400);
                self::assertSame(['error' => 'invalid_request'], $result);

                continue;
            }
            $this->assertViolations([['field' => $field, 'message' => 'Valeur invalide.']]);
        }
    }

    public function testOwnerDeletesCaseStudy(): void
    {
        $caseStudy = $this->newCaseStudy();
        $id = $this->id($caseStudy);

        $this->call(ActorRole::Agent, 'DELETE', '/case-studies/' . $id, ['version' => 1]);
        self::assertResponseStatusCodeSame(403);

        $this->call(ActorRole::Owner, 'DELETE', '/case-studies/' . $id, ['version' => 1]);
        self::assertResponseStatusCodeSame(204);
        $this->call(ActorRole::Owner, 'GET', '/case-studies/' . $id);
        self::assertResponseStatusCodeSame(404);
    }

    public function testDeletePublishedCaseStudyGets422(): void
    {
        $caseStudy = $this->publishedCaseStudy();

        $this->call(ActorRole::Owner, 'DELETE', '/case-studies/' . $this->id($caseStudy), ['version' => $caseStudy['version']]);

        $this->assertViolations([['field' => 'status', 'message' => "Dépubliez l'étude de cas avant de la supprimer."]]);
    }

    public function testDeleteCaseStudyUsedByPageGets422(): void
    {
        $highlighted = $this->newCaseStudy(['title' => 'Mise en avant']);
        $cited = $this->newCaseStudy(['title' => 'Citée']);
        $proposed = $this->newCaseStudy(['title' => 'Proposée']);
        $this->pageUsing([
            ['id' => '00000000-0000-4000-8000-000000000001', 'type' => 'case_study_highlight', 'caseStudyId' => $this->id($highlighted)],
            ['id' => '00000000-0000-4000-8000-000000000002', 'type' => 'references', 'title' => 'Références', 'items' => [['title' => 'Mission', 'text' => 'Texte.', 'caseStudyId' => $this->id($cited)]]],
        ]);
        // Une révision en attente compte aussi : sa validation remettrait la référence en ligne.
        $this->ok(ActorRole::Agent, 'PUT', '/pages/accueil', ['version' => 1, 'changes' => ['blocks' => [
            ['id' => '00000000-0000-4000-8000-000000000003', 'type' => 'case_study_highlight', 'caseStudyId' => $this->id($proposed)],
        ]]]);
        $before = $this->auditCount();

        foreach ([$highlighted, $cited, $proposed] as $caseStudy) {
            $this->call(ActorRole::Owner, 'DELETE', '/case-studies/' . $this->id($caseStudy), ['version' => 1]);

            $this->assertViolations([['field' => 'id', 'message' => 'Cette étude de cas est utilisée sur une page.']]);
        }
        self::assertSame($before, $this->auditCount());
        $this->ok(ActorRole::Owner, 'GET', '/case-studies/' . $this->id($highlighted));
    }

    public function testEveryWriteIsAuditedWithActorRole(): void
    {
        $this->enableAgentPublishing();
        $this->newAuditEntries();

        $caseStudy = $this->newCaseStudy();
        $id = $this->id($caseStudy);
        $this->assertAudited('case_study.created', 'agent');

        $steps = [
            [ActorRole::Agent, 'PUT', '', ['changes' => ['body' => 'Corps']], 'case_study.edited'],
            [ActorRole::Agent, 'POST', '/submit-for-review', [], 'case_study.submitted_for_review'],
            [ActorRole::Owner, 'POST', '/back-to-draft', [], 'case_study.sent_back_to_draft'],
            [ActorRole::Agent, 'POST', '/publish', [], 'case_study.published'],
            [ActorRole::Agent, 'PUT', '', ['changes' => ['body' => 'Révision']], 'case_study.revision_saved'],
            [ActorRole::Owner, 'POST', '/revision/reject', [], 'case_study.revision_rejected'],
            [ActorRole::Agent, 'PUT', '', ['changes' => ['body' => 'Révision 2']], 'case_study.revision_saved'],
            [ActorRole::Owner, 'POST', '/revision/approve', [], 'case_study.revision_approved'],
            [ActorRole::Agent, 'PUT', '', ['changes' => ['body' => 'Révision 3']], 'case_study.revision_saved'],
            [ActorRole::Agent, 'PUT', '', ['changes' => ['body' => 'Révision 2']], 'case_study.revision_withdrawn'],
            [ActorRole::Owner, 'POST', '/unpublish', [], 'case_study.unpublished'],
        ];
        foreach ($steps as $version => [$role, $method, $suffix, $body, $action]) {
            $this->call($role, $method, \sprintf('/case-studies/%s%s', $id, $suffix), $body + ['version' => $version + 1]);
            self::assertResponseIsSuccessful((string) $this->client->getResponse()->getContent());
            $this->assertAudited($action, $role->value);
        }

        $this->call(ActorRole::Owner, 'DELETE', '/case-studies/' . $id, ['version' => 12]);
        self::assertResponseStatusCodeSame(204);
        $this->assertAudited('case_study.deleted', 'owner');
    }

    private function assertAudited(string $action, string $role): void
    {
        self::assertSame([['action' => $action, 'role' => $role]], $this->newAuditEntries());
    }
}
