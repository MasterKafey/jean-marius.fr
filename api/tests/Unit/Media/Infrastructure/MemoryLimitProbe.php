<?php

declare(strict_types=1);

namespace App\Tests\Unit\Media\Infrastructure;

/**
 * Enveloppe de flux de test : relaie un fichier local et note memory_limit à
 * l'ouverture. GD lit l'image par elle, donc la valeur notée est celle qui
 * s'applique pendant le décodage.
 */
final class MemoryLimitProbe
{
    public const string SCHEME = 'memory-limit-probe';

    public static ?string $observed = null;

    /** @var resource|null */
    public $context;

    /** @var resource|null */
    private $handle;

    public function stream_open(string $path, string $mode): bool
    {
        self::$observed = ini_get('memory_limit');
        $handle = fopen(substr($path, \strlen(self::SCHEME . '://')), $mode);
        if (false === $handle) {
            return false;
        }
        $this->handle = $handle;

        return true;
    }

    public function stream_read(int $count): string|false
    {
        return null === $this->handle ? false : fread($this->handle, max(1, $count));
    }

    public function stream_eof(): bool
    {
        return null === $this->handle || feof($this->handle);
    }

    /**
     * @return array<int|string, int>|false
     */
    public function stream_stat(): array|false
    {
        return null === $this->handle ? false : fstat($this->handle);
    }

    public function stream_seek(int $offset, int $whence): bool
    {
        return null !== $this->handle && 0 === fseek($this->handle, $offset, $whence);
    }

    public function stream_tell(): int|false
    {
        return null === $this->handle ? false : ftell($this->handle);
    }

    public function stream_close(): void
    {
        if (null !== $this->handle) {
            fclose($this->handle);
            $this->handle = null;
        }
    }
}
