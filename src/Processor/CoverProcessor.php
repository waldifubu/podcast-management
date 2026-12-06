<?php

namespace App\Processor;

use App\Builder\MediaFileBuilder;
use App\Entity\Cover;
use Symfony\Component\HttpFoundation\File\UploadedFile;

/**
 * Cover images: JPEG and PNG, as Apple Podcasts requires them, up to 10 MB. All image sizes are allowed for now.
 */
final readonly class CoverProcessor implements MediaProcessorInterface
{
    private const array EXTENSIONS = [
        'image/jpeg' => 'jpg',
        'image/png' => 'png',
    ];

    public function __construct(
        private int $maxSizeInBytes = 10 * 1024 * 1024,
    ) {
    }

    public function inspect(UploadedFile $file): MediaFileBuilder
    {
        if (!$file->isValid()) {
            throw new InvalidMediaException($file->getErrorMessage());
        }

        $size = $file->getSize();
        if (false === $size || $size > $this->maxSizeInBytes) {
            throw new InvalidMediaException(\sprintf('The image must not be larger than %d MB.', intdiv($this->maxSizeInBytes, 1024 * 1024)));
        }

        // getMimeType() reads the content of the file, getClientMimeType() would trust the client.
        $mimeType = $file->getMimeType();
        $extension = self::EXTENSIONS[$mimeType] ?? null;
        if (null === $extension) {
            throw new InvalidMediaException('The cover must be a JPEG or PNG image.');
        }

        $dimensions = @getimagesize($file->getPathname());
        if (false === $dimensions || $dimensions[0] < 1 || $dimensions[1] < 1) {
            throw new InvalidMediaException('The image cannot be read.');
        }

        return new MediaFileBuilder(
            originalFilename: mb_substr($file->getClientOriginalName(), 0, 255),
            mimeType: $mimeType,
            extension: $extension,
            sizeInBytes: $size,
            checksum: hash_file('sha256', $file->getPathname()),
        )->withDimensions($dimensions[0], $dimensions[1]);
    }

    public function storageDirectory(): string
    {
        return 'covers';
    }

    public function createEntity(MediaFileBuilder $file): Cover
    {
        return new Cover($file->build(), $file->width, $file->height);
    }
}
