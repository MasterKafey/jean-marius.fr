<?php

declare(strict_types=1);

namespace App\Tests\Unit\Media\Infrastructure;

use App\Media\Infrastructure\LocalMediaStorage;
use PHPUnit\Framework\TestCase;

final class LocalMediaStorageTest extends TestCase
{
    private string $dir;
    /** @var list<string> */
    private array $sources = [];

    protected function setUp(): void
    {
        $this->dir = sys_get_temp_dir() . '/jm-storage-' . bin2hex(random_bytes(6));
    }

    protected function tearDown(): void
    {
        foreach ($this->sources as $source) {
            if (is_file($source)) {
                unlink($source);
            }
        }
        foreach ($this->entries() as $entry) {
            if (is_file($this->dir . '/' . $entry)) {
                unlink($this->dir . '/' . $entry);
            }
        }
        if (is_dir($this->dir)) {
            rmdir($this->dir);
        }
    }

    public function testStoresFileWith0644AndNoLeftoverTempFile(): void
    {
        $source = $this->source('contenu');
        $storage = new LocalMediaStorage($this->dir);

        $storage->store('aaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaa.png', $source);

        $path = $this->dir . '/aaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaa.png';
        self::assertSame('contenu', file_get_contents($path));
        self::assertSame('0644', substr(\sprintf('%o', fileperms($path)), -4));
        self::assertSame($path, $storage->pathOf('aaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaa.png'));
        self::assertSame(['aaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaa.png'], $this->entries());
        self::assertFileExists($source);
    }

    public function testSkipsWriteWhenFinalFileAlreadyExists(): void
    {
        $storage = new LocalMediaStorage($this->dir);
        $storage->store('bbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbb.jpg', $this->source('premier'));
        $path = $this->dir . '/bbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbb.jpg';
        touch($path, 1_000_000_000);
        clearstatcache();

        $storage->store('bbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbb.jpg', $this->source('autre'));

        clearstatcache();
        self::assertSame('premier', file_get_contents($path));
        self::assertSame(1_000_000_000, filemtime($path));
        self::assertSame(['bbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbb.jpg'], $this->entries());
    }

    public function testPathOfIsNullForUnknownOrMalformedNames(): void
    {
        $storage = new LocalMediaStorage($this->dir);

        self::assertNull($storage->pathOf('cccccccccccccccccccccccccccccccc.png'));
        self::assertNull($storage->pathOf('../../etc/passwd'));
        self::assertNull($storage->pathOf('cccccccccccccccccccccccccccccccc.svg'));
    }

    public function testStoreRefusesMalformedNames(): void
    {
        $storage = new LocalMediaStorage($this->dir);

        $this->expectException(\InvalidArgumentException::class);

        $storage->store('../evil.png', $this->source('x'));
    }

    public function testFailsWhenDirectoryCannotBeCreated(): void
    {
        $storage = new LocalMediaStorage($this->source('je suis un fichier') . '/sous-dossier');

        $this->expectException(\RuntimeException::class);

        @$storage->store('dddddddddddddddddddddddddddddddd.png', $this->source('x'));
    }

    private function source(string $content): string
    {
        $path = (string) tempnam(sys_get_temp_dir(), 'src');
        file_put_contents($path, $content);

        return $this->sources[] = $path;
    }

    /**
     * @return list<string>
     */
    private function entries(): array
    {
        return is_dir($this->dir) ? array_keys(iterator_to_array(new \FilesystemIterator($this->dir, \FilesystemIterator::KEY_AS_FILENAME | \FilesystemIterator::SKIP_DOTS))) : [];
    }
}
