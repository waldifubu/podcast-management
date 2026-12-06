<?php

namespace App\Tests\StorageProvider;

use App\StorageProvider\LocalfileProvider;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Filesystem\Filesystem;
use Symfony\Component\HttpFoundation\File\UploadedFile;
use Symfony\Component\HttpKernel\Exception\ConflictHttpException;

final class LocalfileProviderTest extends TestCase
{
    private string $root;
    private LocalfileProvider $provider;

    protected function setUp(): void
    {
        $this->root = sys_get_temp_dir().\DIRECTORY_SEPARATOR.'podcast-local-'.bin2hex(random_bytes(8));
        mkdir($this->root);
        $this->provider = new LocalfileProvider($this->root);
    }

    protected function tearDown(): void
    {
        new Filesystem()->remove($this->root);
    }

    public function testStoreLocateAndDelete(): void
    {
        $stored = $this->provider->storeFile($this->file('content'), 'covers/test/abc.png', 'image/png');

        self::assertSame('covers/test/abc.png', $stored->storageKey);
        self::assertSame(7, $stored->sizeInBytes);
        $path = $this->provider->localPath('covers/test/abc.png');
        self::assertNotNull($path);
        self::assertSame('content', file_get_contents($path));

        $this->provider->deleteFile('covers/test/abc.png');
        self::assertNull($this->provider->localPath('covers/test/abc.png'));

        // A second delete is not an error.
        $this->provider->deleteFile('covers/test/abc.png');
    }

    public function testExistingFileIsNotOverwritten(): void
    {
        $this->provider->storeFile($this->file('first'), 'covers/abc.png', 'image/png');

        try {
            $this->provider->storeFile($this->file('second'), 'covers/abc.png', 'image/png');
            self::fail('A conflict was expected.');
        } catch (ConflictHttpException) {
            self::assertSame('first', file_get_contents((string) $this->provider->localPath('covers/abc.png')));
        }
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function unsafeKeys(): iterable
    {
        yield 'parent folder' => ['../outside.png'];
        yield 'parent folder inside' => ['covers/../../outside.png'];
        yield 'empty segment' => ['covers//abc.png'];
        yield 'leading slash' => ['/abc.png'];
        yield 'device name' => ['covers/con.png'];
    }

    #[DataProvider('unsafeKeys')]
    public function testUnsafeKeyIsRejected(string $storageKey): void
    {
        try {
            $this->provider->storeFile($this->file('content'), $storageKey, 'image/png');
            self::fail('An exception was expected.');
        } catch (\InvalidArgumentException) {
            self::assertDirectoryDoesNotExist($this->root.\DIRECTORY_SEPARATOR.'uploads');
        }

        $this->expectException(\InvalidArgumentException::class);
        $this->provider->deleteFile($storageKey);
    }

    private function file(string $content): UploadedFile
    {
        $path = tempnam(sys_get_temp_dir(), 'local');
        file_put_contents($path, $content);

        return new UploadedFile($path, 'cover.png', 'image/png', test: true);
    }
}
