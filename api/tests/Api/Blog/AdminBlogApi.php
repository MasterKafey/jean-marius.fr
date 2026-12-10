<?php

declare(strict_types=1);

namespace App\Tests\Api\Blog;

use App\Identity\Application\CreateAccount;
use App\Identity\Application\Login;
use App\Shared\Domain\ActorRole;
use Doctrine\DBAL\Connection;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Component\Uid\Uuid;

/**
 * Client de l'API d'administration du blog pour les tests : comptes, appels
 * JSON authentifiés, fixtures (catégories, médias, articles) et lecture du
 * journal d'audit.
 */
trait AdminBlogApi
{
    private const string PASSWORD = 'correct horse battery staple';

    private KernelBrowser $client;

    /** @var array<string, string> jeton par rôle */
    private array $tokens = [];

    /** @var array<string, string> identifiant de compte par rôle */
    private array $accountIds = [];

    protected function setUp(): void
    {
        $this->client = self::createClient();
        // Comptes créés d'avance : après une requête refusée (403, 409, 422), la
        // transaction annulée a fermé l'EntityManager du conteneur courant.
        $this->token(ActorRole::Owner);
        $this->token(ActorRole::Agent);
    }

    private function token(ActorRole $role): string
    {
        if (!isset($this->tokens[$role->value])) {
            $email = \sprintf('%s-%s@example.test', $role->value, bin2hex(random_bytes(6)));
            $this->accountIds[$role->value] = self::getContainer()->get(CreateAccount::class)($email, self::PASSWORD, $role);
            $this->tokens[$role->value] = self::getContainer()->get(Login::class)($email, self::PASSWORD)->token;
        }

        return $this->tokens[$role->value];
    }

    /**
     * @param array<string, mixed>|string|null $body tableau encodé en JSON, ou corps brut
     *
     * @return array<mixed>|null corps JSON décodé (null si vide)
     */
    private function call(ActorRole $role, string $method, string $path, array|string|null $body = null): ?array
    {
        $content = \is_array($body) ? json_encode($body, \JSON_THROW_ON_ERROR) : $body;
        $this->client->request($method, '/api/admin' . $path, server: ['HTTP_AUTHORIZATION' => 'Bearer ' . $this->token($role)], content: $content);

        $raw = (string) $this->client->getResponse()->getContent();
        if ('' === $raw) {
            return null;
        }
        $data = json_decode($raw, true, flags: \JSON_THROW_ON_ERROR);
        self::assertIsArray($data);

        return $data;
    }

    /**
     * @param array<string, mixed> $body
     *
     * @return array<mixed>
     */
    private function ok(ActorRole $role, string $method, string $path, array $body = [], int $status = 200): array
    {
        $data = $this->call($role, $method, $path, $body);
        self::assertResponseStatusCodeSame($status, (string) $this->client->getResponse()->getContent());
        self::assertIsArray($data);

        return $data;
    }

    /**
     * Valeur à un chemin d'un corps JSON décodé (échoue si un maillon n'est pas un tableau).
     *
     * @param array<mixed> $data
     */
    private function at(array $data, int|string ...$path): mixed
    {
        $value = $data;
        foreach ($path as $key) {
            self::assertIsArray($value);
            self::assertArrayHasKey($key, $value);
            $value = $value[$key];
        }

        return $value;
    }

    private function category(string $name = 'Architecture'): string
    {
        $category = $this->ok(ActorRole::Owner, 'POST', '/categories', ['name' => $name], 201);
        self::assertIsString($category['id']);

        return $category['id'];
    }

    /** Une image enregistrée, utilisable comme couverture. */
    private function mediaId(): string
    {
        $id = Uuid::v7()->toRfc4122();
        $sha256 = hash('sha256', $id);
        $this->connection()->insert('media', [
            'id' => $id,
            'sha256' => $sha256,
            'file' => substr($sha256, 0, 32) . '.png',
            'mime_type' => 'image/png',
            'width' => 1,
            'height' => 1,
            'bytes' => 1,
            'uploaded_at' => '2026-12-01 09:00:00+00',
        ]);

        return $id;
    }

    /**
     * @param array<string, mixed> $overrides
     *
     * @return array<string, mixed>
     */
    private function completeInput(string $categoryId, array $overrides = []): array
    {
        return $overrides + [
            'title' => 'Industrialiser le code assisté',
            'seoTitle' => 'Code assisté par agents',
            'description' => 'Comment cadrer des agents IA.',
            'body' => "# Titre\n\nDu texte.",
            'categoryId' => $categoryId,
        ];
    }

    /**
     * @param array<string, mixed> $input
     *
     * @return array<mixed> ArticleAdminView
     */
    private function create(array $input, ActorRole $role = ActorRole::Agent): array
    {
        return $this->ok($role, 'POST', '/articles', $input, 201);
    }

    /**
     * Article publié par Jean, créé complet dans une nouvelle catégorie.
     *
     * @param array<string, mixed> $overrides
     *
     * @return array<mixed>
     */
    private function publishedArticle(array $overrides = []): array
    {
        $article = $this->create($this->completeInput($this->category(\sprintf('Catégorie %s', bin2hex(random_bytes(3)))), $overrides));

        return $this->ok(ActorRole::Owner, 'POST', \sprintf('/articles/%s/publish', $this->id($article)), ['version' => $article['version']]);
    }

    /**
     * @param array<mixed> $article
     */
    private function id(array $article): string
    {
        self::assertIsString($article['id']);

        return $article['id'];
    }

    /** @var array<string, true> lignes d'audit déjà lues */
    private array $seenAudit = [];

    /**
     * Lignes d'audit apparues depuis le dernier appel (l'ordre entre elles n'est pas garanti).
     *
     * @return list<array{action: string, role: string}>
     */
    private function newAuditEntries(): array
    {
        $new = [];
        foreach ($this->connection()->fetchAllAssociative('SELECT id, action, actor_role FROM audit_entries') as $row) {
            self::assertIsString($row['id']);
            self::assertIsString($row['action']);
            self::assertIsString($row['actor_role']);
            if (!isset($this->seenAudit[$row['id']])) {
                $this->seenAudit[$row['id']] = true;
                $new[] = ['action' => $row['action'], 'role' => $row['actor_role']];
            }
        }

        return $new;
    }

    private function auditCount(): int
    {
        $count = $this->connection()->fetchOne('SELECT COUNT(*) FROM audit_entries');
        self::assertIsInt($count);

        return $count;
    }

    private function enableAgentPublishing(): void
    {
        $this->ok(ActorRole::Owner, 'PUT', '/settings', ['agentCanPublish' => true]);
    }

    private function connection(): Connection
    {
        return self::getContainer()->get(Connection::class);
    }

    /**
     * @param list<array{field: string, message: string}> $expected
     */
    private function assertViolations(array $expected): void
    {
        self::assertResponseStatusCodeSame(422, (string) $this->client->getResponse()->getContent());
        $data = json_decode((string) $this->client->getResponse()->getContent(), true, flags: \JSON_THROW_ON_ERROR);
        self::assertIsArray($data);
        self::assertEqualsCanonicalizing($expected, $data['violations']);
    }
}
