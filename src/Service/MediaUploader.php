<?php

namespace App\Service;

use App\Enum\StorageType;
use App\Processor\InvalidMediaException;
use App\Processor\MediaProcessorInterface;
use App\StorageProvider\StorageProviderInterface;
use Symfony\Component\HttpFoundation\File\UploadedFile;
use Symfony\Component\Uid\Uuid;

/**
 * Runs an upload: the processor checks the file first, so a rejected file never reaches the storage.
 * Then the provider stores the file under a key that the server chooses, and the processor builds the entity.
 */
final readonly class MediaUploader
{
    /** Lowercase folder names separated by single slashes, such as "covers/night-stories". */
    public const string PATH_PATTERN = '#^[a-z0-9_-]+(?:/[a-z0-9_-]+)*$#';
    public const int PATH_MAX_LENGTH = 100;

    /**
     * Returns the new entity, not persisted. When persisting fails, delete the file with the storage key of the entity.
     *
     * @param string $path the folder below the storage root, such as "night-stories/covers"
     *
     * @throws InvalidMediaException      when the processor rejects the file
     * @throws InvalidUploadPathException when the path is empty or not allowed
     */
    public function upload(UploadedFile $file, MediaProcessorInterface $processor, StorageProviderInterface $provider, StorageType $storage, string $path): object
    {
        $path = trim($path);
        if ('' === $path) {
            throw new InvalidUploadPathException('Please enter a path.');
        }
        if (\strlen($path) > self::PATH_MAX_LENGTH || !preg_match(self::PATH_PATTERN, $path)) {
            throw new InvalidUploadPathException(\sprintf(
                'Use up to %d characters: lowercase letters, digits, "-" and "_", folders separated by single slashes.',
                self::PATH_MAX_LENGTH,
            ));
        }

        $media = $processor->inspect($file);

        // A random name: the client name could collide or contain a path. It stays in originalFilename.
        $storageKey = $path.'/'.Uuid::v4()->toRfc4122().'.'.$media->extension;

        $stored = $provider->storeFile($file, $storageKey, $media->mimeType);

        try {
            return $processor->createEntity($media->withStorageKey($stored->storageKey)->withStorage($storage));
        } catch (\Throwable $exception) {
            $provider->deleteFile($stored->storageKey);
            throw $exception;
        }
    }
}
