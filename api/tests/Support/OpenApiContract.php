<?php

declare(strict_types=1);

namespace App\Tests\Support;

use PHPUnit\Framework\Assert;
use PHPUnit\Framework\AssertionFailedError;

/**
 * Valide des reponses reelles contre api/openapi.json (le fichier commite) : detecte
 * toute derive entre le contrat et ce que l'API renvoie vraiment.
 * Verifie : cles du corps = proprietes du schema, cles obligatoires presentes,
 * type JSON de chaque valeur (null compris) autorise, valeurs d'enum autorisees.
 */
final class OpenApiContract
{
    /** @var array<array-key, mixed>|null */
    private static ?array $spec = null;

    public static function assertResponse(string $path, string $method, int $status, string $body): void
    {
        $response = self::at(self::spec(), 'paths', $path, $method, 'responses', (string) $status);
        $label = \sprintf('%s %s -> %d', strtoupper($method), $path, $status);

        if (!isset($response['content'])) {
            Assert::assertSame('', $body, $label . ' : aucun corps documente.');

            return;
        }
        $schema = self::at($response, 'content', 'application/json', 'schema');
        self::validate(json_decode($body, true, 512, \JSON_THROW_ON_ERROR), $schema, $label);
    }

    /**
     * @param array<array-key, mixed> $schema
     */
    private static function validate(mixed $value, array $schema, string $where): void
    {
        $schema = self::resolve($schema);

        if (isset($schema['oneOf']) && \is_array($schema['oneOf'])) {
            $matches = 0;
            foreach ($schema['oneOf'] as $branch) {
                Assert::assertIsArray($branch);
                try {
                    self::validate($value, $branch, $where);
                    ++$matches;
                } catch (AssertionFailedError) {
                }
            }
            Assert::assertSame(1, $matches, $where . ' : la valeur doit correspondre à exactement une branche de oneOf.');
        }

        if (isset($schema['type'])) {
            $allowed = \is_array($schema['type']) ? $schema['type'] : [$schema['type']];
            $actual = self::jsonType($value);
            // json_decode ne distingue pas [] de {} : vide, l'un vaut l'autre.
            $emptyContainer = [] === $value && (\in_array('array', $allowed, true) || \in_array('object', $allowed, true));
            Assert::assertTrue(
                \in_array($actual, $allowed, true) || ('integer' === $actual && \in_array('number', $allowed, true)) || $emptyContainer,
                \sprintf('%s : type "%s" non autorise (%s).', $where, $actual, json_encode($allowed)),
            );
        }
        if (isset($schema['enum']) && \is_array($schema['enum'])) {
            Assert::assertContains($value, $schema['enum'], $where . ' : valeur hors enum.');
        }

        if (isset($schema['properties']) && \is_array($schema['properties']) && \is_array($value)) {
            $properties = $schema['properties'];
            Assert::assertEqualsCanonicalizing(array_keys($properties), array_keys($value), $where . ' : cles du corps differentes des proprietes du schema.');
            $required = isset($schema['required']) && \is_array($schema['required']) ? $schema['required'] : [];
            foreach ($required as $key) {
                Assert::assertIsString($key);
                Assert::assertArrayHasKey($key, $value, \sprintf('%s : cle obligatoire "%s" absente.', $where, $key));
            }
            foreach ($value as $key => $item) {
                $property = $properties[$key];
                Assert::assertIsArray($property);
                self::validate($item, $property, $where . '.' . $key);
            }
        }

        if (isset($schema['items']) && \is_array($schema['items']) && \is_array($value)) {
            foreach ($value as $index => $item) {
                self::validate($item, $schema['items'], \sprintf('%s[%s]', $where, $index));
            }
        }
    }

    /**
     * Suit les $ref (les voisins du $ref, comme "description", sont fusionnes).
     *
     * @param array<array-key, mixed> $schema
     *
     * @return array<array-key, mixed>
     */
    private static function resolve(array $schema): array
    {
        while (isset($schema['$ref']) && \is_string($schema['$ref'])) {
            $reference = $schema['$ref'];
            Assert::assertStringStartsWith('#/', $reference);
            unset($schema['$ref']);
            $schema += self::at(self::spec(), ...explode('/', substr($reference, 2)));
        }

        return $schema;
    }

    private static function jsonType(mixed $value): string
    {
        return match (true) {
            null === $value => 'null',
            \is_bool($value) => 'boolean',
            \is_int($value) => 'integer',
            \is_float($value) => 'number',
            \is_string($value) => 'string',
            array_is_list((array) $value) && [] !== $value => 'array',
            default => 'object',
        };
    }

    /**
     * @param array<array-key, mixed> $data
     *
     * @return array<array-key, mixed>
     */
    private static function at(array $data, string ...$keys): array
    {
        foreach ($keys as $key) {
            Assert::assertArrayHasKey($key, $data, 'Absent du contrat : ' . implode(' > ', $keys));
            $next = $data[$key];
            Assert::assertIsArray($next);
            $data = $next;
        }

        return $data;
    }

    /**
     * @return array<array-key, mixed>
     */
    private static function spec(): array
    {
        if (null === self::$spec) {
            $spec = json_decode((string) file_get_contents(\dirname(__DIR__, 2) . '/openapi.json'), true, 512, \JSON_THROW_ON_ERROR);
            Assert::assertIsArray($spec);
            self::$spec = $spec;
        }

        return self::$spec;
    }
}
