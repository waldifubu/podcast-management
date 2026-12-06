<?php

namespace App\Processor;

use App\Builder\MediaFileBuilder;
use App\Entity\Radioplay;
use Symfony\Component\HttpFoundation\File\UploadedFile;

/**
 * The audio files of episodes (the enclosure of the RSS item): MP3, M4A, OGG, WAV or FLAC, up to 300 MB.
 * The playing time comes from getID3 and is stored in Radioplay::$durationInSeconds (itunes:duration).
 */
final readonly class RadioplayProcessor implements MediaProcessorInterface
{
    /** MIME types by content, with the extension of the stored file. */
    private const array EXTENSIONS = [
        'audio/mpeg' => 'mp3',
        'audio/mp3' => 'mp3',
        'audio/mp4' => 'm4a',
        'audio/x-m4a' => 'm4a',
        'audio/ogg' => 'ogg',
        'application/ogg' => 'ogg',
        'audio/wav' => 'wav',
        'audio/x-wav' => 'wav',
        'audio/flac' => 'flac',
        'audio/x-flac' => 'flac',
    ];

    public function __construct(
        private int $maxSizeInBytes = 300 * 1024 * 1024,
    ) {
    }

    public function inspect(UploadedFile $file): MediaFileBuilder
    {
        if (!$file->isValid()) {
            throw new InvalidMediaException($file->getErrorMessage());
        }

        $size = $file->getSize();
        if (false === $size || $size > $this->maxSizeInBytes) {
            throw new InvalidMediaException(\sprintf('The audio file must not be larger than %d MB.', intdiv($this->maxSizeInBytes, 1024 * 1024)));
        }

        // getMimeType() reads the content of the file, getClientMimeType() would trust the client.
        $mimeType = $file->getMimeType();
        $extension = self::EXTENSIONS[$mimeType] ?? null;
        if (null === $extension) {
            throw new InvalidMediaException('The radioplay must be an MP3, M4A, OGG, WAV or FLAC audio file.');
        }

        // getID3 reads the headers of the file (it does not decode it) and may print warnings for damaged files.
        $info = @new \getID3()->analyze($file->getPathname());
        $duration = (int) ($info['playtime_seconds'] ?? 0);
        if ($duration < 1) {
            throw new InvalidMediaException('The playing time of the audio file cannot be read.');
        }

        return new MediaFileBuilder(
            originalFilename: mb_substr($file->getClientOriginalName(), 0, 255),
            mimeType: $mimeType,
            extension: $extension,
            sizeInBytes: $size,
            checksum: hash_file('sha256', $file->getPathname()),
        )->withDuration($duration);
    }

    public function storageDirectory(): string
    {
        return 'radioplays';
    }

    public function createEntity(MediaFileBuilder $file): Radioplay
    {
        return new Radioplay($file->build(), $file->durationInSeconds);
    }
}
