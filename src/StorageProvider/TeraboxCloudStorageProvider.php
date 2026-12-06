<?php

namespace App\StorageProvider;

use App\Dto\StoredMedia;
use Symfony\Component\HttpFoundation\File\UploadedFile;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\HttpException;

/**
 * Placeholder for the TeraBox storage, which comes later.
 */
final class TeraboxCloudStorageProvider implements StorageProviderInterface
{
    public function storeFile(UploadedFile $file, string $storageKey, string $mimeType): StoredMedia
    {
        throw new HttpException(Response::HTTP_NOT_IMPLEMENTED, 'Terabox Cloud Storage is not implemented.');
    }

    public function deleteFile(string $storageKey): void
    {
        throw new HttpException(Response::HTTP_NOT_IMPLEMENTED, 'Terabox Cloud Storage is not implemented.');
    }
}
