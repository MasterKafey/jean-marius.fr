<?php

declare(strict_types=1);

/*
 * Gate de couverture de lignes : lance PHPUnit avec couverture Clover puis
 * verifie le seuil.
 *
 * Usage : php bin/check-coverage.php <seuil-en-pourcent>
 *
 * Portee : src/<Contexte>/Domain et src/<Contexte>/Application (voir phpunit.dist.xml).
 * Tant que cette portee ne contient aucun fichier PHP, la gate passe (rien a
 * mesurer, et PHPUnit refuserait de produire un rapport). Des qu'un fichier PHP
 * y existe, le rapport est obligatoire et le seuil s'applique.
 */

if (2 !== $argc || !is_numeric($argv[1])) {
    fwrite(STDERR, "Usage: php bin/check-coverage.php <threshold>\n");
    exit(2);
}

$threshold = (float) $argv[1];
$root = dirname(__DIR__);
$report = $root . '/var/coverage/clover.xml';

require __DIR__ . '/scope.php';

if ([] === qaScopeFiles($root, ['Domain', 'Application'])) {
    echo "Coverage: no PHP file in src/*/Domain or src/*/Application, nothing to measure (gate passes).\n";
    exit(0);
}

@unlink($report);
passthru(escapeshellarg(\PHP_BINARY) . ' ' . escapeshellarg($root . '/vendor/bin/phpunit') . ' --coverage-clover ' . escapeshellarg($report), $exitCode);
if (0 !== $exitCode) {
    exit($exitCode);
}

$xml = is_file($report) ? simplexml_load_file($report) : false;
if (false === $xml) {
    fwrite(STDERR, "Coverage report missing or unreadable although source files exist.\n");
    exit(2);
}

$projectMetrics = $xml->xpath('/coverage/project/metrics');
if (!is_array($projectMetrics) || !isset($projectMetrics[0])) {
    fwrite(STDERR, "Coverage report has no project metrics.\n");
    exit(2);
}

$statements = (int) $projectMetrics[0]['statements'];
$covered = (int) $projectMetrics[0]['coveredstatements'];

if (0 === $statements) {
    echo "Coverage: no executable line in scope (declarations only), gate passes.\n";
    exit(0);
}

$percent = 100 * $covered / $statements;
printf("Line coverage (Domain + Application): %.2f%% (%d/%d), threshold %.2f%%\n", $percent, $covered, $statements, $threshold);

if ($percent < $threshold) {
    fwrite(STDERR, "Coverage below threshold.\n");
    exit(1);
}
