<?php

declare(strict_types=1);

/**
 * Liste les fichiers PHP presents dans src/<Contexte>/<Couche> pour les couches donnees.
 *
 * @param list<string> $layers
 *
 * @return list<string>
 */
function qaScopeFiles(string $root, array $layers): array
{
    $files = [];
    foreach ($layers as $layer) {
        foreach (glob($root . '/src/*/' . $layer) ?: [] as $dir) {
            $iterator = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($dir, FilesystemIterator::SKIP_DOTS));
            foreach ($iterator as $file) {
                if ($file instanceof SplFileInfo && 'php' === $file->getExtension()) {
                    $files[] = $file->getPathname();
                }
            }
        }
    }

    return $files;
}
