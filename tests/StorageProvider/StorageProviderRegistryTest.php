<?php

namespace App\Tests\StorageProvider;

use App\Enum\StorageType;
use App\StorageProvider\GoogleCloudStorageProvider;
use App\StorageProvider\LocalfileProvider;
use App\StorageProvider\StorageProviderRegistry;
use App\StorageProvider\TeraboxCloudStorageProvider;
use Google\Cloud\Storage\StorageClient;
use PHPUnit\Framework\TestCase;

final class StorageProviderRegistryTest extends TestCase
{
    public function testGetReturnsTheProviderOfTheStorage(): void
    {
        $local = new LocalfileProvider(sys_get_temp_dir());
        $google = new GoogleCloudStorageProvider($this->createStub(StorageClient::class), null);
        $terabox = new TeraboxCloudStorageProvider();
        $registry = new StorageProviderRegistry($local, $google, $terabox);

        self::assertSame($local, $registry->get(StorageType::Local));
        self::assertSame($google, $registry->get(StorageType::Google));
        self::assertSame($terabox, $registry->get(StorageType::Terabox));
    }
}
