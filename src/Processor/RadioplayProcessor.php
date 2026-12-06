<?php

namespace App\Processor;

use App\Builder\MediaFileBuilder;
use Symfony\Component\HttpFoundation\File\UploadedFile;

/**
 * Audio files of episodes, up to 300 MB. Not implemented yet: the cover upload comes first.
 */
final readonly class RadioplayProcessor implements MediaProcessorInterface
{
    public function inspect(UploadedFile $file): MediaFileBuilder
    {
        throw new \LogicException('The radioplay upload is not implemented yet.');
    }

    public function storageDirectory(): string
    {
        return 'radioplays';
    }

    public function createEntity(MediaFileBuilder $file): object
    {
        throw new \LogicException('The radioplay upload is not implemented yet.');
    }
}
