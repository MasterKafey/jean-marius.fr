<?php

declare(strict_types=1);

/*
 * Regenere le contrat OpenAPI dans un fichier temporaire et echoue s'il differe
 * de openapi.json commite (corriger avec : composer openapi:dump).
 *
 * Usage : php bin/check-openapi.php
 */

$committed = dirname(__DIR__) . '/openapi.json';
$temporary = tempnam(sys_get_temp_dir(), 'openapi');
if (false === $temporary) {
    fwrite(STDERR, "Fichier temporaire impossible a creer.\n");
    exit(1);
}

try {
    passthru(escapeshellarg(\PHP_BINARY) . ' ' . escapeshellarg(__DIR__ . '/dump-openapi.php') . ' ' . escapeshellarg($temporary), $exitCode);
    if (0 !== $exitCode) {
        exit($exitCode);
    }
    if (!is_file($committed) || file_get_contents($committed) !== file_get_contents($temporary)) {
        fwrite(STDERR, "openapi.json n'est pas a jour : lancer \"composer openapi:dump\" et le commiter.\n");
        exit(1);
    }
    echo "openapi.json est a jour.\n";
} finally {
    @unlink($temporary);
}
