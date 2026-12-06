<?php

namespace App\Tests\Service;

use App\Entity\Cover;
use App\Entity\Embeddable\MediaFile;
use App\Enum\StorageType;
use App\Service\MediaUrlResolver;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;

final class MediaUrlResolverTest extends KernelTestCase
{
    public function testH3FilesAreDeliveredByTheApp(): void
    {
        $cover = self::cover('covers/a.png', StorageType::Local);

        self::assertSame('/api/file/'.$cover->id, $this->resolver('')->url($cover));
    }

    public function testGoogleFilesAreDeliveredByTheApp(): void
    {
        $cover = self::cover('covers/a.png', StorageType::Google);

        self::assertSame('/api/file/'.$cover->id, $this->resolver(null)->url($cover));
    }

    public function testTeraboxFilesAreDeliveredByTheApp(): void
    {
        $cover = self::cover('covers/a.png', StorageType::Terabox);

        self::assertSame('/api/file/'.$cover->id, $this->resolver(null)->url($cover));
        self::assertSame('/media/'.$cover->id.'.png', $this->resolver(null)->publicUrl($cover));
    }

    public function testBaseUrlIsUsedForAllStorages(): void
    {
        $resolver = $this->resolver('https://media.example.com/');

        self::assertSame('https://media.example.com/covers/my%20cover.png', $resolver->url(self::cover('covers/my cover.png', StorageType::Google)));
    }

    private function resolver(?string $baseUrl): MediaUrlResolver
    {
        return new MediaUrlResolver(static::getContainer()->get(UrlGeneratorInterface::class), $baseUrl);
    }

    private static function cover(string $storageKey, StorageType $storage): Cover
    {
        return new Cover(new MediaFile($storageKey, basename($storageKey), 'image/png', 1, hash('sha256', $storageKey), $storage));
    }
}
