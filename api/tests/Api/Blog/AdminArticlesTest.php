<?php

declare(strict_types=1);

namespace App\Tests\Api\Blog;

use App\Shared\Domain\ActorRole;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

final class AdminArticlesTest extends WebTestCase
{
    use AdminBlogApi;

    private const string FOREIGN_IMAGE = 'Seules les images du site sont acceptées : envoyez l\'image dans l\'admin.';

    public function testAgentCreatesDraftAndSubmitsForReview(): void
    {
        $categoryId = $this->category();
        $coverId = $this->mediaId();

        $article = $this->create($this->completeInput($categoryId, ['coverMediaId' => $coverId, 'coverAlt' => 'Un schéma']));

        self::assertSame('draft', $article['status']);
        self::assertFalse($article['scheduled']);
        self::assertSame(1, $article['version']);
        self::assertSame([
            'title' => 'Industrialiser le code assisté',
            'seoTitle' => 'Code assisté par agents',
            'slug' => 'industrialiser-le-code-assiste',
            'description' => 'Comment cadrer des agents IA.',
            'body' => "# Titre\n\nDu texte.",
            'categoryId' => $categoryId,
            'coverMediaId' => $coverId,
            'coverAlt' => 'Un schéma',
            'coverUrl' => \sprintf('/media/%s.png', substr(hash('sha256', $coverId), 0, 32)),
        ], $article['content']);
        self::assertNull($article['pendingRevision']);
        self::assertNull($article['publishedAt']);
        self::assertSame([], $article['formerSlugs']);
        self::assertIsString($article['createdAt']);
        self::assertMatchesRegularExpression('/^\d{4}-\d{2}-\d{2}T\d{2}:\d{2}:\d{2}\+0[12]:00$/', $article['createdAt']);
        self::assertSame($article['createdAt'], $article['updatedAt']);
        self::assertTrue($this->client->getResponse()->headers->hasCacheControlDirective('no-store'));

        $submitted = $this->ok(ActorRole::Agent, 'POST', \sprintf('/articles/%s/submit-for-review', $this->id($article)), ['version' => 1]);

        self::assertSame('in_review', $submitted['status']);
        self::assertSame(2, $submitted['version']);

        $back = $this->ok(ActorRole::Agent, 'POST', \sprintf('/articles/%s/back-to-draft', $this->id($article)), ['version' => 2]);
        self::assertSame('draft', $back['status']);
        self::assertSame(3, $back['version']);
    }

    public function testCreateWithoutSlugDerivesItAndSuffixesWhenTaken(): void
    {
        $categoryId = $this->category();

        $first = $this->create(['title' => 'Mon Été à Paris', 'categoryId' => $categoryId]);
        $second = $this->create(['title' => 'Mon été à Paris']);
        $third = $this->create(['title' => 'Mon été à Paris !']);

        self::assertSame('mon-ete-a-paris', $this->at($first, 'content', 'slug'));
        self::assertSame('mon-ete-a-paris-2', $this->at($second, 'content', 'slug'));
        self::assertSame('mon-ete-a-paris-3', $this->at($third, 'content', 'slug'));
    }

    public function testDerivedSlugSuffixKeepsTheHundredCharacterLimit(): void
    {
        $title = str_repeat('a', 100);
        $this->create(['title' => $title]);

        $second = $this->create(['title' => $title]);

        self::assertSame(str_repeat('a', 98) . '-2', $this->at($second, 'content', 'slug'));
    }

    public function testCreateRefusesInvalidContentWithEveryViolation(): void
    {
        $this->call(ActorRole::Agent, 'POST', '/articles', [
            'title' => str_repeat('t', 121),
            'slug' => 'ok-slug',
            'description' => str_repeat('d', 161),
            'categoryId' => '0190aaaa-0000-7000-8000-000000000000',
            'coverMediaId' => '0190aaaa-0000-7000-8000-000000000001',
        ]);

        $this->assertViolations([
            ['field' => 'title', 'message' => '120 caractères maximum.'],
            ['field' => 'description', 'message' => '160 caractères maximum.'],
            ['field' => 'categoryId', 'message' => 'Choisissez une catégorie.'],
            ['field' => 'coverMediaId', 'message' => 'Image introuvable.'],
        ]);
        self::assertSame(0, $this->auditCount());
    }

    public function testCreateWithoutTitleGets422(): void
    {
        $this->call(ActorRole::Agent, 'POST', '/articles', ['body' => 'Texte']);

        $this->assertViolations([['field' => 'title', 'message' => 'Le titre est obligatoire.']]);
    }

