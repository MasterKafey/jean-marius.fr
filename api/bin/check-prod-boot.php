<?php

declare(strict_types=1);

/*
 * Verifie que le noyau demarre en prod (cache:warmup) sans base de donnees :
 * detecte une configuration ou un bundle charge hors de son environnement.
 * Cache et journaux vont dans un dossier temporaire supprime ensuite.
 *
 * Usage : php bin/check-prod-boot.php
 */

$directory = sys_get_temp_dir() . '/prod-boot-' . bin2hex(random_bytes(6));
mkdir($directory);

$environment = [
    'APP_ENV' => 'prod',
    'APP_DEBUG' => '0',
    'APP_SECRET' => 'prod-boot-check',
    'CONTACT_PROXY_SECRET' => 'prod-boot-check',
    'DATABASE_URL' => 'postgresql://x:x@127.0.0.1:1/x?serverVersion=17',
    'DEFAULT_URI' => 'http://localhost',
    'MESSENGER_TRANSPORT_DSN' => 'doctrine://default?auto_setup=0',
    'APP_CACHE_DIR' => $directory . '/cache',
    'APP_LOG_DIR' => $directory . '/log',
];
foreach ($environment as $name => $value) {
    putenv($name . '=' . $value);
}

try {
    passthru(escapeshellarg(\PHP_BINARY) . ' ' . escapeshellarg(__DIR__ . '/console') . ' cache:warmup --env=prod --no-interaction', $exitCode);
} finally {
    $items = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($directory, FilesystemIterator::SKIP_DOTS), RecursiveIteratorIterator::CHILD_FIRST);
    foreach ($items as $item) {
        $item->isDir() && !$item->isLink() ? @rmdir($item->getPathname()) : @unlink($item->getPathname());
    }
    @rmdir($directory);
}

if (0 !== $exitCode) {
    fwrite(STDERR, "Le noyau ne demarre pas en prod.\n");
    exit(1);
}
echo "Le noyau demarre en prod.\n";
