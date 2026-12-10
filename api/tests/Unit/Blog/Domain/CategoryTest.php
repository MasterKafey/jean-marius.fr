<?php

declare(strict_types=1);

namespace App\Tests\Unit\Blog\Domain;

use App\Blog\Domain\ArticleNotFound;
use App\Blog\Domain\Category;
use App\Blog\Domain\CategoryNotFound;
use App\Blog\Domain\InvalidArticle;
use App\Shared\Domain\Actor;
use App\Shared\Domain\ActorRole;
use App\Shared\Domain\Forbidden;
use PHPUnit\Framework\TestCase;

final class CategoryTest extends TestCase
{
    private \DateTimeImmutable $now;
    private Actor $owner;
    private Actor $agent;

    protected function setUp(): void
    {
        $this->now = new \DateTimeImmutable('2026-12-10 15:00:00', new \DateTimeZone('Europe/Paris'));
        $this->owner = new Actor('owner-1', ActorRole::Owner);
        $this->agent = new Actor('agent-1', ActorRole::Agent);
    }

    public function testCreateDerivesSlugFromTrimmedName(): void
    {
        $category = Category::create('cat-1', '  Architecture logicielle ', $this->agent, $this->now);

        self::assertSame('cat-1', $category->id());
        self::assertSame('Architecture logicielle', $category->name());
        self::assertSame('architecture-logicielle', $category->slug()->value);
    }

    public function testRenameKeepsSlug(): void
    {
        $category = Category::create('cat-1', 'Agents', $this->agent, $this->now);

        $category->rename('Agents IA', $this->owner, $this->now);

        self::assertSame('Agents IA', $category->name());
        self::assertSame('agents', $category->slug()->value);
    }

    public function testOnlyOwnerRenames(): void
    {
        // Renommer change le libellé affiché sur les articles publiés, sans validation : réservé à Jean.
        $category = Category::create('cat-1', 'Agents', $this->agent, $this->now);
        $category->pullEvents();

        try {
            $category->rename('Agents IA', $this->agent, $this->now);
            self::fail('Forbidden attendue.');
        } catch (Forbidden) {
            self::assertSame('Agents', $category->name());
            self::assertSame([], $category->pullEvents());
        }
    }

    public function testNameIsRequired(): void
    {
        $this->assertNameRefused('   ', 'Le nom est obligatoire.');
    }

    public function testNameLimitIsSixtyCharacters(): void
    {
        self::assertSame(60, mb_strlen(Category::create('c', str_repeat('é', 60), $this->agent, $this->now)->name()));
        $this->assertNameRefused(str_repeat('é', 61), '60 caractères maximum.');
    }

    public function testRenameValidatesToo(): void
    {
        $category = Category::create('cat-1', 'Agents', $this->agent, $this->now);

        try {
            $category->rename('', $this->owner, $this->now);
            self::fail('InvalidArticle attendue.');
        } catch (InvalidArticle) {
            self::assertSame('Agents', $category->name());
        }
    }

    public function testNameWithoutSluggableCharactersIsRefused(): void
    {
        $this->assertNameRefused('!!!', 'Le nom doit contenir au moins une lettre ou un chiffre.');
        $this->assertNameRefused('😀', 'Le nom doit contenir au moins une lettre ou un chiffre.');
    }

    public function testNotFoundMessages(): void
    {
        self::assertSame('Catégorie introuvable : c-1.', CategoryNotFound::withId('c-1')->getMessage());
        self::assertSame('Article introuvable : a-1.', ArticleNotFound::withId('a-1')->getMessage());
    }

    public function testOnlyOwnerDeletes(): void
    {
        $category = Category::create('cat-1', 'Agents', $this->agent, $this->now);
        $category->pullEvents();

        try {
            $category->markDeleted($this->agent, $this->now);
            self::fail('Forbidden attendue.');
        } catch (Forbidden) {
            self::assertSame([], $category->pullEvents());
        }

        $category->markDeleted($this->owner, $this->now);
        self::assertCount(1, $category->pullEvents());
    }

    public function testEveryChangeRecordsAnAuditableEvent(): void
    {
        $later = $this->now->modify('+1 hour');
        $category = Category::create('cat-1', 'Agents', $this->agent, $this->now);
        $category->rename('Agents IA', $this->owner, $later);
        $category->markDeleted($this->owner, $later);

        $events = $category->pullEvents();

        self::assertSame([], $category->pullEvents());
        self::assertCount(3, $events);
        $expected = [
            ['category.created', 'agent-1', ['slug' => 'agents', 'name' => 'Agents'], $this->now],
            ['category.renamed', 'owner-1', ['slug' => 'agents', 'name' => 'Agents IA'], $later],
            ['category.deleted', 'owner-1', ['slug' => 'agents', 'name' => 'Agents IA'], $later],
        ];
        foreach ($events as $i => $event) {
            self::assertInstanceOf(\App\Blog\Domain\CategoryEvent::class, $event);
            [$action, $actor, $payload, $at] = $expected[$i];
            self::assertSame($action, $event->auditAction());
            self::assertSame($actor, $event->actor()->accountId);
            self::assertSame('category', $event->auditSubjectType());
            self::assertSame('cat-1', $event->auditSubjectId());
            self::assertSame($payload, $event->auditPayload());
            self::assertEquals($at, $event->occurredAt());
        }
    }

    private function assertNameRefused(string $name, string $message): void
    {
        try {
            Category::create('c', $name, $this->agent, $this->now);
            self::fail('InvalidArticle attendue.');
        } catch (InvalidArticle $e) {
            self::assertSame([['field' => 'name', 'message' => $message]], $e->violations);
        }
    }
}