    public function testInvalidSlugDoesNotHideOtherViolationsOnCreate(): void
    {
        $this->call(ActorRole::Agent, 'POST', '/articles', ['title' => str_repeat('t', 121), 'slug' => 'Pas Bon', 'description' => str_repeat('d', 161)]);

        $this->assertViolations([
            ['field' => 'slug', 'message' => 'Le slug ne peut contenir que des minuscules, des chiffres et des tirets.'],
            ['field' => 'title', 'message' => '120 caractères maximum.'],
            ['field' => 'description', 'message' => '160 caractères maximum.'],
        ]);
    }

    public function testInvalidSlugDoesNotHideOtherViolationsOnEdit(): void
    {
        $article = $this->create(['title' => 'Brouillon']);

        $this->call(ActorRole::Agent, 'PUT', '/articles/' . $this->id($article), ['version' => 1, 'changes' => [
            'title' => str_repeat('t', 121), 'slug' => 'Pas Bon', 'description' => str_repeat('d', 161),
        ]]);

        $this->assertViolations([
            ['field' => 'slug', 'message' => 'Le slug ne peut contenir que des minuscules, des chiffres et des tirets.'],
            ['field' => 'title', 'message' => '120 caractères maximum.'],
            ['field' => 'description', 'message' => '160 caractères maximum.'],
        ]);
    }

    public function testEmptyTitleDoesNotHideOtherViolations(): void
    {
        $this->call(ActorRole::Agent, 'POST', '/articles', ['title' => '  ', 'description' => str_repeat('d', 161)]);

        $this->assertViolations([
            ['field' => 'title', 'message' => 'Le titre est obligatoire.'],
            ['field' => 'description', 'message' => '160 caractères maximum.'],
        ]);
    }

    public function testTitleWithoutSluggableCharacterAsksForASlug(): void
    {
        $this->call(ActorRole::Agent, 'POST', '/articles', ['title' => '!!!', 'description' => str_repeat('d', 161)]);

        $this->assertViolations([
            ['field' => 'slug', 'message' => 'Le slug ne peut contenir que des minuscules, des chiffres et des tirets.'],
            ['field' => 'description', 'message' => '160 caractères maximum.'],
        ]);
    }

    public function testCreateWithInvalidSlugGets422(): void
    {
        $this->call(ActorRole::Agent, 'POST', '/articles', ['title' => 'Titre', 'slug' => 'Pas Bon']);

        $this->assertViolations([['field' => 'slug', 'message' => 'Le slug ne peut contenir que des minuscules, des chiffres et des tirets.']]);
    }

    /**
     * @param array<string, mixed> $body
     */
    #[DataProvider('wronglyTypedCreateBodies')]
    public function testCreateWithWronglyTypedFieldGets422(array $body, string $field): void
    {
        $this->call(ActorRole::Agent, 'POST', '/articles', $body);

        $this->assertViolations([['field' => $field, 'message' => 'Valeur invalide.']]);
    }

    /**
     * @return iterable<string, array{array<string, mixed>, string}>
     */
    public static function wronglyTypedCreateBodies(): iterable
    {
        yield 'title int' => [['title' => 12], 'title'];
        yield 'body null' => [['title' => 'T', 'body' => null], 'body'];
        yield 'slug null' => [['title' => 'T', 'slug' => null], 'slug'];
        yield 'category int' => [['title' => 'T', 'categoryId' => 3], 'categoryId'];
        yield 'unknown key' => [['title' => 'T', 'author' => 'x'], 'author'];
    }

    public function testMalformedJsonGets400(): void
    {
        $this->call(ActorRole::Agent, 'POST', '/articles', '{nope');

        self::assertResponseStatusCodeSame(400);
        self::assertSame('{"error":"invalid_request"}', $this->client->getResponse()->getContent());
    }

    public function testDuplicateSlugGets422(): void
    {
        $this->create(['title' => 'Premier', 'slug' => 'mon-slug']);

        $this->call(ActorRole::Agent, 'POST', '/articles', ['title' => 'Second', 'slug' => 'mon-slug']);

        $this->assertViolations([['field' => 'slug', 'message' => 'Ce slug est déjà utilisé.']]);
    }

