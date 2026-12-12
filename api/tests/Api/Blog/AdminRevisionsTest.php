<?php

declare(strict_types=1);

namespace App\Tests\Api\Blog;

use App\Shared\Domain\ActorRole;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

final class AdminRevisionsTest extends WebTestCase
{
    use AdminBlogApi;

    public function testAgentEditOfPublishedArticleReturnsRevisionSavedAndLiveContentUnchanged(): void
    {
        $article = $this->publishedArticle();
        $id = $this->id($article);

        $result = $this->ok(ActorRole::Agent, 'PUT', '/articles/' . $id, ['version' => $article['version'], 'changes' => ['title' => 'Titre révisé', 'body' => 'Corps révisé']]);

        self::assertSame('revision_saved', $result['outcome']);
        $current = $this->ok(ActorRole::Owner, 'GET', '/articles/' . $id);
        self::assertSame($result['article'], $current);
        self::assertSame($article['content'], $current['content']);
        self::assertSame('published', $current['status']);
        self::assertIsArray($current['pendingRevision']);
        self::assertSame('agent', $this->at($current, 'pendingRevision', 'authorRole'));
        self::assertSame(['body', 'title'], $this->at($current, 'pendingRevision', 'changedFields'));
        self::assertSame('Titre révisé', $this->at($current, 'pendingRevision', 'content', 'title'));
        self::assertSame('Corps révisé', $this->at($current, 'pendingRevision', 'content', 'body'));
        self::assertIsString($this->at($current, 'pendingRevision', 'createdAt'));

        $summary = $this->ok(ActorRole::Owner, 'GET', '/articles');
        self::assertTrue($this->at($summary, 0, 'hasPendingRevision'));
        self::assertSame($this->at($article, 'content', 'title'), $this->at($summary, 0, 'title'));
    }

    public function testOwnerCanProposeARevisionOrEditLiveContent(): void
    {
        $article = $this->publishedArticle();
        $id = $this->id($article);

        $revision = $this->ok(ActorRole::Owner, 'PUT', '/articles/' . $id, ['version' => $article['version'], 'changes' => ['body' => 'Proposé'], 'asRevision' => true]);
        self::assertSame('revision_saved', $revision['outcome']);
        self::assertSame('owner', $this->at($revision, 'article', 'pendingRevision', 'authorRole'));

        $applied = $this->ok(ActorRole::Owner, 'PUT', '/articles/' . $id, ['version' => $this->at($revision, 'article', 'version'), 'changes' => ['title' => 'Titre en ligne']]);
        self::assertSame('applied', $applied['outcome']);
        self::assertSame('Titre en ligne', $this->at($applied, 'article', 'content', 'title'));
    }

    public function testOwnerCannotProposeARevisionOverAPendingOne(): void
    {
        $article = $this->publishedArticle();
        $id = $this->id($article);
        $saved = $this->ok(ActorRole::Agent, 'PUT', '/articles/' . $id, ['version' => $article['version'], 'changes' => ['body' => 'Corps de l\'agent']]);
        $version = $this->at($saved, 'article', 'version');

        $refused = $this->call(ActorRole::Owner, 'PUT', '/articles/' . $id, ['version' => $version, 'changes' => ['title' => 'Titre de Jean'], 'asRevision' => true]);

        self::assertResponseStatusCodeSame(409);
        self::assertSame(['error' => 'revision_pending', 'message' => 'Une révision est déjà en attente : approuvez-la ou refusez-la d\'abord.'], $refused);
        $current = $this->ok(ActorRole::Owner, 'GET', '/articles/' . $id);
        self::assertSame('Corps de l\'agent', $this->at($current, 'pendingRevision', 'content', 'body'));
        self::assertSame($version, $current['version']);
    }

    public function testCrlfResubmitOfAPublishedArticleIsUnchanged(): void
    {
        $article = $this->publishedArticle();

        $result = $this->ok(ActorRole::Agent, 'PUT', '/articles/' . $this->id($article), ['version' => $article['version'], 'changes' => ['body' => "# Titre\r\n\r\nDu texte.\r\n"]]);

        self::assertSame('unchanged', $result['outcome']);
        self::assertNull($this->at($result, 'article', 'pendingRevision'));
        self::assertSame($article['version'], $this->at($result, 'article', 'version'));
    }

    public function testInvalidAsRevisionGets422(): void
    {
        $article = $this->publishedArticle();

        $this->call(ActorRole::Owner, 'PUT', '/articles/' . $this->id($article), ['version' => $article['version'], 'changes' => [], 'asRevision' => 'oui']);

        $this->assertViolations([['field' => 'asRevision', 'message' => 'Valeur invalide.']]);
    }

    public function testOwnerApprovesRevision(): void
    {
        $article = $this->publishedArticle();
        $id = $this->id($article);
        $saved = $this->ok(ActorRole::Agent, 'PUT', '/articles/' . $id, ['version' => $article['version'], 'changes' => ['title' => 'Titre révisé', 'slug' => 'titre-revise']]);

        $approved = $this->ok(ActorRole::Owner, 'POST', \sprintf('/articles/%s/revision/approve', $id), ['version' => $this->at($saved, 'article', 'version')]);

        self::assertSame('Titre révisé', $this->at($approved, 'content', 'title'));
        self::assertSame('titre-revise', $this->at($approved, 'content', 'slug'));
        self::assertNull($approved['pendingRevision']);
        self::assertSame(['industrialiser-le-code-assiste'], $approved['formerSlugs']);
    }

