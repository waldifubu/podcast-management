<?php

namespace App\Controller;

use App\Entity\Cover;
use App\Entity\Embeddable\MediaFile;
use App\Entity\Episode;
use App\Entity\Radioplay;
use App\Entity\Series;
use App\Enum\StorageType;
use App\Processor\CoverProcessor;
use App\Processor\InvalidMediaException;
use App\Processor\MediaProcessorInterface;
use App\Processor\RadioplayProcessor;
use App\Service\InvalidUploadPathException;
use App\Service\MediaUploader;
use App\Service\MediaUrlResolver;
use App\StorageProvider\AbstractNodeServiceStorageProvider;
use App\StorageProvider\GoogleCloudStorageProvider;
use App\StorageProvider\LocalfileProvider;
use App\StorageProvider\StorageProviderRegistry;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Symfony\Component\HttpFoundation\File\UploadedFile;
use Symfony\Component\HttpFoundation\HeaderUtils;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Routing\Requirement\Requirement;
use Symfony\Component\Security\Http\Attribute\IsCsrfTokenValid;

/**
 * Uploads covers and radioplays and delivers media files. Both uploads use the same flow (MediaUploader): the processor
 * checks the file, the storage provider stores it, the entity is saved, the old file is deleted.
 */
final class MediaController extends AbstractController
{
    /**
     * Uploads the cover of a series and replaces the old one. Multipart fields: "file", "_token", "storage" ("local", "google", "terabox" or "filen") and "path" (folder below the storage root; optional when the series has a preferred path).
     */
    #[Route('/api/series/{id}/cover', name: 'api_series_cover_upload', requirements: ['id' => Requirement::UUID], methods: [Request::METHOD_POST], format: 'json')]
    #[IsCsrfTokenValid('media', tokenKey: '_token')]
    public function uploadSeriesCover(Series $series, Request $request, CoverProcessor $coverProcessor, StorageProviderRegistry $providers, MediaUploader $uploader, EntityManagerInterface $entityManager, MediaUrlResolver $urls): JsonResponse
    {
        return $this->uploadMedia($request, $coverProcessor, $providers, $uploader, $entityManager, static function (Cover $cover) use ($series): ?Cover {
            $old = $series->cover;
            $series->cover = $cover;

            return $old;
        }, $urls->describeCover(...), $series->preferredPath);
    }

    /**
     * Uploads the cover of an episode and replaces the old one. Multipart fields: "file", "_token", "storage" ("local", "google", "terabox" or "filen") and "path" (folder below the storage root). All are required.
     */
    #[Route('/api/episodes/{id}/cover', name: 'api_episode_cover_upload', requirements: ['id' => Requirement::UUID], methods: [Request::METHOD_POST], format: 'json')]
    #[IsCsrfTokenValid('media', tokenKey: '_token')]
    public function uploadEpisodeCover(Episode $episode, Request $request, CoverProcessor $coverProcessor, StorageProviderRegistry $providers, MediaUploader $uploader, EntityManagerInterface $entityManager, MediaUrlResolver $urls): JsonResponse
    {
        return $this->uploadMedia($request, $coverProcessor, $providers, $uploader, $entityManager, static function (Cover $cover) use ($episode): ?Cover {
            $old = $episode->cover;
            $episode->cover = $cover;

            return $old;
        }, $urls->describeCover(...), $episode->series->preferredPath);
    }

