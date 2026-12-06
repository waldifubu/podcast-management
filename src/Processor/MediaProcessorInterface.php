<?php

namespace App\Processor;

use App\Builder\MediaFileBuilder;
use Symfony\Component\HttpFoundation\File\UploadedFile;

/**
 * Handles one media type, such as covers or radioplays. The upload runs in this order:
 * inspect() checks the temporary file, a storage provider stores it, createEntity() builds the entity.
 */
interface MediaProcessorInterface
{
    /**
     * Checks the real content of the uploaded file (not the MIME type the client sends) and reads its data.
     *
     * @throws InvalidMediaException when the file does not meet the rules of the media type
     */
    public function inspect(UploadedFile $file): MediaFileBuilder;

    /**
     * The first part of the storage key, such as "covers".
     */
    public function storageDirectory(): string;

    /**
     * Builds the entity, after the storage provider has set the storage key. The caller persists it.
     */
    public function createEntity(MediaFileBuilder $file): object;
}
