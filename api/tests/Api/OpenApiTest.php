<?php

declare(strict_types=1);

namespace App\Tests\Api;

use Symfony\Bundle\FrameworkBundle\Console\Application;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Console\Tester\CommandTester;

final class OpenApiTest extends KernelTestCase
{
    public function testSpecDocumentsAllRoutes(): void
    {
        $spec = $this->generate();

        self::assertSame('3.1.0', $spec['openapi'] ?? null);
        foreach (['/api/health', '/api/availability', '/api/admin/availability', '/api/auth/login', '/api/auth/logout', '/api/admin/me'] as $path) {
            self::assertArrayHasKey($path, $this->node($spec, 'paths'), $path);
        }
        self::assertArrayHasKey('AvailabilityView', $this->node($spec, 'components', 'schemas'));
        self::assertArrayHasKey('bearer', $this->node($spec, 'components', 'securitySchemes'));
        self::assertArrayNotHasKey('servers', $spec);
    }

    public function testProtectedRoutesRequireBearer(): void
    {
        $spec = $this->generate();

        self::assertSame([['bearer' => []]], $this->node($spec, 'paths', '/api/admin/me', 'get')['security'] ?? null);
        self::assertSame([['bearer' => []]], $this->node($spec, 'paths', '/api/admin/availability', 'put')['security'] ?? null);
        self::assertSame([['bearer' => []]], $this->node($spec, 'paths', '/api/auth/logout', 'post')['security'] ?? null);
        self::assertArrayNotHasKey('security', $this->node($spec, 'paths', '/api/availability', 'get'));
        self::assertArrayNotHasKey('security', $this->node($spec, 'paths', '/api/auth/login', 'post'));
        self::assertArrayNotHasKey('security', $this->node($spec, 'paths', '/api/health', 'get'));
    }

    public function testEveryResponseStatusIsDocumented(): void
    {
        $spec = $this->generate();

        self::assertSame([200, 503], $this->statuses($spec, '/api/health', 'get'));
        self::assertSame([200], $this->statuses($spec, '/api/availability', 'get'));
        self::assertSame([200, 400, 401, 422], $this->statuses($spec, '/api/admin/availability', 'put'));
        self::assertSame([200, 400, 401, 429], $this->statuses($spec, '/api/auth/login', 'post'));
        self::assertSame([204, 401], $this->statuses($spec, '/api/auth/logout', 'post'));
        self::assertSame([200, 401], $this->statuses($spec, '/api/admin/me', 'get'));
    }

    public function testAvailabilityViewSchemaIsPrecise(): void
    {
        $schema = $this->node($this->generate(), 'components', 'schemas', 'AvailabilityView');
        $properties = $this->node($schema, 'properties');

        self::assertEqualsCanonicalizing(['status', 'effectiveStatus', 'availableFrom', 'message', 'updatedAt'], $schema['required'] ?? null);
        self::assertSame(['string', 'null'], $this->node($properties, 'availableFrom')['type'] ?? null);
        self::assertSame(['string', 'null'], $this->node($properties, 'message')['type'] ?? null);
        self::assertSame('#/components/schemas/AvailabilityStatus', $this->node($properties, 'status')['$ref'] ?? null);
        self::assertSame('#/components/schemas/AvailabilityStatus', $this->node($properties, 'effectiveStatus')['$ref'] ?? null);
    }

    public function testEnumsAndRequiredFieldsArePrecise(): void
    {
        $schemas = $this->node($this->generate(), 'components', 'schemas');

        self::assertSame(['available', 'available_from', 'on_mission'], $this->node($schemas, 'AvailabilityStatus')['enum'] ?? null);
        self::assertSame(['owner', 'agent'], $this->node($schemas, 'ActorRole')['enum'] ?? null);
        self::assertSame(['status'], $this->node($schemas, 'ChangeAvailabilityRequest')['required'] ?? null);
        self::assertSame(['email', 'password'], $this->node($schemas, 'LoginRequest')['required'] ?? null);
        self::assertEqualsCanonicalizing(['token', 'expiresAt', 'role'], $this->node($schemas, 'LoginResponse')['required'] ?? null);
        self::assertSame(['string', 'null'], $this->node($schemas, 'LoginResponse', 'properties', 'expiresAt')['type'] ?? null);
    }

    /**
     * @param array<array-key, mixed> $spec
     *
     * @return list<int>
     */
    private function statuses(array $spec, string $path, string $method): array
    {
        return array_map(intval(...), array_keys($this->node($spec, 'paths', $path, $method, 'responses')));
    }

    /**
     * @param array<array-key, mixed> $data
     *
     * @return array<array-key, mixed>
     */
    private function node(array $data, string ...$keys): array
    {
        foreach ($keys as $key) {
            self::assertArrayHasKey($key, $data);
            $next = $data[$key];
            self::assertIsArray($next);
            $data = $next;
        }

        return $data;
    }

    /**
     * @return array<array-key, mixed>
     */
    private function generate(): array
    {
        $kernel = self::bootKernel();
        $tester = new CommandTester(new Application($kernel)->find('nelmio:apidoc:dump'));
        $tester->execute(['--format' => 'json']);
        $spec = json_decode($tester->getDisplay(), true, 512, \JSON_THROW_ON_ERROR);
        self::assertIsArray($spec);

        return $spec;
    }
}