    /**
     * Uploads the audio file of an episode and replaces the old one. Multipart fields as for the cover. The playing
     * time is read from the file (getID3) before it is stored. A new episode stays a draft: publishing is a separate step.
     */
    #[Route('/api/episodes/{id}/radioplay', name: 'api_episode_radioplay_upload', requirements: ['id' => Requirement::UUID], methods: [Request::METHOD_POST], format: 'json')]
    #[IsCsrfTokenValid('media', tokenKey: '_token')]
    public function uploadEpisodeRadioplay(Episode $episode, Request $request, RadioplayProcessor $radioplayProcessor, StorageProviderRegistry $providers, MediaUploader $uploader, EntityManagerInterface $entityManager, MediaUrlResolver $urls): JsonResponse
    {
        return $this->uploadMedia($request, $radioplayProcessor, $providers, $uploader, $entityManager, static function (Radioplay $radioplay) use ($episode): ?Radioplay {
            $old = $episode->radioplay;
            $episode->radioplay = $radioplay;

            return $old;
        }, $urls->describeRadioplay(...), $episode->series->preferredPath);
    }

    /**
     * The new file is stored and saved first; the old file is deleted only after that (MediaFileCleaner,
     * after the commit), at the storage that holds it. So a failed upload never leaves the episode without a cover.
     *
     * @template T of Cover|Radioplay
     *
     * @param \Closure(T): ?T            $attach   sets the new entity on its owner and returns the old one
     * @param \Closure(T): array<string, mixed> $describe    returns the data for the answer
     * @param ?string                           $defaultPath the preferred path of the series, used when the request has no path
     */
    private function uploadMedia(Request $request, MediaProcessorInterface $processor, StorageProviderRegistry $providers, MediaUploader $uploader, EntityManagerInterface $entityManager, \Closure $attach, \Closure $describe, ?string $defaultPath = null): JsonResponse
    {
        $file = $request->files->get('file');
        if (!$file instanceof UploadedFile) {
            return new JsonResponse(['violations' => [['propertyPath' => 'file', 'title' => 'Please select a file.']]], Response::HTTP_UNPROCESSABLE_ENTITY);
        }

        $storageValue = $request->request->getString('storage');
        $storage = StorageType::tryFrom($storageValue);
        if (null === $storage) {
            $message = '' === $storageValue ? 'Please select a storage.' : 'Unknown storage provider.';

            return new JsonResponse(['violations' => [['propertyPath' => 'storage', 'title' => $message]]], Response::HTTP_UNPROCESSABLE_ENTITY);
        }
        $provider = $providers->get($storage);

        try {
            $media = $uploader->upload($file, $processor, $provider, $storage, '' !== trim($request->request->getString('path')) ? $request->request->getString('path') : (string) $defaultPath);
        } catch (InvalidUploadPathException $exception) {
            return new JsonResponse(['violations' => [['propertyPath' => 'path', 'title' => $exception->getMessage()]]], Response::HTTP_UNPROCESSABLE_ENTITY);
        } catch (InvalidMediaException $exception) {
            return new JsonResponse(['violations' => [['propertyPath' => 'file', 'title' => $exception->getMessage()]]], Response::HTTP_UNPROCESSABLE_ENTITY);
        } catch (HttpExceptionInterface $exception) {
            return new JsonResponse(['error' => $exception->getMessage()], $exception->getStatusCode(), $exception->getHeaders());
        }

        $old = $attach($media);
        // Load the old entity now: orphanRemoval deletes its row in the flush, and MediaFileCleaner reads its file
        // afterwards. A lazy proxy could not load it any more.
        $old?->file;
        try {
            $entityManager->flush();
        } catch (\Throwable $exception) {
            // The file is stored, but the database does not know it: remove it again.
            $provider->deleteFile($media->file->storageKey);
            throw $exception;
        }

        return new JsonResponse($describe($media), Response::HTTP_CREATED);
    }

