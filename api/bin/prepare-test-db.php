<?php

declare(strict_types=1);

/*
 * Prepare les bases de test : cree (si absentes) puis migre la base "<db>_test"
 * (phpunit seul, couverture, infection) et une base "<db>_test<N>" par worker
 * paratest (TEST_TOKEN = 1..N, voir qa:tests --processes). Idempotent.
 *
 * Usage : php bin/prepare-test-db.php [nombre-de-workers]   (defaut 4)
 */

$workers = isset($argv[1]) && ctype_digit($argv[1]) ? (int) $argv[1] : 4;
$console = escapeshellarg(\PHP_BINARY) . ' ' . escapeshellarg(__DIR__ . '/console') . ' --env=test --no-interaction --quiet';

foreach (['', ...array_map(strval(...), range(1, $workers))] as $token) {
    putenv('' === $token ? 'TEST_TOKEN' : 'TEST_TOKEN=' . $token);
    foreach (['doctrine:database:create --if-not-exists', 'doctrine:migrations:migrate'] as $command) {
        passthru($console . ' ' . $command, $exitCode);
        if (0 !== $exitCode) {
            fwrite(STDERR, sprintf("Echec de \"%s\" (TEST_TOKEN=%s).\n", $command, $token));
            exit($exitCode);
        }
    }
}
