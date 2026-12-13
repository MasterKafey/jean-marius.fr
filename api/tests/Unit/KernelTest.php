<?php

declare(strict_types=1);

namespace App\Tests\Unit;

use App\Kernel;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * Garde-fou de prod du noyau : il refuse de démarrer sans secrets injectés.
 * Il lève l'exception avant de compiler le conteneur : aucun cache n'est écrit.
 */
final class KernelTest extends TestCase
{
    /** @var array<mixed> */
    private array $server;
    /** @var array<mixed> */
    private array $env;

    protected function setUp(): void
    {
        $this->server = $_SERVER;
        $this->env = $_ENV;
        $_SERVER['DATABASE_URL'] = 'postgresql://x:x@127.0.0.1:1/x?serverVersion=17';
    }

    protected function tearDown(): void
    {
        $_SERVER = $this->server;
        $_ENV = $this->env;
    }

    /**
     * @return iterable<string, array{string, string}>
     */
    public static function rejectedSecrets(): iterable
    {
        yield 'valeur de dev connue' => ['change-me-dev-only-not-a-secret', 'The "APP_SECRET" environment variable still holds the development value.'];
        yield 'valeur vide' => ['', 'The "APP_SECRET" environment variable must be injected in production.'];
    }

    #[DataProvider('rejectedSecrets')]
    public function testProdRefusesToBootWithARejectedAppSecret(string $secret, string $message): void
    {
        $_SERVER['APP_SECRET'] = $secret;
        $kernel = new Kernel('prod', false);

        $this->expectException(\LogicException::class);
        $this->expectExceptionMessageIsOrContains($message);

        $kernel->boot();
    }

    public function testProdRefusesToBootWithoutDatabaseUrl(): void
    {
        $_SERVER['APP_SECRET'] = 'an-injected-secret';
        $_SERVER['DATABASE_URL'] = '';
        $kernel = new Kernel('prod', false);

        $this->expectException(\LogicException::class);
        $this->expectExceptionMessageIsOrContains('The "DATABASE_URL" environment variable must be injected in production.');

        $kernel->boot();
    }
}