    public function testEditDraftAppliesDirectly(): void
    {
        $article = $this->create(['title' => 'Brouillon']);

        $result = $this->ok(ActorRole::Agent, 'PUT', '/articles/' . $this->id($article), ['version' => 1, 'changes' => ['title' => 'Nouveau titre', 'body' => 'Texte']]);

        self::assertSame('applied', $result['outcome']);
        self::assertSame('Nouveau titre', $this->at($result, 'article', 'content', 'title'));
        self::assertSame('brouillon', $this->at($result, 'article', 'content', 'slug'));
        self::assertSame(2, $this->at($result, 'article', 'version'));
    }

    public function testEditWithoutChangeReturnsUnchangedWithoutSaving(): void
    {
        $article = $this->create(['title' => 'Brouillon']);
        $before = $this->auditCount();

        $result = $this->ok(ActorRole::Agent, 'PUT', '/articles/' . $this->id($article), ['version' => 1, 'changes' => ['title' => 'Brouillon']]);

        self::assertSame('unchanged', $result['outcome']);
        self::assertSame(1, $this->at($result, 'article', 'version'));
        self::assertSame($before, $this->auditCount());
    }

    public function testEditToUnknownCategoryOrMediaGets422(): void
    {
        $article = $this->create(['title' => 'Brouillon']);

        $this->call(ActorRole::Agent, 'PUT', '/articles/' . $this->id($article), ['version' => 1, 'changes' => [
            'categoryId' => 'pas-un-uuid',
            'coverMediaId' => '0190aaaa-0000-7000-8000-000000000001',
        ]]);

        $this->assertViolations([
            ['field' => 'categoryId', 'message' => 'Choisissez une catégorie.'],
            ['field' => 'coverMediaId', 'message' => 'Image introuvable.'],
        ]);
    }

    public function testArticleBodyWithForeignImageGets422(): void
    {
        $unknown = \sprintf('/media/%s.png', str_repeat('0', 32));

        $this->call(ActorRole::Agent, 'POST', '/articles', [
            'title' => 'Images',
            'body' => \sprintf("![x](https://example.com/a.png)\n\n![y](%s)\n\n`![z](https://example.com/code.png)`", $unknown),
        ]);

        $this->assertViolations([
            ['field' => 'body', 'message' => self::FOREIGN_IMAGE],
            ['field' => 'body', 'message' => self::FOREIGN_IMAGE],
        ]);
        self::assertSame(0, $this->auditCount());
    }

    public function testOversizedBodyGetsOnlyTheLengthViolation(): void
    {
        $this->call(ActorRole::Agent, 'POST', '/articles', [
            'title' => 'Trop long',
            'body' => str_pad('![x](https://example.com/a.png)', 100_001, '!['),
        ]);

        $this->assertViolations([['field' => 'body', 'message' => "100\u{00A0}000 caractères maximum."]]);
    }

    public function testOversizedBodyOnEditGetsOnlyTheLengthViolation(): void
    {
        $article = $this->create(['title' => 'Brouillon']);

        $this->call(ActorRole::Agent, 'PUT', '/articles/' . $this->id($article), ['version' => 1, 'changes' => [
            'body' => str_pad('![x](https://example.com/a.png)', 100_001, '!['),
        ]]);

        $this->assertViolations([['field' => 'body', 'message' => "100\u{00A0}000 caractères maximum."]]);
    }

    public function testEditBodyWithForeignImageGets422(): void
    {
        $article = $this->create(['title' => 'Brouillon']);

        $this->call(ActorRole::Agent, 'PUT', '/articles/' . $this->id($article), ['version' => 1, 'changes' => [
            'body' => "[![x][logo]](https://example.com)\n\n[logo]: https://example.com/a.png",
        ]]);

        $this->assertViolations([['field' => 'body', 'message' => self::FOREIGN_IMAGE]]);
    }

    public function testArticleBodyWithOwnMediaIsAccepted(): void
    {
        $file = \sprintf('/media/%s.png', substr(hash('sha256', $this->mediaId()), 0, 32));
        $body = \sprintf("![Schéma](%s \"Titre\")\n\n![Encore][s]\n\n[s]: <%s>", $file, $file);

        $article = $this->create(['title' => 'Images', 'body' => $body]);

        self::assertSame($body, $this->at($article, 'content', 'body'));
        $edited = $this->ok(ActorRole::Agent, 'PUT', '/articles/' . $this->id($article), ['version' => 1, 'changes' => ['body' => $body . "\n\nSuite."]]);
        self::assertSame('applied', $edited['outcome']);
    }