    /**
     * Delivers the file of a cover or a radioplay, by the id of the entity. MediaUrlResolver links here.
     * local and google stream the file (google can redirect to a signed URL instead), terabox answers 501 for now.
     */
    #[Route('/api/file/{uuid}', name: 'get_file', requirements: ['uuid' => Requirement::UUID], methods: [Request::METHOD_GET])]
    // The same file with an extension in the URL. The feed uses it, because podcast apps prefer enclosure URLs such as .../x.mp3.
    #[Route('/media/{uuid}.{extension}', name: 'get_media_file', requirements: ['uuid' => Requirement::UUID, 'extension' => '[a-z0-9]{2,5}'], methods: [Request::METHOD_GET])]
    public function getFile(Request $request, string $uuid, EntityManagerInterface $entityManager, StorageProviderRegistry $providers, ?string $extension = null): Response
    {
        $media = $entityManager->find(Cover::class, $uuid) ?? $entityManager->find(Radioplay::class, $uuid);
        if (null === $media) {
            throw $this->createNotFoundException('The file does not exist.');
        }

        $file = $media->file;
        $provider = $providers->get($file->storage);
        // The stable address of the feed (/media/...) hands the delivery over to Google. Only files in the Google storage are redirected.
        if ($provider instanceof GoogleCloudStorageProvider && 'get_media_file' === $request->attributes->get('_route') && null !== ($publicUrl = $provider->publicRedirectUrl($file->storageKey))) {
            // 302, not 301: the storage can change later, and apps must not remember the target for good.
            $response = new RedirectResponse($publicUrl, Response::HTTP_FOUND);
            $response->setPublic();
            $response->setMaxAge(300);

            return $response;
        }
        if ($provider instanceof GoogleCloudStorageProvider) {
            return $this->googleFile($request, $provider, $file);
        }

        if ($provider instanceof AbstractNodeServiceStorageProvider) {
            if (!$provider->canDeliver()) {
                return new JsonResponse(['error' => \sprintf('Delivering files from "%s" is not configured: the signing key is missing.', $file->storage->value)], Response::HTTP_NOT_IMPLEMENTED);
            }

            // The Node service behind nginx (TeraBox, Filen) delivers the file with range support. The signature lasts a day, so apps that keep
            // the redirect target for a while still get the file. 302: the storage can change later.
            $response = new RedirectResponse($provider->signedUrl($file->storageKey, new \DateTimeImmutable('+24 hours')), Response::HTTP_FOUND);
            $response->setPublic();
            $response->setMaxAge(300);

            return $response;
        }

        if (!$provider instanceof LocalfileProvider) {
            return new JsonResponse(['error' => \sprintf('Delivering files from "%s" is not implemented.', $file->storage->value)], Response::HTTP_NOT_IMPLEMENTED);
        }

        $path = $provider->localPath($file->storageKey);
        if (null === $path) {
            throw $this->createNotFoundException('The file is missing in the storage.');
        }

        $response = new BinaryFileResponse($path, headers: [
            'Content-Type' => $file->mimeType,
            'X-Content-Type-Options' => 'nosniff',
        ], public: true, contentDisposition: HeaderUtils::DISPOSITION_INLINE, autoEtag: false, autoLastModified: true);
        // The checksum identifies the content, so it is a strong ETag. A new upload gets a new entity and URL.
        $response->setEtag($file->checksum);
        $response->setMaxAge(86400);

        $response->headers->set('Content-Type', $file->mimeType);
        $response->headers->set('Content-Length', (string) $file->sizeInBytes);

        $response->setContentDisposition(
            HeaderUtils::DISPOSITION_INLINE,
            $file->originalFilename,
            self::asciiFilename($file->originalFilename),
        );
        $response->isNotModified($request);

        return $response;
    }

