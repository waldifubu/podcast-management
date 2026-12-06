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
 * Without it, MediaController::getFile() delivers files of h3 and google. Terabox has no URL yet.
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