    public function testEditToSlugOfAnotherArticleGets422(): void
    {
        $this->create(['title' => 'Autre', 'slug' => 'pris']);
        $article = $this->create(['title' => 'Brouillon']);

        $this->call(ActorRole::Agent, 'PUT', '/articles/' . $this->id($article), ['version' => 1, 'changes' => ['slug' => 'pris']]);

        $this->assertViolations([['field' => 'slug', 'message' => 'Ce slug est déjà utilisé.']]);
    }

    /**
     * @param array<string, mixed>|string $body
     */
    #[DataProvider('invalidVersions')]
    public function testWriteWithoutValidVersionGets422(array|string $body): void
    {
        $article = $this->create(['title' => 'Brouillon']);

        $this->call(ActorRole::Owner, 'POST', \sprintf('/articles/%s/submit-for-review', $this->id($article)), $body);

        $this->assertViolations([['field' => 'version', 'message' => 'Valeur invalide.']]);
    }

    /**
     * @return iterable<string, array{array<string, mixed>|string}>
     */
    public static function invalidVersions(): iterable
    {
        yield 'missing' => [[]];
        yield 'string' => [['version' => '1']];
        yield 'float' => [['version' => 1.5]];
        yield 'null' => [['version' => null]];
    }

    public function testStaleVersionGets409Conflict(): void
    {
        $article = $this->create(['title' => 'Brouillon']);
        $this->ok(ActorRole::Agent, 'PUT', '/articles/' . $this->id($article), ['version' => 1, 'changes' => ['title' => 'Version 2']]);
        $before = $this->auditCount();

        $result = $this->call(ActorRole::Owner, 'PUT', '/articles/' . $this->id($article), ['version' => 1, 'changes' => ['title' => 'Écrasé ?']]);

        self::assertResponseStatusCodeSame(409);
        self::assertSame(['error' => 'conflict'], $result);
        self::assertSame($before, $this->auditCount());
        $current = $this->ok(ActorRole::Owner, 'GET', '/articles/' . $this->id($article));
        self::assertSame('Version 2', $this->at($current, 'content', 'title'));
    }

    public function testStaleVersionOnPublishGets409AndChangesNothing(): void
    {
        $article = $this->create($this->completeInput($this->category()));
        $this->ok(ActorRole::Agent, 'PUT', '/articles/' . $this->id($article), ['version' => 1, 'changes' => ['body' => 'Modifié par l\'agent']]);
        $before = $this->auditCount();

        $this->call(ActorRole::Owner, 'POST', \sprintf('/articles/%s/publish', $this->id($article)), ['version' => 1]);

        self::assertResponseStatusCodeSame(409);
        self::assertSame($before, $this->auditCount());
        $current = $this->ok(ActorRole::Owner, 'GET', '/articles/' . $this->id($article));
        self::assertSame('draft', $current['status']);
        self::assertSame(2, $current['version']);
    }

    public function testStaleVersionOnDeleteGets409AndKeepsTheArticle(): void
    {
        $article = $this->create(['title' => 'Brouillon']);
        $this->ok(ActorRole::Agent, 'PUT', '/articles/' . $this->id($article), ['version' => 1, 'changes' => ['body' => 'Texte']]);
        $before = $this->auditCount();

        $this->call(ActorRole::Owner, 'DELETE', '/articles/' . $this->id($article), ['version' => 1]);

        self::assertResponseStatusCodeSame(409);
        self::assertSame($before, $this->auditCount());
        $current = $this->ok(ActorRole::Owner, 'GET', '/articles/' . $this->id($article));
        self::assertSame('Texte', $this->at($current, 'content', 'body'));
    }

    public function testAgentRepublishingAnUnpublishedArticleGets403EvenWithTheSetting(): void
    {
        $this->enableAgentPublishing();
        $article = $this->publishedArticle();
        $unpublished = $this->ok(ActorRole::Owner, 'POST', \sprintf('/articles/%s/unpublish', $this->id($article)), ['version' => $article['version']]);
        $before = $this->auditCount();

        $refused = $this->call(ActorRole::Agent, 'POST', \sprintf('/articles/%s/publish', $this->id($article)), ['version' => $unpublished['version']]);

        self::assertResponseStatusCodeSame(403);
        self::assertSame(['error' => 'forbidden'], $refused);
        self::assertSame($before, $this->auditCount());
        self::assertSame('unpublished', $this->at($this->ok(ActorRole::Owner, 'GET', '/articles/' . $this->id($article)), 'status'));
    }