    /**
     * Streams a Google object through the app, which works with every kind of credentials.
     * With GOOGLE_SIGNED_URLS=1 it redirects to a 15-minute signed URL instead: the client then downloads from Google
     * directly, but signing needs a service account key.
     */
    private function googleFile(Request $request, GoogleCloudStorageProvider $provider, MediaFile $file): Response
    {
        if ($provider->usesSignedUrls()) {
            $response = new RedirectResponse($provider->signedUrl($file->storageKey, new \DateTimeImmutable('+15 minutes')));
            $response->setPrivate();
            $response->setMaxAge(600);
            $response->headers->set('X-Content-Type-Options', 'nosniff');

            return $response;
        }

        $response = new StreamedResponse(headers: [
            'Content-Type' => $file->mimeType,
            'Content-Length' => (string) $file->sizeInBytes,
            'Accept-Ranges' => 'bytes',
            'X-Content-Type-Options' => 'nosniff',
        ]);
        $response->setPublic();
        $response->setMaxAge(86400);
        $response->setEtag($file->checksum);
        $response->headers->set('Content-Disposition', HeaderUtils::makeDisposition(
            HeaderUtils::DISPOSITION_INLINE,
            $file->originalFilename,
            self::asciiFilename($file->originalFilename),
        ));
        // Answer 304 before the download starts: the checksum in the database is enough to compare.
        if ($response->isNotModified($request)) {
            return $response;
        }

        // Podcast apps read audio in ranges (seeking, resuming). If-Range with another ETag means: send the whole file.
        $range = null;
        $ifRange = $request->headers->get('If-Range');
        if (null !== $request->headers->get('Range') && (null === $ifRange || $ifRange === $response->getEtag())) {
            $range = self::parseRange((string) $request->headers->get('Range'), $file->sizeInBytes);
        }
        if (false === $range) {
            return new Response('', Response::HTTP_REQUESTED_RANGE_NOT_SATISFIABLE, ['Content-Range' => 'bytes */'.$file->sizeInBytes]);
        }

        $stream = null === $range ? $provider->openStream($file->storageKey) : $provider->openStream($file->storageKey, $range[0], $range[1]);
        if (null === $stream) {
            throw $this->createNotFoundException('The file is missing in the storage.');
        }

        $length = null === $range ? $file->sizeInBytes : $range[1] - $range[0] + 1;
        if (null !== $range) {
            $response->setStatusCode(Response::HTTP_PARTIAL_CONTENT);
            $response->headers->set('Content-Range', \sprintf('bytes %d-%d/%d', $range[0], $range[1], $file->sizeInBytes));
            $response->headers->set('Content-Length', (string) $length);
        }

        $response->setCallback(static function () use ($stream, $length): void {
            $left = $length;
            while ($left > 0 && !$stream->eof()) {
                $chunk = $stream->read(min(64 * 1024, $left));
                $left -= \strlen($chunk);
                echo $chunk;
                flush();
            }
            $stream->close();
        });

        return $response;
    }

    /**
     * Reads a single byte range of the Range header: "bytes=0-99", "bytes=100-" or "bytes=-500".
     * Returns the first and the last byte (both included), null when the header is to be ignored (another unit,
     * several ranges, bad syntax), or false when the range lies outside the file (answer 416).
     *
     * @return array{int, int}|false|null
     */
    private static function parseRange(string $header, int $size): array|false|null
    {
        if (1 !== preg_match('/^bytes=(\d*)-(\d*)$/', trim($header), $match) || ('' === $match[1] && '' === $match[2])) {
            return null;
        }

        if ('' === $match[1]) {
            // A suffix range: the last N bytes.
            $suffix = (int) $match[2];
            if (0 === $suffix || 0 === $size) {
                return false;
            }

            return [max(0, $size - $suffix), $size - 1];
        }

        $first = (int) $match[1];
        $last = '' === $match[2] ? $size - 1 : min((int) $match[2], $size - 1);
        if ($first >= $size) {
            return false;
        }

        // "bytes=10-5" is not a valid range: ignore the header and send the whole file.
        return $last < $first ? null : [$first, $last];
    }

    /** The fallback file name for clients that do not read the UTF-8 file name of Content-Disposition. */
    private static function asciiFilename(string $filename): string
    {
        $ascii = preg_replace('/[^A-Za-z0-9._-]+/', '_', $filename) ?? '';

        return '' === trim($ascii, '_.') ? 'file' : $ascii;
    }
}
