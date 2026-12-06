<?php

namespace App\StorageProvider;

use App\Enum\StorageType;

/**
 * Returns the storage provider for a StorageType. Terabox and Filen are delivered by Node services (AbstractNodeServiceStorageProvider); without their API key they answer 501.
 */
final readonly class StorageProviderRegistry
{
    public function __construct(
        private LocalfileProvider $localfileProvider,
        private GoogleCloudStorageProvider $googleCloudStorageProvider,
        private TeraboxCloudStorageProvider $teraboxCloudStorageProvider,
        private FilenCloudStorageProvider $filenCloudStorageProvider = new FilenCloudStorageProvider(),
    ) {
    }

    public function get(StorageType $storage): StorageProviderInterface
    {
        return match ($storage) {
            StorageType::Local => $this->localfileProvider,
            StorageType::Google => $this->googleCloudStorageProvider,
            StorageType::Terabox => $this->teraboxCloudStorageProvider,
            StorageType::Filen => $this->filenCloudStorageProvider,
        };
    }
}
