<?php

namespace App\StorageProvider;

use App\Enum\StorageType;

/**
 * Returns the storage provider for a StorageType. Terabox is not implemented yet: its provider answers 501.
 */
final readonly class StorageProviderRegistry
{
    public function __construct(
        private LocalfileProvider $localfileProvider,
        private GoogleCloudStorageProvider $googleCloudStorageProvider,
        private TeraboxCloudStorageProvider $teraboxCloudStorageProvider,
    ) {
    }

    public function get(StorageType $storage): StorageProviderInterface
    {
        return match ($storage) {
            StorageType::Local => $this->localfileProvider,
            StorageType::Google => $this->googleCloudStorageProvider,
            StorageType::Terabox => $this->teraboxCloudStorageProvider,
        };
    }
}