    public function testOwnerDeletesArticleThenItIsGone(): void
    {
        $article = $this->create(['title' => 'Brouillon']);
        $this->newAuditEntries();

        $result = $this->call(ActorRole::Owner, 'DELETE', '/articles/' . $this->id($article), ['version' => 1]);

        self::assertResponseStatusCodeSame(204);
        self::assertNull($result);
        $missing = $this->call(ActorRole::Owner, 'GET', '/articles/' . $this->id($article));
        self::assertResponseStatusCodeSame(404);
        self::assertSame(['error' => 'not_found'], $missing);
        self::assertSame([['action' => 'article.deleted', 'role' => 'owner']], $this->newAuditEntries());
    }

    public function testAgentDeleteGets403(): void
    {
        $article = $this->create(['title' => 'Brouillon']);
        $before = $this->auditCount();

        $result = $this->call(ActorRole::Agent, 'DELETE', '/articles/' . $this->id($article), ['version' => 1]);

        self::assertResponseStatusCodeSame(403);
        self::assertSame(['error' => 'forbidden'], $result);
        self::assertSame($before, $this->auditCount());
        $this->ok(ActorRole::Owner, 'GET', '/articles/' . $this->id($article));
    }

    public function testUnknownArticleGets404(): void
    {
        foreach (['0190aaaa-0000-7000-8000-000000000000', 'pas-un-uuid'] as $id) {
            $result = $this->call(ActorRole::Owner, 'POST', \sprintf('/articles/%s/publish', $id), ['version' => 1]);

            self::assertResponseStatusCodeSame(404);
            self::assertSame(['error' => 'not_found'], $result);
        }
    }

    public function testAgentPublishGets403UntilOwnerEnablesSetting(): void
    {
        $article = $this->create($this->completeInput($this->category()));
        $path = \sprintf('/articles/%s/publish', $this->id($article));

        $refused = $this->call(ActorRole::Agent, 'POST', $path, ['version' => 1]);
        self::assertResponseStatusCodeSame(403);
        self::assertSame(['error' => 'forbidden'], $refused);

        $this->enableAgentPublishing();
        $published = $this->ok(ActorRole::Agent, 'POST', $path, ['version' => 1]);

        self::assertSame('published', $published['status']);
        self::assertFalse($published['scheduled']);
        self::assertIsString($published['publishedAt']);
    }

    public function testPublishIncompleteGets422WithFieldViolations(): void
    {
        $article = $this->create(['title' => 'Incomplet', 'coverMediaId' => $this->mediaId()]);

        $this->call(ActorRole::Owner, 'POST', \sprintf('/articles/%s/publish', $this->id($article)), ['version' => 1]);

        $this->assertViolations([
            ['field' => 'description', 'message' => 'La description est obligatoire pour publier.'],
            ['field' => 'body', 'message' => 'Le contenu est obligatoire pour publier.'],
            ['field' => 'categoryId', 'message' => 'Choisissez une catégorie.'],
            ['field' => 'coverAlt', 'message' => "Décrivez l'image de couverture."],
        ]);
    }

    public function testPublishWithFutureDateIsScheduledAndRenderedInParisTime(): void
    {
        $article = $this->create($this->completeInput($this->category()));

        $published = $this->ok(ActorRole::Owner, 'POST', \sprintf('/articles/%s/publish', $this->id($article)), ['version' => 1, 'publishedAt' => '2999-07-01T06:30Z']);

        self::assertSame('published', $published['status']);
        self::assertTrue($published['scheduled']);
        self::assertSame('2999-07-01T08:30:00+02:00', $published['publishedAt']);

        $list = $this->ok(ActorRole::Owner, 'GET', '/articles?status=published');
        self::assertCount(1, $list);
        self::assertTrue($this->at($list, 0, 'scheduled'));
    }

    #[DataProvider('invalidDates')]
    public function testPublishWithInvalidDateGets422(mixed $date): void
    {
        $article = $this->create($this->completeInput($this->category()));

        $this->call(ActorRole::Owner, 'POST', \sprintf('/articles/%s/publish', $this->id($article)), ['version' => 1, 'publishedAt' => $date]);

        $this->assertViolations([['field' => 'publishedAt', 'message' => 'Date invalide.']]);
    }

    /**
     * @return iterable<string, array{mixed}>
     */
    public static function invalidDates(): iterable
    {
        yield 'no offset' => ['2027-01-05T10:00:00'];
        yield 'date only' => ['2027-01-05'];
        yield 'impossible day' => ['2027-02-30T10:00:00+01:00'];
        yield 'free text' => ['demain'];
        yield 'number' => [1_700_000_000];
    }