    public function testOwnerRejectsRevision(): void
    {
        $article = $this->publishedArticle();
        $id = $this->id($article);
        $saved = $this->ok(ActorRole::Agent, 'PUT', '/articles/' . $id, ['version' => $article['version'], 'changes' => ['title' => 'Titre révisé']]);

        $rejected = $this->ok(ActorRole::Owner, 'POST', \sprintf('/articles/%s/revision/reject', $id), ['version' => $this->at($saved, 'article', 'version')]);

        self::assertSame($article['content'], $rejected['content']);
        self::assertNull($rejected['pendingRevision']);
    }

    public function testAgentApproveGets403(): void
    {
        $article = $this->publishedArticle();
        $id = $this->id($article);
        $saved = $this->ok(ActorRole::Agent, 'PUT', '/articles/' . $id, ['version' => $article['version'], 'changes' => ['title' => 'Titre révisé']]);
        $version = $this->at($saved, 'article', 'version');

        foreach (['approve', 'reject'] as $decision) {
            $result = $this->call(ActorRole::Agent, 'POST', \sprintf('/articles/%s/revision/%s', $id, $decision), ['version' => $version]);

            self::assertResponseStatusCodeSame(403);
            self::assertSame(['error' => 'forbidden'], $result);
        }
        $current = $this->ok(ActorRole::Owner, 'GET', '/articles/' . $id);
        self::assertIsArray($current['pendingRevision']);
    }

    public function testApprovingAStaleRevisionGets409(): void
    {
        $article = $this->publishedArticle();
        $id = $this->id($article);
        $first = $this->ok(ActorRole::Agent, 'PUT', '/articles/' . $id, ['version' => $article['version'], 'changes' => ['title' => 'Vu par Jean']]);
        $this->ok(ActorRole::Agent, 'PUT', '/articles/' . $id, ['version' => $this->at($first, 'article', 'version'), 'changes' => ['title' => 'Changé ensuite']]);
        $before = $this->auditCount();

        $this->call(ActorRole::Owner, 'POST', \sprintf('/articles/%s/revision/approve', $id), ['version' => $this->at($first, 'article', 'version')]);

        self::assertResponseStatusCodeSame(409);
        self::assertSame($before, $this->auditCount());
        $current = $this->ok(ActorRole::Owner, 'GET', '/articles/' . $id);
        self::assertSame($article['content'], $current['content']);
        // La révision en attente reste R2, celle que Jean n'a pas encore vue.
        self::assertSame('Changé ensuite', $this->at($current, 'pendingRevision', 'content', 'title'));
    }

    public function testSlugOfAnotherArticlesPendingRevisionGets422(): void
    {
        $other = $this->publishedArticle(['title' => 'Autre', 'slug' => 'autre']);
        $this->ok(ActorRole::Agent, 'PUT', '/articles/' . $this->id($other), ['version' => $other['version'], 'changes' => ['slug' => 'slug-propose']]);
        $article = $this->create(['title' => 'Brouillon']);

        $this->call(ActorRole::Agent, 'PUT', '/articles/' . $this->id($article), ['version' => 1, 'changes' => ['slug' => 'slug-propose']]);

        $this->assertViolations([['field' => 'slug', 'message' => 'Ce slug est déjà utilisé.']]);
    }

    public function testApprovingWithoutPendingRevisionGets422(): void
    {
        $article = $this->publishedArticle();

        $this->call(ActorRole::Owner, 'POST', \sprintf('/articles/%s/revision/approve', $this->id($article)), ['version' => $article['version']]);

        $this->assertViolations([['field' => 'revision', 'message' => 'Aucune révision en attente.']]);
    }

    public function testRevisionSlugTakenByAnotherArticleGets422(): void
    {
        $this->create(['title' => 'Autre', 'slug' => 'deja-pris']);
        $article = $this->publishedArticle();

        $this->call(ActorRole::Agent, 'PUT', '/articles/' . $this->id($article), ['version' => $article['version'], 'changes' => ['slug' => 'deja-pris']]);

        $this->assertViolations([['field' => 'slug', 'message' => 'Ce slug est déjà utilisé.']]);
    }

    public function testRevisionBackToLiveContentWithdrawsIt(): void
    {
        $article = $this->publishedArticle();
        $id = $this->id($article);
        $saved = $this->ok(ActorRole::Agent, 'PUT', '/articles/' . $id, ['version' => $article['version'], 'changes' => ['title' => 'Titre révisé']]);

        $result = $this->ok(ActorRole::Agent, 'PUT', '/articles/' . $id, ['version' => $this->at($saved, 'article', 'version'), 'changes' => ['title' => $this->at($article, 'content', 'title')]]);

        self::assertSame('unchanged', $result['outcome']);
        self::assertNull($this->at($result, 'article', 'pendingRevision'));
        $savedVersion = $this->at($saved, 'article', 'version');
        self::assertIsInt($savedVersion);
        // Retirer la révision est un changement : la version monte.
        self::assertSame($savedVersion + 1, $this->at($result, 'article', 'version'));
    }
}
