<?php

namespace App\Service;

use App\Entity\Cover;
use App\Entity\Radioplay;
use App\Enum\StorageType;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;

/**
 * Builds the URL of a media file. The database stores storage keys only, so the URL follows the storage when it moves.
 *
 * With MEDIA_BASE_URL (for example a CDN in front of the storage), the URL is that base plus the storage key.
 * Without it, MediaController::getFile() delivers files of local and google. Terabox has no URL yet.
 */
final readonly class MediaUrlResolver
{
    public function __construct(
        private UrlGeneratorInterface $urlGenerator,
        #[Autowire('%env(default::MEDIA_BASE_URL)%')]
        private ?string $baseUrl = null,
    ) {
    }

    public function url(Cover|Radioplay $media): ?string
    {
        if (null !== $this->baseUrl && '' !== $this->baseUrl) {
            $path = implode('/', array_map(rawurlencode(...), explode('/', $media->file->storageKey)));

            return rtrim($this->baseUrl, '/').'/'.$path;
        }

        if (StorageType::Terabox !== $media->file->storage) {
            return $this->urlGenerator->generate('get_file', ['uuid' => $media->id->toRfc4122()]);
        }

        return null;
    }

    /**
     * The URL for the RSS feed: with a file extension, so podcast apps accept it as an audio or image file.
     * With MEDIA_BASE_URL it is the same as url(), because the storage key ends with the extension.
     * Without it the file is delivered at /media/{uuid}.{extension} (MediaController::getFile()).
     */
    public function publicUrl(Cover|Radioplay $media): ?string
    {
        if ((null === $this->baseUrl || '' === $this->baseUrl) && StorageType::Terabox !== $media->file->storage) {
            $extension = strtolower(pathinfo($media->file->storageKey, \PATHINFO_EXTENSION));
            if (1 === preg_match('/^[a-z0-9]{2,5}$/', $extension)) {
                return $this->urlGenerator->generate('get_media_file', ['uuid' => $media->id->toRfc4122(), 'extension' => $extension]);
            }
        }

        return $this->url($media);
    }

    /**
     * The data of a radioplay as the API returns it after an upload and when an episode is loaded.
     *
     * @return array{id: string, storage: string, storageKey: string, url: ?string, originalFilename: string, mimeType: string, sizeInBytes: int, durationInSeconds: ?int}
     */
    public function describeRadioplay(Radioplay $radioplay): array
    {
        return [
            'id' => $radioplay->id->toRfc4122(),
            'storage' => $radioplay->file->storage->value,
            'storageKey' => $radioplay->file->storageKey,
            'url' => $this->url($radioplay),
            'originalFilename' => $radioplay->file->originalFilename,
            'mimeType' => $radioplay->file->mimeType,
            'sizeInBytes' => $radioplay->file->sizeInBytes,
            'durationInSeconds' => $radioplay->durationInSeconds,
        ];
    }

    /**
     * The data of a cover as the API returns it after an upload and when an episode is loaded.
     *
     * @return array{id: string, storage: string, storageKey: string, url: ?string, originalFilename: string, mimeType: string, sizeInBytes: int, width: ?int, height: ?int}
     */
    public function describeCover(Cover $cover): array
    {
        return [
            'id' => $cover->id->toRfc4122(),
            'storage' => $cover->file->storage->value,
            'storageKey' => $cover->file->storageKey,
            'url' => $this->url($cover),
            'originalFilename' => $cover->file->originalFilename,
            'mimeType' => $cover->file->mimeType,
            'sizeInBytes' => $cover->file->sizeInBytes,
            'width' => $cover->width,
            'height' => $cover->height,
        ];
    }
}
