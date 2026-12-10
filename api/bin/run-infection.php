<?php

declare(strict_types=1);

/*
 * Gate de mutation : lance Infection sur src/<Contexte>/Domain avec MSI >= 85 %.
 *
 * Tant que cette portee ne contient aucun fichier PHP, la gate passe (rien a
 * muter, et PHPUnit refuserait de produire la couverture). Des qu'un fichier
 * PHP y existe, Infection tourne et les seuils s'appliquent. Les arguments
 * supplementaires sont transmis a Infection.
 */

require __DIR__ . '/scope.php';

$root = dirname(__DIR__);

if ([] === qaScopeFiles($root, ['Domain'])) {
    echo "Infection: no PHP file in src/*/Domain, nothing to mutate (gate passes).\n";
    exit(0);
}

$command = [
    \PHP_BINARY,
    $root . '/vendor/bin/infection',
    '--threads=max',
    '--min-msi=85',
    '--min-covered-msi=85',
    '--ignore-msi-with-no-mutations',
    '--with-uncovered',
    '--no-progress',
    '--show-mutations',
    ...array_slice($argv, 1),
];

passthru(implode(' ', array_map('escapeshellarg', $command)), $exitCode);
exit($exitCode);
