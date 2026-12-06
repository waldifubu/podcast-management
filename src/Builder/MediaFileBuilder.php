<?php

namespace App\Builder;

use App\Entity\Embeddable\MediaFile;
use App\Enum\StorageType;

/**
 * Collects the data of an uploaded media file. The processor fills in what it reads from the file,
 * the storage provider adds the storage key. build() returns the MediaFile embeddable.
 */
final class MediaFileBuilder
{
    public ?string $storageKey = null;

    public ?StorageType $storage = null;

    /** Width in pixels, for images. */
    public ?int $width = null;

    /** Height in pixels, for images. */
    public ?int $height = null;

    /** Playing time in seconds, for audio. */
    public ?int $durationInSeconds = null;

    public function __construct(
        public readonly string $originalFilename,
        public readonly string $mimeType,
        /** The file extension that belongs to the MIME type, such as "jpg". */
        public readonly string $extension,
        public readonly int $sizeInBytes,
        /** SHA-256 of the file content. */
        public readonly string $checksum,
    ) {
    }

    public function withStorageKey(string $storageKey): self
    {
        $this->storageKey = $storageKey;

        return $this;
    }

    public function withStorage(StorageType $storage): self
    {
        $this->storage = $storage;

        return $this;
    }

    public function withDimensions(int $width, int $height): self
    {
        $this->width = $width;
        $this->height = $height;

        return $this;
    }

    public function withDuration(int $durationInSeconds): self
    {
        $this->durationInSeconds = $durationInSeconds;

        return $this;
    }

    public function build(): MediaFile
    {
        if (null === $this->storageKey || null === $this->storage) {
            throw new \LogicException('The storage and the storage key must be set before the media file is built.');
        }

        return new MediaFile($this->storageKey, $this->originalFilename, $this->mimeType, $this->sizeInBytes, $this->checksum, $this->storage);
    }
}