    public function testOnlyOwnerUnpublishes(): void
    {
        $article = $this->publishedArticle();
        $path = \sprintf('/articles/%s/unpublish', $this->id($article));

        $this->call(ActorRole::Agent, 'POST', $path, ['version' => $article['version']]);
        self::assertResponseStatusCodeSame(403);

        $unpublished = $this->ok(ActorRole::Owner, 'POST', $path, ['version' => $article['version']]);
        self::assertSame('unpublished', $unpublished['status']);
    }

    public function testListFiltersByStatus(): void
    {
        $draft = $this->create(['title' => 'Brouillon']);
        $published = $this->publishedArticle();

        $all = $this->ok(ActorRole::Agent, 'GET', '/articles');
        $drafts = $this->ok(ActorRole::Agent, 'GET', '/articles?status=draft');

        // Ordre (id UUIDv7 décroissant) couvert par ArticleRepositoryTest : l'horloge de test est figée.
        self::assertEqualsCanonicalizing([$this->id($published), $this->id($draft)], array_column($all, 'id'));
        self::assertSame([$this->id($draft)], array_column($drafts, 'id'));
        self::assertSame([
            'id' => $this->id($draft),
            'status' => 'draft',
            'scheduled' => false,
            'title' => 'Brouillon',
            'slug' => 'brouillon',
            'publishedAt' => null,
            'updatedAt' => $draft['updatedAt'],
            'hasPendingRevision' => false,
        ], $drafts[0]);
    }

    public function testUnknownStatusFilterGets422(): void
    {
        $this->call(ActorRole::Agent, 'GET', '/articles?status=archived');

        $this->assertViolations([['field' => 'status', 'message' => 'Valeur invalide.']]);
    }

    public function testRequestsWithoutTokenGet401(): void
    {
        $this->client->request('GET', '/api/admin/articles');

        self::assertResponseStatusCodeSame(401);
    }

    public function testEveryWriteIsAuditedWithActorRole(): void
    {
        $this->enableAgentPublishing();
        $categoryId = $this->category();
        self::assertSame([['action' => 'settings.changed', 'role' => 'owner'], ['action' => 'category.created', 'role' => 'owner']], $this->newAuditEntries());

        $article = $this->create($this->completeInput($categoryId));
        $id = $this->id($article);
        $this->assertAudited('article.created', 'agent');

        $steps = [
            [ActorRole::Agent, 'PUT', '', ['changes' => ['body' => 'Corps']], 'article.edited'],
            [ActorRole::Agent, 'POST', '/submit-for-review', [], 'article.submitted_for_review'],
            [ActorRole::Owner, 'POST', '/back-to-draft', [], 'article.sent_back_to_draft'],
            [ActorRole::Agent, 'POST', '/publish', [], 'article.published'],
            [ActorRole::Agent, 'PUT', '', ['changes' => ['body' => 'Révision']], 'article.revision_saved'],
            [ActorRole::Owner, 'POST', '/revision/reject', [], 'article.revision_rejected'],
            [ActorRole::Agent, 'PUT', '', ['changes' => ['body' => 'Révision 2']], 'article.revision_saved'],
            [ActorRole::Owner, 'POST', '/revision/approve', [], 'article.revision_approved'],
            [ActorRole::Agent, 'PUT', '', ['changes' => ['body' => 'Révision 3']], 'article.revision_saved'],
            [ActorRole::Agent, 'PUT', '', ['changes' => ['body' => 'Révision 2']], 'article.revision_withdrawn'],
            [ActorRole::Owner, 'POST', '/unpublish', [], 'article.unpublished'],
        ];
        foreach ($steps as $version => [$role, $method, $suffix, $body, $action]) {
            $this->call($role, $method, \sprintf('/articles/%s%s', $id, $suffix), $body + ['version' => $version + 1]);
            self::assertResponseIsSuccessful((string) $this->client->getResponse()->getContent());
            $this->assertAudited($action, $role->value);
        }

        $this->call(ActorRole::Owner, 'DELETE', '/articles/' . $id, ['version' => 12]);
        self::assertResponseStatusCodeSame(204);
        $this->assertAudited('article.deleted', 'owner');
    }

    private function assertAudited(string $action, string $role): void
    {
        self::assertSame([['action' => $action, 'role' => $role]], $this->newAuditEntries());
    }
}
