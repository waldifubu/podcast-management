<?php

namespace App\StorageProvider;

use Google\Cloud\Storage\StorageClient;

/**
 * Creates the Google Cloud Storage client from environment variables (see config/services.yaml).
 * Without GOOGLE_CREDENTIALS_JSON_PATH the library uses Application Default Credentials,
 * for example GOOGLE_APPLICATION_CREDENTIALS or the service account of the server.
 */
final class GoogleStorageClientFactory
{
    public static function create(?string $keyFilePath, ?string $projectId): StorageClient
    {
        $config = [];
        if (null !== $keyFilePath && '' !== $keyFilePath) {
            $config['keyFilePath'] = $keyFilePath;
        }
        if (null !== $projectId && '' !== $projectId) {
            $config['projectId'] = $projectId;
        }

        return new StorageClient($config);
    }
}
