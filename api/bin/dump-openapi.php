<?php

declare(strict_types=1);

/*
 * Ecrit le contrat OpenAPI de maniere deterministe (JSON indente, ordre des cles
 * fixe par le generateur, unicode et slashes non echappes, retour a la ligne final).
 * Aucune date ni URL de serveur : la sortie ne depend ni de l'heure ni de l'hote.
 *
 * Usage : php bin/dump-openapi.php [chemin]   (defaut : openapi.json a la racine de l'API)
 */

$target = $argv[1] ?? dirname(__DIR__) . '/openapi.json';
$command = escapeshellarg(\PHP_BINARY) . ' ' . escapeshellarg(__DIR__ . '/console')
    . ' nelmio:apidoc:dump --format=json --no-pretty --env=dev --no-interaction';

$output = [];
exec($command, $output, $exitCode);
if (0 !== $exitCode) {
    fwrite(STDERR, "Echec de la generation OpenAPI.\n" . implode("\n", $output) . "\n");
    exit(1);
}

// Objets (pas de tableaux associatifs) : un "{}" vide reste "{}" apres re-encodage.
$spec = json_decode(implode("\n", $output), false, 512, \JSON_THROW_ON_ERROR);
file_put_contents(
    $target,
    json_encode($spec, \JSON_PRETTY_PRINT | \JSON_UNESCAPED_UNICODE | \JSON_UNESCAPED_SLASHES | \JSON_THROW_ON_ERROR) . "\n",
);
