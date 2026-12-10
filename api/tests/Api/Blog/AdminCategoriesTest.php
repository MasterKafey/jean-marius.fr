<?php

declare(strict_types=1);

namespace App\Tests\Api\Blog;

use App\Shared\Domain\ActorRole;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

final class AdminCategoriesTest extends WebTestCase
{
    use AdminBlogApi;

    public function testCreateListAndRenameCategories(): void
    {
        $created = $this->ok(ActorRole::Agent, 'POST', '/categories', ['name' => 'Écriture technique'], 201);
        self::assertIsString($created['id']);
        self::assertSame(['id' => $created['id'], 'name' => 'Écriture technique', 'slug' => 'ecriture-technique', 'articleCount' => 0], $created);
        self::assertTrue($this->client->getResponse()->headers->hasCacheControlDirective('no-store'));

        $renamed = $this->ok(ActorRole::Owner, 'PUT', '/categories/' . $created['id'], ['name' => 'Rédaction']);
        self::assertSame('Rédaction', $renamed['name']);
        self::assertSame('ecriture-technique', $renamed['slug']);

        $archi = $this->category('Architecture');
        $this->create(['title' => 'Brouillon', 'categoryId' => $archi]);
        $this->publishedArticle(['categoryId' => $archi, 'title' => 'En ligne']);

        $list = $this->ok(ActorRole::Agent, 'GET', '/categories');
        self::assertSame([
            ['id' => $archi, 'name' => 'Architecture', 'slug' => 'architecture', 'articleCount' => 2],
            ['id' => $created['id'], 'name' => 'Rédaction', 'slug' => 'ecriture-technique', 'articleCount' => 0],
        ], array_values(array_filter($list, static fn(mixed $c): bool => \is_array($c) && \in_array($c['id'], [$archi, $created['id']], true))));
    }

    public function testEveryCategoryWriteIsAuditedWithActorRole(): void
    {
        $id = $this->ok(ActorRole::Agent, 'POST', '/categories', ['name' => 'Agents'], 201)['id'];
        self::assertIsString($id);
        self::assertSame([['action' => 'category.created', 'role' => 'agent']], $this->newAuditEntries());

        $this->ok(ActorRole::Owner, 'PUT', '/categories/' . $id, ['name' => 'Agents IA']);
        self::assertSame([['action' => 'category.renamed', 'role' => 'owner']], $this->newAuditEntries());

        $this->call(ActorRole::Owner, 'DELETE', '/categories/' . $id);
        self::assertResponseStatusCodeSame(204);
        self::assertSame([['action' => 'category.deleted', 'role' => 'owner']], $this->newAuditEntries());
    }

    public function testDuplicateNameGets422(): void
    {
        $this->category('Architecture');

        $this->call(ActorRole::Agent, 'POST', '/categories', ['name' => 'architecture']);

        $this->assertViolations([['field' => 'name', 'message' => 'Cette catégorie existe déjà.']]);
    }

    public function testRenameToAnotherCategoryNameGets422(): void
    {
        $this->category('Architecture');
        $other = $this->category('Agents');

        $this->call(ActorRole::Owner, 'PUT', '/categories/' . $other, ['name' => 'Architecture']);

        $this->assertViolations([['field' => 'name', 'message' => 'Cette catégorie existe déjà.']]);
    }

    public function testAgentRenameGets403(): void
    {
        $id = $this->category('Agents');
        $this->newAuditEntries();

        $refused = $this->call(ActorRole::Agent, 'PUT', '/categories/' . $id, ['name' => 'Agents IA']);

        self::assertResponseStatusCodeSame(403);
        self::assertSame(['error' => 'forbidden'], $refused);
        self::assertSame([], $this->newAuditEntries());
        $names = array_column($this->ok(ActorRole::Owner, 'GET', '/categories'), 'name');
        self::assertContains('Agents', $names);
        self::assertNotContains('Agents IA', $names);
    }

    public function testArticleCountIncludesPendingRevisions(): void
    {
        $proposed = $this->category('Proposée');
        $article = $this->publishedArticle();
        $this->ok(ActorRole::Agent, 'PUT', '/articles/' . $this->id($article), ['version' => $article['version'], 'changes' => ['categoryId' => $proposed]]);

        $list = $this->ok(ActorRole::Agent, 'GET', '/categories');

        $counts = array_column($list, 'articleCount', 'id');
        // Même règle que le refus de suppression : la révision en attente utilise « Proposée ».
        self::assertSame(1, $counts[$proposed] ?? null);
        $live = $this->at($article, 'content', 'categoryId');
        self::assertIsString($live);
        self::assertSame(1, $counts[$live] ?? null);
    }

    public function testInvalidNameGets422(): void
    {
        $this->call(ActorRole::Agent, 'POST', '/categories', ['name' => '  ']);
        $this->assertViolations([['field' => 'name', 'message' => 'Le nom est obligatoire.']]);

        $this->call(ActorRole::Agent, 'POST', '/categories', ['name' => 42]);
        $this->assertViolations([['field' => 'name', 'message' => 'Valeur invalide.']]);
    }

    public function testDeleteUsedCategoryGets422(): void
    {
        $categoryId = $this->category();
        $this->create(['title' => 'Brouillon', 'categoryId' => $categoryId]);

        $this->call(ActorRole::Owner, 'DELETE', '/categories/' . $categoryId);

        $this->assertViolations([['field' => 'name', 'message' => 'Cette catégorie contient des articles.']]);
    }

    public function testDeleteCategoryUsedOnlyByPendingRevisionGets422(): void
    {
        $categoryId = $this->category('Réservée');
        $article = $this->publishedArticle();
        $this->ok(ActorRole::Agent, 'PUT', '/articles/' . $this->id($article), ['version' => $article['version'], 'changes' => ['categoryId' => $categoryId]]);

        $this->call(ActorRole::Owner, 'DELETE', '/categories/' . $categoryId);

        $this->assertViolations([['field' => 'name', 'message' => 'Cette catégorie contient des articles.']]);
    }

    public function testOwnerDeletesEmptyCategoryAndAgentCannot(): void
    {
        $categoryId = $this->category();

        $refused = $this->call(ActorRole::Agent, 'DELETE', '/categories/' . $categoryId);
        self::assertResponseStatusCodeSame(403);
        self::assertSame(['error' => 'forbidden'], $refused);

        $this->call(ActorRole::Owner, 'DELETE', '/categories/' . $categoryId);
        self::assertResponseStatusCodeSame(204);

        $this->call(ActorRole::Owner, 'DELETE', '/categories/' . $categoryId);
        self::assertResponseStatusCodeSame(404);
        $this->call(ActorRole::Owner, 'PUT', '/categories/' . $categoryId, ['name' => 'X']);
        self::assertResponseStatusCodeSame(404);
    }
}
