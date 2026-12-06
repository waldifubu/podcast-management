<?php

namespace App\StorageProvider;

use App\Dto\StoredMedia;
use Symfony\Component\HttpFoundation\File\UploadedFile;

/**
 * Stores and deletes files in one storage. MediaUploader chooses the storage key and checks it before.
 */
interface StorageProviderInterface
{
    /**
     * Stores the file under the storage key, such as "covers/night-stories/<uuid>.png". Never overwrites a file.
     *
     * @param string $mimeType the MIME type that the processor read from the content
     */
    public function storeFile(UploadedFile $file, string $storageKey, string $mimeType): StoredMedia;

    /**
     * Deletes a stored file. A missing file is not an error, so a cleanup can run twice.
     */
    public function deleteFile(string $storageKey): void;
}
