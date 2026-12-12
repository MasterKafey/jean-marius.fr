<?php

declare(strict_types=1);

namespace App\Tests\Support;

use Psr\Log\AbstractLogger;

/**
 * Journal de test (voir config/services_test.yaml) : garde les messages en mémoire au lieu de les
 * écrire sur la sortie d'erreur, que l'outil de mutation (Infection) interprète mal.
 */
final class RecordingLogger extends AbstractLogger
{
    /** @var list<array{level: string, message: string, context: string}> */
    public static array $records = [];

    /**
     * @param array<mixed> $context
     */
    #[\Override]
    public function log(mixed $level, string|\Stringable $message, array $context = []): void
    {
        self::$records[] = ['level' => \is_string($level) ? $level : 'unknown', 'message' => (string) $message, 'context' => (string) json_encode($context, \JSON_PARTIAL_OUTPUT_ON_ERROR | \JSON_UNESCAPED_UNICODE)];
    }
}
